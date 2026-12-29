<?php

namespace App\Livewire\Admin\Reports;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Accounts\ExpenseCategory;
use App\Domain\Accounts\Models\Expense;
use App\Domain\Accounts\Period;
use App\Domain\Support\Money;
use App\Support\Export\CsvDownload;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Expenses: ads, salaries, packaging, rent… They are taken off in the profit report. */
#[Layout('layouts::admin')]
#[Title('Expenses')]
class Expenses extends Component
{
    use WithPagination;

    #[Url(except: 'this_month')]
    public string $period = 'this_month';

    #[Url(except: '')]
    public string $category = '';

    public bool $editing = false;

    #[Locked]
    public ?int $expenseId = null;

    public string $spentOn = '';

    public string $kind = 'ads';

    public string $amount = '';

    public string $note = '';

    #[Locked]
    public ?int $deleting = null;

    public function mount(): void
    {
        $this->authorize(P::ManageExpenses->value);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['period', 'category'], true)) {
            $this->resetPage();
        }
    }

    public function create(): void
    {
        $this->authorize(P::ManageExpenses->value);
        $this->cancel();
        $this->spentOn = now()->toDateString();
        $this->editing = true;
    }

    public function edit(int $id): void
    {
        $this->authorize(P::ManageExpenses->value);
        $e = Expense::query()->findOrFail($id);
        $this->resetErrorBag();
        $this->expenseId = $e->id;
        $this->spentOn = $e->spent_on->toDateString();
        $this->kind = $e->category->value;
        $this->amount = Money::toInput($e->amount);
        $this->note = (string) $e->note;
        $this->editing = true;
    }

    public function cancel(): void
    {
        $this->authorize(P::ManageExpenses->value);
        $this->reset('editing', 'expenseId', 'spentOn', 'kind', 'amount', 'note', 'deleting');
        $this->resetErrorBag();
    }

    public function save(AuditLogger $audit): void
    {
        $this->authorize(P::ManageExpenses->value);
        $this->amount = str_replace([',', ' ', '৳'], '', Money::normaliseDigits(trim($this->amount)));
        $this->validate([
            'spentOn' => ['required', 'date_format:Y-m-d', 'after:2000-01-01', 'before_or_equal:'.now()->addYear()->toDateString()],
            'kind' => ['required', Rule::enum(ExpenseCategory::class)],
            'amount' => ['required', 'regex:/^\d{1,9}(\.\d{1,2})?$/', 'not_regex:/^0+(\.0+)?$/'],
            'note' => ['nullable', 'string', 'max:255'],
        ], ['amount.regex' => 'Enter the amount in taka, e.g. 1500.', 'amount.not_regex' => 'Enter an amount above zero.'], ['spentOn' => 'date', 'kind' => 'type']);

        $expense = $this->expenseId ? Expense::query()->findOrFail($this->expenseId) : new Expense;
        $old = $expense->exists ? $expense->only(['amount', 'note']) : [];
        $expense->forceFill([
            'spent_on' => $this->spentOn, 'category' => $this->kind, 'amount' => Money::toPoisha($this->amount),
            'note' => trim($this->note) ?: null, 'user_id' => $expense->user_id ?? auth()->id(),
        ])->save();
        $audit->log($this->expenseId ? 'expense.updated' : 'expense.created', $expense, $old, $expense->only(['amount', 'note']));
        $this->cancel();
        $this->dispatch('hs-toast', message: 'Expense saved.');
    }

    public function askDelete(int $id): void
    {
        $this->authorize(P::ManageExpenses->value);
        $this->deleting = Expense::query()->findOrFail($id)->id;
    }

    public function delete(AuditLogger $audit): void
    {
        $this->authorize(P::ManageExpenses->value);
        $expense = Expense::query()->findOrFail($this->deleting);
        $audit->log('expense.deleted', $expense, $expense->only(['amount', 'note']));
        $expense->delete();
        $this->cancel();
        $this->dispatch('hs-toast', message: 'Expense deleted.');
    }

    public function export(AuditLogger $audit): StreamedResponse
    {
        $this->authorize(P::ManageExpenses->value);
        $this->authorize(P::ExportExpenses->value);
        $audit->log('expenses.exported');

        return CsvDownload::make('expenses', ['Date', 'Type', 'Amount (Tk)', 'Note', 'Added by'], $this->query()->with('user')->latest('spent_on')->lazy(500),
            fn (Expense $e) => [$e->spent_on->toDateString(), $e->category->label(), CsvDownload::taka($e->amount), $e->note, $e->user?->name]);
    }

    /** @return Builder<Expense> */
    private function query(): Builder
    {
        $range = Period::of($this->period === 'custom' ? 'this_month' : $this->period);

        return Expense::query()->whereBetween('spent_on', [$range->from->toDateString(), $range->to->toDateString()])
            ->when(ExpenseCategory::tryFrom($this->category), fn ($q, $c) => $q->where('category', $c->value));
    }

    public function render(): View
    {
        return view('livewire.admin.reports.expenses', [
            'expenses' => $this->query()->with('user')->latest('spent_on')->latest('id')->paginate(10),
            'total' => (int) $this->query()->sum('amount'),
            'byCategory' => $this->query()->toBase()->groupBy('category')->selectRaw('category, SUM(amount) AS total')->orderByDesc('total')->pluck('total', 'category'),
            'categories' => ExpenseCategory::options(),
            'periods' => array_diff_key(Period::CHOICES, ['custom' => 1]),
            'asked' => $this->deleting ? Expense::query()->find($this->deleting) : null,
        ]);
    }
}
