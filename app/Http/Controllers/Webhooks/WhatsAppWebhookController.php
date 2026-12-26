<?php

namespace App\Http\Controllers\Webhooks;

use App\Domain\Social\Jobs\SendSocialReply;
use App\Domain\Social\SocialConnect;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * GET/POST /webhooks/whatsapp — WhatsApp Cloud API webhooks.
 *
 * GET: Meta's verification, same as Facebook (hub.verify_token must match
 * the token on Settings → Social media). POST: checked with
 * X-Hub-Signature-256 against the Meta app secret. Delivery statuses are
 * ignored; every incoming message becomes a queued SendSocialReply job.
 * Button taps come back as interactive messages — their button title is
 * the message text. Photos, voice notes and other media get a short
 * "I can't see files" reply instead of silence.
 */
class WhatsAppWebhookController extends Controller
{
    public function __invoke(Request $request): Response
    {
        if ($request->isMethod('get')) {
            $mode = (string) $request->query('hub.mode', '');
            $token = (string) $request->query('hub.verify_token', '');
            $challenge = (string) $request->query('hub.challenge', '');
            $expected = (string) settings('social.webhook_verify_token', '');

            if ($mode === 'subscribe' && $token !== '' && hash_equals($expected, $token)) {
                return response($challenge, 200)->header('Content-Type', 'text/plain');
            }

            return response()->json(['ok' => false], 403);
        }

        if (! SocialConnect::verifySignature($request)) {
            Log::warning('WhatsApp webhook with a wrong signature', ['ip' => $request->ip()]);

            return response()->json(['ok' => false], 401);
        }

        foreach ((array) $request->input('entry', []) as $entry) {
            foreach ((array) ($entry['changes'] ?? []) as $change) {
                $value = $change['value'] ?? [];
                $profileName = (string) ($value['contacts'][0]['profile']['name'] ?? '');
                foreach ((array) ($value['messages'] ?? []) as $message) {
                    $this->handleMessage($message, $profileName);
                }
            }
        }

        return response()->json(['ok' => true]);
    }

    private function handleMessage(array $message, string $profileName): void
    {
        $waId = (string) ($message['from'] ?? '');
        $id = (string) ($message['id'] ?? '');
        if ($waId === '' || $id === '' || ! Cache::add('social.seen.whatsapp.'.md5($id), true, now()->addDay())) {
            return; // duplicate delivery
        }

        $type = (string) ($message['type'] ?? '');
        if ($type === 'text') {
            $text = trim((string) ($message['text']['body'] ?? ''));
            if ($text === '') {
                return;
            }
            SendSocialReply::dispatch('whatsapp', $waId, $text, $profileName);
        } elseif ($type === 'interactive') {
            $title = trim((string) ($message['interactive']['button_reply']['title'] ?? $message['interactive']['list_reply']['title'] ?? ''));
            if ($title === '') {
                return;
            }
            SendSocialReply::dispatch('whatsapp', $waId, $title, $profileName);
        } else {
            // Photo, voice note, sticker, document… the AI cannot read it.
            SendSocialReply::dispatch('whatsapp', $waId, '', $profileName, true);
        }
    }
}
