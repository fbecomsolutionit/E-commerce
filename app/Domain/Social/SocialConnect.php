<?php

namespace App\Domain\Social;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Talking to Meta's Graph API for the connect step only:
 *
 *  - Facebook Login OAuth: code → short-lived user token → long-lived
 *    user token → the owner's Pages (each with its own Page access token).
 *  - WhatsApp: verify a phone-number ID + access token the owner pasted
 *    (guided manual connect — see the note in the settings page).
 *
 * No token ever passes through the browser: the exchange happens here, on
 * the server, and the Page/WhatsApp token is stored encrypted in settings.
 * The App ID + App Secret come from settings, never from this file.
 */
class SocialConnect
{
    public const VERSION = 'v21.0';

    public const SCOPES = ['pages_show_list', 'pages_read_engagement', 'pages_manage_posts', 'pages_messaging'];

    public static function graphUrl(string $path): string
    {
        return 'https://graph.facebook.com/'.self::VERSION.$path;
    }

    public static function appId(): string
    {
        return (string) settings('social.meta_app_id', '');
    }

    public static function appSecret(): string
    {
        return (string) settings('social.meta_app_secret', '');
    }

    /** Short-lived user token from the OAuth code. Returns the token or null. */
    public static function exchangeCode(string $code, string $redirectUri): ?string
    {
        try {
            $res = Http::timeout(20)->get(self::graphUrl('/oauth/access_token'), [
                'client_id' => self::appId(),
                'redirect_uri' => $redirectUri,
                'client_secret' => self::appSecret(),
                'code' => $code,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Facebook OAuth code exchange failed', ['error' => $e->getMessage()]);

            return null;
        }
        if (! $res->successful()) {
            Log::warning('Facebook OAuth code exchange failed', ['body' => $res->body()]);

            return null;
        }

        return $res->json('access_token');
    }

    /** Long-lived user token (about 60 days) from a short-lived one. */
    public static function exchangeLongLived(string $shortToken): ?string
    {
        try {
            $res = Http::timeout(20)->get(self::graphUrl('/oauth/access_token'), [
                'grant_type' => 'fb_exchange_token',
                'client_id' => self::appId(),
                'client_secret' => self::appSecret(),
                'fb_exchange_token' => $shortToken,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Facebook long-lived token exchange failed', ['error' => $e->getMessage()]);

            return null;
        }
        if (! $res->successful()) {
            Log::warning('Facebook long-lived token exchange failed', ['body' => $res->body()]);

            return null;
        }

        return $res->json('access_token');
    }

    /** Pages the owner manages: each row is ['id', 'name', 'access_token']. */
    public static function fetchPages(string $userToken): ?array
    {
        try {
            $res = Http::timeout(20)->get(self::graphUrl('/me/accounts'), [
                'fields' => 'id,name,access_token',
                'limit' => 100,
                'access_token' => $userToken,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Facebook pages fetch failed', ['error' => $e->getMessage()]);

            return null;
        }
        if (! $res->successful()) {
            Log::warning('Facebook pages fetch failed', ['body' => $res->body()]);

            return null;
        }

        return $res->json('data', []);
    }

    /**
     * Check a WhatsApp phone-number ID + access token. Returns
     * ['display_phone_number' => ..., 'verified_name' => ...] or null.
     */
    public static function verifyWhatsAppNumber(string $phoneNumberId, string $token): ?array
    {
        try {
            $res = Http::timeout(20)->withToken($token)->get(self::graphUrl('/'.$phoneNumberId), [
                'fields' => 'display_phone_number,verified_name',
            ]);
        } catch (\Throwable $e) {
            Log::warning('WhatsApp verify failed', ['error' => $e->getMessage()]);

            return null;
        }
        if (! $res->successful()) {
            Log::warning('WhatsApp verify failed', ['body' => $res->body()]);

            return null;
        }

        return $res->json();
    }

    /** Check Meta's X-Hub-Signature-256 against the app secret (raw body). */
    public static function verifySignature(\Illuminate\Http\Request $request): bool
    {
        $secret = self::appSecret();
        if ($secret === '') {
            return false;
        }
        $signature = (string) $request->header('X-Hub-Signature-256', '');
        $expected = 'sha256='.hash_hmac('sha256', (string) $request->getContent(), $secret);

        return $signature !== '' && hash_equals($expected, $signature);
    }
}
