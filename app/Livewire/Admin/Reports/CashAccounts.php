<?php

namespace App\Livewire\Admin\Reports;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Accounts\Models\CashAccount;
use App\Domain\Accounts\Models\CashTransaction;
use App\Domain\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Cash / bank / mobile-banking accounts (Phase B5). Balances are derived from
 * opening balance + transactions, never typed in — so they can never drift.
 * Transactions recorded here are the cash-flow report's only input.
 */
#[Layout('layouts::admin')]
#[Title('Cash accounts')]
class CashAccounts extends Component
{
    public bool $editingAccount = false;

    #[Locked]
    public ?int $accountId = null;

    public string $accountName = '';

    public string $accountType = 'cash';

    public string $accountNumber = '';

    public string $openingBalance = '0';

    public string $accountNote = '';

    public bool $accountActive = true;

    public bool $addingTransaction = false;

    public string $txDirection = 'in';

    public string $txCategory = 'sale';

    public string $txAmount = '';

    public string $txDate = '';

    public string $txNote = '';

    #[Locked]
    public ?int $deleting = null;

    public function mount(): void
    {
        $this->authorize(P::ManageExpenses->value);
    }

    // --- Account CRUD -------------------------------------------------------

    public function createAccount(): void
    {
        $this->authorize(P::ManageExpenses->value);
        $this->reset('accountId', 'accountName', 'accountType', 'accountNumber', 'openingBalance', 'accountNote', 'deleting');
        $this->accountActive = true;
        $this->editingAccount = true;
    }

    public function editAccount(int $id): void
    {
        $this->authorize(P::ManageExpenses->value);
        $account = CashAccount::query()->findOrFail($id);
        $this->resetErrorBag();
        $this->accountId = $account->id;
        $this->accountName = $account->name;
        $this->accountType = $account->type;
        $this->accountNumber = (string) $account->account_number;
        $this->openingBalance = Money::toInput($account->opening_balance);
        $this->accountNote = (string) $account->note;
        $this->accountActive = $account->is_active;
        $this->editingAccount = true;
    }

    public function cancel(): void
    {
        $this->reset('editingAccount', 'accountId', 'accountName', 'accountType', 'accountNumber', 'openingBalance', 'accountNote', 'deleting', 'addingTransaction', 'txDirection', 'txCategory', 'txAmount', 'txDate', 'txNote');
        $this->accountActive = true;
        $this->resetErrorBag();
    }

    public function saveAccount(AuditLogger $audit): void
    {
        $this->authorize(P::ManageExpenses->value);
        $this->openingBalance = str_replace([',', ' ', '৳'], '', Money::normaliseDigits(trim($this->openingBalance)));
        $this->validate([
            'accountName' => ['required', 'string', 'max:80'],
            'accountType' => ['required', Rule::in(array_keys(CashAccount::TYPES))],
            'accountNumber' => ['nullable', 'string', 'max:40'],
            'openingBalance' => ['required', 'regex:/^\d{1,9}(\.\d{1,2})?$/'],
            'accountNote' => ['nullable', 'string', 'max:255'],
        ], ['openingBalance.regex' => 'Enter the opening balance in taka, e.g. 5000.'], ['accountName' => 'name', 'accountType' => 'type', 'accountNumber' => 'account number', 'openingBalance' => 'opening balance', 'accountNote' => 'note']);

        $account = $this->accountId ? CashAccount::query()->findOrFail($this->accountId) : new CashAccount;
        $old = $account->exists ? $account->only(['name', 'opening_balance']) : [];
        $account->forceFill([
            'name' => trim($this->accountName),
            'type' => $this->accountType,
            'account_number' => trim($this->accountNumber) ?: null,
            'opening_balance' => Money::toPoisha($this->openingBalance),
            'is_active' => $this->accountActive,
            'note' => trim($this->accountNote) ?: null,
        ])->save();
        $audit->log($this->accountId ? 'cash_account.updated' : 'cash_account.created', $account, $old, $account->only(['name']));
        $this->cancel();
        $this->dispatch('hs-toast', message: 'Account saved.');
    }

    public function askDelete(int $id): void
    {
        $this->authorize(P::ManageExpenses->value);
        $this->deleting = CashAccount::query()->findOrFail($id)->id;
    }

    public function delete(AuditLogger $audit): void
    {
        $this->authorize(P::ManageExpenses->value);
        $account = CashAccount::query()->findOrFail($this->deleting);
        if ($account->hasTransactions()) {
            $this->addError('deleting', 'This account has transactions — deactivate it instead of deleting, so the history stays true.');

            return;
        }
        $audit->log('cash_account.deleted', $account, $account->only(['name']));
        $account->delete();
        $this->cancel();
        $this->dispatch('hs-toast', message: 'Account deleted.');
    }

    // --- Transactions -------------------------------------------------------

    public function addTransaction(int $id): void
    {
        $this->authorize(P::ManageExpenses->value);
        $this->accountId = CashAccount::query()->findOrFail($id)->id;
        $this->reset('txDirection', 'txCategory', 'txAmount', 'txDate', 'txNote');
        $this->txDate = now()->toDateString();
        $this->addingTransaction = true;
    }

    public function saveTransaction(AuditLogger $audit): void
    {
        $this->authorize(P::ManageExpenses->value);
        $this->txAmount = str_replace([',', ' ', '৳'], '', Money::normaliseDigits(trim($this->txAmount)));
        $this->validate([
            'txDirection' => ['required', Rule::in(['in', 'out'])],
            'txCategory' => ['required', Rule::in(array_keys(CashTransaction::CATEGORIES))],
            'txAmount' => ['required', 'regex:/^\d{1,9}(\.\d{1,2})?$/', 'not_regex:/^0+(\.0+)?$/'],
            'txDate' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now()->addYear()->toDateString()],
            'txNote' => ['nullable', 'string', 'max:255'],
        ], ['txAmount.regex' => 'Enter the amount in taka, e.g. 1500.', 'txAmount.not_regex' => 'Enter an amount above zero.'], ['txDirection' => 'direction', 'txCategory' => 'type', 'txAmount' => 'amount', 'txDate' => 'date', 'txNote' => 'note']);

        $account = CashAccount::query()->findOrFail($this->accountId);
        // forceFill, not ::create(): CashTransaction is totally guarded
        // ($guarded = ['*']), so ::create() always throws a
        // MassAssignmentException — forceFill is the codebase pattern.
        $tx = (new CashTransaction)->forceFill([
            'cash_account_id' => $account->id,
            'direction' => $this->txDirection,
            'amount' => Money::toPoisha($this->txAmount),
            'category' => $this->txCategory,
            'note' => trim($this->txNote) ?: null,
            'transacted_on' => $this->txDate,
            'user_id' => auth()->id(),
        ]);
        $tx->save();
        $audit->log('cash_transaction.created', $tx, [], ['account' => $account->name, 'direction' => $tx->direction, 'amount' => $tx->amount]);
        $this->cancel();
        $this->dispatch('hs-toast', message: 'Transaction recorded. Balance updated.');
    }

    public function render(): View
    {
        $accounts = CashAccount::query()->orderBy('is_active', 'desc')->orderBy('name')->get();

        return view('livewire.admin.reports.cash-accounts', [
            'accounts' => $accounts,
            'balances' => $accounts->mapWithKeys(fn (CashAccount $a) => [$a->id => $a->balance()]),
            'totalBalance' => $accounts->sum(fn (CashAccount $a) => $a->balance()),
            'recent' => CashTransaction::query()->with('account')->latest('transacted_on')->latest('id')->limit(15)->get(),
            'asked' => $this->deleting ? CashAccount::query()->find($this->deleting) : null,
            'txAccount' => $this->accountId ? CashAccount::query()->find($this->accountId) : null,
        ]);
    }
}
