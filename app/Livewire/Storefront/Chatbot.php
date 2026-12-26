<?php

namespace App\Livewire\Storefront;

use App\Domain\Chatbot\ChatbotService;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Floating storefront chatbot: a text chat button and a voice call button,
 * bottom-right on every storefront page. The component only renders the
 * buttons when the master toggle is on (checked fresh on every page load);
 * the chat and voice endpoints check the same flags again, so turning the
 * widget off in Settings → Chatbot hides it immediately.
 *
 * Text messages go through this component; voice turns go through the JSON
 * endpoints (fetch) and then refresh the message list below.
 */
class Chatbot extends Component
{
    #[Locked]
    public string $sessionId = '';

    public bool $show = false;

    public bool $textEnabled = false;

    public bool $voiceEnabled = false;

    public string $agentName = '';

    public string $greeting = '';

    /** @var list<array{role: string, content: string, products: array|null}> */
    public array $messages = [];

    public string $input = '';

    /** Browser voice needs no key; server STT is the fallback for browsers without SpeechRecognition. */
    public bool $serverStt = false;

    /** @var array{provider: string, voice: string, rate: float, pitch: float} */
    public array $tts = ['provider' => 'browser', 'voice' => '', 'rate' => 1, 'pitch' => 1];

    /**
     * Pre-chat form: name + phone before the first chat or call. True once
     * the visitor gave them (or skipped) — remembered in the session, so
     * returning visitors are not asked again.
     */
    public bool $introDone = false;

    public string $visitorName = '';

    public string $visitorPhone = '';

    public function mount(ChatbotService $chatbot): void
    {
        $this->show = $chatbot->enabled() && ($chatbot->textEnabled() || $chatbot->voiceEnabled());
        if (! $this->show) {
            return;
        }
        $this->textEnabled = $chatbot->textEnabled();
        $this->voiceEnabled = $chatbot->voiceEnabled();
        $this->agentName = $chatbot->agentName();
        $this->greeting = $chatbot->greeting();
        $this->serverStt = $chatbot->serverSttReady();
        $this->tts = $chatbot->ttsSettings();

        $session = session();
        $id = (string) ($session->get('chatbot_session_id') ?? '');
        if ($id === '' || strlen($id) > 64) {
            $id = \Illuminate\Support\Str::random(40);
            $session->put('chatbot_session_id', $id);
        }
        $this->sessionId = $id;

        // Name + phone already known (pre-chat form this session, or an
        // earlier chat/order on this conversation)? Then no intro form, and
        // the AI greets the customer by name.
        $conversation = \App\Domain\Chatbot\Models\ChatbotConversation::query()->where('session_id', $id)->first();
        $visitor = (array) $session->get('chatbot_visitor', []);
        if ($conversation && (filled($conversation->customer_name) || filled($conversation->customer_phone))) {
            $this->introDone = true;
            $this->visitorName = (string) $conversation->customer_name;
            $this->visitorPhone = (string) $conversation->customer_phone;
            $this->greeting = $chatbot->greeting($this->visitorName ?: null);
        } elseif (! empty($visitor)) {
            $this->introDone = true;
            $this->visitorName = (string) ($visitor['name'] ?? '');
            $this->visitorPhone = (string) ($visitor['phone'] ?? '');
            if ($conversation && ($this->visitorName !== '' || $this->visitorPhone !== '')) {
                $conversation->update([
                    'customer_name' => $this->visitorName ?: $conversation->customer_name,
                    'customer_phone' => $this->visitorPhone ?: $conversation->customer_phone,
                ]);
            }
            $this->greeting = $chatbot->greeting($this->visitorName ?: null);
        }

        $this->messages = $chatbot->history($id);
        if ($this->messages === []) {
            $this->messages = [['role' => 'assistant', 'content' => $this->greeting, 'products' => null]];
        }
    }

    public function send(): void
    {
        $this->validate(['input' => ['required', 'string', 'max:'.ChatbotService::MAX_MESSAGE]]);
        $text = trim($this->input);
        $this->input = '';
        $this->messages[] = ['role' => 'user', 'content' => $text, 'products' => null];

        $result = app(ChatbotService::class)->reply($this->sessionId, $text, request(), 'text');
        $this->messages[] = ['role' => 'assistant', 'content' => (string) ($result['reply'] ?? ''), 'products' => $result['products'] ?? null];
    }

    public function quickReply(string $text): void
    {
        $this->input = $text;
        $this->send();
    }

    /** Pre-chat form submitted: save name + phone on the conversation, then start the chat. */
    public function saveIntro(): void
    {
        $this->validate([
            'visitorName' => ['required', 'string', 'max:120'],
            'visitorPhone' => ['required', 'string', 'regex:/^(?:\+?88)?01[3-9]\d{8}$/'],
        ], [
            'visitorPhone.regex' => 'সঠিক মোবাইল নম্বর দিন (যেমন: 01712345678)।',
        ], [
            'visitorName' => 'নাম',
            'visitorPhone' => 'মোবাইল নম্বর',
        ]);
        $this->completeIntro(trim($this->visitorName), trim($this->visitorPhone));
    }

    /** "নাম ছাড়াই চ্যাট করুন" — the chat is never blocked; the phone is asked again only when ordering. */
    public function skipIntro(): void
    {
        $this->completeIntro('', '');
    }

    private function completeIntro(string $name, string $phone): void
    {
        session()->put('chatbot_visitor', ['name' => $name, 'phone' => $phone, 'skipped' => $name === '']);
        $this->introDone = true;
        if ($name !== '' || $phone !== '') {
            $conversation = app(ChatbotService::class)->conversation($this->sessionId, 'text');
            $conversation->update(['customer_name' => $name, 'customer_phone' => $phone]);
            $this->greeting = app(ChatbotService::class)->greeting($name);
            if (count($this->messages) === 1 && ($this->messages[0]['role'] ?? '') === 'assistant') {
                $this->messages[0]['content'] = $this->greeting;
            }
        }
    }

    /** Voice turns (fetch) store their messages server-side; reload them here. */
    #[On('chatbot-refresh')]
    public function refreshHistory(): void
    {
        $this->messages = app(ChatbotService::class)->history($this->sessionId);
    }

    public function render()
    {
        return view('livewire.storefront.chatbot');
    }
}
