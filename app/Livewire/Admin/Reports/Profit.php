<?php

namespace App\Livewire\Admin\Reports;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Accounts\ExpenseCategory;
use App\Domain\Accounts\Period;
use App\Domain\Accounts\ProfitReport;
use App\Support\Export\CsvDownload;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Profit report: what was sold and delivered, what it cost, and what is left. */
#[Layout('layouts::admin')]
#[Title('Profit report')]
class Profit extends Component
{
    #[Url(except: 'this_month')]
    public string $period = 'this_month';

    #[Url(except: '')]
    public string $from = '';

    #[Url(except: '')]
    public string $to = '';

    public function mount(): void
    {
        $this->authorize(P::ViewProfit->value);
    }

    public function updatedPeriod(): void
    {
        if ($this->period === 'custom' && $this->from === '') {
            $start = Period::of('30d');
            $this->from = $start->from->toDateString();
            $this->to = $start->to->toDateString();
        }
    }

    public function export(AuditLogger $audit): StreamedResponse
    {
        $this->authorize(P::ViewProfit->value);
        $this->authorize(P::ExportProfit->value);
        $period = Period::of($this->period, $this->from, $this->to);
        $audit->log('profit.exported', null, [], ['period' => $period->label()]);

        return CsvDownload::make('profit', ['Product', 'Sold', 'Sales (Tk)', 'Cost (Tk)', 'Profit (Tk)', 'Pieces without a cost'], (new ProfitReport($period))->products(),
            fn (object $r) => [$r->name, $r->qty, CsvDownload::taka($r->sales), CsvDownload::taka($r->cost), CsvDownload::taka($r->profit), $r->unknown]);
    }

    public function render(): View
    {
        $period = Period::of($this->period, $this->from, $this->to);
        $report = new ProfitReport($period);
        $products = $report->products();

        return view('livewire.admin.reports.profit', [
            'range' => $period,
            'now' => $report->totals(),
            'before' => (new ProfitReport($period->before()))->totals(),
            'series' => $report->series(),
            'products' => $products->take(15),
            'productCount' => $products->count(),
            'unknown' => $products->where('unknown', '>', 0)->values(),
            'expenses' => $report->expensesByCategory(),
            'labels' => ExpenseCategory::options(),
            'canExpenses' => auth()->user()->can(P::ManageExpenses->value),
            'canProducts' => auth()->user()->can(P::EditProducts->value),
        ]);
    }
}
