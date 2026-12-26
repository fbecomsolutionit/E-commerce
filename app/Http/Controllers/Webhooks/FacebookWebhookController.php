<?php

namespace App\Http\Controllers\Webhooks;

use App\Domain\Social\Jobs\SendSocialReply;
use App\Domain\Social\SocialConnect;
use App\Domain\Social\SocialSender;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * GET/POST /webhooks/facebook — Facebook Page webhooks (Messenger messages
 * and Page feed comments).
 *
 * GET: Meta's verification — the hub.verify_token must match the token
 * shown on Settings → Social media, then the hub.challenge is echoed back.
 * POST: every call is checked with X-Hub-Signature-256 against the Meta
 * app secret. Echoes, the Page's own messages/comments and duplicate
 * deliveries are ignored. Everything else becomes a queued
 * SendSocialReply job — the webhook itself never waits for the AI.
 *
 * Spam rule for comments (see Settings → Social media for the editable
 * word list): a comment with a link, or with a word from the spam list, is
 * hidden on the Page and logged in social_hidden_comments — and gets no
 * AI reply.
 */
class FacebookWebhookController extends Controller
{
    public function __invoke(Request $request): Response
    {
        if ($request->isMethod('get')) {
            return $this->verify($request);
        }

        if (! SocialConnect::verifySignature($request)) {
            Log::warning('Facebook webhook with a wrong signature', ['ip' => $request->ip()]);

            return response()->json(['ok' => false], 401);
        }

        $pageId = (string) settings('social.facebook_page_id', '');
        foreach ((array) $request->input('entry', []) as $entry) {
            foreach ((array) ($entry['messaging'] ?? []) as $event) {
                $this->handleMessaging($event);
            }
            foreach ((array) ($entry['changes'] ?? []) as $change) {
                $this->handleFeedChange($change, $pageId);
            }
        }

        return response()->json(['ok' => true]);
    }

    private function verify(Request $request): Response
    {
        $mode = (string) $request->query('hub.mode', '');
        $token = (string) $request->query('hub.verify_token', '');
        $challenge = (string) $request->query('hub.challenge', '');
        $expected = (string) settings('social.webhook_verify_token', '');

        if ($mode === 'subscribe' && $token !== '' && hash_equals($expected, $token)) {
            return response($challenge, 200)->header('Content-Type', 'text/plain');
        }

        return response()->json(['ok' => false], 403);
    }

    private function handleMessaging(array $event): void
    {
        $message = $event['message'] ?? null;
        if (! is_array($message) || ($message['is_echo'] ?? false)) {
            return; // our own message echoed back, or a read receipt
        }
        $psid = (string) ($event['sender']['id'] ?? '');
        $mid = (string) ($message['mid'] ?? '');
        if ($psid === '' || $mid === '' || ! $this->fresh('messenger', $mid)) {
            return;
        }
        $text = trim((string) ($message['text'] ?? ''));
        $isAttachment = $text === '' && ! empty($message['attachments']);

        SendSocialReply::dispatch('messenger', $psid, $text, null, $isAttachment);
    }

    private function handleFeedChange(array $change, string $pageId): void
    {
        if (($change['field'] ?? '') !== 'feed') {
            return;
        }
        $value = $change['value'] ?? [];
        if (($value['item'] ?? '') !== 'comment' || ($value['verb'] ?? '') !== 'add') {
            return;
        }
        $commentId = (string) ($value['comment_id'] ?? $value['id'] ?? '');
        $fromId = (string) ($value['from']['id'] ?? '');
        $text = trim((string) ($value['message'] ?? ''));
        if ($commentId === '' || $text === '' || $fromId === $pageId || ! $this->fresh('facebook', $commentId)) {
            return; // own comment, empty comment, or a duplicate delivery
        }

        if ($this->isSpam($text)) {
            (new SocialSender)->hideComment($commentId);
            DB::table('social_hidden_comments')->updateOrInsert(
                ['platform' => 'facebook', 'comment_id' => $commentId],
                [
                    'post_id' => (string) ($value['post_id'] ?? ''),
                    'author_name' => mb_substr((string) ($value['from']['name'] ?? ''), 0, 120),
                    'text' => mb_substr($text, 0, 1000),
                    'reason' => 'spam',
                    'updated_at' => now(),
                    'created_at' => now(),
                ],
            );

            return; // hidden comments never get an AI reply
        }

        SendSocialReply::dispatch('facebook', $commentId, $text, (string) ($value['from']['name'] ?? ''));
    }

    /** Link-only comments, or a word from the owner's editable spam list. */
    private function isSpam(string $text): bool
    {
        if (preg_match('#https?://|www\.#i', $text)) {
            return true;
        }
        $words = array_filter(array_map('trim', explode(',', (string) settings('social.spam_words', ''))));
        $lower = mb_strtolower($text);
        foreach ($words as $word) {
            if ($word !== '' && str_contains($lower, mb_strtolower($word))) {
                return true;
            }
        }

        return false;
    }

    /** True the first time a delivery id is seen (kept 1 day). */
    private function fresh(string $platform, string $deliveryId): bool
    {
        return Cache::add('social.seen.'.$platform.'.'.md5($deliveryId), true, now()->addDay());
    }
}
