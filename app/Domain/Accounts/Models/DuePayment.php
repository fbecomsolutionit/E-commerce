<?php

namespace App\Domain\Accounts\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One collection / payment against a due entry.
 *
 * @property int $id
 * @property int $due_entry_id
 * @property int|null $cash_account_id
 * @property int $amount poisha
 * @property Carbon $paid_on
 * @property string $method cash | bank | bkash | nagad | other
 * @property string|null $note
 * @property int|null $user_id
 */
class DuePayment extends Model
{
    protected $guarded = ['*'];

    public const METHODS = ['cash' => 'Cash', 'bank' => 'Bank', 'bkash' => 'bKash', 'nagad' => 'Nagad', 'other' => 'Other'];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'paid_on' => 'date'];
    }

    /** @return BelongsTo<DueEntry, $this> */
    public function due(): BelongsTo
    {
        return $this->belongsTo(DueEntry::class, 'due_entry_id');
    }

    /** @return BelongsTo<CashAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(CashAccount::class, 'cash_account_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function methodLabel(): string
    {
        return self::METHODS[$this->method] ?? $this->method;
    }
}
