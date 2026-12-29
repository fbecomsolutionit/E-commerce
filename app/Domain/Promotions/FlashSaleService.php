<?php

namespace App\Domain\Promotions;

use App\Domain\Cart\CartLine;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Checkout\CheckoutException;
use App\Domain\Promotions\Models\FlashSale;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;

/**
 * Flash-sale pricing, in one place.
 *
 * - The flash price reaches the cart through CartService::price (the same
 *   place landing-page offer prices hook in), so the PricingEngine, the
 *   checkout quote and PlaceOrder all see it without any change — and
 *   coupons and combo offers keep working on the flash-priced lines, exactly
 *   as they do on landing-offer lines.
 * - A sale applies only when it is live, cheaper than the product's normal
 *   price, and the whole line fits in the units still left at the flash
 *   price (a bigger quantity pays the normal price instead of half a deal).
 * - reserveForLines() runs inside PlaceOrder's transaction: it locks the
 *   sale rows, re-checks the cap and the window, and counts the units, so
 *   two orders racing the last units cannot oversell the deal. If the deal
 *   ended or sold out in between, the order is refused with a plain message
 *   and the customer can place it again at the normal price.
 */
class FlashSaleService
{
    /** Live sales per product for this request (warmed in bulk by controllers). @var array<int, FlashSale|null> */
    private static array $cache = [];

    /** Load the live sales for these products in one query (home / category lists). */
    public static function warmFor(iterable $productIds): void
    {
        $ids = collect($productIds)->map(fn ($id) => (int) $id)->unique()->values()->all();
        $missing = array_values(array_filter($ids, fn ($id) => ! array_key_exists($id, self::$cache)));
        if ($missing === []) {
            return;
        }
        try {
            $sales = FlashSale::query()->live()->whereIn('product_id', $missing)
                ->orderBy('flash_price')->get()->groupBy('product_id');
        } catch (QueryException) {
            $sales = collect(); // table not migrated yet: behave as "no flash sales"
        }
        foreach ($missing as $id) {
            self::$cache[$id] = $sales->get($id)?->first();
        }
    }

    /** The live flash sale for a product (cheapest one wins), or null. */
    public static function activeForProduct(int $productId): ?FlashSale
    {
        if (! array_key_exists($productId, self::$cache)) {
            try {
                self::$cache[$productId] = FlashSale::query()->live()->where('product_id', $productId)
                    ->orderBy('flash_price')->first();
            } catch (QueryException) {
                self::$cache[$productId] = null; // table not migrated yet
            }
        }

        return self::$cache[$productId];
    }

    /**
     * The sale to show on a product: the live one, or — when the deal sold
     * out but its window is still open — the sold-out one, so the card can
     * say "sold out" instead of going quiet. Null when there is no deal.
     */
    public static function displayForProduct(int $productId): ?FlashSale
    {
        if ($sale = self::activeForProduct($productId)) {
            return $sale;
        }
        $key = 'soldout:'.$productId;
        if (! array_key_exists($key, self::$cache)) {
            try {
                self::$cache[$key] = FlashSale::query()->where('product_id', $productId)->where('is_active', true)
                    ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
                    ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
                    ->whereNotNull('stock_cap')->whereColumn('sold_count', '>=', 'stock_cap')
                    ->latest('ends_at')->first();
            } catch (QueryException) {
                self::$cache[$key] = null; // table not migrated yet
            }
        }

        return self::$cache[$key];
    }

    /**
     * The flash price for this line, or null when no deal applies. A flash
     * sale is product-wide: it replaces the price of every variation.
     */
    public static function flashPriceFor(Product $product, ?ProductVariant $variant, int $quantity): ?int
    {
        $sale = self::activeForProduct($product->id);
        if (! $sale) {
            return null;
        }
        $normal = $variant->price ?? $product->price;
        if ($sale->flash_price <= 0 || $sale->flash_price >= $normal) {
            return null;
        }
        $remaining = $sale->remaining();
        if ($remaining !== null && $quantity > $remaining) {
            return null;
        }

        return $sale->flash_price;
    }

    /** Live deals with their products, for the home strip and /flash-deals. */
    public static function liveDeals(int $limit = 12): Collection
    {
        try {
            return FlashSale::liveDeals($limit);
        } catch (QueryException) {
            return collect(); // table not migrated yet: behave as "no flash sales"
        }
    }

    /**
     * Count the flash-priced units of this order (inside PlaceOrder's
     * transaction). Lines priced without a flash sale are untouched.
     *
     * @param  Collection<int, CartLine>  $lines
     *
     * @throws CheckoutException when the deal ended or sold out since checkout
     */
    public static function reserveForLines(Collection $lines): void
    {
        $wanted = [];
        foreach ($lines as $line) {
            if ($line->flashSaleId) {
                $wanted[$line->flashSaleId] = ($wanted[$line->flashSaleId] ?? 0) + $line->quantity;
            }
        }
        if ($wanted === []) {
            return;
        }

        $sales = FlashSale::query()->whereIn('id', array_keys($wanted))->lockForUpdate()->get()->keyBy('id');
        foreach ($wanted as $saleId => $quantity) {
            $sale = $sales->get($saleId);
            if (! $sale || ! $sale->isLive()) {
                throw new CheckoutException(__('Sorry, that flash deal just ended. Please place the order again at the normal price.'));
            }
            $remaining = $sale->remaining();
            if ($remaining !== null && $quantity > $remaining) {
                throw new CheckoutException(__('Sorry, that flash deal just sold out. Please place the order again at the normal price.'));
            }
            $sale->increment('sold_count', $quantity);
        }
    }
}
