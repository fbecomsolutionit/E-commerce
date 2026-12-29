<?php

namespace App\Domain\Accounts\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One place money lives: cash drawer, bank account, or mobile banking
 * (bKash / Nagad). The balance is DERIVED, never stored:
 * opening_balance + cash in − cash out (see CashTransaction).
 *
 * @property int $id
 * @property string $name
 * @property string $type cash | bank | mobile
 * @property string|null $account_number
 * @property int $opening_balance poisha
 * @property bool $is_active
 * @property string|null $note
 * @property Carbon|null $created_at
 */
class CashAccount extends Model
{
    protected $guarded = ['*'];

    public const TYPES = ['cash' => 'Cash', 'bank' => 'Bank', 'mobile' => 'Mobile banking (bKash / Nagad)'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'opening_balance' => 'integer'];
    }

    /** @return HasMany<CashTransaction, $this> */
    public function transactions(): HasMany
    {
        return $this->hasMany(CashTransaction::class);
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    /** Current balance in poisha. Optional $upTo date limits the sum (for reports). */
    public function balance(?string $upTo = null): int
    {
        $in = $this->transactions()->where('direction', 'in')
            ->when($upTo, fn ($q) => $q->where('transacted_on', '<=', $upTo))->sum('amount');
        $out = $this->transactions()->where('direction', 'out')
            ->when($upTo, fn ($q) => $q->where('transacted_on', '<=', $upTo))->sum('amount');

        return (int) $this->opening_balance + (int) $in - (int) $out;
    }

    /** Can this account be deleted? Only when no money ever moved through it. */
    public function hasTransactions(): bool
    {
        return $this->transactions()->exists();
    }
}
