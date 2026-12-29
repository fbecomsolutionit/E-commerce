<?php

namespace App\Domain\Chatbot;

use App\Domain\Agents\AgentShop;
use App\Domain\Chatbot\Models\ChatbotConversation;
use App\Domain\Chatbot\Models\ChatbotUnanswered;
use App\Domain\Shipping\Models\District;
use App\Domain\Support\Money;
use App\Domain\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * The no-key fallback: answers from the catalogue and settings with plain
 * keyword matching, and walks the customer through a cash-on-delivery order
 * step by step. Used when no LLM key is configured, when the free Groq
 * allowance runs out (HTTP 429), or when the LLM call fails — so the widget
 * still sells without a key.
 *
 * Order flow (state kept on the conversation row, never in the browser):
 *   product → quantity → name → phone → address → district → confirm → placed
 * The same flow answers a delivery quote (product → district → quote).
 * Placing the order goes through AgentShop (the same validation, fraud check
 * and PlaceOrder as the checkout page); only the source is "chatbot".
 */
class KeywordAssistant
{
    public function __construct(private AgentShop $shop, private ShopKnowledge $knowledge) {}

    /** @return array{reply: string, products: list<array{slug: string, name: string, price: string, url: string, image: string, in_stock: bool}>, order: array|null, state: string} */
    public function reply(ChatbotConversation $conversation, string $message, Request $request, string $channel = 'text'): array
    {
        $message = trim(preg_replace('/\s+/u', ' ', strip_tags($message)) ?? '');
        $state = (string) ($conversation->state ?? 'idle');
        $data = (array) ($conversation->state_data ?? []);

        // Fraud check asked for an SMS code: the next message is the code.
        if ($state === 'awaiting_otp') {
            return $this->handleOtp($conversation, $message, $request, $data, $channel);
        }
        if ($state === 'collecting') {
            return $this->handleCollecting($conversation, $message, $request, $data, $channel);
        }

        // Owner-written answers win over everything else.
        if ($answer = $this->knowledgeAnswer($message)) {
            return $this->result($answer, [], null, 'idle');
        }

        $lower = mb_strtolower($message);
        if ($this->containsAny($lower, ['আসসালামু', 'সালাম', 'আসসালাম', 'hello', 'hi', 'hey', 'হ্যালো', 'নমস্কার'])) {
            return $this->result($this->greetingReply($conversation->customer_name), [], null, 'idle');
        }
        if ($this->containsAny($lower, ['ডেলিভারি', 'delivery', 'চার্জ', 'কুরিয়ার', 'পাঠাতে'])) {
            return $this->startCollecting($conversation, 'quote', 'কোন পণ্যের ডেলিভারি চার্জ জানতে চান? পণ্যের নাম লিখুন।', $channel);
        }
        if ($this->containsAny($lower, ['পেমেন্ট', 'payment', 'বিকাশ', 'bkash', 'নগদ', 'রকেট', 'ক্যাশ', 'cod', 'অনলাইন পে'])) {
            return $this->result($this->paymentReply(), [], null, 'idle');
        }
        if ($this->containsAny($lower, ['রিটার্ন', 'ফেরত', 'return', 'রিফান্ড', 'বদল'])) {
            return $this->result($this->returnReply(), [], null, 'idle');
        }
        if ($this->containsAny($lower, ['ফোন', 'নাম্বার', 'number', 'যোগাযোগ', 'কল'])) {
            return $this->result($this->contactReply(), [], null, 'idle');
        }
        if ($this->containsAny($lower, ['অর্ডার', 'order', 'কিনতে', 'কিনব', 'কিনতে চাই', 'নিতে চাই'])) {
            return $this->startCollecting($conversation, 'order', 'কোন পণ্যটি অর্ডার করতে চান? পণ্যের নাম লিখুন।', $channel);
        }

        // Anything else is treated as a product search.
        return $this->search($conversation, $message, $channel);
    }

    // ---- order / quote collection --------------------------------------------

    /** @return array{reply: string, products: list<array{slug: string, name: string, price: string, url: string, image: string, in_stock: bool}>, order: array|null, state: string} */
    private function handleCollecting(ChatbotConversation $conversation, string $message, Request $request, array $data, string $channel): array
    {
        $step = (string) ($data['step'] ?? 'product');
        $lower = mb_strtolower($message);

        if ($this->containsAny($lower, ['বাতিল', 'cancel', 'থাক', 'লাগবে না'])) {
            $this->setState($conversation, 'idle', []);
            return $this->result('ঠিক আছে, অর্ডারটি বাতিল করা হয়েছে। আর কিছু লাগলে জানাবেন।', [], null, 'idle');
        }

        return match ($step) {
            'product' => $this->stepProduct($conversation, $message, $data, $channel),
            'variant' => $this->stepVariant($conversation, $message, $data, $channel),
            'quantity' => $this->stepQuantity($conversation, $message, $data, $channel),
            'name' => $this->stepName($conversation, $message, $data, $channel),
            'phone' => $this->stepPhone($conversation, $message, $data, $channel),
            'address' => $this->stepAddress($conversation, $message, $data, $channel),
            'district' => $this->stepDistrict($conversation, $message, $data, $channel),
            'district_pick' => $this->stepDistrictPick($conversation, $message, $data, $channel),
            'confirm' => $this->stepConfirm($conversation, $message, $request, $data, $channel),
            default => $this->startCollecting($conversation, 'order', 'কোন পণ্যটি অর্ডার করতে চান? পণ্যের নাম লিখুন।', $channel),
        };
    }

    /** @return array{reply: string, products: list<array{slug: string, name: string, price: string, url: string, image: string, in_stock: bool}>, order: array|null, state: string} */
    private function stepProduct(ChatbotConversation $conversation, string $message, array $data, string $channel): array
    {
        // The customer answered a numbered list of matches.
        if (! empty($data['matches']) && ($n = $this->pickNumber($message, count($data['matches'])))) {
            $slug = $data['matches'][$n - 1];
            $data['matches'] = [];
            $data['items'] = [['product' => $slug, 'quantity' => 1]];
            $product = $this->productSummary($slug);
            $variant = $this->askVariant($conversation, $data, $product, $channel);
            if ($variant !== null) {
                return $variant;
            }
            $data['step'] = 'quantity';
            $this->setState($conversation, 'collecting', $data);

            return $this->result('“'.($product['name'] ?? $slug).'” — কয়টা লাগবে? সংখ্যায় লিখুন (যেমন: ২)।', $product ? [$product] : [], null, 'collecting');
        }

        [$status, $found] = $this->shop->products(['q' => $message, 'page' => 1]);
        $products = $status === 200 ? (array) ($found['products'] ?? []) : [];
        if ($products === []) {
            ChatbotUnanswered::log($message, $channel);
            return $this->result('দুঃখিত, “'.$message.'” নামে কোনো পণ্য পেলাম না। পণ্যের নাম অন্যভাবে লিখে দেখুন, অথবা ক্যাটাগরি থেকে বেছে নিন।', [], null, 'collecting');
        }
        if (count($products) === 1) {
            $slug = (string) $products[0]['product'];
            $data['items'] = [['product' => $slug, 'quantity' => 1]];
            $product = $this->productSummary($slug);
            $variant = $this->askVariant($conversation, $data, $product, $channel);
            if ($variant !== null) {
                return $variant;
            }
            $data['step'] = 'quantity';
            $this->setState($conversation, 'collecting', $data);
            $shown = $this->normalizeProducts($products);

            return $this->result('“'.$products[0]['name'].'” পেয়েছি — কয়টা লাগবে? সংখ্যায় লিখুন (যেমন: ২)।', $shown, null, 'collecting');
        }

        $data['matches'] = array_column(array_slice($products, 0, 5), 'product');
        $this->setState($conversation, 'collecting', $data);
        $list = '';
        foreach (array_slice($products, 0, 5) as $i => $p) {
            $list .= ($i + 1).'. '.$p['name'].' — ৳'.number_format((float) $p['price'], 0)."\n";
        }

        return $this->result("কয়েকটি পণ্য পেলাম, কোনটি চান? নম্বর লিখুন:\n".$list, $this->normalizeProducts(array_slice($products, 0, 5)), null, 'collecting');
    }

    /**
     * Variable product? Ask which option before the quantity — a variable
     * product without a variant_id is refused by the order service (422).
     * Returns the variant question, or null when no option is needed.
     *
     * @return array{reply: string, products: list<array{slug: string, name: string, price: string, url: string, image: string, in_stock: bool}>, order: array|null, state: string}|null
     */
    private function askVariant(ChatbotConversation $conversation, array $data, ?array $product, string $channel): ?array
    {
        $slug = (string) ($data['items'][0]['product'] ?? '');
        [$status, $found] = $this->shop->show($slug);
        if ($status !== 200 || empty($found['needs_variant'])) {
            return null;
        }
        $options = (array) ($found['variants'] ?? []);
        if ($options === []) {
            return null;
        }
        $data['variants'] = $options;
        $data['step'] = 'variant';
        $this->setState($conversation, 'collecting', $data);
        $list = '';
        foreach ($options as $i => $v) {
            $list .= ($i + 1).'. '.($v['title'] ?? '').' — ৳'.number_format((float) ($v['price'] ?? 0), 0)."\n";
        }

        return $this->result('“'.($product['name'] ?? $slug).'” — কোনটি চান? নম্বর লিখুন:'."\n".$list, $product ? [$product] : [], null, 'collecting');
    }

    /** @return array{reply: string, products: list<array{slug: string, name: string, price: string, url: string, image: string, in_stock: bool}>, order: array|null, state: string} */
    private function stepVariant(ChatbotConversation $conversation, string $message, array $data, string $channel): array
    {
        $options = (array) ($data['variants'] ?? []);
        $n = $this->pickNumber($message, count($options));
        if (! $n) {
            return $this->result('তালিকা থেকে নম্বর লিখুন।', [], null, 'collecting');
        }
        $picked = (array) $options[$n - 1];
        $data['items'][0]['variant_id'] = (int) ($picked['variant_id'] ?? 0);
        $data['variant_title'] = (string) ($picked['title'] ?? '');
        unset($data['variants']);
        $data['step'] = 'quantity';
        $this->setState($conversation, 'collecting', $data);
        $product = $this->productSummary((string) ($data['items'][0]['product'] ?? ''));

        return $this->result('“'.($data['variant_title'] !== '' ? $data['variant_title'] : ($product['name'] ?? '')).'” — কয়টা লাগবে? সংখ্যায় লিখুন (যেমন: ২)।', $product ? [$product] : [], null, 'collecting');
    }

    /** @return array{reply: string, products: list<array{slug: string, name: string, price: string, url: string, image: string, in_stock: bool}>, order: array|null, state: string} */
    private function stepQuantity(ChatbotConversation $conversation, string $message, array $data, string $channel): array
    {
        $qty = $this->parseQuantity($message);
        if ($qty === null) {
            return $this->result('কয়টা লাগবে, সংখ্যায় লিখুন (যেমন: ১ বা ২)।', [], null, 'collecting');
        }
        $data['items'][0]['quantity'] = $qty;
        if (($data['flow'] ?? 'order') === 'quote') {
            $data['step'] = 'district';
            $this->setState($conversation, 'collecting', $data);
            return $this->result('কোন জেলায় পাঠাবো? জেলার নাম লিখুন।', [], null, 'collecting');
        }
        // Name/phone already given (website pre-chat form or an earlier
        // order): do not ask again — jump to the next missing step.
        if (filled($conversation->customer_name)) {
            $data['name'] = $conversation->customer_name;
            if (filled($conversation->customer_phone)) {
                $data['phone'] = $conversation->customer_phone;
                $data['step'] = 'address';
                $this->setState($conversation, 'collecting', $data);

                return $this->result('ঠিক আছে, '.$qty.'টা, '.$data['name'].'। আপনার সম্পূর্ণ ঠিকানা লিখুন (বাসা/রোড, এলাকা)।', [], null, 'collecting');
            }
            $data['step'] = 'phone';
            $this->setState($conversation, 'collecting', $data);

            return $this->result('ঠিক আছে, '.$qty.'টা, '.$data['name'].'। আপনার মোবাইল নম্বরটি দিন (যেমন: 01712345678)।', [], null, 'collecting');
        }
        $data['step'] = 'name';
        $this->setState($conversation, 'collecting', $data);

        return $this->result('ঠিক আছে, '.$qty.'টা। আপনার নাম লিখুন।', [], null, 'collecting');
    }

    /** @return array{reply: string, products: list<array{slug: string, name: string, price: string, url: string, image: string, in_stock: bool}>, order: array|null, state: string} */
    private function stepName(ChatbotConversation $conversation, string $message, array $data, string $channel): array
    {
        if (filled($conversation->customer_name)) {
            $data['name'] = $conversation->customer_name;
            $data['step'] = 'phone';
            $this->setState($conversation, 'collecting', $data);

            return $this->result('ধন্যবাদ, '.$data['name'].'। আপনার মোবাইল নম্বরটি দিন (যেমন: 01712345678)।', [], null, 'collecting');
        }
        if (mb_strlen(trim($message)) < 2) {
            return $this->result('আপনার নামটি লিখুন।', [], null, 'collecting');
        }
        $data['name'] = trim($message);
        $data['step'] = 'phone';
        $conversation->update(['customer_name' => $data['name']]);
        $this->setState($conversation, 'collecting', $data);

        return $this->result('ধন্যবাদ, '.$data['name'].'। আপনার মোবাইল নম্বরটি দিন (যেমন: 01712345678)।', [], null, 'collecting');
    }

    /** @return array{reply: string, products: list<array{slug: string, name: string, price: string, url: string, image: string, in_stock: bool}>, order: array|null, state: string} */
    private function stepPhone(ChatbotConversation $conversation, string $message, array $data, string $channel): array
    {
        if (filled($conversation->customer_phone)) {
            $data['phone'] = $conversation->customer_phone;
            $data['step'] = 'address';
            $this->setState($conversation, 'collecting', $data);

            return $this->result('আপনার সম্পূর্ণ ঠিকানা লিখুন (বাসা/রোড, এলাকা)।', [], null, 'collecting');
        }
        $found = Phone::extractAll($message);
        $phone = $found !== [] ? Phone::normalize($found[0]) : null;
        if (! $phone) {
            return $this->result('সঠিক মোবাইল নম্বর দিন (যেমন: 01712345678)।', [], null, 'collecting');
        }
        $data['phone'] = $phone;
        $data['step'] = 'address';
        $conversation->update(['customer_phone' => $phone]);
        $this->setState($conversation, 'collecting', $data);

        return $this->result('আপনার সম্পূর্ণ ঠিকানা লিখুন (বাসা/রোড, এলাকা)।', [], null, 'collecting');
    }

    /** @return array{reply: string, products: list<array{slug: string, name: string, price: string, url: string, image: string, in_stock: bool}>, order: array|null, state: string} */
    private function stepAddress(ChatbotConversation $conversation, string $message, array $data, string $channel): array
    {
        if (mb_strlen(trim($message)) < 5) {
            return $this->result('সম্পূর্ণ ঠিকানাটি লিখুন (বাসা/রোড, এলাকা)।', [], null, 'collecting');
        }
        $data['address'] = trim($message);
        $data['step'] = 'district';
        $this->setState($conversation, 'collecting', $data);

        return $this->result('কোন জেলায় পাঠাবো? জেলার নাম লিখুন (যেমন: ঢাকা)।', [], null, 'collecting');
    }

    /** @return array{reply: string, products: list<array{slug: string, name: string, price: string, url: string, image: string, in_stock: bool}>, order: array|null, state: string} */
    private function stepDistrict(ChatbotConversation $conversation, string $message, array $data, string $channel): array
    {
        [$district, $options] = $this->resolveDistrict($message);
        if ($district) {
            $data['district'] = $district->name;
            $data['district_id'] = $district->id;
            return $this->afterDistrict($conversation, $data, $channel);
        }
        if ($options !== []) {
            $data['district_options'] = array_map(fn ($d) => ['id' => $d->id, 'name' => $d->name], $options);
            $data['step'] = 'district_pick';
            $this->setState($conversation, 'collecting', $data);
            $list = '';
            foreach ($options as $i => $d) {
                $list .= ($i + 1).'. '.$d->name."\n";
            }
            return $this->result("একই নামে কয়েকটি জেলা আছে, কোনটি? নম্বর লিখুন:\n".$list, [], null, 'collecting');
        }

        return $this->result('“'.$message.'” নামে জেলা পেলাম না। জেলার নাম ঠিক করে আবার লিখুন (যেমন: ঢাকা, চট্টগ্রাম)।', [], null, 'collecting');
    }

    /** @return array{reply: string, products: list<array{slug: string, name: string, price: string, url: string, image: string, in_stock: bool}>, order: array|null, state: string} */
    private function stepDistrictPick(ChatbotConversation $conversation, string $message, array $data, string $channel): array
    {
        $options = (array) ($data['district_options'] ?? []);
        $n = $this->pickNumber($message, count($options));
        if (! $n) {
            return $this->result('তালিকা থেকে নম্বর লিখুন।', [], null, 'collecting');
        }
        $data['district'] = $options[$n - 1]['name'];
        $data['district_id'] = (int) $options[$n - 1]['id'];
        unset($data['district_options']);

        return $this->afterDistrict($conversation, $data, $channel);
    }

    /** @return array{reply: string, products: list<array{slug: string, name: string, price: string, url: string, image: string, in_stock: bool}>, order: array|null, state: string} */
    private function afterDistrict(ChatbotConversation $conversation, array $data, string $channel): array
    {
        if (($data['flow'] ?? 'order') === 'quote') {
            [$status, $quote] = $this->shop->quote(['items' => $data['items'], 'district_id' => $data['district_id']]);
            $this->setState($conversation, 'idle', []);
            if ($status !== 200) {
                return $this->result('দুঃখিত, খরচের হিসাব করতে পারলাম না। আবার চেষ্টা করুন।', [], null, 'idle');
            }
            $total = $quote['total'] ?? 0;
            $delivery = $quote['delivery_charge'] ?? null;
            $text = 'মোট খরচ: ৳'.number_format((float) $total, 0).' (পণ্য ৳'.number_format((float) ($quote['subtotal'] ?? 0), 0)
                .($delivery !== null ? ', ডেলিভারি ৳'.number_format((float) $delivery, 0) : '').'). ক্যাশ অন ডেলিভারিতে নিতে চাইলে “অর্ডার করতে চাই” লিখুন।';

            return $this->result($text, [], null, 'idle');
        }

        [$status, $quote] = $this->shop->quote(['items' => $data['items'], 'district_id' => $data['district_id']]);
        if ($status !== 200) {
            $this->setState($conversation, 'idle', []);
            return $this->result('দুঃখিত, খরচের হিসাব করতে পারলাম না। আবার চেষ্টা করুন।', [], null, 'idle');
        }
        $data['step'] = 'confirm';
        $data['quote'] = ['total' => $quote['total'] ?? 0, 'subtotal' => $quote['subtotal'] ?? 0, 'delivery_charge' => $quote['delivery_charge'] ?? null];
        $this->setState($conversation, 'collecting', $data);
        $item = $data['items'][0];
        $product = $this->productSummary((string) $item['product']);

        $summary = "অর্ডারটি মিলিয়ে নিন:\n"
            .'• পণ্য: '.($product['name'] ?? $item['product']).(! empty($data['variant_title']) ? ' ('.$data['variant_title'].')' : '').' × '.$item['quantity']."\n"
            .'• নাম: '.$data['name']."\n"
            .'• ফোন: '.$data['phone']."\n"
            .'• ঠিকানা: '.$data['address'].', '.$data['district']."\n"
            .'• মোট: ৳'.number_format((float) $data['quote']['total'], 0).' (ক্যাশ অন ডেলিভারি)'."\n"
            .'সব ঠিক থাকলে “হ্যাঁ” লিখুন, বদলাতে চাইলে কী বদলাবেন লিখুন।';

        return $this->result($summary, $product ? [$product] : [], null, 'collecting');
    }

    /** @return array{reply: string, products: list<array{slug: string, name: string, price: string, url: string, image: string, in_stock: bool}>, order: array|null, state: string} */
    private function stepConfirm(ChatbotConversation $conversation, string $message, Request $request, array $data, string $channel): array
    {
        $lower = mb_strtolower($message);
        if ($this->isAffirmation($message)) {
            return $this->placeOrder($conversation, $request, $data, $channel);
        }
        if ($this->containsAny($lower, ['নাম', 'ফোন', 'ঠিকানা', 'জেলা', 'পণ্য', 'পরিমাণ', 'কয়টা'])) {
            // The customer wants to change something: go back to that step.
            $step = str_contains($lower, 'নাম') ? 'name' : (str_contains($lower, 'ফোন') ? 'phone' : (str_contains($lower, 'ঠিকানা') ? 'address' : (str_contains($lower, 'জেলা') ? 'district' : (str_contains($lower, 'পণ্য') ? 'product' : 'quantity'))));
            $data['step'] = $step;
            $this->setState($conversation, 'collecting', $data);
            $ask = ['name' => 'নতুন নামটি লিখুন।', 'phone' => 'নতুন মোবাইল নম্বরটি লিখুন।', 'address' => 'নতুন ঠিকানাটি লিখুন।', 'district' => 'নতুন জেলার নাম লিখুন।', 'product' => 'কোন পণ্যটি চান? নাম লিখুন।', 'quantity' => 'কয়টা লাগবে? সংখ্যায় লিখুন।'][$step];

            return $this->result($ask, [], null, 'collecting');
        }

        return $this->result('অর্ডারটি নিশ্চিত করতে “হ্যাঁ” লিখুন, অথবা কী বদলাতে চান জানান।', [], null, 'collecting');
    }

    // ---- placing the order ---------------------------------------------------

    /** @return array{reply: string, products: list<array{slug: string, name: string, price: string, url: string, image: string, in_stock: bool}>, order: array|null, state: string} */
    private function placeOrder(ChatbotConversation $conversation, Request $request, array $data, string $channel): array
    {
        // One random nonce per order-collection attempt (see startCollecting):
        // a re-sent identical order is one order (the OTP retry reuses the
        // nonce), but a genuine reorder later gets a fresh nonce and a new order.
        $attemptKey = 'chatbot-'.substr(md5(json_encode([(string) ($data['nonce'] ?? ''), $data['items'], $data['phone'], $data['address'], $data['district_id']], JSON_UNESCAPED_UNICODE) ?: ''), 0, 12);
        [$status, $res] = $this->shop->order([
            'items' => $data['items'],
            'customer' => [
                'name' => $data['name'],
                'phone' => $data['phone'],
                'address' => $data['address'],
                'district_id' => $data['district_id'],
                'thana_id' => $data['thana_id'] ?? null,
                'note' => $data['note'] ?? null,
            ],
            'customer_confirmed' => true,
        ], ['name' => 'Chatbot', 'via' => 'chatbot'], $request, $attemptKey, 'chatbot');

        if ($status === 201) {
            $conversation->update(['state' => 'idle', 'state_data' => null, 'order_id' => $this->orderIdByNumber((string) ($res['order_number'] ?? ''))]);
            $text = 'অর্ডার হয়ে গেছে! অর্ডার নম্বর: '.($res['order_number'] ?? '').'। মোট ৳'.number_format((float) ($res['total'] ?? 0), 0).' — ক্যাশ অন ডেলিভারি। দোকান থেকে ফোন করে নিশ্চিত করা হবে। ধন্যবাদ!';

            return $this->result($text, [], ['order_number' => $res['order_number'] ?? null, 'total' => $res['total'] ?? null], 'idle');
        }
        if ($status === 202) {
            // Fraud check asked for an SMS code: keep the order and wait for the code.
            $data['pending_order'] = ['items' => $data['items'], 'name' => $data['name'], 'phone' => $data['phone'], 'address' => $data['address'], 'district_id' => $data['district_id'], 'thana_id' => $data['thana_id'] ?? null, 'note' => $data['note'] ?? null];
            $data['step'] = 'otp';
            $this->setState($conversation, 'awaiting_otp', $data);

            return $this->result('আপনার ফোনে ৬ সংখ্যার একটি কোড পাঠানো হয়েছে। কোডটি লিখুন, তাহলেই অর্ডারটি হবে।', [], null, 'awaiting_otp');
        }
        if ($status === 200 && ! empty($res['repeated'])) {
            $conversation->update(['state' => 'idle', 'state_data' => null]);
            return $this->result('এই অর্ডারটি আগেই হয়েছে। অর্ডার নম্বর: '.($res['order_number'] ?? '').'।', [], ['order_number' => $res['order_number'] ?? null], 'idle');
        }

        $this->setState($conversation, 'idle', []);

        return $this->result(ChatbotService::orderErrorMessage($status), [], null, 'idle');
    }

    /** @return array{reply: string, products: list<array{slug: string, name: string, price: string, url: string, image: string, in_stock: bool}>, order: array|null, state: string} */
    private function handleOtp(ChatbotConversation $conversation, string $message, Request $request, array $data, string $channel): array
    {
        $lower = mb_strtolower($message);
        if ($this->containsAny($lower, ['বাতিল', 'cancel', 'থাক', 'লাগবে না'])) {
            $this->setState($conversation, 'idle', []);
            return $this->result('ঠিক আছে, অর্ডারটি বাতিল করা হয়েছে। আর কিছু লাগলে জানাবেন।', [], null, 'idle');
        }
        if ($this->containsAny($lower, ['আবার পাঠান', 'আবার পাঠাও', 'কোড আসেনি', 'আবার কোড'])) {
            // SMS never arrived: send the same order again (same nonce, so
            // it is the same attempt — the fraud check sends a fresh code).
            $pending = (array) ($data['pending_order'] ?? []);
            if ($pending === []) {
                $this->setState($conversation, 'idle', []);
                return $this->result('অর্ডারটি খুঁজে পেলাম না। অর্ডারটি আবার শুরু করুন।', [], null, 'idle');
            }
            $data['items'] = $pending['items'];
            $data['name'] = $pending['name'];
            $data['phone'] = $pending['phone'];
            $data['address'] = $pending['address'];
            $data['district_id'] = $pending['district_id'];
            $data['thana_id'] = $pending['thana_id'] ?? null;
            $data['note'] = $pending['note'] ?? null;
            unset($data['pending_order']);
            $this->setState($conversation, 'collecting', $data);

            return $this->placeOrder($conversation, $request, $data, $channel);
        }
        $code = preg_replace('/\D/', '', $message) ?? '';
        if (! preg_match('/^\d{6}$/', $code)) {
            return $this->result('৬ সংখ্যার কোডটি লিখুন (আপনার ফোনে SMS-এ এসেছে)। কোড না এলে “আবার পাঠান” লিখুন, বাতিল করতে “বাতিল” লিখুন।', [], null, 'awaiting_otp');
        }
        [$status, $res] = $this->shop->verify(['phone' => (string) ($data['phone'] ?? ''), 'code' => $code], $request);
        if ($status !== 200) {
            return $this->result('কোডটি মেলেনি: '.(string) ($res['message'] ?? 'আবার চেষ্টা করুন।'), [], null, 'awaiting_otp');
        }
        $pending = (array) ($data['pending_order'] ?? []);
        if ($pending === []) {
            $this->setState($conversation, 'idle', []);
            return $this->result('ফোন যাচাই হয়েছে। অর্ডারটি আবার শুরু করুন।', [], null, 'idle');
        }
        $data['items'] = $pending['items'];
        $data['name'] = $pending['name'];
        $data['phone'] = $pending['phone'];
        $data['address'] = $pending['address'];
        $data['district_id'] = $pending['district_id'];
        $data['thana_id'] = $pending['thana_id'] ?? null;
        $data['note'] = $pending['note'] ?? null;
        unset($data['pending_order']);
        $this->setState($conversation, 'collecting', $data);

        return $this->placeOrder($conversation, $request, $data, $channel);
    }

    // ---- product search ------------------------------------------------------

    /** @return array{reply: string, products: list<array{slug: string, name: string, price: string, url: string, image: string, in_stock: bool}>, order: array|null, state: string} */
    private function search(ChatbotConversation $conversation, string $message, string $channel): array
    {
        [$status, $found] = $this->shop->products(['q' => $message, 'page' => 1]);
        $products = $status === 200 ? (array) ($found['products'] ?? []) : [];
        if ($products === []) {
            // A bare 6-digit code typed outside the OTP wait would otherwise
            // land verbatim in the unanswered-questions list and in the
            // assistant's echo below (both are stored in the transcript).
            $masked = ChatbotService::maskOtpCodes($message);
            ChatbotUnanswered::log($masked, $channel);

            return $this->result('দুঃখিত, “'.$masked.'” নিয়ে কিছু পেলাম না। পণ্যের নাম, দাম, ডেলিভারি বা অর্ডার নিয়ে জিজ্ঞেস করুন — অথবা দোকানে ফোন করুন।', [], null, 'idle');
        }
        $shown = $this->normalizeProducts(array_slice($products, 0, 3));
        $list = '';
        foreach ($shown as $i => $p) {
            $list .= ($i + 1).'. '.$p['name'].' — '.$p['price']."\n";
        }

        return $this->result("এগুলো পেলাম:\n".$list.'অর্ডার করতে পণ্যের নাম বা নম্বর লিখুন।', $shown, null, 'idle');
    }

    // ---- helpers -------------------------------------------------------------

    /** @return array{reply: string, products: list<array{slug: string, name: string, price: string, url: string, image: string, in_stock: bool}>, order: array|null, state: string} */
    private function startCollecting(ChatbotConversation $conversation, string $flow, string $ask, string $channel): array
    {
        // Fresh nonce per collection attempt: the idempotency key in
        // placeOrder() includes it, so a genuine reorder later is a new
        // order while an OTP retry reuses the same attempt.
        $this->setState($conversation, 'collecting', ['flow' => $flow, 'step' => 'product', 'items' => [], 'nonce' => Str::random(16)]);

        return $this->result($ask, [], null, 'collecting');
    }

    private function setState(ChatbotConversation $conversation, string $state, array $data): void
    {
        $conversation->update(['state' => $state, 'state_data' => $data === [] ? null : $data]);
    }

    /** @param  list<array{slug: string, name: string, price: string, url: string, image: string, in_stock: bool}>  $products */
    private function result(string $reply, array $products, ?array $order, string $state): array
    {
        return ['reply' => $reply, 'products' => $products, 'order' => $order, 'state' => $state];
    }

    private function greetingReply(?string $name = null): string
    {
        $shop = (string) settings('business.name', config('app.name'));
        $who = $name ? 'আসসালামু আলাইকুম, '.$name.'! ' : 'আসসালামু আলাইকুম! ';

        return $who.$shop.'-এ স্বাগতম। কী খুঁজছেন বলুন — পণ্যের নাম লিখুন, অথবা “অর্ডার করতে চাই” লিখুন।';
    }

    private function paymentReply(): string
    {
        $cod = 'ক্যাশ অন ডেলিভারি — পণ্য হাতে পেয়ে টাকা দেবেন।';
        $online = (string) settings('business.phone', '') !== '' ? ' অনলাইন পেমেন্ট (বিকাশ/কার্ড) ওয়েবসাইটে অর্ডার করার সময় বেছে নিতে পারবেন।' : '';

        return $cod.$online;
    }

    private function returnReply(): string
    {
        return 'পণ্যে সমস্যা থাকলে ডেলিভারির ৭ দিনের মধ্যে জানাবেন — দোকান থেকে সমাধান করে দেওয়া হবে। বিস্তারিত জানতে দোকানে ফোন করুন।';
    }

    private function contactReply(): string
    {
        $phone = (string) settings('business.phone', '');

        return $phone !== '' ? 'আমাদের ফোন নম্বর: '.$phone.'।' : 'দোকানের ফোন নম্বর ওয়েবসাইটের নিচে দেওয়া আছে।';
    }

    private function knowledgeAnswer(string $message): ?string
    {
        $snapshot = $this->knowledge->snapshot();
        $words = $this->words($message);
        if ($words === []) {
            return null;
        }
        $best = null;
        $bestScore = 0.0;
        $bestShared = 0;
        foreach ((array) ($snapshot['knowledge'] ?? []) as $qa) {
            $qWords = $this->words((string) $qa['question']);
            if ($qWords === []) {
                continue;
            }
            $shared = count(array_intersect($words, $qWords));
            $score = $shared / count($qWords);
            if ($score > $bestScore) {
                $bestScore = $score;
                $bestShared = $shared;
                $best = $qa;
            }
        }

        // L-25: a single shared word (e.g. "দাম") must not answer as if it matched — at
        // least 2 shared words, or the answer is not given as the definitive one.
        return $bestScore >= 0.5 && $bestShared >= 2 && $best ? (string) $best['answer'] : null;
    }

    /** @return list<string> */
    private function words(string $text): array
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text)) ?: [];

        return array_values(array_filter($words, fn ($w) => mb_strlen($w) >= 3));
    }

    /** @param  list<string>  $needles */
    private function containsAny(string $haystack, array $needles): bool
    {
        foreach ($needles as $n) {
            if (str_contains($haystack, mb_strtolower($n))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whole-word affirmation, same words as ChatbotService::isAffirmation() (M-10):
     * "book" / "look" must not confirm an order, and "ঠিকানা" / "ঠিক করতে"
     * (address / fix) must not count as the bare "ঠিক" yes — so "ঠিকানা বদলাতে
     * চাই" reaches the change-step branch below instead of placing the order.
     */
    private function isAffirmation(string $message): bool
    {
        $lower = mb_strtolower(trim($message));
        $addressWord = str_contains($lower, 'ঠিকানা') || str_contains($lower, 'ঠিক করতে');
        // Raw split, not words(): that drops words under 3 letters, which would lose "ok" / "জি".
        $words = array_values(array_filter(preg_split('/[^\p{L}\p{N}]+/u', $lower) ?: []));
        $affirm = ['হ্যাঁ', 'হ্যা', 'yes', 'ঠিক', 'কনফার্ম', 'confirm', 'ok', 'ওকে', 'জি'];
        foreach ($words as $word) {
            if ($word === 'ঠিক' && $addressWord) {
                continue;
            }
            if (in_array($word, $affirm, true)) {
                return true;
            }
        }

        return false;
    }

    private function pickNumber(string $message, int $max): ?int
    {
        if ($max < 1) {
            return null;
        }
        $digits = Money::normaliseDigits(trim($message));
        if (! preg_match('/^\d{1,2}$/', $digits)) {
            return null;
        }
        $n = (int) $digits;

        return $n >= 1 && $n <= $max ? $n : null;
    }

    private function parseQuantity(string $message): ?int
    {
        $lower = mb_strtolower(trim($message));
        $words = ['একটা' => 1, 'একটি' => 1, 'দুইটা' => 2, 'দুটো' => 2, 'দুটি' => 2, 'তিনটা' => 3, 'তিনটি' => 3, 'চারটা' => 4, 'পাঁচটা' => 5];
        foreach ($words as $w => $n) {
            if (str_contains($lower, $w)) {
                return $n;
            }
        }
        $digits = Money::normaliseDigits($message);
        if (preg_match('/\d{1,2}/', $digits, $m)) {
            $n = (int) $m[0];

            return $n >= 1 && $n <= 50 ? $n : null;
        }

        return null;
    }

    /** @return array{0: \App\Domain\Shipping\Models\District|null, 1: list<\App\Domain\Shipping\Models\District>} */
    public static function resolveDistrict(string $text): array
    {
        $text = trim($text);
        $exact = District::query()->where('is_active', true)
            ->where(fn ($q) => $q->where('name', $text)->orWhere('name_bn', $text))->first();
        if ($exact) {
            return [$exact, []];
        }
        $like = '%'.addcslashes($text, '%_\\').'%';
        $options = District::query()->where('is_active', true)
            ->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('name_bn', 'like', $like))
            ->orderBy('name')->limit(5)->get();
        if ($options->count() === 1) {
            return [$options->first(), []];
        }

        return [null, $options->all()];
    }

    /** @param  list<array<string, mixed>>  $products */
    private function normalizeProducts(array $products): array
    {
        return array_map(fn ($p) => [
            'slug' => (string) ($p['product'] ?? ''),
            'name' => (string) ($p['name'] ?? ''),
            'price' => '৳'.number_format((float) ($p['price'] ?? 0), 0),
            'url' => (string) ($p['url'] ?? ''),
            'image' => (string) ($p['image'] ?? ''),
            'in_stock' => (bool) ($p['in_stock'] ?? true),
        ], $products);
    }

    /** @return array{slug: string, name: string, price: string, url: string, image: string, in_stock: bool}|null */
    private function productSummary(string $slug): ?array
    {
        [$status, $found] = $this->shop->show($slug);
        if ($status !== 200) {
            return null;
        }

        return $this->normalizeProducts([$found])[0];
    }

    private function orderIdByNumber(string $orderNumber): ?int
    {
        if ($orderNumber === '') {
            return null;
        }

        return \App\Domain\Orders\Models\Order::query()->where('order_number', $orderNumber)->value('id');
    }
}
