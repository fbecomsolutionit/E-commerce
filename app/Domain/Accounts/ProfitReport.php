<?php

namespace App\Domain\Accounts;

use App\Domain\Accounts\Models\Expense;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Did the shop make money? Counted from delivered orders only, on the day they were delivered: an
 * order that comes back, or is cancelled, was never a sale.
 *
 *   product sales (after discounts) + delivery charges from customers
 *   − what those products cost (order_items.unit_cost)
 *   − courier fees, of delivered and of returned parcels (when the courier tells them)
 *   − products that came back damaged
 *   − expenses
 *   = profit
 *
 * All money is integer poisha.
 */
class ProfitReport
{
    private const DONE = ['delivered', 'partial_delivered'];

    private ?Collection $orders = null;

    public function __construct(public readonly Period $period) {}

    /** Delivered orders of the period with their cost. @return Collection<int, object> */
    private function orders(): Collection
    {
        return $this->orders ??= DB::query()->fromSub(
            DB::table('orders')->whereIn('status', self::DONE)->select(['id', 'total', 'delivery_charge', 'status'])
                // "Partly delivered" has no date of its own on the order; its history does.
                ->selectRaw('COALESCE(delivered_at, (SELECT MAX(h.created_at) FROM order_status_histories h WHERE h.order_id = orders.id AND h.to_status = ?)) AS done_at', ['partial_delivered']),
            'o')
            ->whereBetween('done_at', [$this->period->from, $this->period->to])
            ->select('o.*')
            ->selectRaw('(SELECT COALESCE(SUM(i.unit_cost * i.quantity), 0) FROM order_items i WHERE i.order_id = o.id) AS cost')
            ->selectRaw('(SELECT COALESCE(SUM(s.courier_fee), 0) FROM shipments s WHERE s.order_id = o.id AND s.is_active = 1) AS fee')
            ->get();
    }

    /** @return array<string, int> */
    public function totals(): array
    {
        $orders = $this->orders();
        $returned = DB::table('orders')->where('orders.status', 'returned')
            ->whereExists(fn ($q) => $q->from('order_status_histories as h')->whereColumn('h.order_id', 'orders.id')->where('h.to_status', 'returned')
                ->whereBetween('h.created_at', [$this->period->from, $this->period->to]))
            ->selectRaw('COUNT(*) AS n')
            ->selectRaw('COALESCE(SUM((SELECT COALESCE(SUM(s.courier_fee), 0) FROM shipments s WHERE s.order_id = orders.id)), 0) AS fee')
            ->selectRaw("COALESCE(SUM(CASE WHEN orders.return_condition = 'damaged' THEN (SELECT COALESCE(SUM(i.unit_cost * i.quantity), 0) FROM order_items i WHERE i.order_id = orders.id) ELSE 0 END), 0) AS damaged")
            ->first();

        $delivery = (int) $orders->sum('delivery_charge');
        $sales = (int) $orders->sum('total') - $delivery;
        $cost = (int) $orders->sum('cost');
        $fees = (int) $orders->sum('fee') + (int) $returned->fee;
        $expenses = (int) Expense::query()->whereBetween('spent_on', $this->dates())->sum('amount');

        return [
            'orders' => $orders->count(),
            'partial' => $orders->where('status', 'partial_delivered')->count(),
            'returned' => (int) $returned->n,
            'sales' => $sales,
            'delivery' => $delivery,
            'cost' => $cost,
            'fees' => $fees,
            'damaged' => (int) $returned->damaged,
            'expenses' => $expenses,
            'profit' => $sales + $delivery - $cost - $fees - (int) $returned->damaged - $expenses,
        ];
    }

    /** @return array<string, int> expense category => amount, biggest first */
    public function expensesByCategory(): array
    {
        return Expense::query()->toBase()->whereBetween('spent_on', $this->dates())->groupBy('category')
            ->selectRaw('category, SUM(amount) AS total')->orderByDesc('total')->pluck('total', 'category')->map(fn ($v) => (int) $v)->all();
    }

    /**
     * Profit per day (per month when the period is long). Returns and their fees are left to the total.
     *
     * @return list<array{label: string, value: int}>
     */
    public function series(): array
    {
        $byMonth = $this->period->days() > 62;
        $key = $byMonth ? 'Y-m' : 'Y-m-d';
        $sum = [];
        foreach ($this->orders() as $o) {
            $k = date($key, (int) strtotime((string) $o->done_at));
            $sum[$k] = ($sum[$k] ?? 0) + (int) $o->total - (int) $o->cost - (int) $o->fee;
        }
        foreach (Expense::query()->toBase()->whereBetween('spent_on', $this->dates())->groupBy('spent_on')->selectRaw('spent_on, SUM(amount) AS total')->get() as $e) {
            $k = date($key, (int) strtotime((string) $e->spent_on));
            $sum[$k] = ($sum[$k] ?? 0) - (int) $e->total;
        }
        $out = [];
        for ($d = $this->period->from; $d <= $this->period->to; $d = $byMonth ? $d->addMonthNoOverflow()->startOfMonth() : $d->addDay()) {
            $out[] = ['label' => $d->format($byMonth ? 'M Y' : 'j M'), 'value' => $sum[$d->format($key)] ?? 0];
        }

        return $out;
    }

    /**
     * Sales, cost and profit of each product, best first. A discount on the whole order is not
     * divided over its products.
     *
     * @return Collection<int, object>
     */
    public function products(): Collection
    {
        $ids = $this->orders()->pluck('id');
        $rows = collect();
        foreach ($ids->chunk(1000) as $chunk) {
            $rows = $rows->concat(DB::table('order_items')->whereIn('order_id', $chunk->all())->groupBy('product_id', 'name')
                ->selectRaw('product_id, name, SUM(quantity) AS qty, SUM(line_total) AS sales, SUM(unit_cost * quantity) AS cost, SUM(CASE WHEN unit_cost IS NULL THEN quantity ELSE 0 END) AS unknown')->get());
        }

        return $rows->groupBy(fn ($r) => $r->product_id ?? 'x'.$r->name)->map(fn (Collection $g) => (object) [
            'product_id' => $g->first()->product_id, 'name' => $g->last()->name,
            'qty' => (int) $g->sum('qty'), 'sales' => (int) $g->sum('sales'), 'cost' => (int) $g->sum('cost'), 'unknown' => (int) $g->sum('unknown'),
            'profit' => (int) $g->sum('sales') - (int) $g->sum('cost'),
        ])->sortByDesc('profit')->values();
    }

    /** @return array{0: string, 1: string} */
    private function dates(): array
    {
        return [$this->period->from->toDateString(), $this->period->to->toDateString()];
    }
}
