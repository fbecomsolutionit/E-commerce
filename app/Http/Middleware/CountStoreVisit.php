<?php

namespace App\Http\Middleware;

use App\Domain\Reports\StoreVisitEvents;
use App\Domain\Reports\StoreVisits;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Counts store visitors for the admin dashboard: each browser once a day, on
 * ordinary storefront page views only (no admin, Livewire calls, feeds or
 * bots). Stores only a date in a cookie and a number per day in the database.
 * Also counts pages per visitor and where they came from (ads or organic) in
 * store_visits, under a random id that lasts one day (StoreVisits).
 */
class CountStoreVisit
{
    public const COOKIE = 'hs_vd';

    private const BOTS = '/bot|crawl|spider|slurp|facebookexternalhit|preview|monitor|curl|wget|python|headless|lighthouse/i';

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $this->counts($request, $response)) {
            return $response;
        }

        $minutesLeft = max(1, (int) now()->diffInMinutes(now()->endOfDay()));
        try {
            $visitor = StoreVisits::visitorId($request);
            if ($visitor === null) {
                $visitor = StoreVisits::newVisitorId();
                $response->headers->setCookie(Cookie::make(StoreVisits::COOKIE, StoreVisits::cookieValue($visitor), $minutesLeft, httpOnly: true, sameSite: 'lax'));
            }
            $fromAds = StoreVisits::isFromAds($request);
            StoreVisits::page($visitor, $fromAds);
            // Per-page activity for the admin Reports page (anonymous; same
            // visitor id, no IP or full user agent). Skips a repeat of the same
            // page within a minute, so refreshes do not flood the table.
            StoreVisitEvents::record($visitor, $request, $fromAds, self::pageTitle($response));
        } catch (\Throwable $e) {
            report($e); // never break a page because of the counter
        }

        $today = now()->toDateString();
        if ($request->cookie(self::COOKIE) === $today) {
            return $response;
        }

        try {
            DB::table('daily_visits')->upsert([['day' => $today, 'visitors' => 1]], ['day'], ['visitors' => DB::raw('visitors + 1')]);
        } catch (\Throwable $e) {
            report($e); // never break a page because of the counter

            return $response;
        }

        $response->headers->setCookie(Cookie::make(self::COOKIE, $today, $minutesLeft, httpOnly: true, sameSite: 'lax'));

        return $response;
    }

    private function counts(Request $request, Response $response): bool
    {
        if (! $request->isMethod('GET') || $request->ajax() || $request->hasHeader('X-Livewire') || $request->prefetch()) {
            return false;
        }
        if ($response->getStatusCode() !== 200 || ! str_contains((string) $response->headers->get('Content-Type'), 'text/html')) {
            return false;
        }
        $admin = config('fbecomsolutionit.admin_path', 'admin');
        if ($request->is($admin, $admin.'/*', 'login', 'two-factor-challenge', 'setup', 'setup/*')) {
            return false;
        }

        return ! self::isBot($request->userAgent());
    }

    /** Crawlers, link previews and scripts (also used by the landing page visit counter). */
    public static function isBot(?string $userAgent): bool
    {
        $userAgent = trim((string) $userAgent);

        return $userAgent === '' || preg_match(self::BOTS, $userAgent) === 1;
    }

    /** The page <title>, cheaply: one scan of the rendered HTML, or null. */
    private static function pageTitle(Response $response): ?string
    {
        try {
            if (! method_exists($response, 'getContent')) {
                return null;
            }
            $content = $response->getContent();
            if (! is_string($content) || ! preg_match('/<title[^>]*>(.*?)<\/title>/is', $content, $m)) {
                return null;
            }
            $title = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES, 'UTF-8'));

            return $title === '' ? null : mb_substr($title, 0, 120);
        } catch (\Throwable) {
            return null;
        }
    }
}
