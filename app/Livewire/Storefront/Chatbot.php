<?php

namespace App\Livewire\Storefront;

use App\Domain\Chatbot\ChatbotService;
use Illuminate\Http\Request;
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

        $this->messages = $chatbot->history($id);
        if ($this->messages === []) {
            $this->messages = [['role' => 'assistant', 'content' => $this->greeting, 'products' => null]];
        }
    }

    public function send(Request $request, ChatbotService $chatbot): void
    {
        $this->validate(['input' => ['required', 'string', 'max:'.ChatbotService::MAX_MESSAGE]]);
        $text = trim($this->input);
        $this->input = '';
        $this->messages[] = ['role' => 'user', 'content' => $text, 'products' => null];

        $result = $chatbot->reply($this->sessionId, $text, $request, 'text');
        $this->messages[] = ['role' => 'assistant', 'content' => (string) ($result['reply'] ?? ''), 'products' => $result['products'] ?? null];
    }

    public function quickReply(string $text, Request $request, ChatbotService $chatbot): void
    {
        $this->input = $text;
        $this->send($request, $chatbot);
    }

    /** Voice turns (fetch) store their messages server-side; reload them here. */
    #[On('chatbot-refresh')]
    public function refreshHistory(ChatbotService $chatbot): void
    {
        $this->messages = $chatbot->history($this->sessionId);
    }

    public function render()
    {
        return view('livewire.storefront.chatbot');
    }
}
