<?php

namespace App\Livewire\Admin\Reports;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Accounts\Models\JournalEntry;
use App\Domain\Accounts\Models\JournalLine;
use App\Domain\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Journal entries (Phase B5): dated, numbered, balanced double-entry records.
 * Every entry needs at least 2 lines and total debit = total credit — an
 * unbalanced entry cannot be saved.
 */
#[Layout('layouts::admin')]
#[Title('Journal')]
class Journal extends Component
{
    use WithPagination;

    public bool $creating = false;

    public string $entryDate = '';

    public string $memo = '';

    /** @var list<array{account: string, debit: string, credit: string, note: string}> */
    public array $lines = [];

    #[Locked]
    public ?int $deleting = null;

    public function mount(): void
    {
        $this->authorize(P::ManageExpenses->value);
    }

    public function create(): void
    {
        $this->authorize(P::ManageExpenses->value);
        $this->reset('memo');
        $this->entryDate = now()->toDateString();
        $this->lines = [
            ['account' => '', 'debit' => '', 'credit' => '', 'note' => ''],
            ['account' => '', 'debit' => '', 'credit' => '', 'note' => ''],
        ];
        $this->creating = true;
    }

    public function addLine(): void
    {
        $this->lines[] = ['account' => '', 'debit' => '', 'credit' => '', 'note' => ''];
    }

    public function removeLine(int $index): void
    {
        if (count($this->lines) > 2) {
            unset($this->lines[$index]);
            $this->lines = array_values($this->lines);
        }
    }

    public function cancel(): void
    {
        $this->reset('creating', 'entryDate', 'memo', 'lines', 'deleting');
        $this->resetErrorBag();
    }

    public function save(AuditLogger $audit): void
    {
        $this->authorize(P::ManageExpenses->value);
        $this->validate([
            'entryDate' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now()->addYear()->toDateString()],
            'memo' => ['nullable', 'string', 'max:255'],
            'lines' => ['required', 'array', 'min:2'],
            'lines.*.account' => ['required', 'string', 'max:120'],
            'lines.*.debit' => ['nullable', 'regex:/^\d{1,9}(\.\d{1,2})?$/'],
            'lines.*.credit' => ['nullable', 'regex:/^\d{1,9}(\.\d{1,2})?$/'],
            'lines.*.note' => ['nullable', 'string', 'max:255'],
        ], [], ['entryDate' => 'date', 'lines.*.account' => 'account', 'lines.*.debit' => 'debit', 'lines.*.credit' => 'credit']);

        $totalDebit = 0;
        $totalCredit = 0;
        $clean = [];
        foreach ($this->lines as $i => $line) {
            $debit = $line['debit'] === '' ? 0 : Money::toPoisha(str_replace([',', ' ', '৳'], '', Money::normaliseDigits(trim((string) $line['debit']))));
            $credit = $line['credit'] === '' ? 0 : Money::toPoisha(str_replace([',', ' ', '৳'], '', Money::normaliseDigits(trim((string) $line['credit']))));
            if ($debit > 0 && $credit > 0) {
                $this->addError('lines.'.$i.'.debit', 'One line is either a debit or a credit, not both.');

                return;
            }
            if ($debit === 0 && $credit === 0) {
                $this->addError('lines.'.$i.'.debit', 'Enter a debit or a credit amount.');

                return;
            }
            $totalDebit += $debit;
            $totalCredit += $credit;
            $clean[] = ['account' => trim($line['account']), 'debit' => $debit, 'credit' => $credit, 'note' => trim((string) $line['note']) ?: null];
        }
        if ($totalDebit !== $totalCredit) {
            $this->addError('lines', 'Total debit ('.Money::format($totalDebit).') must equal total credit ('.Money::format($totalCredit).').');

            return;
        }

        $entry = DB::transaction(function () use ($clean) {
            $entry = JournalEntry::query()->create([
                'entry_no' => JournalEntry::nextNumber($this->entryDate),
                'entry_date' => $this->entryDate,
                'memo' => trim($this->memo) ?: null,
                'user_id' => auth()->id(),
            ]);
            foreach ($clean as $line) {
                $entry->lines()->create($line);
            }

            return $entry;
        });
        $audit->log('journal_entry.created', $entry, [], ['entry_no' => $entry->entry_no, 'total' => $totalDebit]);
        $this->cancel();
        $this->dispatch('hs-toast', message: 'Journal entry '.$entry->entry_no.' saved.');
    }

    public function askDelete(int $id): void
    {
        $this->authorize(P::ManageExpenses->value);
        $this->deleting = JournalEntry::query()->findOrFail($id)->id;
    }

    public function delete(AuditLogger $audit): void
    {
        $this->authorize(P::ManageExpenses->value);
        $entry = JournalEntry::query()->findOrFail($this->deleting);
        $audit->log('journal_entry.deleted', $entry, $entry->only(['entry_no']));
        $entry->delete(); // lines go with it
        $this->cancel();
        $this->dispatch('hs-toast', message: 'Journal entry deleted.');
    }

    public function render(): View
    {
        return view('livewire.admin.reports.journal', [
            'entries' => JournalEntry::query()->with('lines')->latest('entry_date')->latest('id')->paginate(10),
            'asked' => $this->deleting ? JournalEntry::query()->find($this->deleting) : null,
        ]);
    }
}
