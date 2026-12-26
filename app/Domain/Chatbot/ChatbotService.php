<?php

namespace App\Domain\Chatbot;

use App\Domain\Agents\AgentShop;
use App\Domain\Chatbot\Models\ChatbotConversation;
use App\Domain\Support\Phone;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Storefront AI chatbot: customers talk to it (text or voice) and it brings
 * in orders. Two brains, one conversation:
 *
 *  - LLM (default: free Groq key, OpenAI-compatible): warm, human-like
 *    Bangla answers with tool calls — search_products, get_product,
 *    delivery_quote, create_order. It only ever sees products, prices and
 *    stock the tools read from the database, so it cannot invent them.
 *    IMPORTANT: Muse itself does NOT run inside the shop — the brain is the
 *    Groq API key the owner pastes in Settings → Chatbot.
 *  - Keyword fallback (no key, Groq 429, or any LLM failure): plain keyword
 *    matching + a step-by-step order form. The widget still sells.
 *
 * Orders always go through AgentShop (the same validation, fraud check,
 * OTP flow and PlaceOrder as the checkout page); only the source is
 * "chatbot". When the fraud check asks for an SMS code, the chat waits for
 * the 6-digit code and then finishes the same order.
 */
class ChatbotService
{
    public const MAX_MESSAGE = 500;

    private const MAX_TOOL_ROUNDS = 4;

    private const MAX_HISTORY = 10;

    public function __construct(
        private AgentShop $shop,
        private KeywordAssistant $fallback,
        private ShopKnowledge $knowledge,
    ) {}

    // ---- toggles -------------------------------------------------------------

    /** Master toggle (super admin, Settings → Chatbot): the whole widget. */
    public function enabled(): bool
    {
        return (bool) settings('chatbot.enabled', false);
    }

    public function textEnabled(): bool
    {
        return $this->enabled() && (bool) settings('chatbot.text_enabled', true);
    }

    public function voiceEnabled(): bool
    {
        return $this->enabled() && (bool) settings('chatbot.voice_enabled', false);
    }

    /**
     * Voice call works end-to-end with no keys at all: the browser's own
     * speech recognition listens and speech synthesis answers. The Groq
     * Whisper key is only the fallback for browsers without it.
     */
    public function voiceReady(): bool
    {
        return $this->voiceEnabled();
    }

    public function serverSttReady(): bool
    {
        return filled($this->sttUrl()) && filled($this->sttKey());
    }

    public function serverTtsReady(): bool
    {
        return (string) settings('chatbot.tts_provider', 'browser') === 'server'
            && filled($this->ttsUrl()) && filled($this->ttsKey());
    }

    public function agentName(): string
    {
        $name = trim((string) settings('chatbot.name', ''));

        return $name !== '' ? $name : (string) settings('business.name', config('app.name')).' সহকারী';
    }

    public function greeting(): string
    {
        $greeting = trim((string) settings('chatbot.greeting', ''));

        return $greeting !== '' ? $greeting : 'আসসালামু আলাইকুম! আমি '.$this->agentName().'। কী খুঁজছেন বলুন — পণ্য খুঁজে দেব, আর অর্ডারও করে দেব।';
    }

    /** @return array{provider: string, voice: string, rate: float, pitch: float} */
    public function ttsSettings(): array
    {
        return [
            'provider' => (string) settings('chatbot.tts_provider', 'browser'),
            'voice' => (string) settings('chatbot.tts_voice', ''),
            'rate' => (float) settings('chatbot.tts_rate', 1),
            'pitch' => (float) settings('chatbot.tts_pitch', 1),
        ];
    }

    // ---- conversation ----------------------------------------------------------

    public function conversation(string $sessionId, string $channel = 'text'): ChatbotConversation
    {
        return ChatbotConversation::query()->firstOrCreate(
            ['session_id' => $sessionId],
            ['channel' => $channel, 'state' => 'idle'],
        );
    }

    /** @return list<array{role: string, content: string, products: array|null}> */
    public function history(string $sessionId, int $limit = 30): array
    {
        $conversation = ChatbotConversation::query()->where('session_id', $sessionId)->first();
        if (! $conversation) {
            return [];
        }

        return $conversation->messages()->latest()->limit($limit)->get()->reverse()->values()
            ->map(fn ($m) => ['role' => $m->role, 'content' => $m->content, 'products' => $m->products])->all();
    }

    /**
     * @return array{reply: string, products: list<array{slug: string, name: string, price: string, url: string}>, order: array|null, state: string, limited: bool}
     */
    public function reply(string $sessionId, string $message, Request $request, string $channel = 'text'): array
    {
        $message = Str::limit(trim(preg_replace('/\s+/u', ' ', strip_tags($message)) ?? ''), self::MAX_MESSAGE, '');
        if (! $this->enabled() || ($channel === 'voice' ? ! $this->voiceEnabled() : ! $this->textEnabled())) {
            return ['reply' => 'দুঃখিত, চ্যাটবটটি এখন বন্ধ আছে। দোকানে ফোন করুন।', 'products' => [], 'order' => null, 'state' => 'idle', 'limited' => true];
        }
        if ($message === '') {
            return ['reply' => 'কিছু লিখুন, আমি সাহায্য করছি।', 'products' => [], 'order' => null, 'state' => 'idle', 'limited' => false];
        }

        $conversation = $this->conversation($sessionId, $channel);
        $conversation->messages()->create(['role' => 'user', 'content' => $message]);

        // Order collection and the SMS-code wait are deterministic — the
        // keyword flow owns those turns even when the LLM is on. They are
        // checked BEFORE the rate limits so a code entry is never blocked.
        if (in_array($conversation->state, ['collecting', 'awaiting_otp'], true)) {
            $result = $this->fallback->reply($conversation, $message, $request, $channel);
            $this->saveAssistantMessage($conversation, $result);

            return $result + ['limited' => false];
        }

        // Same burst guard as the shopping assistant (per internet connection).
        $ipKey = 'chatbot:'.(string) $request->ip();
        if (\Illuminate\Support\Facades\RateLimiter::tooManyAttempts($ipKey, 8)) {
            return ['reply' => 'একটু ধীরে — এক মিনিট পরে আবার লিখুন।', 'products' => [], 'order' => null, 'state' => 'idle', 'limited' => true];
        }
        \Illuminate\Support\Facades\RateLimiter::hit($ipKey, 60);
        $daily = (int) settings('chatbot.daily_limit_per_customer', 20);
        if ($daily > 0 && \Illuminate\Support\Facades\RateLimiter::tooManyAttempts('chatbot-day:'.(string) $request->ip(), $daily)) {
            return ['reply' => 'আজ অনেক কথা হয়েছে। আগামীকাল আবার লিখুন, অথবা দোকানে ফোন করুন।', 'products' => [], 'order' => null, 'state' => 'idle', 'limited' => true];
        }
        if ($daily > 0) {
            \Illuminate\Support\Facades\RateLimiter::hit('chatbot-day:'.(string) $request->ip(), 86400);
        }

        $result = $this->llmConfigured() && ! $this->overMonthlyLimit()
            ? $this->askLlm($conversation, $message, $request, $channel)
            : null;

        if ($result === null) {
            // No key, free allowance used up, or the LLM failed: keyword answers.
            $result = $this->fallback->reply($conversation, $message, $request, $channel);
        }
        $this->saveAssistantMessage($conversation, $result);

        return $result + ['limited' => false];
    }

    // ---- LLM -----------------------------------------------------------------

    private function llmConfigured(): bool
    {
        return filled($this->apiKey()) && filled($this->baseUrl()) && filled($this->model());
    }

    private function apiKey(): string
    {
        return (string) settings('chatbot.api_key', '');
    }

    private function baseUrl(): string
    {
        return rtrim((string) settings('chatbot.base_url', 'https://api.groq.com/openai/v1'), '/');
    }

    private function model(): string
    {
        return (string) settings('chatbot.model', 'openai/gpt-oss-20b');
    }

    public function sttUrl(): string
    {
        return (string) (settings('chatbot.stt_url', '') ?: $this->baseUrl());
    }

    public function sttKey(): string
    {
        return (string) (settings('chatbot.stt_api_key', '') ?: $this->apiKey());
    }

    public function sttModel(): string
    {
        return (string) settings('chatbot.stt_model', 'whisper-large-v3-turbo');
    }

    public function ttsUrl(): string
    {
        return (string) (settings('chatbot.tts_url', '') ?: $this->baseUrl());
    }

    public function ttsKey(): string
    {
        return (string) (settings('chatbot.tts_api_key', '') ?: $this->apiKey());
    }

    public function ttsModel(): string
    {
        return (string) settings('chatbot.tts_model', 'tts-1');
    }

    private function overMonthlyLimit(): bool
    {
        $limit = (int) settings('chatbot.monthly_limit', 1000);

        return $limit > 0 && $this->callsThisMonth() >= $limit;
    }

    public function callsThisMonth(): int
    {
        return (int) Cache::get($this->counterKey(), 0);
    }

    private function countCall(): void
    {
        Cache::add($this->counterKey(), 0, now()->addDays(40));
        Cache::increment($this->counterKey());
    }

    private function counterKey(): string
    {
        return 'chatbot.calls.'.now()->format('Ym');
    }

    /**
     * Ask the LLM with tools. Returns null when it cannot answer (no key,
     * rate-limited, error) so the caller falls back to keyword answers.
     *
     * @return array{reply: string, products: list<array{slug: string, name: string, price: string, url: string}>, order: array|null, state: string}|null
     */
    private function askLlm(ChatbotConversation $conversation, string $message, Request $request, string $channel): ?array
    {
        $history = $conversation->messages()->latest()->limit(self::MAX_HISTORY)->get()->reverse()->values()
            ->map(fn ($m) => ['role' => $m->role, 'content' => Str::limit($m->content, 500)])->all();

        $messages = array_merge(
            [['role' => 'system', 'content' => $this->systemPrompt()]],
            $history,
        );
        $products = [];
        $order = null;
        $rateLimited = false;

        try {
            for ($round = 0; $round < self::MAX_TOOL_ROUNDS; $round++) {
                $response = Http::withToken($this->apiKey())->acceptJson()->timeout(30)
                    ->post($this->baseUrl().'/chat/completions', [
                        'model' => $this->model(),
                        'temperature' => 0.3,
                        'messages' => $messages,
                        'tools' => $this->tools(),
                        'tool_choice' => 'auto',
                    ]);
                $this->countCall();

                if ($response->status() === 429) {
                    $rateLimited = true;
                    break;
                }
                if (! $response->successful()) {
                    Log::warning('Chatbot LLM error', ['status' => $response->status()]);
                    break;
                }
                $choice = $response->json('choices.0.message', []);
                $calls = (array) ($choice['tool_calls'] ?? []);
                $messages[] = $choice;
                if ($calls === []) {
                    $reply = Str::limit(trim(strip_tags((string) ($choice['content'] ?? ''))), 1000);
                    if ($reply !== '') {
                        return ['reply' => $reply, 'products' => $products, 'order' => $order, 'state' => $conversation->fresh()->state ?? 'idle'];
                    }
                    break;
                }
                foreach ($calls as $call) {
                    $name = (string) ($call['function']['name'] ?? '');
                    $args = json_decode((string) ($call['function']['arguments'] ?? '{}'), true) ?: [];
                    $toolResult = $this->runTool($name, $args, $conversation, $request, $channel, $products, $order);
                    $messages[] = ['role' => 'tool', 'tool_call_id' => (string) ($call['id'] ?? ''), 'content' => $toolResult];
                    if ($conversation->fresh()->state === 'awaiting_otp') {
                        // The order is waiting for the SMS code: stop and ask for it, in the customer's language.
                        return ['reply' => 'আপনার ফোনে ৬ সংখ্যার একটি কোড পাঠানো হয়েছে। কোডটি লিখুন, তাহলেই অর্ডারটি হবে।', 'products' => $products, 'order' => $order, 'state' => 'awaiting_otp'];
                    }
                }
            }
        } catch (ConnectionException $e) {
            Log::warning('Chatbot LLM unreachable', ['reason' => $e->getMessage()]);
        }

        if ($rateLimited) {
            return ['reply' => 'এখন অনেকেই কথা বলছে, একটু পরে আবার চেষ্টা করুন।', 'products' => [], 'order' => null, 'state' => 'idle'];
        }

        return null;
    }

    private function systemPrompt(): string
    {
        $shop = (string) settings('business.name', config('app.name'));
        $tone = (string) settings('chatbot.tone', 'warm');

        return 'You are '.$this->agentName().', the AI shopping assistant of the Bangladeshi online shop "'.$shop.'".'
            ."\nTone: {$tone} — warm, natural spoken Bangla, short sentences, like a helpful shopkeeper. Reply in the customer's language (Bangla by default; English if they write English)."
            ."\nYou are an AI assistant, never a real person — never claim to be human."
            ."\nRules: answer ONLY from the shop facts below and the tools. Never invent a product, price, stock level, delivery charge or policy. Prices and stock always come from the tools, in taka (৳)."
            ."\nTo order: collect the product, quantity, customer name, mobile number, full address and district, read back the total, and only then call create_order — cash on delivery only. If the tool says an SMS code was sent, ask the customer for the 6-digit code."
            ."\nIf you do not know something, say so and offer the shop phone instead of guessing."
            ."\nShop facts:\n".$this->knowledge->forPrompt();
    }

    /** @return list<array<string, mixed>> OpenAI function-calling tools */
    private function tools(): array
    {
        return [
            ['type' => 'function', 'function' => [
                'name' => 'search_products',
                'description' => 'Search the shop catalogue by keyword. Returns name, price in taka, stock and link.',
                'parameters' => ['type' => 'object', 'properties' => [
                    'query' => ['type' => 'string', 'description' => 'What the customer is looking for'],
                    'limit' => ['type' => 'integer', 'description' => 'How many products (1-5)'],
                ], 'required' => ['query']],
            ]],
            ['type' => 'function', 'function' => [
                'name' => 'get_product',
                'description' => 'Full details of one product by its slug.',
                'parameters' => ['type' => 'object', 'properties' => [
                    'slug' => ['type' => 'string', 'description' => 'Product slug from search_products'],
                ], 'required' => ['slug']],
            ]],
            ['type' => 'function', 'function' => [
                'name' => 'delivery_quote',
                'description' => 'Total cost (products + delivery charge) for items to a district. Use before confirming an order.',
                'parameters' => ['type' => 'object', 'properties' => [
                    'items' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => [
                        'product' => ['type' => 'string'], 'quantity' => ['type' => 'integer'],
                    ], 'required' => ['product', 'quantity']]],
                    'district' => ['type' => 'string', 'description' => 'District name, e.g. Dhaka'],
                    'thana' => ['type' => 'string', 'description' => 'Thana name, if the customer gave one'],
                ], 'required' => ['items', 'district']],
            ]],
            ['type' => 'function', 'function' => [
                'name' => 'create_order',
                'description' => 'Place a cash-on-delivery order. Call ONLY after the customer confirmed the total. Needs name, phone, address and district.',
                'parameters' => ['type' => 'object', 'properties' => [
                    'items' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => [
                        'product' => ['type' => 'string'], 'quantity' => ['type' => 'integer'],
                    ], 'required' => ['product', 'quantity']]],
                    'name' => ['type' => 'string'],
                    'phone' => ['type' => 'string', 'description' => 'Bangladeshi mobile, e.g. 01712345678'],
                    'address' => ['type' => 'string'],
                    'district' => ['type' => 'string'],
                    'thana' => ['type' => 'string'],
                    'note' => ['type' => 'string'],
                ], 'required' => ['items', 'name', 'phone', 'address', 'district']],
            ]],
        ];
    }

    /**
     * Run one tool call. $products / $order collect what the reply shows.
     *
     * @param  array<string, mixed>  $args
     * @param  list<array{slug: string, name: string, price: string, url: string}>  $products
     */
    private function runTool(string $name, array $args, ChatbotConversation $conversation, Request $request, string $channel, array &$products, ?array &$order): string
    {
        return match ($name) {
            'search_products' => $this->toolSearchProducts($args, $products),
            'get_product' => $this->toolGetProduct($args, $products),
            'delivery_quote' => $this->toolQuote($args),
            'create_order' => $this->toolCreateOrder($args, $conversation, $request, $channel, $order),
            default => 'Unknown tool.',
        };
    }

    /** @param  list<array{slug: string, name: string, price: string, url: string}>  $products */
    private function toolSearchProducts(array $args, array &$products): string
    {
        $q = Str::limit(trim((string) ($args['query'] ?? '')), 100, '');
        [$status, $found] = $this->shop->products(['q' => $q, 'page' => 1]);
        $list = $status === 200 ? array_slice((array) ($found['products'] ?? []), 0, max(1, min(5, (int) ($args['limit'] ?? 3)))) : [];
        if ($list === []) {
            return 'No products found for "'.$q.'".';
        }
        foreach ($list as $p) {
            $products[] = ['slug' => (string) ($p['product'] ?? ''), 'name' => (string) ($p['name'] ?? ''), 'price' => '৳'.number_format((float) ($p['price'] ?? 0), 0), 'url' => (string) ($p['url'] ?? '')];
        }

        return json_encode(array_map(fn ($p) => ['slug' => $p['product'], 'name' => $p['name'], 'price_taka' => $p['price'], 'in_stock' => $p['in_stock'] ?? null, 'url' => $p['url']], $list), JSON_UNESCAPED_UNICODE);
    }

    /** @param  list<array{slug: string, name: string, price: string, url: string}>  $products */
    private function toolGetProduct(array $args, array &$products): string
    {
        [$status, $found] = $this->shop->show(Str::limit(trim((string) ($args['slug'] ?? '')), 120, ''));
        if ($status !== 200) {
            return 'No product with that slug.';
        }
        $products[] = ['slug' => (string) ($found['product'] ?? ''), 'name' => (string) ($found['name'] ?? ''), 'price' => '৳'.number_format((float) ($found['price'] ?? 0), 0), 'url' => (string) ($found['url'] ?? '')];

        return json_encode($found, JSON_UNESCAPED_UNICODE);
    }

    private function toolQuote(array $args): string
    {
        $district = $this->resolveDistrictName((string) ($args['district'] ?? ''));
        if (! $district) {
            return 'Unknown district "'.(string) ($args['district'] ?? '').'". Ask the customer for the district name again.';
        }
        $thanaId = null;
        if (filled($args['thana'] ?? null)) {
            $thana = \App\Domain\Shipping\Models\Thana::query()->where('district_id', $district->id)->where('is_active', true)
                ->where(fn ($q) => $q->where('name', (string) $args['thana'])->orWhere('name_bn', (string) $args['thana']))->first();
            $thanaId = $thana?->id;
        }
        [$status, $quote] = $this->shop->quote(['items' => (array) ($args['items'] ?? []), 'district_id' => $district->id, 'thana_id' => $thanaId]);
        if ($status !== 200) {
            return 'Could not quote: '.(string) ($quote['message'] ?? 'invalid items.');
        }

        return 'Subtotal ৳'.number_format((float) ($quote['subtotal'] ?? 0), 0).', delivery ৳'.number_format((float) ($quote['delivery_charge'] ?? 0), 0).', total ৳'.number_format((float) ($quote['total'] ?? 0), 0).' (cash on delivery).';
    }

    private function toolCreateOrder(array $args, ChatbotConversation $conversation, Request $request, string $channel, ?array &$order): string
    {
        $district = $this->resolveDistrictName((string) ($args['district'] ?? ''));
        if (! $district) {
            return 'Unknown district. Ask the customer for the district name again before ordering.';
        }
        $phone = Phone::normalize((string) ($args['phone'] ?? ''));
        if (! $phone) {
            return 'The phone number is not a valid Bangladeshi mobile. Ask the customer for it again.';
        }
        $thanaId = null;
        if (filled($args['thana'] ?? null)) {
            $thana = \App\Domain\Shipping\Models\Thana::query()->where('district_id', $district->id)->where('is_active', true)
                ->where(fn ($q) => $q->where('name', (string) $args['thana'])->orWhere('name_bn', (string) $args['thana']))->first();
            $thanaId = $thana?->id;
        }
        // Idempotency key from the order itself (see KeywordAssistant::placeOrder):
        // a re-sent identical order is one order; a different order is not swallowed.
        $attemptKey = 'chatbot-'.substr(md5(json_encode([(array) ($args['items'] ?? []), $phone, trim((string) ($args['address'] ?? '')), $district->id], JSON_UNESCAPED_UNICODE) ?: ''), 0, 12);
        [$status, $res] = $this->shop->order([
            'items' => (array) ($args['items'] ?? []),
            'customer' => [
                'name' => trim((string) ($args['name'] ?? '')),
                'phone' => $phone,
                'address' => trim((string) ($args['address'] ?? '')),
                'district_id' => $district->id,
                'thana_id' => $thanaId,
                'note' => filled($args['note'] ?? null) ? trim((string) $args['note']) : null,
            ],
            'customer_confirmed' => true,
        ], ['name' => $this->agentName(), 'via' => 'chatbot'], $request, $attemptKey, 'chatbot');

        if ($status === 201) {
            $order = ['order_number' => $res['order_number'] ?? null, 'total' => $res['total'] ?? null];
            $conversation->update(['order_id' => $this->orderIdByNumber((string) ($res['order_number'] ?? '')), 'customer_name' => trim((string) ($args['name'] ?? '')), 'customer_phone' => $phone]);

            return 'Order placed. Order number '.($res['order_number'] ?? '').', total ৳'.number_format((float) ($res['total'] ?? 0), 0).', cash on delivery. Tell the customer the order number.';
        }
        if ($status === 202) {
            // Fraud check wants an SMS code: keep the order and wait for it.
            $conversation->update(['state' => 'awaiting_otp', 'state_data' => [
                'pending_order' => [
                    'items' => (array) ($args['items'] ?? []),
                    'name' => trim((string) ($args['name'] ?? '')),
                    'phone' => $phone,
                    'address' => trim((string) ($args['address'] ?? '')),
                    'district_id' => $district->id,
                    'thana_id' => $thanaId,
                    'note' => filled($args['note'] ?? null) ? trim((string) $args['note']) : null,
                ],
                'phone' => $phone,
            ]]);

            return 'An SMS code was sent to the customer\'s phone. Ask the customer for the 6-digit code — do NOT place the order again until they give it.';
        }
        if ($status === 200 && ! empty($res['repeated'])) {
            return 'This order was already placed. Order number '.($res['order_number'] ?? '').'.';
        }

        return 'Order failed: '.(string) ($res['message'] ?? 'try again.');
    }

    private function resolveDistrictName(string $text): ?\App\Domain\Shipping\Models\District
    {
        [$district] = KeywordAssistant::resolveDistrict($text);

        return $district;
    }

    private function orderIdByNumber(string $orderNumber): ?int
    {
        if ($orderNumber === '') {
            return null;
        }

        return \App\Domain\Orders\Models\Order::query()->where('order_number', $orderNumber)->value('id');
    }

    /** @param  array{reply: string, products: list<array{slug: string, name: string, price: string, url: string}>, order: array|null, state: string}  $result */
    private function saveAssistantMessage(ChatbotConversation $conversation, array $result): void
    {
        $conversation->messages()->create([
            'role' => 'assistant',
            'content' => (string) ($result['reply'] ?? ''),
            'products' => $result['products'] !== [] ? $result['products'] : null,
        ]);
        if (! empty($result['order']['order_number'])) {
            $conversation->update(['order_id' => $this->orderIdByNumber((string) $result['order']['order_number'])]);
        }
    }
}
