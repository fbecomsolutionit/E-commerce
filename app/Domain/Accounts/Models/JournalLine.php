<?php

namespace App\Domain\Accounts\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One debit or credit line of a journal entry. Exactly one of debit / credit
 * is non-zero on a line (the form enforces it).
 *
 * @property int $id
 * @property int $journal_entry_id
 * @property string $account
 * @property int $debit poisha
 * @property int $credit poisha
 * @property string|null $note
 */
class JournalLine extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['debit' => 'integer', 'credit' => 'integer'];
    }

    /** @return BelongsTo<JournalEntry, $this> */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }
}
