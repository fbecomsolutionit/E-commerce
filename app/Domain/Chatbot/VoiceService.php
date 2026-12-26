<?php

namespace App\Domain\Chatbot;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Speech for the voice call widget. Two layers, both optional:
 *
 *  - Listening: the browser's built-in SpeechRecognition is tried first (no
 *    key, no server round-trip — see the widget). This service is the
 *    fallback for browsers without it: it sends the recording to a
 *    Whisper-compatible endpoint. By default that is the same free Groq key
 *    as the chat brain, model whisper-large-v3-turbo.
 *  - Speaking: the browser's built-in speechSynthesis answers by default
 *    (free, no key — see the widget). This service only speaks when the
 *    owner chose "server" TTS in settings and configured an endpoint.
 *
 * The widget is browser voice, not a telephone call — the customer needs a
 * microphone, not a phone line.
 */
class VoiceService
{
    public function __construct(private ChatbotService $chatbot) {}

    /** Transcribe an uploaded audio clip. Returns the text, or null. */
    public function transcribe(UploadedFile $audio): ?string
    {
        $url = $this->chatbot->sttUrl();
        $key = $this->chatbot->sttKey();
        if (! filled($url) || ! filled($key)) {
            return null;
        }
        try {
            $response = Http::withToken($key)->acceptJson()->timeout(45)
                ->attach('file', file_get_contents($audio->getRealPath()), $audio->getClientOriginalName() ?: 'voice.webm')
                ->post(rtrim($url, '/').'/audio/transcriptions', [
                    'model' => $this->chatbot->sttModel(),
                    'language' => 'bn',
                    'response_format' => 'json',
                ]);
        } catch (ConnectionException $e) {
            Log::warning('Chatbot STT unreachable', ['reason' => $e->getMessage()]);

            return null;
        }
        if (! $response->successful()) {
            Log::warning('Chatbot STT error', ['status' => $response->status()]);

            return null;
        }
        $text = trim((string) $response->json('text', ''));

        return $text !== '' ? $text : null;
    }

    /**
     * Speak a reply through the configured server TTS endpoint.
     * Returns base64 MP3 + mime, or null when server TTS is not configured.
     *
     * @return array{audio: string, mime: string}|null
     */
    public function speak(string $text): ?array
    {
        if (! $this->chatbot->serverTtsReady()) {
            return null;
        }
        try {
            $response = Http::withToken($this->chatbot->ttsKey())->timeout(45)
                ->post(rtrim($this->chatbot->ttsUrl(), '/').'/audio/speech', [
                    'model' => $this->chatbot->ttsModel(),
                    'input' => $text,
                    'voice' => (string) settings('chatbot.tts_voice', 'alloy'),
                    'response_format' => 'mp3',
                ]);
        } catch (ConnectionException $e) {
            Log::warning('Chatbot TTS unreachable', ['reason' => $e->getMessage()]);

            return null;
        }
        if (! $response->successful() || $response->body() === '') {
            Log::warning('Chatbot TTS error', ['status' => $response->status()]);

            return null;
        }

        return ['audio' => base64_encode($response->body()), 'mime' => 'audio/mpeg'];
    }
}
