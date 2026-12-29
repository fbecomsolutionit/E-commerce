<?php

namespace App\Domain\Chatbot;

use App\Domain\Agents\AgentShop;
use App\Domain\Chatbot\Models\ChatbotConversation;
use App\Domain\Messaging\Jobs\SendHandoverAlert;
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

    /** Set when the LLM hit the provider's rate limit on this turn (see askLlm). */
    private bool $rateLimited = false;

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

    public function greeting(?string $name = null): string
    {
        $greeting = trim((string) settings('chatbot.greeting', ''));
        $who = $name ? 'আসসালামু আলাইকুম, '.$name.'! আমি ' : 'আসসালামু আলাইকুম! আমি ';

        $text = $greeting !== '' ? $greeting : $who.$this->agentName().'। কী খুঁজছেন বলুন — পণ্য খুঁজে দেব, আর অর্ডারও করে দেব।';

        // M-13 disclosure: the widget blade is not touched here — the first message the
        // customer sees carries the line instead, so they know an external AI answers them.
        return $text."\nAI সহকারী — উত্তর Groq AI দিয়ে তৈরি।";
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

    /**
     * OTP codes must never land verbatim in the transcript (or in the LLM
     * history built from it): replace any standalone 6-digit run with
     * bullets. The verification flow always uses the raw message passed to
     * the keyword assistant, never the stored copy, so masking here cannot
     * break a code entry. Longer digit runs (phone numbers, order numbers)
     * are left alone.
     */
    public static function maskOtpCodes(string $message): string
    {
        return (string) preg_replace('/(?<!\d)\d{6}(?!\d)/', '••••••', $message);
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

        return $conversation->messages()->reorder()->latest()->limit($limit)->get()->reverse()->values()
            ->map(fn ($m) => ['role' => $m->role, 'content' => $m->content, 'products' => $m->products])->all();
    }

    /**
     * @return array{reply: string, products: list<array{slug: string, name: string, price: string, url: string, image: string, in_stock: bool}>, order: array|null, state: string, limited: bool}
     */
    public function reply(string $sessionId, string $message, Request $request, string $channel = 'text', bool $serverSide = false): array
    {
        $message = Str::limit(trim(preg_replace('/\s+/u', ' ', strip_tags($message)) ?? ''), self::MAX_MESSAGE, '');
        // Server-side calls (Facebook/WhatsApp webhooks) skip the website
        // widget's master/text toggles and the per-IP rate limits — the
        // caller already checked the per-channel AI toggle, Meta rate-limits
        // the webhook itself, and all social customers share Meta's IPs.
        if (! $serverSide && (! $this->enabled() || ($channel === 'voice' ? ! $this->voiceEnabled() : ! $this->textEnabled()))) {
            return ['reply' => 'দুঃখিত, চ্যাটবটটি এখন বন্ধ আছে। দোকানে ফোন করুন।', 'products' => [], 'order' => null, 'state' => 'idle', 'limited' => true];
        }
        if ($message === '') {
            return ['reply' => 'কিছু লিখুন, আমি সাহায্য করছি।', 'products' => [], 'order' => null, 'state' => 'idle', 'limited' => false];
        }

        $conversation = $this->conversation($sessionId, $channel);

        // A customer asking for a human always wins — even mid-order, even
        // when the AI is already paused. Only the first ask in a thread
        // sends the staff alert; repeats just get the holding reply.
        if (self::isHandoverRequest($message)) {
            $conversation->messages()->create(['role' => 'user', 'content' => self::maskOtpCodes($message)]);

            return $this->handover($conversation);
        }

        // AI paused for this thread (staff took over): keep the message for
        // the inbox, answer nothing new, and never call the LLM.
        if ($conversation->ai_paused) {
            $conversation->messages()->create(['role' => 'user', 'content' => self::maskOtpCodes($message)]);

            return ['reply' => 'আপনার মেসেজটি পৌঁছে গেছে। আমাদের প্রতিনিধি শীঘ্রই উত্তর দেবেন।', 'products' => [], 'order' => null, 'state' => 'idle', 'limited' => false];
        }

        // Order collection and the SMS-code wait are deterministic — the
        // keyword flow owns those turns even when the LLM is on. They are
        // checked BEFORE the rate limits so a code entry is never blocked.
        if (in_array($conversation->state, ['collecting', 'awaiting_otp'], true)) {
            // Stored copy is masked; the raw $message below still goes to the
            // keyword assistant, so handleOtp() verifies the real code.
            $conversation->messages()->create(['role' => 'user', 'content' => self::maskOtpCodes($message)]);
            $result = $this->fallback->reply($conversation, $message, $request, $channel);
            $this->saveAssistantMessage($conversation, $result);

            return $result + ['limited' => false];
        }

        // Same burst guard as the shopping assistant (per internet connection).
        // Server-side (webhook) calls skip it: Meta's servers share one IP
        // for every social customer, so an IP bucket would throttle them all.
        if (! $serverSide) {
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
        }

        // Saved only after the limit checks, so a blocked message leaves no
        // dangling user turn in the transcript.
        $conversation->messages()->create(['role' => 'user', 'content' => self::maskOtpCodes($message)]);

        // Order-status questions are answered from the database, not the LLM
        // — deterministic, and the same check the track-order page does.
        if ($statusReply = OrderStatusLookup::tryAnswer($message, $conversation)) {
            $result = ['reply' => $statusReply, 'products' => [], 'order' => null, 'state' => $conversation->fresh()->state ?? 'idle'];
            $this->saveAssistantMessage($conversation, $result);

            return $result + ['limited' => false];
        }

        $result = $this->llmConfigured() && ! $this->overMonthlyLimit()
            ? $this->askLlm($conversation, $message, $request, $channel)
            : null;

        if ($result === null) {
            // No key, free allowance used up, or the LLM failed: keyword answers.
            $result = $this->fallback->reply($conversation, $message, $request, $channel);
            if ($this->rateLimited) {
                // The provider was busy: say so above the keyword answer.
                $result['reply'] = 'এখন অনেকেই কথা বলছে, একটু পরে আবার চেষ্টা করুন। '.$result['reply'];
                $this->rateLimited = false;
            }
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
        // A saved empty value must not blank out the default: the settings
        // store keeps a null row, and settings() returns it, not the default.
        return rtrim((string) (settings('chatbot.base_url', 'https://api.groq.com/openai/v1') ?: 'https://api.groq.com/openai/v1'), '/');
    }

    private function model(): string
    {
        return (string) (settings('chatbot.model', 'openai/gpt-oss-20b') ?: 'openai/gpt-oss-20b');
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
        return (string) (settings('chatbot.stt_model', 'whisper-large-v3-turbo') ?: 'whisper-large-v3-turbo');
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
        return (string) (settings('chatbot.tts_model', 'tts-1') ?: 'tts-1');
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
     * @return array{reply: string, products: list<array{slug: string, name: string, price: string, url: string, image: string, in_stock: bool}>, order: array|null, state: string}|null
     */
    private function askLlm(ChatbotConversation $conversation, string $message, Request $request, string $channel): ?array
    {
        $this->rateLimited = false;
        // reorder(): the messages() relation orders ASC, and latest() only
        // appends a DESC key — without reorder() the limit would take the
        // OLDEST turns and the LLM would stop seeing the newest message.
        $history = $conversation->messages()->reorder()->latest()->limit(self::MAX_HISTORY)->get()->reverse()->values()
            ->map(fn ($m) => ['role' => $m->role, 'content' => Str::limit($m->content, 500)])->all();

        $messages = array_merge(
            [['role' => 'system', 'content' => $this->systemPrompt($conversation)]],
            $history,
        );
        $products = [];
        $order = null;
        // L-24: count only after a successful response (see below) — a 429, a 5xx or a
        // dropped connection must not eat the month's allowance. One count per user turn,
        // not per tool round — the setting is "Maximum AI answers per month".
        $counted = false;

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

                if ($response->status() === 429) {
                    $this->rateLimited = true;
                    break;
                }
                if (! $response->successful()) {
                    Log::warning('Chatbot LLM error', ['status' => $response->status()]);
                    break;
                }
                if (! $counted) {
                    $this->countCall();
                    $counted = true;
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
                    $toolResult = $this->runTool($name, $args, $conversation, $request, $channel, $products, $order, $message);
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

        // null (not the busy message): the caller falls back to keyword
        // answers, which can still answer the question and take the order.
        return null;
    }

    private function systemPrompt(ChatbotConversation $conversation): string
    {
        $shop = (string) settings('business.name', config('app.name'));
        $tone = (string) settings('chatbot.tone', 'warm');

        // The customer already gave their name (website pre-chat form or an
        // earlier order): use it, never ask again. The phone is deliberately
        // NOT sent to the LLM (M-13) — toolCreateOrder() fills it in from the
        // stored conversation when the model omits it.
        $known = '';
        if ($conversation->customer_name) {
            $known .= "\nThe customer's name is {$conversation->customer_name} — address them by name.";
        }

        return 'You are '.$this->agentName().', the AI shopping assistant of the Bangladeshi online shop "'.$shop.'".'
            ."\nTone: {$tone} — warm, natural spoken Bangla, short sentences, like a helpful shopkeeper. Reply in the customer's language (Bangla by default; English if they write English)."
            ."\nYou are an AI assistant, never a real person — never claim to be human."
            ."\nRules: answer ONLY from the shop facts below and the tools. Never invent a product, price, stock level, delivery charge or policy. Prices and stock always come from the tools, in taka (৳)."
            ."\nTo order: collect the product, quantity, customer name, mobile number, full address and district, call delivery_quote for the same items and district, read back the total, and only then — after the customer confirms the total — call create_order. Cash on delivery only. If a product has options (variants), ask the customer which one and pass its variant_id — never order a variable product without one. If the tool says an SMS code was sent, ask the customer for the 6-digit code."
            ."\nWhen you suggest a product, the shop shows it as a clickable card with its photo, name, price and stock — mention the product by name and invite the customer to tap the card to open its page. Do not paste raw links."
            ."\nIf you do not know something, say so and offer the shop phone instead of guessing."
            .$known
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
                        'variant_id' => ['type' => 'integer', 'description' => 'Variant id, when the product has options — from search_products or get_product (variants list).'],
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
                        'variant_id' => ['type' => 'integer', 'description' => 'Variant id, when the product has options — from search_products or get_product (variants list).'],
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
     * @param  list<array{slug: string, name: string, price: string, url: string, image: string, in_stock: bool}>  $products
     */
    private function runTool(string $name, array $args, ChatbotConversation $conversation, Request $request, string $channel, array &$products, ?array &$order, string $userMessage): string
    {
        return match ($name) {
            'search_products' => $this->toolSearchProducts($args, $products),
            'get_product' => $this->toolGetProduct($args, $products),
            'delivery_quote' => $this->toolQuote($args, $conversation),
            'create_order' => $this->toolCreateOrder($args, $conversation, $request, $channel, $order, $userMessage),
            default => 'Unknown tool.',
        };
    }

    /** @param  list<array{slug: string, name: string, price: string, url: string, image: string, in_stock: bool}>  $products */
    private function toolSearchProducts(array $args, array &$products): string
    {
        $q = Str::limit(trim((string) ($args['query'] ?? '')), 100, '');
        [$status, $found] = $this->shop->products(['q' => $q, 'page' => 1]);
        $list = $status === 200 ? array_slice((array) ($found['products'] ?? []), 0, max(1, min(5, (int) ($args['limit'] ?? 3)))) : [];
        if ($list === []) {
            return 'No products found for "'.$q.'".';
        }
        foreach ($list as $p) {
            $products[] = ['slug' => (string) ($p['product'] ?? ''), 'name' => (string) ($p['name'] ?? ''), 'price' => '৳'.number_format((float) ($p['price'] ?? 0), 0), 'url' => (string) ($p['url'] ?? ''), 'image' => (string) ($p['image'] ?? ''), 'in_stock' => (bool) ($p['in_stock'] ?? true)];
        }

        return json_encode(array_map(fn ($p) => ['slug' => $p['product'], 'name' => $p['name'], 'price_taka' => $p['price'], 'in_stock' => $p['in_stock'] ?? null, 'url' => $p['url']], $list), JSON_UNESCAPED_UNICODE);
    }

    /** @param  list<array{slug: string, name: string, price: string, url: string, image: string, in_stock: bool}>  $products */
    private function toolGetProduct(array $args, array &$products): string
    {
        [$status, $found] = $this->shop->show(Str::limit(trim((string) ($args['slug'] ?? '')), 120, ''));
        if ($status !== 200) {
            return 'No product with that slug.';
        }
        $products[] = ['slug' => (string) ($found['product'] ?? ''), 'name' => (string) ($found['name'] ?? ''), 'price' => '৳'.number_format((float) ($found['price'] ?? 0), 0), 'url' => (string) ($found['url'] ?? ''), 'image' => (string) ($found['image'] ?? ''), 'in_stock' => (bool) ($found['in_stock'] ?? true)];

        return json_encode($found, JSON_UNESCAPED_UNICODE);
    }

    private function toolQuote(array $args, ChatbotConversation $conversation): string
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

        // Remember what was quoted: create_order is only allowed after the
        // customer confirms this exact total (see toolCreateOrder).
        $data = (array) ($conversation->state_data ?? []);
        $data['quoted'] = ['items' => (array) ($args['items'] ?? []), 'district_id' => $district->id, 'total' => $quote['total'] ?? 0];
        $conversation->update(['state_data' => $data]);

        return 'Subtotal ৳'.number_format((float) ($quote['subtotal'] ?? 0), 0).', delivery ৳'.number_format((float) ($quote['delivery_charge'] ?? 0), 0).', total ৳'.number_format((float) ($quote['total'] ?? 0), 0).' (cash on delivery).';
    }

    private function toolCreateOrder(array $args, ChatbotConversation $conversation, Request $request, string $channel, ?array &$order, string $userMessage): string
    {
        $district = $this->resolveDistrictName((string) ($args['district'] ?? ''));
        if (! $district) {
            return 'Unknown district. Ask the customer for the district name again before ordering.';
        }
        $phone = Phone::normalize((string) ($args['phone'] ?? ''));
        if (! $phone) {
            // M-13: the phone is no longer in the system prompt, so the model may omit it —
            // fill it in server-side from the number the customer already gave in this chat.
            $phone = Phone::normalize((string) ($conversation->customer_phone ?? ''));
        }
        if (! $phone) {
            return 'The phone number is not a valid Bangladeshi mobile. Ask the customer for it again.';
        }
        // "Confirm the total first" is enforced in code, not just the prompt:
        // a delivery_quote for these exact items + district must be on file
        // and the customer's latest message must affirm it.
        $data = (array) ($conversation->state_data ?? []);
        $quoted = (array) ($data['quoted'] ?? []);
        $confirmed = $quoted !== []
            && $this->sameItems((array) ($quoted['items'] ?? []), (array) ($args['items'] ?? []))
            && (int) ($quoted['district_id'] ?? 0) === $district->id
            && $this->isAffirmation($userMessage);
        if (! $confirmed) {
            return 'The customer has not confirmed the total yet. Call delivery_quote for these items and district, show the total to the customer, and only call create_order after they confirm it.';
        }
        $thanaId = null;
        if (filled($args['thana'] ?? null)) {
            $thana = \App\Domain\Shipping\Models\Thana::query()->where('district_id', $district->id)->where('is_active', true)
                ->where(fn ($q) => $q->where('name', (string) $args['thana'])->orWhere('name_bn', (string) $args['thana']))->first();
            $thanaId = $thana?->id;
        }
        // One random nonce per order-collection attempt, kept in state_data:
        // a re-sent identical order is one order (OTP retry reuses the nonce),
        // but a genuine reorder later gets a fresh nonce and a new order.
        $nonce = (string) ($data['nonce'] ?? '');
        if ($nonce === '') {
            $nonce = Str::random(16);
            $data['nonce'] = $nonce;
            $conversation->update(['state_data' => $data]);
        }
        $attemptKey = 'chatbot-'.substr(md5(json_encode([$nonce, (array) ($args['items'] ?? []), $phone, trim((string) ($args['address'] ?? '')), $district->id], JSON_UNESCAPED_UNICODE) ?: ''), 0, 12);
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
            // Order placed: the attempt is over — a later reorder needs a
            // fresh nonce and a fresh quote confirmation.
            $data = (array) ($conversation->state_data ?? []);
            unset($data['nonce'], $data['quoted']);
            $conversation->update(['order_id' => $this->orderIdByNumber((string) ($res['order_number'] ?? '')), 'customer_name' => trim((string) ($args['name'] ?? '')), 'customer_phone' => $phone, 'state_data' => $data === [] ? null : $data]);

            return 'Order placed. Order number '.($res['order_number'] ?? '').', total ৳'.number_format((float) ($res['total'] ?? 0), 0).', cash on delivery. Tell the customer the order number.';
        }
        if ($status === 202) {
            // Fraud check wants an SMS code: keep the order and wait for it.
            // The nonce stays so the OTP retry sends the same attempt key.
            $conversation->update(['state' => 'awaiting_otp', 'state_data' => [
                'nonce' => $nonce,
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

        return self::orderErrorMessage($status);
    }

    private function resolveDistrictName(string $text): ?\App\Domain\Shipping\Models\District
    {
        [$district] = KeywordAssistant::resolveDistrict($text);

        return $district;
    }

    /** Customer-facing order failure text — never leak Agent-API wording to shoppers. */
    public static function orderErrorMessage(int $status): string
    {
        return match ($status) {
            403 => 'দুঃখিত, এখন AI দিয়ে অর্ডার নেওয়া যাচ্ছে না। পণ্যের পেজ থেকে সরাসরি অর্ডার করুন।',
            429 => 'এখন অনেকেই অর্ডার করছে — একটু পরে আবার চেষ্টা করুন।',
            default => 'দুঃখিত, অর্ডারটি করা যায়নি। তথ্যগুলো মিলিয়ে আবার চেষ্টা করুন, অথবা দোকানে ফোন করুন।',
        };
    }

    /**
     * Does the customer's latest message affirm the total? Same words as the keyword confirm step.
     * Whole-word matches only (M-10): "book" / "look" must not confirm an order, and
     * "ঠিকানা" / "ঠিক করতে" (address / fix) must not count as the bare "ঠিক" yes.
     */
    private function isAffirmation(string $message): bool
    {
        $lower = mb_strtolower(trim($message));
        // "I want to change the address / fix it" — the bare ঠিক inside it is not a yes.
        $addressWord = str_contains($lower, 'ঠিকানা') || str_contains($lower, 'ঠিক করতে');
        $words = preg_split('/[^\p{L}\p{N}]+/u', $lower) ?: [];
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

    /** Same items (product slug + quantity + variant), order-insensitive. */
    private function sameItems(array $a, array $b): bool
    {
        $norm = function (array $items): array {
            $out = [];
            foreach ($items as $item) {
                $item = (array) $item;
                $slug = (string) ($item['product'] ?? $item['slug'] ?? '');
                if ($slug === '') {
                    continue;
                }
                $out[$slug] = ['quantity' => (int) ($item['quantity'] ?? 1), 'variant_id' => (int) ($item['variant_id'] ?? 0)];
            }
            ksort($out);

            return $out;
        };

        return $norm($a) === $norm($b);
    }

    private function orderIdByNumber(string $orderNumber): ?int
    {
        if ($orderNumber === '') {
            return null;
        }

        return \App\Domain\Orders\Models\Order::query()->where('order_number', $orderNumber)->value('id');
    }

    // ---- human handover -----------------------------------------------------

    /** Phrases that mean "I want a real person". Checked before any other handling. */
    private const HANDOVER_PHRASES = [
        'মানুষের সাথে কথা বলব', 'মানুষের সাথে কথা', 'মানুষের সাথে',
        'মানুষ চাই', 'আসল মানুষ', 'প্রতিনিধি', 'কাস্টমার কেয়ার',
        'customer care', 'human agent', 'real person', 'speak to a human',
        'talk to a human', 'talk to someone', 'এজেন্টের সাথে', 'লোকের সাথে কথা',
    ];

    private static function isHandoverRequest(string $message): bool
    {
        $lower = mb_strtolower($message);
        foreach (self::HANDOVER_PHRASES as $phrase) {
            if (str_contains($lower, mb_strtolower($phrase))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Stop the AI for this thread, mark it "needs human", and tell the staff.
     * The alert is sent only on the first ask in a thread — repeats do not
     * spam the Telegram group. The reply still says clearly that this is the
     * AI assistant handing over, never a human.
     */
    private function handover(ChatbotConversation $conversation): array
    {
        $wasAlready = (bool) $conversation->needs_human;
        $conversation->update(['needs_human' => true, 'ai_paused' => true]);
        $result = [
            'reply' => 'ঠিক আছে — আমি AI সহকারী। এখন থেকে আমাদের একজন প্রতিনিধি আপনার সাথে কথা বলবেন, একটু অপেক্ষা করুন।',
            'products' => [],
            'order' => null,
            'state' => 'idle',
        ];
        $this->saveAssistantMessage($conversation, $result);
        if (! $wasAlready) {
            SendHandoverAlert::dispatch($conversation->id)->afterCommit();
        }

        return $result + ['limited' => false];
    }

    /** @param  array{reply: string, products: list<array{slug: string, name: string, price: string, url: string, image: string, in_stock: bool}>, order: array|null, state: string}  $result */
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
