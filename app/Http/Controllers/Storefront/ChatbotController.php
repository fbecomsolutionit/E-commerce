<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Chatbot\ChatbotService;
use App\Domain\Chatbot\VoiceService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * JSON endpoints for the storefront chatbot widget. Session-based, no login
 * needed — the browser session id (from the Livewire widget) ties messages
 * to one conversation row. Both endpoints answer 503 with disabled:true
 * while the master toggle (or the channel toggle) is off.
 */
class ChatbotController extends Controller
{
    public function __construct(private ChatbotService $chatbot) {}

    public function message(Request $request): JsonResponse
    {
        if (! $this->chatbot->textEnabled()) {
            return response()->json(['disabled' => true, 'reply' => 'দুঃখিত, চ্যাটবটটি এখন বন্ধ আছে।'], 503);
        }
        $data = $request->validate(['message' => ['required', 'string', 'max:'.ChatbotService::MAX_MESSAGE]]);

        return response()->json($this->chatbot->reply(
            $this->sessionId($request),
            (string) $data['message'],
            $request,
            'text',
        ));
    }

    /**
     * One voice turn: a transcript or an audio clip in, transcript + reply +
     * (maybe) audio out. The browser prefers its own SpeechRecognition and
     * sends the transcript here; only browsers without it upload a clip,
     * which Groq Whisper transcribes. The reply is spoken in the browser by
     * default (speechSynthesis); a server TTS endpoint is only used when
     * the owner configured one.
     */
    public function voiceMessage(Request $request, VoiceService $voice): JsonResponse
    {
        if (! $this->chatbot->voiceEnabled()) {
            return response()->json(['disabled' => true, 'reply' => 'দুঃখিত, ভয়েস কল এখন বন্ধ আছে।'], 503);
        }
        $data = $request->validate([
            'audio' => ['nullable', 'file', 'max:10240', 'mimetypes:audio/webm,audio/mp4,audio/mpeg,audio/wav,audio/ogg,audio/x-m4a,audio/flac'],
            'transcript' => ['nullable', 'string', 'max:'.ChatbotService::MAX_MESSAGE],
        ]);

        // Browser speech recognition already transcribed: use its text.
        // Otherwise transcribe the uploaded clip with Whisper.
        $transcript = trim((string) ($data['transcript'] ?? ''));
        if ($transcript === '' && ! empty($data['audio'])) {
            $transcript = $voice->transcribe($data['audio']);
        }
        if (! $transcript) {
            return response()->json([
                'error' => 'not_heard',
                'reply' => 'শুনতে পেলাম না, আবার বলুন।',
                'transcript' => null,
                'audio' => null,
                'audio_mime' => null,
                'products' => [],
                'order' => null,
            ]);
        }

        $result = $this->chatbot->reply($this->sessionId($request), $transcript, $request, 'voice');
        $spoken = $voice->speak((string) ($result['reply'] ?? ''));

        return response()->json([
            'transcript' => $transcript,
            'reply' => $result['reply'] ?? '',
            'audio' => $spoken['audio'] ?? null,
            'audio_mime' => $spoken['mime'] ?? null,
            'products' => $result['products'] ?? [],
            'order' => $result['order'] ?? null,
        ]);
    }

    private function sessionId(Request $request): string
    {
        $session = $request->session();
        $id = (string) ($session->get('chatbot_session_id') ?? '');
        if ($id === '' || strlen($id) > 64) {
            $id = Str::random(40);
            $session->put('chatbot_session_id', $id);
        }

        return $id;
    }
}
