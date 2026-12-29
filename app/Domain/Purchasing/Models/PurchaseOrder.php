<?php

namespace App\Domain\Purchasing\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One purchase order: products bought from a supplier at agreed cost prices.
 * Amounts in poisha. status: draft → received, or cancelled while still a draft.
 * What the shop still owes the supplier for THIS purchase lives here
 * (total_paid / balance_due) — there is no separate due ledger.
 *
 * @property int $id
 * @property string $po_number
 * @property int $supplier_id
 * @property string $status
 * @property int $subtotal
 * @property int $total_paid
 * @property int $balance_due
 * @property string|null $note
 * @property int|null $created_by
 * @property Carbon|null $received_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class PurchaseOrder extends Model
{
    public const STATUSES = ['draft', 'received', 'cancelled'];

    public const STATUS_LABELS = ['draft' => 'Draft', 'received' => 'Received', 'cancelled' => 'Cancelled'];

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'subtotal' => 'integer',
            'total_paid' => 'integer',
            'balance_due' => 'integer',
            'received_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** @return HasMany<PurchaseOrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    public function isReceived(): bool
    {
        return $this->status === 'received';
    }
}
