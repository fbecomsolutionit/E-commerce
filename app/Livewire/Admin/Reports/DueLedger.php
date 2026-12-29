<?php

namespace App\Livewire\Admin\Reports;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Accounts\Models\CashAccount;
use App\Domain\Accounts\Models\DueEntry;
use App\Domain\Accounts\Models\DuePayment;
use App\Domain\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Due ledger (Phase B5): who owes the shop and who the shop owes, with ageing
 * and collection tracking. The party is customer|supplier + id with NO foreign
 * key, so the ledger works with zero suppliers present.
 */
#[Layout('layouts::admin')]
#[Title('Due ledger')]
class DueLedger extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $kind = '';

    #[Url(except: '')]
    public string $status = '';

    #[Url(except: '')]
    public string $search = '';

    public bool $creating = false;

    public string $partyType = 'customer';

    public string $partyName = '';

    public string $partyPhone = '';

    public string $entryKind = 'receivable';

    public string $amount = '';

    public string $dueDate = '';

    public string $reference = '';

    public string $note = '';

    public bool $paying = false;

    #[Locked]
    public ?int $payingId = null;

    public string $payAmount = '';

    public string $payDate = '';

    public string $payMethod = 'cash';

    public string $payAccount = '';

    public string $payNote = '';

    #[Locked]
    public ?int $deleting = null;

    public function mount(): void
    {
        $this->authorize(P::ManageExpenses->value);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['kind', 'status', 'search'], true)) {
            $this->resetPage();
        }
    }

    public function create(): void
    {
        $this->authorize(P::ManageExpenses->value);
        $this->reset('partyType', 'partyName', 'partyPhone', 'entryKind', 'amount', 'dueDate', 'reference', 'note');
        $this->creating = true;
    }

    public function cancel(): void
    {
        $this->reset('creating', 'partyType', 'partyName', 'partyPhone', 'entryKind', 'amount', 'dueDate', 'reference', 'note', 'paying', 'payingId', 'payAmount', 'payDate', 'payMethod', 'payAccount', 'payNote', 'deleting');
        $this->resetErrorBag();
    }

    public function save(AuditLogger $audit): void
    {
        $this->authorize(P::ManageExpenses->value);
        $this->amount = str_replace([',', ' ', '৳'], '', Money::normaliseDigits(trim($this->amount)));
        $this->validate([
            'partyType' => ['required', Rule::in(array_keys(DueEntry::PARTIES))],
            'partyName' => ['required', 'string', 'max:120'],
            'partyPhone' => ['nullable', 'string', 'max:20'],
            'entryKind' => ['required', Rule::in(array_keys(DueEntry::KINDS))],
            'amount' => ['required', 'regex:/^\d{1,9}(\.\d{1,2})?$/', 'not_regex:/^0+(\.0+)?$/'],
            'dueDate' => ['nullable', 'date_format:Y-m-d'],
            'reference' => ['nullable', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:255'],
        ], ['amount.regex' => 'Enter the amount in taka, e.g. 1500.', 'amount.not_regex' => 'Enter an amount above zero.'], ['partyType' => 'party', 'partyName' => 'name', 'partyPhone' => 'phone', 'entryKind' => 'type', 'dueDate' => 'due date']);

        $entry = DueEntry::query()->create([
            'party_type' => $this->partyType,
            'party_id' => null, // typed by name; link a customer/supplier record later if needed
            'party_name' => trim($this->partyName),
            'party_phone' => trim($this->partyPhone) ?: null,
            'kind' => $this->entryKind,
            'amount' => Money::toPoisha($this->amount),
            'due_date' => $this->dueDate ?: null,
            'reference' => trim($this->reference) ?: null,
            'note' => trim($this->note) ?: null,
            'status' => 'open',
            'user_id' => auth()->id(),
        ]);
        $audit->log('due_entry.created', $entry, [], ['party' => $entry->party_name, 'amount' => $entry->amount]);
        $this->cancel();
        $this->dispatch('hs-toast', message: 'Due recorded.');
    }

    public function openPay(int $id): void
    {
        $this->authorize(P::ManageExpenses->value);
        $entry = DueEntry::query()->findOrFail($id);
        $this->payingId = $entry->id;
        $this->payAmount = Money::toInput($entry->remaining());
        $this->payDate = now()->toDateString();
        $this->payMethod = 'cash';
        $this->payAccount = '';
        $this->payNote = '';
        $this->paying = true;
    }

    public function savePay(AuditLogger $audit): void
    {
        $this->authorize(P::ManageExpenses->value);
        $entry = DueEntry::query()->findOrFail($this->payingId);
        $this->payAmount = str_replace([',', ' ', '৳'], '', Money::normaliseDigits(trim($this->payAmount)));
        $this->validate([
            'payAmount' => ['required', 'regex:/^\d{1,9}(\.\d{1,2})?$/', 'not_regex:/^0+(\.0+)?$/'],
            'payDate' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now()->addYear()->toDateString()],
            'payMethod' => ['required', Rule::in(array_keys(DuePayment::METHODS))],
            'payAccount' => ['nullable', 'integer', 'exists:cash_accounts,id'],
            'payNote' => ['nullable', 'string', 'max:255'],
        ], ['payAmount.regex' => 'Enter the amount in taka.', 'payAmount.not_regex' => 'Enter an amount above zero.'], ['payAmount' => 'amount', 'payDate' => 'date', 'payMethod' => 'method', 'payAccount' => 'cash account', 'payNote' => 'note']);

        try {
            $payment = $entry->recordPayment([
                'amount' => Money::toPoisha($this->payAmount),
                'paid_on' => $this->payDate,
                'method' => $this->payMethod,
                'cash_account_id' => $this->payAccount !== '' ? (int) $this->payAccount : null,
                'note' => trim($this->payNote) ?: null,
                'user_id' => auth()->id(),
            ]);
        } catch (\InvalidArgumentException $e) {
            $this->addError('payAmount', $e->getMessage());

            return;
        }
        $audit->log('due_payment.recorded', $payment, [], ['due' => $entry->party_name, 'amount' => $payment->amount]);
        $this->cancel();
        $this->dispatch('hs-toast', message: 'Payment recorded. Remaining: '.Money::format($entry->fresh()->remaining()).'.');
    }

    public function askDelete(int $id): void
    {
        $this->authorize(P::ManageExpenses->value);
        $this->deleting = DueEntry::query()->findOrFail($id)->id;
    }

    public function delete(AuditLogger $audit): void
    {
        $this->authorize(P::ManageExpenses->value);
        $entry = DueEntry::query()->findOrFail($this->deleting);
        if ($entry->payments()->exists()) {
            $this->addError('deleting', 'This due already has payments — keep it for the history. Record the rest as paid instead.');

            return;
        }
        $audit->log('due_entry.deleted', $entry, $entry->only(['party_name', 'amount']));
        $entry->delete();
        $this->cancel();
        $this->dispatch('hs-toast', message: 'Due deleted.');
    }

    /** @return Builder<DueEntry> */
    private function query(): Builder
    {
        return DueEntry::query()
            ->when($this->kind !== '', fn ($q) => $q->where('kind', $this->kind))
            ->when($this->status === 'overdue', fn ($q) => $q->where('status', '!=', 'paid')->whereNotNull('due_date')->where('due_date', '<', now()->toDateString()))
            ->when($this->status === 'open' || $this->status === 'partial' || $this->status === 'paid', fn ($q) => $q->where('status', $this->status))
            ->when(trim($this->search) !== '', fn ($q) => $q->where(fn ($q) => $q->where('party_name', 'like', '%'.trim($this->search).'%')->orWhere('reference', 'like', '%'.trim($this->search).'%')));
    }

    public function render(): View
    {
        $entries = $this->query()->with('payments')->latest('created_at')->paginate(10);
        $totals = [
            'receivable' => (int) DueEntry::query()->where('kind', 'receivable')->where('status', '!=', 'paid')->get()->sum(fn (DueEntry $e) => $e->remaining()),
            'payable' => (int) DueEntry::query()->where('kind', 'payable')->where('status', '!=', 'paid')->get()->sum(fn (DueEntry $e) => $e->remaining()),
            'overdue' => (int) DueEntry::query()->where('status', '!=', 'paid')->whereNotNull('due_date')->where('due_date', '<', now()->toDateString())->get()->sum(fn (DueEntry $e) => $e->remaining()),
        ];

        return view('livewire.admin.reports.due-ledger', [
            'entries' => $entries,
            'totals' => $totals,
            'accounts' => CashAccount::query()->where('is_active', true)->orderBy('name')->get(),
            'asked' => $this->deleting ? DueEntry::query()->find($this->deleting) : null,
            'payingEntry' => $this->payingId ? DueEntry::query()->find($this->payingId) : null,
        ]);
    }
}
