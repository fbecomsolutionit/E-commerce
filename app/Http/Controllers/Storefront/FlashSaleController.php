<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Promotions\FlashSaleService;
use App\Domain\Promotions\Models\FlashSale;
use App\Http\Controllers\Controller;
use Illuminate\Database\QueryException;
use Illuminate\Contracts\View\View;

/** Site-wide flash-deal listing: every live deal, plus deals that just sold out. */
class FlashSaleController extends Controller
{
    public function __invoke(): View
    {
        $deals = FlashSaleService::liveDeals(24);
        FlashSaleService::warmFor($deals->pluck('product_id')->all());

        $soldOut = collect();
        try {
            $soldOut = FlashSale::query()->where('is_active', true)
                ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', now()->subDay()))
                ->whereNotNull('stock_cap')->whereColumn('sold_count', '>=', 'stock_cap')
                ->with('product')->latest('ends_at')->limit(6)->get();
        } catch (QueryException) {
            // Table not migrated yet: the page still opens, just without deals.
        }

        return view('storefront.flash-deals', [
            'deals' => $deals,
            'soldOut' => $soldOut,
            'endsAt' => $deals->filter(fn (FlashSale $d) => $d->ends_at !== null)->min('ends_at'),
        ]);
    }
}
