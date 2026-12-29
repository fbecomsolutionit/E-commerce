<?php

namespace App\Domain\Accounts;

use App\Domain\Accounts\Models\CashAccount;
use App\Domain\Accounts\Models\CashTransaction;
use Illuminate\Support\Facades\DB;

/**
 * Cash-flow report (Phase B5): money in and out of the shop's cash accounts
 * over a period, by category. Built ONLY on cash_transactions + opening
 * balances — the existing expenses table and ProfitReport are NOT re-implemented
 * (an expense only shows here once it is paid through a cash account).
 *
 * All money is integer poisha.
 */
class CashFlowReport
{
    public function __construct(public readonly Period $period) {}

    /** Opening cash = opening balances + all movements before the period. */
    public function opening(): int
    {
        $opening = (int) CashAccount::query()->sum('opening_balance');
        $in = (int) CashTransaction::query()->where('direction', 'in')
            ->where('transacted_on', '<', $this->period->from->toDateString())->sum('amount');
        $out = (int) CashTransaction::query()->where('direction', 'out')
            ->where('transacted_on', '<', $this->period->from->toDateString())->sum('amount');

        return $opening + $in - $out;
    }

    /**
     * Money in / out per category inside the period.
     *
     * @return list<array{category: string, label: string, in: int, out: int, net: int}>
     */
    public function byCategory(): array
    {
        $rows = CashTransaction::query()->toBase()
            ->whereBetween('transacted_on', [$this->period->from->toDateString(), $this->period->to->toDateString()])
            ->groupBy('category', 'direction')
            ->selectRaw('category, direction, SUM(amount) AS total')
            ->get();

        $byCategory = [];
        foreach ($rows as $row) {
            $byCategory[$row->category] ??= ['category' => $row->category, 'label' => CashTransaction::CATEGORIES[$row->category] ?? $row->category, 'in' => 0, 'out' => 0];
            $byCategory[$row->category][$row->direction] = (int) $row->total;
        }

        return collect($byCategory)->map(fn (array $r) => $r + ['net' => $r['in'] - $r['out']])
            ->sortByDesc(fn (array $r) => abs($r['net']))->values()->all();
    }

    /** @return array{opening: int, in: int, out: int, net: int, closing: int} */
    public function totals(): array
    {
        $in = (int) CashTransaction::query()->where('direction', 'in')
            ->whereBetween('transacted_on', [$this->period->from->toDateString(), $this->period->to->toDateString()])->sum('amount');
        $out = (int) CashTransaction::query()->where('direction', 'out')
            ->whereBetween('transacted_on', [$this->period->from->toDateString(), $this->period->to->toDateString()])->sum('amount');
        $opening = $this->opening();

        return ['opening' => $opening, 'in' => $in, 'out' => $out, 'net' => $in - $out, 'closing' => $opening + $in - $out];
    }

    /**
     * Daily net flow (monthly when the period is long), for the chart row.
     *
     * @return list<array{label: string, value: int}>
     */
    public function series(): array
    {
        $byMonth = $this->period->days() > 62;
        $key = $byMonth ? 'Y-m' : 'Y-m-d';
        $sum = [];
        foreach (CashTransaction::query()->whereBetween('transacted_on', [$this->period->from->toDateString(), $this->period->to->toDateString()])->get(['direction', 'amount', 'transacted_on']) as $t) {
            $k = $t->transacted_on->format($key);
            $sum[$k] = ($sum[$k] ?? 0) + ($t->direction === 'in' ? $t->amount : -$t->amount);
        }
        $out = [];
        for ($d = $this->period->from; $d <= $this->period->to; $d = $byMonth ? $d->addMonthNoOverflow()->startOfMonth() : $d->addDay()) {
            $out[] = ['label' => $d->format($byMonth ? 'M Y' : 'j M'), 'value' => $sum[$d->format($key)] ?? 0];
        }

        return $out;
    }
}
