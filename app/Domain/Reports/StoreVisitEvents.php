<?php

namespace App\Domain\Reports;

use Carbon\CarbonImmutable;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Per-page visitor activity for the admin Reports page: who is on the shop
 * right now, which pages they opened, where they came from, and their device.
 *
 * Anonymous, like StoreVisits: "visitor" is the same random id from the hs_vid
 * cookie that lasts one day. No IP address, no full user agent, no name, phone
 * or email is stored, and referrers keep only the host (never the full URL).
 * Rows older than 30 days are deleted by fbecomsolutionit:prune.
 */
class StoreVisitEvents
{
    /** A visitor counts as online right now with a page view in the last N minutes. */
    public const ONLINE_MINUTES = 5;

    /** Ignore a repeat of the same page by the same visitor for this long. */
    public const DEDUP_SECONDS = 60;

    /** Record one storefront page view. Never throws. */
    public static function record(string $visitor, Request $request, bool $fromAds, ?string $title): void
    {
        try {
            $path = '/'.ltrim($request->path(), '/');
            if (! Cache::add('sve:'.md5($visitor.$path), 1, self::DEDUP_SECONDS)) {
                return; // same visitor, same page, within a minute: a refresh, not a new view
            }
            DB::table('store_visit_events')->insert([
                'day' => now()->toDateString(),
                'visitor' => $visitor,
                'path' => mb_substr($path, 0, 500),
                'title' => $title !== null && $title !== '' ? mb_substr($title, 0, 191) : null,
                'referrer' => self::referrerHost($request),
                'source' => $fromAds ? 'ads' : 'organic',
                'device' => self::device($request->userAgent()),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (\Throwable $e) {
            report($e); // never break a page because of the counter
        }
    }

    /** External referrer host only ("facebook.com"); same-site and empty referrers are null. */
    public static function referrerHost(Request $request): ?string
    {
        $host = parse_url((string) $request->headers->get('referer'), PHP_URL_HOST);
        if (! is_string($host) || $host === '') {
            return null;
        }
        $host = mb_strtolower($host);

        return $host === mb_strtolower($request->getHost()) ? null : mb_substr($host, 0, 191);
    }

    /** mobile | tablet | desktop, from the user agent only — the agent itself is never stored. */
    public static function device(?string $userAgent): string
    {
        $ua = mb_strtolower(trim((string) $userAgent));
        if (str_contains($ua, 'ipad') || str_contains($ua, 'tablet') || (str_contains($ua, 'android') && ! str_contains($ua, 'mobi'))) {
            return 'tablet';
        }
        if (str_contains($ua, 'mobi') || str_contains($ua, 'iphone') || str_contains($ua, 'ipod') || str_contains($ua, 'android') || str_contains($ua, 'windows phone')) {
            return 'mobile';
        }

        return 'desktop';
    }

    /**
     * Visitors with a page view in the last ONLINE_MINUTES: latest page per
     * visitor, newest first, with today's page count and seconds from store_visits.
     *
     * @return list<array{visitor: string, code: string, path: string, title: ?string, device: string, source: string, at: Carbon, pages: int, seconds: int}>
     */
    public static function onlineNow(): array
    {
        $rows = DB::table('store_visit_events')->where('created_at', '>=', now()->subMinutes(self::ONLINE_MINUTES))
            ->orderByDesc('created_at')->limit(200)->get();
        $latest = $rows->unique('visitor')->values();
        if ($latest->isEmpty()) {
            return [];
        }
        $totals = DB::table('store_visits')->where('day', now()->toDateString())
            ->whereIn('visitor', $latest->pluck('visitor')->all())
            ->get()->keyBy('visitor');

        return $latest->map(fn ($r) => [
            'visitor' => $r->visitor,
            'code' => substr($r->visitor, 0, 6),
            'path' => $r->path,
            'title' => $r->title,
            'device' => $r->device,
            'source' => $r->source,
            'at' => Carbon::parse($r->created_at),
            'pages' => (int) ($totals[$r->visitor]->pages ?? 0),
            'seconds' => (int) ($totals[$r->visitor]->seconds ?? 0),
        ])->all();
    }

    /** Latest page views, newest first, paginated. */
    public static function recent(int $perPage = 20): LengthAwarePaginator
    {
        return DB::table('store_visit_events')->orderByDesc('created_at')->orderByDesc('id')->paginate($perPage);
    }

    /**
     * Visitors in a date range: one row per visitor per day in store_visits, so
     * this is visitor-days (for one day, exactly the visitors that day).
     */
    public static function visitorsBetween(CarbonImmutable $from, CarbonImmutable $to): int
    {
        return (int) DB::table('store_visits')
            ->whereBetween('day', [$from->toDateString(), $to->toDateString()])
            ->count();
    }

    /**
     * Today's most-opened pages, with how many times each was opened.
     *
     * @return \Illuminate\Support\Collection<int, object{path: string, title: ?string, views: int}>
     */
    public static function topPagesToday(int $limit = 10): Collection
    {
        return DB::table('store_visit_events')->where('day', now()->toDateString())
            ->selectRaw('path, max(title) as title, count(*) as views')->groupBy('path')->orderByDesc('views')->limit($limit)->get();
    }
}
