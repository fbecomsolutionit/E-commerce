<?php

namespace App\Domain\Accounts;

use App\Domain\Accounts\Models\CashAccount;
use App\Domain\Accounts\Models\DueEntry;
use Illuminate\Support\Facades\DB;

/**
 * Simple balance sheet (Phase B5) — a snapshot, not a period report:
 *
 *   Assets      = cash in all accounts + amounts customers/suppliers owe us + stock value
 *   Liabilities = amounts we owe suppliers/customers
 *   Equity      = assets − liabilities (shown as the balancing figure: owner's
 *                 capital + retained profit — the shop keeps no separate capital
 *                 ledger, so equity is derived, not entered)
 *
 * Stock value = on-hand stock × cost price (products with a cost price only).
 * The sheet balances by construction; the point is to see where the money sits.
 */
class BalanceSheet
{
    /** @return array{assets: array<string, int>, liabilities: array<string, int>, equity: int, total_assets: int, total_liabilities: int} */
    public function snapshot(): array
    {
        $cash = 0;
        foreach (CashAccount::query()->where('is_active', true)->get() as $account) {
            $cash += $account->balance();
        }

        $receivable = (int) DueEntry::query()->where('kind', 'receivable')->where('status', '!=', 'paid')->get()
            ->sum(fn (DueEntry $e) => $e->remaining());
        $payable = (int) DueEntry::query()->where('kind', 'payable')->where('status', '!=', 'paid')->get()
            ->sum(fn (DueEntry $e) => $e->remaining());

        $stock = 0;
        if (DB::getSchemaBuilder()->hasTable('products')) {
            $stock = (int) DB::table('products')->where('track_stock', true)->whereNotNull('cost_price')
                ->selectRaw('COALESCE(SUM(stock * cost_price), 0) AS v')->value('v');
        }

        $assets = ['cash' => $cash, 'receivable' => $receivable, 'stock' => $stock];
        $liabilities = ['payable' => $payable];
        $totalAssets = array_sum($assets);
        $totalLiabilities = array_sum($liabilities);

        return [
            'assets' => $assets,
            'liabilities' => $liabilities,
            'equity' => $totalAssets - $totalLiabilities,
            'total_assets' => $totalAssets,
            'total_liabilities' => $totalLiabilities,
        ];
    }
}
