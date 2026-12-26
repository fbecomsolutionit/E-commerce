<?php

namespace App\Domain\Accounts\Models;

use App\Domain\Accounts\ExpenseCategory;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One cost of running the shop. Amount in poisha.
 *
 * @property int $id
 * @property Carbon $spent_on
 * @property ExpenseCategory $category
 * @property int $amount
 * @property string|null $note
 * @property int|null $user_id
 */
class Expense extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['spent_on' => 'date', 'category' => ExpenseCategory::class, 'amount' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
