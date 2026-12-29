@php use App\Domain\Accounts\Models\CashTransaction; use App\Domain\Support\Money; @endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end">
        <div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Cash accounts</h1></div>
        <button type="button" wire:click="createAccount" class="btn btn-primary"><x-admin.lucide name="plus" /> Add account</button>
    </div>

    <section style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:16px" aria-label="Cash numbers">
        <div class="card" style="padding:16px 20px"><p class="sub">Total cash in hand</p><p class="num">{{ Money::format($totalBalance) }}</p></div>
        @foreach ($accounts->take(3) as $a)
            <div class="card" style="padding:16px 20px"><p class="sub">{{ $a->name }}</p><p class="num">{{ Money::format($balances[$a->id] ?? 0) }}</p></div>
        @endforeach
    </section>

    <p class="help" style="max-width:720px">Balances are worked out from the opening balance plus every transaction — never typed in, so they cannot drift. Paying a due through an account (Due ledger) writes its transaction automatically.</p>

    <section class="card" style="overflow:hidden"><div class="scroll-x">
        <table class="tbl" style="min-width:760px">
            <thead><tr><th scope="col" style="width:26%">Account</th><th scope="col">Type</th><th scope="col" style="width:18%">Balance</th><th scope="col" style="width:10%">Status</th><th scope="col" style="width:22%"><span style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)">Actions</span></th></tr></thead>
            <tbody>
                @forelse ($accounts as $a)
                    <tr wire:key="ca-{{ $a->id }}">
                        <td><div class="v">{{ $a->name }}</div>@if ($a->account_number)<div class="k">{{ $a->account_number }}</div>@endif @if ($a->note)<div class="k">{{ $a->note }}</div>@endif</td>
                        <td>{{ $a->typeLabel() }}</td>
                        <td class="v" style="white-space:nowrap">{{ Money::format($balances[$a->id] ?? 0) }}</td>
                        <td>{{ $a->is_active ? 'Active' : 'Off' }}</td>
                        <td style="white-space:nowrap">
                            <button type="button" wire:click="addTransaction({{ $a->id }})" class="btn btn-ghost btn-sm">Add money</button>
                            <button type="button" wire:click="editAccount({{ $a->id }})" class="icon-btn icon-btn-sm" aria-label="Change"><x-icon name="pencil" class="i i-sm" /></button>
                            <button type="button" wire:click="askDelete({{ $a->id }})" class="icon-btn icon-btn-sm" style="color:var(--bad-ink)" aria-label="Delete"><x-icon name="trash" class="i i-sm" /></button>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5"><div class="empty"><x-admin.lucide name="wallet" class="i i-lg" width="22" height="22" /><p>No cash accounts yet. Add your cash drawer, bank account and bKash/Nagad numbers with their opening balances.</p></div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div></section>

    <section class="card" style="overflow:hidden"><div class="card-h">Recent transactions</div><div class="scroll-x">
        <table class="tbl" style="min-width:720px">
            <thead><tr><th scope="col" style="width:14%">Date</th><th scope="col" style="width:22%">Account</th><th scope="col">Type</th><th scope="col">Note</th><th scope="col" style="width:14%">Amount</th></tr></thead>
            <tbody>
                @forelse ($recent as $t)
                    <tr wire:key="ct-{{ $t->id }}">
                        <td style="white-space:nowrap">{{ $t->transacted_on->format('j M Y') }}</td>
                        <td>{{ $t->account?->name ?? '—' }}</td>
                        <td>{{ $t->categoryLabel() }}</td>
                        <td>{{ $t->note ?: '—' }}</td>
                        <td class="v" style="white-space:nowrap;color:{{ $t->direction === 'in' ? 'var(--good-ink)' : 'var(--bad-ink)' }}">{{ $t->direction === 'in' ? '+' : '−' }}{{ Money::format($t->amount) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5"><p class="k" style="padding:16px">No transactions yet.</p></td></tr>
                @endforelse
            </tbody>
        </table>
    </div></section>

    @if ($editingAccount)
        <div class="modal-bg" x-data x-on:keydown.escape.window="$wire.cancel()" role="dialog" aria-modal="true" aria-labelledby="ca-title">
            <form wire:submit="saveAccount" class="modal">
                <div class="card-h"><span id="ca-title">{{ $accountId ? 'Change account' : 'Add account' }}</span><button type="button" wire:click="cancel" class="icon-btn icon-btn-sm sp" aria-label="Close"><x-admin.lucide name="x" /></button></div>
                <div style="padding:20px;display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:16px">
                    <label class="field"><span>Name</span><input class="input" type="text" wire:model="accountName" maxlength="80" placeholder="Cash drawer" autofocus>@error('accountName')<span class="err">{{ $message }}</span>@enderror</label>
                    <label class="field"><span>Type</span><select class="input" wire:model="accountType">@foreach (\App\Domain\Accounts\Models\CashAccount::TYPES as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select>@error('accountType')<span class="err">{{ $message }}</span>@enderror</label>
                    <label class="field"><span>Account / mobile number <span class="help">(optional)</span></span><input class="input" type="text" wire:model="accountNumber" maxlength="40" placeholder="017xxxxxxxx">@error('accountNumber')<span class="err">{{ $message }}</span>@enderror</label>
                    <label class="field"><span>Opening balance (৳)</span><input class="input" type="text" inputmode="decimal" wire:model="openingBalance" placeholder="0">@error('openingBalance')<span class="err">{{ $message }}</span>@enderror</label>
                    <label class="field" style="grid-column:1/-1"><span>Note <span class="help">(optional)</span></span><input class="input" type="text" wire:model="accountNote" maxlength="255"></label>
                    <label style="display:flex;gap:8px;align-items:center"><input type="checkbox" class="cb" wire:model="accountActive"> Active</label>
                </div>
                <div style="padding:16px 20px;border-top:1px solid var(--line);display:flex;justify-content:flex-end;gap:12px"><button type="button" wire:click="cancel" class="btn btn-ghost">Cancel</button><button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="saveAccount">Save account</button></div>
            </form>
        </div>
    @elseif ($addingTransaction)
        <div class="modal-bg" x-data x-on:keydown.escape.window="$wire.cancel()" role="dialog" aria-modal="true" aria-labelledby="tx-title">
            <form wire:submit="saveTransaction" class="modal">
                <div class="card-h"><span id="tx-title">Add money — {{ $txAccount?->name }}</span><button type="button" wire:click="cancel" class="icon-btn icon-btn-sm sp" aria-label="Close"><x-admin.lucide name="x" /></button></div>
                <div style="padding:20px;display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:16px">
                    <label class="field"><span>Direction</span><select class="input" wire:model="txDirection"><option value="in">Money in</option><option value="out">Money out</option></select>@error('txDirection')<span class="err">{{ $message }}</span>@enderror</label>
                    <label class="field"><span>Type</span><select class="input" wire:model="txCategory">@foreach (CashTransaction::CATEGORIES as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select>@error('txCategory')<span class="err">{{ $message }}</span>@enderror</label>
                    <label class="field"><span>Amount (৳)</span><input class="input" type="text" inputmode="decimal" wire:model="txAmount" placeholder="1500" autofocus>@error('txAmount')<span class="err">{{ $message }}</span>@enderror</label>
                    <label class="field"><span>Date</span><input class="input" type="date" wire:model="txDate">@error('txDate')<span class="err">{{ $message }}</span>@enderror</label>
                    <label class="field" style="grid-column:1/-1"><span>Note <span class="help">(optional)</span></span><input class="input" type="text" wire:model="txNote" maxlength="255" placeholder="Owner deposit"></label>
                </div>
                <div style="padding:16px 20px;border-top:1px solid var(--line);display:flex;justify-content:flex-end;gap:12px"><button type="button" wire:click="cancel" class="btn btn-ghost">Cancel</button><button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="saveTransaction">Record</button></div>
            </form>
        </div>
    @elseif ($asked)
        <div class="modal-bg" x-data x-on:keydown.escape.window="$wire.cancel()" role="dialog" aria-modal="true" aria-labelledby="ca-del">
            <div class="modal"><div class="card-h" id="ca-del">Delete this account?</div>
                <div style="padding:20px;display:flex;flex-direction:column;gap:16px"><p>“{{ $asked->name }}”. Only accounts with no transactions can be deleted.</p>
                    @error('deleting')<p class="err">{{ $message }}</p>@enderror
                    <div style="display:flex;justify-content:flex-end;gap:12px"><button type="button" wire:click="cancel" class="btn btn-ghost">Cancel</button><button type="button" wire:click="delete" class="btn btn-danger-solid">Delete</button></div></div></div>
        </div>
    @endif
</div>
