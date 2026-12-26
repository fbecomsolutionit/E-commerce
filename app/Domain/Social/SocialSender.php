<?php

namespace App\Domain\Social;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Sending messages back out through Meta — the same sender the inbox's
 * manual replies use, so a staff reply and an AI reply go the same way.
 *
 *  - Messenger: POST /me/messages (text + optional quick replies).
 *  - Page comment: POST /{comment-id}/comments.
 *  - WhatsApp: POST /{phone-number-id}/messages (text, or interactive
 *    buttons when quick replies are given — max 3, titles ≤ 20 chars).
 *
 * Sends never throw: a failed send is logged and returns false, so a
 * webhook or a staff reply never crashes on Meta being down. A 190
 * (invalid/expired token) is recorded on the social settings so the owner
 * sees "token expired — reconnect" instead of silence.
 */
class SocialSender
{
    public const QUICK_REPLIES = ['দাম কত?', 'ডেলিভারি চার্জ?', 'অর্ডার করব'];

    private function pageToken(): string
    {
        return (string) settings('social.facebook_page_token', '');
    }

    private function whatsappToken(): string
    {
        return (string) settings('social.whatsapp_token', '');
    }

    private function whatsappPhoneNumberId(): string
    {
        return (string) settings('social.whatsapp_phone_number_id', '');
    }

    public function sendMessenger(string $psid, string $text, array $quickReplies = []): bool
    {
        $token = $this->pageToken();
        if ($token === '') {
            Log::warning('Messenger send skipped: Facebook is not connected');

            return false;
        }
        $message = ['text' => $text];
        if ($quickReplies !== []) {
            $message['quick_replies'] = collect($quickReplies)->map(fn ($title) => [
                'content_type' => 'text',
                'title' => mb_substr((string) $title, 0, 20),
                'payload' => 'QR_'.md5((string) $title),
            ])->all();
        }
        try {
            $res = Http::timeout(15)->post(SocialConnect::graphUrl('/me/messages'), [
                'access_token' => $token,
                'recipient' => ['id' => $psid],
                'messaging_type' => 'RESPONSE',
                'message' => $message,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Messenger send failed', ['error' => $e->getMessage()]);

            return false;
        }

        return $this->check($res, 'messenger');
    }

    public function sendCommentReply(string $commentId, string $text): bool
    {
        $token = $this->pageToken();
        if ($token === '') {
            Log::warning('Comment reply skipped: Facebook is not connected');

            return false;
        }
        try {
            $res = Http::timeout(15)->post(SocialConnect::graphUrl('/'.$commentId.'/comments'), [
                'access_token' => $token,
                'message' => $text,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Comment reply failed', ['error' => $e->getMessage()]);

            return false;
        }

        return $this->check($res, 'comment');
    }

    public function hideComment(string $commentId, bool $hide = true): bool
    {
        $token = $this->pageToken();
        if ($token === '') {
            return false;
        }
        try {
            $res = Http::timeout(15)->post(SocialConnect::graphUrl('/'.$commentId), [
                'access_token' => $token,
                'is_hidden' => $hide,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Comment hide failed', ['error' => $e->getMessage()]);

            return false;
        }

        return $this->check($res, 'comment-hide');
    }

    public function sendWhatsApp(string $waId, string $text, array $quickReplies = []): bool
    {
        $token = $this->whatsappToken();
        $phoneNumberId = $this->whatsappPhoneNumberId();
        if ($token === '' || $phoneNumberId === '') {
            Log::warning('WhatsApp send skipped: WhatsApp is not connected');

            return false;
        }
        $body = ['messaging_product' => 'whatsapp', 'to' => $waId];
        if ($quickReplies !== []) {
            $body['type'] = 'interactive';
            $body['interactive'] = [
                'type' => 'button',
                'body' => ['text' => $text],
                'action' => ['buttons' => collect($quickReplies)->take(3)->values()->map(fn ($title, $i) => [
                    'type' => 'reply',
                    'reply' => ['id' => 'btn'.($i + 1), 'title' => mb_substr((string) $title, 0, 20)],
                ])->all()],
            ];
        } else {
            $body['type'] = 'text';
            $body['text'] = ['preview_url' => false, 'body' => $text];
        }
        try {
            $res = Http::timeout(15)->withToken($token)->post(SocialConnect::graphUrl('/'.$phoneNumberId.'/messages'), $body);
        } catch (\Throwable $e) {
            Log::warning('WhatsApp send failed', ['error' => $e->getMessage()]);

            return false;
        }

        return $this->check($res, 'whatsapp');
    }

    /** Log failures; remember an expired token so the settings page can say so. */
    private function check(\Illuminate\Http\Client\Response $res, string $where): bool
    {
        if ($res->successful()) {
            return true;
        }
        $code = (int) ($res->json('error.code') ?? 0);
        Log::warning('Social send failed', ['where' => $where, 'body' => $res->body()]);
        if ($code === 190) {
            $key = $where === 'whatsapp' ? 'social.whatsapp_error' : 'social.facebook_error';
            app(\App\Domain\Settings\SettingsRepository::class)->set($key, 'Token-এর মেয়াদ শেষ হয়েছে — আবার Connect করুন।');
        }

        return false;
    }
}
