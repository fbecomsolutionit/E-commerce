<?php

namespace App\Livewire\Admin\Reports;

use App\Domain\Access\Permission as P;
use App\Domain\Accounts\BalanceSheet;
use App\Domain\Accounts\CashFlowReport;
use App\Domain\Accounts\Period;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Cash-flow report + simple balance sheet (Phase B5). Read-only: the numbers
 * come from cash_transactions (cash flow) and from account balances + the due
 * ledger + stock value (balance sheet). The existing profit report is untouched.
 */
#[Layout('layouts::admin')]
#[Title('Cash-flow report')]
class CashFlow extends Component
{
    #[Url(except: 'this_month')]
    public string $period = 'this_month';

    public function mount(): void
    {
        $this->authorize(P::ViewProfit->value);
    }

    public function render(): View
    {
        $range = Period::of($this->period === 'custom' ? 'this_month' : $this->period);
        $report = new CashFlowReport($range);

        return view('livewire.admin.reports.cash-flow', [
            'periods' => array_diff_key(Period::CHOICES, ['custom' => 1]),
            'label' => $range->label(),
            'totals' => $report->totals(),
            'byCategory' => $report->byCategory(),
            'series' => $report->series(),
            'sheet' => (new BalanceSheet)->snapshot(),
        ]);
    }
}
