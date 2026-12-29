<?php

namespace App\Domain\Accounts\Models;

use App\Domain\Customers\Models\Customer;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * One due: who owes the shop (receivable) or who the shop owes (payable).
 *
 * The party is polymorphic — party_type customer|supplier + party_id — with NO
 * foreign key, so this ledger works with zero suppliers present (the suppliers
 * table is built separately) and with customers. party_name is a snapshot, so
 * the row stays readable even if the party record is deleted later.
 *
 * @property int $id
 * @property string $party_type customer | supplier
 * @property int|null $party_id
 * @property string $party_name
 * @property string|null $party_phone
 * @property string $kind receivable | payable
 * @property int $amount poisha (the full due)
 * @property Carbon|null $due_date
 * @property string|null $reference
 * @property string|null $note
 * @property string $status open | partial | paid
 * @property int|null $user_id
 */
class DueEntry extends Model
{
    protected $guarded = ['*'];

    public const KINDS = ['receivable' => 'They owe us', 'payable' => 'We owe them'];

    public const PARTIES = ['customer' => 'Customer', 'supplier' => 'Supplier'];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'due_date' => 'date'];
    }

    /** @return HasMany<DuePayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(DuePayment::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Live party name when the record still exists, otherwise the snapshot. */
    public function displayName(): string
    {
        if ($this->party_type === 'customer' && $this->party_id) {
            return Customer::query()->whereKey($this->party_id)->value('name') ?: $this->party_name;
        }

        return $this->party_name;
    }

    public function paidAmount(): int
    {
        return (int) $this->payments()->sum('amount');
    }

    public function remaining(): int
    {
        return max(0, $this->amount - $this->paidAmount());
    }

    public function isOverdue(): bool
    {
        return $this->remaining() > 0 && $this->due_date !== null && $this->due_date->isPast();
    }

    /** Whole days past the due date (0 when not overdue). */
    public function ageingDays(): int
    {
        if ($this->due_date === null || $this->remaining() <= 0) {
            return 0;
        }

        return max(0, now()->startOfDay()->diffInDays($this->due_date->copy()->startOfDay(), false) * -1);
    }

    /** Ageing bucket for the ledger: current | 1–30 | 31–60 | 61–90 | 90+ days. */
    public function ageingBucket(): string
    {
        $days = $this->ageingDays();

        return match (true) {
            $days <= 0 => 'current',
            $days <= 30 => '1–30 days',
            $days <= 60 => '31–60 days',
            $days <= 90 => '61–90 days',
            default => '90+ days',
        };
    }

    public function statusLabel(): string
    {
        return $this->remaining() <= 0 ? 'Paid' : ($this->isOverdue() ? 'Overdue' : ucfirst($this->status));
    }

    /**
     * Record a collection (receivable) or a payment (payable). When a cash
     * account is chosen, the matching cash movement is written in the same
     * transaction, so the account balance and cash-flow stay true. Overpaying
     * is refused — pay at most what is still due.
     *
     * @throws \InvalidArgumentException when the amount is invalid or over the remaining due
     */
    public function recordPayment(array $data): DuePayment
    {
        $amount = (int) ($data['amount'] ?? 0);
        if ($amount <= 0) {
            throw new \InvalidArgumentException('Enter an amount above ৳0.');
        }

        return DB::transaction(function () use ($data, $amount) {
            // Lock the due row first and re-run the over-payment guard
            // against the locked row: two collections at once must not
            // over-collect the same due (M-8).
            /** @var DueEntry $locked */
            $locked = static::query()->whereKey($this->id)->lockForUpdate()->firstOrFail();
            if ($amount > $locked->remaining()) {
                throw new \InvalidArgumentException('Pay at most the remaining due ('.number_format($locked->remaining() / 100, 2).' ৳).');
            }

            // forceFill, not ::create(): DuePayment and CashTransaction are
            // totally guarded ($guarded = ['*']), so ::create() always throws
            // a MassAssignmentException — even in production. forceFill is
            // the pattern the rest of the codebase uses.
            $payment = (new DuePayment)->forceFill([
                'due_entry_id' => $locked->id,
                'cash_account_id' => $data['cash_account_id'] ?? null,
                'amount' => $amount,
                'paid_on' => $data['paid_on'] ?? now()->toDateString(),
                'method' => $data['method'] ?? 'cash',
                'note' => $data['note'] ?? null,
                'user_id' => $data['user_id'] ?? null,
            ]);
            $payment->save();

            if (! empty($data['cash_account_id'])) {
                (new CashTransaction)->forceFill([
                    'cash_account_id' => $data['cash_account_id'],
                    'direction' => $locked->kind === 'receivable' ? 'in' : 'out',
                    'amount' => $amount,
                    'category' => $locked->kind === 'receivable' ? 'due_collection' : 'due_payment',
                    'reference_type' => DuePayment::class,
                    'reference_id' => $payment->id,
                    'note' => 'Due: '.$locked->party_name.($locked->reference ? ' ('.$locked->reference.')' : ''),
                    'transacted_on' => $payment->paid_on->toDateString(),
                    'user_id' => $data['user_id'] ?? null,
                ])->save();
            }

            // remaining() already counts the payment just created, so no second subtraction.
            $locked->forceFill(['status' => $locked->remaining() <= 0 ? 'paid' : 'partial'])->save();

            return $payment;
        });
    }
}
