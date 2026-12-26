<?php

namespace App\Livewire\Admin\Settings;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Recommendations\Ai\AnthropicProvider;
use App\Domain\Recommendations\Ai\PromptBuilder;
use App\Domain\Recommendations\Ai\ProviderManager;
use App\Domain\Recommendations\ShoppingAssistant;
use App\Domain\Settings\AppMode;
use App\Domain\Settings\SettingsRepository;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::admin')]
#[Title('AI assistant')]
class Ai extends Component
{
    public string $provider = 'none';

    public string $apiKey = '';

    public string $model = '';

    public string $baseUrl = '';

    public int $monthlyLimit = 500;

    public string $tone = 'friendly';

    /** Owner's extra notes added to the assistant's instructions. */
    public string $instructions = '';

    /** Questions one customer (internet connection) may ask per day; 0 = no daily limit. */
    public int|string $dailyLimit = 20;

    public bool $whatsappHandover = true;

    /** Show the assistant on the shop (off hides it without losing the provider set-up). */
    public bool $showOnShop = true;

    // ---- Storefront chatbot (text chat + voice call) -------------------------
    /** Master toggle: the whole widget. Off hides every button and disables the chat/voice endpoints. */
    public bool $chatbotEnabled = false;

    /** Separate toggles under the master toggle. */
    public bool $chatbotTextEnabled = true;

    public bool $chatbotVoiceEnabled = false;

    /** Agent name (empty = shop name + " সহকারী"). Shown in the widget; the agent introduces itself by it. */
    public string $chatbotName = '';

    public string $chatbotGreeting = '';

    /** warm | formal | playful — warm, natural spoken Bangla, short sentences. */
    public string $chatbotTone = 'warm';

    public string $chatbotApiKey = '';

    /** Free Groq default; the stronger free option is openai/gpt-oss-120b. */
    public string $chatbotModel = 'openai/gpt-oss-20b';

    public string $chatbotBaseUrl = 'https://api.groq.com/openai/v1';

    /** Messages one customer (internet connection) may send per day; 0 = no daily limit. */
    public int|string $chatbotDailyLimit = 20;

    /** LLM calls per month across the shop; 0 = no limit. Groq's own free cap (100/day) binds first. */
    public int $chatbotMonthlyLimit = 1000;

    /** STT (empty = same as the chat base URL + key). Whisper fallback for browsers without speech recognition. */
    public string $chatbotSttUrl = '';

    public string $chatbotSttApiKey = '';

    public string $chatbotSttModel = 'whisper-large-v3-turbo';

    /** browser = the customer's browser speaks (free, no key); server = a TTS endpoint speaks. */
    public string $chatbotTtsProvider = 'browser';

    public string $chatbotTtsUrl = '';

    public string $chatbotTtsApiKey = '';

    public string $chatbotTtsModel = 'tts-1';

    /** Browser voice name (partial match) or server TTS voice id. Empty = browser default. */
    public string $chatbotTtsVoice = '';

    /** Browser speech rate (0.5–2) and pitch (0–2). */
    public float|string $chatbotTtsRate = 1;

    public float|string $chatbotTtsPitch = 1;

    public string $testQuestion = 'Something healthy for breakfast';

    public ?string $testResult = null;

    public function mount(SettingsRepository $s): void
    {
        $this->authorize(P::ManageSettings->value);
        $this->provider = (string) $s->get('ai.provider', 'none');
        $this->model = (string) $s->get('ai.model', '');
        $this->baseUrl = (string) $s->get('ai.base_url', '');
        $this->monthlyLimit = (int) $s->get('ai.monthly_limit', 500);
        $this->tone = (string) $s->get('ai.tone', 'friendly');
        $this->instructions = (string) $s->get('ai.instructions', '');
        $this->dailyLimit = (int) $s->get('ai.daily_limit_per_customer', 20);
        $this->whatsappHandover = (bool) $s->get('ai.whatsapp_handover', true);
        $this->showOnShop = (bool) $s->get('ai.show_on_shop', true);

        $this->chatbotEnabled = (bool) $s->get('chatbot.enabled', false);
        $this->chatbotTextEnabled = (bool) $s->get('chatbot.text_enabled', true);
        $this->chatbotVoiceEnabled = (bool) $s->get('chatbot.voice_enabled', false);
        $this->chatbotName = (string) $s->get('chatbot.name', '');
        $this->chatbotGreeting = (string) $s->get('chatbot.greeting', '');
        $this->chatbotTone = (string) $s->get('chatbot.tone', 'warm');
        $this->chatbotModel = (string) $s->get('chatbot.model', 'openai/gpt-oss-20b');
        $this->chatbotBaseUrl = (string) $s->get('chatbot.base_url', 'https://api.groq.com/openai/v1');
        $this->chatbotDailyLimit = (int) $s->get('chatbot.daily_limit_per_customer', 20);
        $this->chatbotMonthlyLimit = (int) $s->get('chatbot.monthly_limit', 1000);
        $this->chatbotSttUrl = (string) $s->get('chatbot.stt_url', '');
        $this->chatbotSttModel = (string) $s->get('chatbot.stt_model', 'whisper-large-v3-turbo');
        $this->chatbotTtsProvider = (string) $s->get('chatbot.tts_provider', 'browser');
        $this->chatbotTtsUrl = (string) $s->get('chatbot.tts_url', '');
        $this->chatbotTtsModel = (string) $s->get('chatbot.tts_model', 'tts-1');
        $this->chatbotTtsVoice = (string) $s->get('chatbot.tts_voice', '');
        $this->chatbotTtsRate = (float) $s->get('chatbot.tts_rate', 1);
        $this->chatbotTtsPitch = (float) $s->get('chatbot.tts_pitch', 1);
    }

    public function save(SettingsRepository $s, AuditLogger $audit): void
    {
        $this->authorize(P::ManageSettings->value);
        $this->validate([
            'provider' => ['required', Rule::in(array_keys(ProviderManager::PROVIDERS))],
            'apiKey' => ['nullable', 'string', 'max:300'],
            'model' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9._:\/\-]+$/', Rule::requiredIf($this->provider === 'openai_compatible')],
            'baseUrl' => ['nullable', 'url:https,http', 'max:255', Rule::requiredIf($this->provider === 'openai_compatible')],
            'monthlyLimit' => ['integer', 'min:0', 'max:1000000'],
            'tone' => ['required', Rule::in(array_keys(PromptBuilder::TONES))],
            'instructions' => ['nullable', 'string', 'max:500'],
            'dailyLimit' => ['required', 'integer', 'min:0', 'max:500'],
            'whatsappHandover' => ['boolean'],
            'showOnShop' => ['boolean'],
            'chatbotEnabled' => ['boolean'],
            'chatbotTextEnabled' => ['boolean'],
            'chatbotVoiceEnabled' => ['boolean'],
            'chatbotName' => ['nullable', 'string', 'max:60'],
            'chatbotGreeting' => ['nullable', 'string', 'max:300'],
            'chatbotTone' => ['required', Rule::in(['warm', 'formal', 'playful'])],
            'chatbotApiKey' => ['nullable', 'string', 'max:300'],
            'chatbotModel' => ['nullable', 'string', 'max:100'],
            'chatbotBaseUrl' => ['nullable', 'url:https,http', 'max:255'],
            'chatbotDailyLimit' => ['required', 'integer', 'min:0', 'max:500'],
            'chatbotMonthlyLimit' => ['integer', 'min:0', 'max:1000000'],
            'chatbotSttUrl' => ['nullable', 'url:https,http', 'max:255'],
            'chatbotSttApiKey' => ['nullable', 'string', 'max:300'],
            'chatbotSttModel' => ['nullable', 'string', 'max:100'],
            'chatbotTtsProvider' => ['required', Rule::in(['browser', 'server'])],
            'chatbotTtsUrl' => ['nullable', 'url:https,http', 'max:255', Rule::requiredIf($this->chatbotTtsProvider === 'server')],
            'chatbotTtsApiKey' => ['nullable', 'string', 'max:300'],
            'chatbotTtsModel' => ['nullable', 'string', 'max:100'],
            'chatbotTtsVoice' => ['nullable', 'string', 'max:100'],
            'chatbotTtsRate' => ['required', 'numeric', 'min:0.5', 'max:2'],
            'chatbotTtsPitch' => ['required', 'numeric', 'min:0', 'max:2'],
        ], [], ['dailyLimit' => 'messages per customer per day', 'chatbotDailyLimit' => 'chatbot messages per customer per day']);
        if ($this->provider === 'mock' && AppMode::isProduction()) {
            $this->addError('provider', 'The demo assistant only works in demo mode.');

            return;
        }

        // A saved key is only ever sent to the service it was saved for. If the
        // provider or its address changes, the key must be typed again.
        $moved = $this->provider !== (string) $s->get('ai.provider', 'none')
            || (trim($this->baseUrl) ?: null) !== ($s->get('ai.base_url') ?: null);
        if ($moved && trim($this->apiKey) === '' && filled($s->get('ai.api_key'))) {
            $s->set('ai.api_key', null, secret: true);
            $keyRemoved = true;
        }

        $s->set('ai.provider', $this->provider);
        $s->set('ai.model', trim($this->model) ?: null);
        $s->set('ai.base_url', trim($this->baseUrl) ?: null);
        $s->set('ai.monthly_limit', $this->monthlyLimit);
        $s->setMany('ai', [
            'tone' => $this->tone,
            'instructions' => trim($this->instructions) ?: null,
            'daily_limit_per_customer' => (int) $this->dailyLimit,
            'whatsapp_handover' => $this->whatsappHandover,
            'show_on_shop' => $this->showOnShop,
        ]);
        if (trim($this->apiKey) !== '') {
            $s->set('ai.api_key', trim($this->apiKey), secret: true);
            $this->apiKey = '';
        }

        // Chatbot keys, same rule as above: a saved key is only ever sent to
        // the service it was saved for. A changed address clears its key.
        // STT/TTS fall back to the chat address + key when their own is empty,
        // so a changed chat address clears them too when they have no address of their own.
        $baseMoved = (trim($this->chatbotBaseUrl) ?: null) !== ($s->get('chatbot.base_url') ?: null);
        $chatbotKeyRemoved = $this->clearMovedChatbotKey($s, 'api_key', $this->chatbotApiKey, $this->chatbotBaseUrl, (string) $s->get('chatbot.base_url', ''));
        $chatbotKeyRemoved = $this->clearMovedChatbotKey($s, 'stt_api_key', $this->chatbotSttApiKey, $this->chatbotSttUrl, (string) $s->get('chatbot.stt_url', ''), trim($this->chatbotSttUrl) === '' && $baseMoved) || $chatbotKeyRemoved;
        $chatbotKeyRemoved = $this->clearMovedChatbotKey($s, 'tts_api_key', $this->chatbotTtsApiKey, $this->chatbotTtsUrl, (string) $s->get('chatbot.tts_url', ''), trim($this->chatbotTtsUrl) === '' && $baseMoved) || $chatbotKeyRemoved;

        $s->setMany('chatbot', [
            'enabled' => $this->chatbotEnabled,
            'text_enabled' => $this->chatbotTextEnabled,
            'voice_enabled' => $this->chatbotVoiceEnabled,
            'name' => trim($this->chatbotName) ?: null,
            'greeting' => trim($this->chatbotGreeting) ?: null,
            'tone' => $this->chatbotTone,
            'model' => trim($this->chatbotModel) ?: null,
            'base_url' => trim($this->chatbotBaseUrl) ?: null,
            'daily_limit_per_customer' => (int) $this->chatbotDailyLimit,
            'monthly_limit' => $this->chatbotMonthlyLimit,
            'stt_url' => trim($this->chatbotSttUrl) ?: null,
            'stt_model' => trim($this->chatbotSttModel) ?: null,
            'tts_provider' => $this->chatbotTtsProvider,
            'tts_url' => trim($this->chatbotTtsUrl) ?: null,
            'tts_model' => trim($this->chatbotTtsModel) ?: null,
            'tts_voice' => trim($this->chatbotTtsVoice) ?: null,
            'tts_rate' => (float) $this->chatbotTtsRate,
            'tts_pitch' => (float) $this->chatbotTtsPitch,
        ]);
        if (trim($this->chatbotApiKey) !== '') {
            $s->set('chatbot.api_key', trim($this->chatbotApiKey), secret: true);
            $this->chatbotApiKey = '';
        }
        if (trim($this->chatbotSttApiKey) !== '') {
            $s->set('chatbot.stt_api_key', trim($this->chatbotSttApiKey), secret: true);
            $this->chatbotSttApiKey = '';
        }
        if (trim($this->chatbotTtsApiKey) !== '') {
            $s->set('chatbot.tts_api_key', trim($this->chatbotTtsApiKey), secret: true);
            $this->chatbotTtsApiKey = '';
        }
        // The widget checks the toggles on every page load, and the settings
        // cache is flushed on save, so the toggle takes effect immediately.
        $audit->log('settings.ai_updated', null, [], ['provider' => $this->provider, 'model' => $this->model, 'monthly_limit' => $this->monthlyLimit, 'tone' => $this->tone, 'daily_limit' => (int) $this->dailyLimit, 'chatbot_enabled' => $this->chatbotEnabled, 'chatbot_voice_enabled' => $this->chatbotVoiceEnabled]);
        $this->dispatch('hs-toast', error: ! empty($keyRemoved) || ! empty($chatbotKeyRemoved), message: empty($keyRemoved) && empty($chatbotKeyRemoved)
            ? 'AI settings saved.'
            : 'AI settings saved. The provider or its address changed, so the saved API key was removed: enter the key for the new provider.');
    }

    /** Clear a chatbot secret when its endpoint address changed and no new key was typed. */
    private function clearMovedChatbotKey(SettingsRepository $s, string $key, string $typed, string $newUrl, string $savedUrl, bool $alsoMoved = false): bool
    {
        $moved = $alsoMoved || (trim($newUrl) ?: null) !== ($savedUrl ?: null);
        if ($moved && trim($typed) === '' && filled($s->get('chatbot.'.$key))) {
            $s->set('chatbot.'.$key, null, secret: true);

            return true;
        }

        return false;
    }

    public function removeKey(SettingsRepository $s, AuditLogger $audit): void
    {
        $this->authorize(P::ManageSettings->value);
        $s->set('ai.api_key', null, secret: true);
        $audit->log('settings.ai_key_removed');
    }

    /** Remove one chatbot secret: 'api' (chat), 'stt' (listening) or 'tts' (server voice). */
    public function removeChatbotKey(string $which, SettingsRepository $s, AuditLogger $audit): void
    {
        $this->authorize(P::ManageSettings->value);
        $key = match ($which) {
            'api' => 'chatbot.api_key',
            'stt' => 'chatbot.stt_api_key',
            'tts' => 'chatbot.tts_api_key',
            default => null,
        };
        if ($key === null) {
            return;
        }
        $s->set($key, null, secret: true);
        $audit->log('settings.ai_key_removed', null, [], ['key' => $key]);
    }

    public function test(ShoppingAssistant $assistant): void
    {
        $this->authorize(P::ManageSettings->value);
        $this->validate(['testQuestion' => ['required', 'string', 'max:300']]);
        Cache::forget(ShoppingAssistant::cacheKey($this->testQuestion));
        $result = $assistant->ask($this->testQuestion);
        $names = $result['products']->pluck('name')->implode(', ');
        $this->testResult = $result['ai']
            ? 'AI answer: '.($result['message'] ?: '(no message)').' — '.$names
            : 'The AI did not answer, so shoppers would see plain search matches: '.$names.'. Check the key and model; the reason is in the log (storage/logs).';
    }

    public function render(SettingsRepository $s, ShoppingAssistant $assistant, \App\Domain\Chatbot\ChatbotService $chatbot): View
    {
        return view('livewire.admin.settings.ai', [
            'providers' => ProviderManager::PROVIDERS,
            'keySaved' => filled($s->get('ai.api_key')),
            'enabled' => $assistant->enabled(),
            'ready' => $assistant->ready(),
            'used' => $assistant->callsThisMonth(),
            'defaultModel' => AnthropicProvider::DEFAULT_MODEL,
            'tones' => PromptBuilder::TONES,
            'whatsappSet' => filled($s->get('business.whatsapp')),
            'chatbotKeySaved' => filled($s->get('chatbot.api_key')),
            'chatbotSttKeySaved' => filled($s->get('chatbot.stt_api_key')),
            'chatbotTtsKeySaved' => filled($s->get('chatbot.tts_api_key')),
            'chatbotCalls' => $chatbot->callsThisMonth(),
            'chatbotMonthlyLimit' => (int) $s->get('chatbot.monthly_limit', 1000),
            'defaultChatbotName' => (string) $s->get('business.name', config('app.name')).' সহকারী',
        ]);
    }
}
