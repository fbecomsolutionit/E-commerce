<?php

namespace App\Domain\Accounts\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One money movement in or out of a cash account. This is the single source
 * for account balances and the cash-flow report — every due collection,
 * expense paid from an account, and owner deposit/withdrawal is recorded here.
 *
 * @property int $id
 * @property int $cash_account_id
 * @property string $direction in | out
 * @property int $amount poisha
 * @property string $category sale | expense | due_collection | due_payment | owner | transfer | other
 * @property string|null $reference_type
 * @property int|null $reference_id
 * @property string|null $note
 * @property Carbon $transacted_on
 * @property int|null $user_id
 */
class CashTransaction extends Model
{
    protected $guarded = ['*'];

    public const CATEGORIES = [
        'sale' => 'Sale income',
        'expense' => 'Expense',
        'due_collection' => 'Due collected',
        'due_payment' => 'Due paid',
        'supplier_payment' => 'Supplier payment',
        'owner' => 'Owner deposit / withdrawal',
        'transfer' => 'Transfer between accounts',
        'other' => 'Other',
    ];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'transacted_on' => 'date'];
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

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? $this->category;
    }
}
