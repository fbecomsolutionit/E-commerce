<?php

namespace App\Domain\Accounts\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One journal entry: a dated, numbered, balanced double-entry record.
 * Total debits must equal total credits — enforced when saving (see
 * Livewire\Admin\Reports\Journal). Account names are free text; the shop's
 * real accounts are the cash accounts, everything else is a plain label.
 *
 * @property int $id
 * @property string $entry_no JE-20261229-001
 * @property Carbon $entry_date
 * @property string|null $memo
 * @property int|null $user_id
 */
class JournalEntry extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['entry_date' => 'date'];
    }

    /** @return HasMany<JournalLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function totalDebit(): int
    {
        return (int) $this->lines()->sum('debit');
    }

    public function totalCredit(): int
    {
        return (int) $this->lines()->sum('credit');
    }

    public function isBalanced(): bool
    {
        return $this->totalDebit() === $this->totalCredit() && $this->totalDebit() > 0;
    }

    /** Next entry number for a date: JE-YYYYMMDD-001, -002, … */
    public static function nextNumber(string $date): string
    {
        $prefix = 'JE-'.str_replace('-', '', $date).'-';
        $count = static::query()->where('entry_no', 'like', $prefix.'%')->count();

        return $prefix.str_pad((string) ($count + 1), 3, '0', STR_PAD_LEFT);
    }
}
