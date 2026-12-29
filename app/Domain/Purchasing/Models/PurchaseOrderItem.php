<?php

namespace App\Domain\Purchasing\Models;

use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One line of a purchase order: a product (or one of its variants), how many
 * were bought, and the agreed cost price per unit at the time of the order.
 * Amounts in poisha.
 *
 * @property int $id
 * @property int $purchase_order_id
 * @property int $product_id
 * @property int|null $product_variant_id
 * @property int $quantity
 * @property int $cost_price
 * @property int $line_total
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class PurchaseOrderItem extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'cost_price' => 'integer',
            'line_total' => 'integer',
        ];
    }

    /** @return BelongsTo<PurchaseOrder, $this> */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<ProductVariant, $this> */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function displayName(): string
    {
        return $this->product?->name.(($this->variant?->title ?? '') !== '' ? ' ('.$this->variant->title.')' : '');
    }
}
