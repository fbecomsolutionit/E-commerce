<?php

namespace App\Livewire\Admin\Reports;

use App\Domain\Access\Permission as P;
use App\Domain\Orders\Models\Order;
use App\Domain\Reports\DashboardStats;
use App\Domain\Reports\StoreDailyCounts;
use App\Domain\Reports\StoreVisitEvents;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Reports: everything happening on the shop, in one place — visitors today /
 * this week / this month, purchase ratio, purchases and add-to-cart taps for
 * the chosen period, average time, clicks and pages per visitor, who is on
 * the shop right now, and the most-opened pages. Anonymous only: visitors are
 * random ids from a one-day cookie (Reports\StoreVisitEvents); no names,
 * phones, IP addresses or full URLs are stored.
 */
#[Layout('layouts::admin')]
#[Title('Reports')]
class Index extends Component
{
    use WithPagination;

    /** Period choices, like the dashboard: today, this week, this month. */
    public const PERIODS = ['today' => 'আজ', '7d' => 'এই সপ্তাহ', '30d' => 'এই মাস'];

    /** "In this period" phrasing for the card lines below. */
    private const PERIOD_WORDS = ['today' => 'আজ', '7d' => 'এই সপ্তাহে', '30d' => 'এই মাসে'];

    #[Url(except: 'today')]
    public string $period = 'today';

    public function mount(): void
    {
        $this->authorize(P::ViewReports->value);
    }

    public function updatedPeriod(): void
    {
        $this->period = isset(self::PERIODS[$this->period]) ? $this->period : 'today';
    }

    public function render(): View
    {
        $this->updatedPeriod();
        $now = CarbonImmutable::now();
        $stats = new DashboardStats($this->period);
        $traffic = $stats->traffic();
        // Orders placed in the period (same count as the dashboard's Orders number).
        $orders = Order::query()->whereBetween('placed_at', [$stats->from, $stats->to])->count();
        $visitorsPeriod = StoreVisitEvents::visitorsBetween($stats->from, $stats->to);

        return view('livewire.admin.reports.index', [
            'periodLabel' => self::PERIODS[$this->period],
            'periodWord' => self::PERIOD_WORDS[$this->period],
            'visitorsToday' => StoreVisitEvents::visitorsBetween($now->startOfDay(), $now),
            'visitorsWeek' => StoreVisitEvents::visitorsBetween($now->subDays(6)->startOfDay(), $now),
            'visitorsMonth' => StoreVisitEvents::visitorsBetween($now->subDays(29)->startOfDay(), $now),
            'purchaseRatio' => $visitorsPeriod ? round($orders / $visitorsPeriod * 100, 1) : null,
            'orders' => $orders,
            'adds' => StoreDailyCounts::sum('add_to_cart', $stats->from, $stats->to),
            'traffic' => $traffic,
            'online' => StoreVisitEvents::onlineNow(),
            'topPages' => StoreVisitEvents::topPagesToday(),
            'events' => StoreVisitEvents::recent(10),
        ]);
    }
}
