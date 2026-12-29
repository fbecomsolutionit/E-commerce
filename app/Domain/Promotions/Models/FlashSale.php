<?php

namespace App\Domain\Promotions\Models;

use App\Domain\Catalog\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * A flash sale: one product at one flash price for a time window, with an
 * optional stock cap. The flash price is applied by the cart (see
 * CartService::price) and locked in by the order (see PlaceOrder +
 * FlashSaleService::reserveForLines), so when the window ends — or the cap
 * is reached — the normal price returns by itself.
 *
 * @property int $id
 * @property int $product_id
 * @property int $flash_price poisha
 * @property int|null $stock_cap null = no cap
 * @property int $sold_count units ordered at the flash price
 * @property Carbon|null $starts_at
 * @property Carbon|null $ends_at
 * @property bool $is_active
 */
class FlashSale extends Model
{
    protected $fillable = ['product_id', 'flash_price', 'stock_cap', 'sold_count', 'starts_at', 'ends_at', 'is_active'];

    protected function casts(): array
    {
        return ['flash_price' => 'integer', 'stock_cap' => 'integer', 'sold_count' => 'integer', 'is_active' => 'boolean', 'starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Live right now: switched on, inside its window, and (when capped) with
     * units still left at the flash price.
     *
     * @param  Builder<FlashSale>  $query
     */
    public function scopeLive(Builder $query): void
    {
        $query->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
            ->where(fn ($q) => $q->whereNull('stock_cap')->orWhereColumn('sold_count', '<', 'stock_cap'));
    }

    /** Units still left at the flash price (null = no cap). */
    public function remaining(): ?int
    {
        return $this->stock_cap === null ? null : max(0, $this->stock_cap - $this->sold_count);
    }

    /** True when the cap is set and fully sold at the flash price. */
    public function isSoldOut(): bool
    {
        return $this->remaining() === 0;
    }

    /** Fraction of the cap sold (0–1), for the stock bar; null when uncapped. */
    public function soldFraction(): ?float
    {
        return $this->stock_cap === null || $this->stock_cap === 0 ? null : min(1, $this->sold_count / $this->stock_cap);
    }

    /** Live right now (same rules as scopeLive, for one loaded sale). */
    public function isLive(): bool
    {
        return $this->is_active
            && ($this->starts_at === null || $this->starts_at->isPast())
            && ($this->ends_at === null || $this->ends_at->isFuture())
            && ! $this->isSoldOut();
    }

    /** off | scheduled | soldout | ended | active — for admin lists. */
    public function state(): string
    {
        return match (true) {
            ! $this->is_active => 'off',
            $this->isSoldOut() => 'soldout',
            $this->starts_at !== null && $this->starts_at->isFuture() => 'scheduled',
            $this->ends_at !== null && $this->ends_at->isPast() => 'ended',
            default => 'active',
        };
    }

    /**
     * Live sales with their products, soonest-ending first (for the home
     * strip and the /flash-deals page). Products carry their card relations
     * (image, variants), so product cards render without extra queries.
     *
     * @return Collection<int, FlashSale>
     */
    public static function liveDeals(int $limit = 12): Collection
    {
        return self::query()->live()
            ->with(['product' => fn ($q) => $q->with(Product::cardRelations())])
            ->orderByRaw('ends_at IS NULL, ends_at ASC')->limit($limit)->get();
    }
}
