<?php

namespace App\Domain\Reports;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Small daily totals the shop counts itself, for the admin Reports page
 * (e.g. add-to-cart taps). No visitor data at all: just a date, a key and a
 * number. Counters start from the day the code goes live — earlier days read
 * as zero, not as "no data".
 */
class StoreDailyCounts
{
    /** Add one to today's counter for $key. Never throws. */
    public static function increment(string $key): void
    {
        try {
            DB::table('store_daily_counts')->upsert(
                [['day' => now()->toDateString(), 'key' => $key, 'count' => 1]],
                ['day', 'key'],
                ['count' => DB::raw('count + 1')],
            );
        } catch (\Throwable $e) {
            report($e); // never break the shop because of a counter
        }
    }

    /** Total for $key between two dates (inclusive). */
    public static function sum(string $key, CarbonImmutable $from, CarbonImmutable $to): int
    {
        return (int) DB::table('store_daily_counts')->where('key', $key)
            ->whereBetween('day', [$from->toDateString(), $to->toDateString()])
            ->sum('count');
    }
}
