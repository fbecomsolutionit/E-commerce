@php use App\Domain\Accounts\Models\DueEntry; use App\Domain\Accounts\Models\DuePayment; use App\Domain\Support\Money; @endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end">
        <div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Due ledger</h1></div>
        <button type="button" wire:click="create" class="btn btn-primary"><x-admin.lucide name="plus" /> Record due</button>
    </div>

    <section style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:16px" aria-label="Due numbers">
        <div class="card" style="padding:16px 20px"><p class="sub">They owe us</p><p class="num">{{ Money::format($totals['receivable']) }}</p></div>
        <div class="card" style="padding:16px 20px"><p class="sub">We owe them</p><p class="num">{{ Money::format($totals['payable']) }}</p></div>
        <div class="card" style="padding:16px 20px"><p class="sub">Overdue</p><p class="num">{{ Money::format($totals['overdue']) }}</p></div>
    </section>

    <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:center">
        <div class="search" style="flex:1 1 240px;max-width:360px"><label for="d-s" style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)">Search dues</label><input id="d-s" class="input" type="search" placeholder="Search by name or reference" wire:model.live.debounce.400ms="search"></div>
        <span style="margin-left:auto;display:flex;gap:12px;flex-wrap:wrap">
            <x-admin.select-menu label="Type:" model="kind" :value="$kind" :options="['' => 'All'] + DueEntry::KINDS" />
            <x-admin.select-menu label="Status:" model="status" :value="$status" :options="['' => 'All', 'open' => 'Open', 'partial' => 'Partly paid', 'paid' => 'Paid', 'overdue' => 'Overdue']" />
        </span>
    </div>

    <section class="card" style="overflow:hidden"><div class="scroll-x">
        <table class="tbl" style="min-width:820px">
            <thead><tr><th scope="col" style="width:24%">Party</th><th scope="col">Type</th><th scope="col" style="width:12%">Due date</th><th scope="col" style="width:10%">Ageing</th><th scope="col" style="width:13%">Due</th><th scope="col" style="width:13%">Still owed</th><th scope="col" style="width:10%">Status</th><th scope="col" style="width:10%"><span style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)">Actions</span></th></tr></thead>
            <tbody>
                @forelse ($entries as $e)
                    <tr wire:key="due-{{ $e->id }}">
                        <td><div class="v">{{ $e->displayName() }}</div><div class="k">{{ $e->party_type === 'supplier' ? 'Supplier' : 'Customer' }}{{ $e->reference ? ' · '.$e->reference : '' }}</div>@if ($e->note)<div class="k">{{ $e->note }}</div>@endif</td>
                        <td>{{ DueEntry::KINDS[$e->kind] }}</td>
                        <td style="white-space:nowrap">{{ $e->due_date?->format('j M Y') ?? '—' }}</td>
                        <td>{{ $e->ageingBucket() }}</td>
                        <td style="white-space:nowrap">{{ Money::format($e->amount) }}</td>
                        <td class="v" style="white-space:nowrap">{{ Money::format($e->remaining()) }}</td>
                        <td><span class="chip {{ $e->isOverdue() ? 'c-blocked' : ($e->remaining() <= 0 ? 'c-active' : '') }}">{{ $e->statusLabel() }}</span></td>
                        <td style="white-space:nowrap">
                            @if ($e->remaining() > 0)<button type="button" wire:click="openPay({{ $e->id }})" class="btn btn-ghost btn-sm">{{ $e->kind === 'receivable' ? 'Collect' : 'Pay' }}</button>@endif
                            <button type="button" wire:click="askDelete({{ $e->id }})" class="icon-btn icon-btn-sm" style="color:var(--bad-ink)" aria-label="Delete"><x-icon name="trash" class="i i-sm" /></button>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8"><div class="empty"><x-admin.lucide name="wallet" class="i i-lg" width="22" height="22" /><p>No dues here. Record who owes the shop — a customer who took goods on credit, or a supplier you still have to pay.</p></div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div></section>
    <x-admin.list-pager :paginator="$entries" noun="dues" one="due" />

    @if ($creating)
        <div class="modal-bg" x-data x-on:keydown.escape.window="$wire.cancel()" role="dialog" aria-modal="true" aria-labelledby="due-title">
            <form wire:submit="save" class="modal">
                <div class="card-h"><span id="due-title">Record due</span><button type="button" wire:click="cancel" class="icon-btn icon-btn-sm sp" aria-label="Close"><x-admin.lucide name="x" /></button></div>
                <div style="padding:20px;display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:16px">
                    <label class="field"><span>Party</span><select class="input" wire:model="partyType">@foreach (DueEntry::PARTIES as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select>@error('partyType')<span class="err">{{ $message }}</span>@enderror</label>
                    <label class="field"><span>Name</span><input class="input" type="text" wire:model="partyName" maxlength="120" placeholder="Rahim Uddin" autofocus>@error('partyName')<span class="err">{{ $message }}</span>@enderror</label>
                    <label class="field"><span>Phone <span class="help">(optional)</span></span><input class="input" type="text" wire:model="partyPhone" maxlength="20" placeholder="017xxxxxxxx">@error('partyPhone')<span class="err">{{ $message }}</span>@enderror</label>
                    <label class="field"><span>Type</span><select class="input" wire:model="entryKind">@foreach (DueEntry::KINDS as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select>@error('entryKind')<span class="err">{{ $message }}</span>@enderror</label>
                    <label class="field"><span>Amount (৳)</span><input class="input" type="text" inputmode="decimal" wire:model="amount" placeholder="1500">@error('amount')<span class="err">{{ $message }}</span>@enderror</label>
                    <label class="field"><span>Due date <span class="help">(optional)</span></span><input class="input" type="date" wire:model="dueDate">@error('dueDate')<span class="err">{{ $message }}</span>@enderror</label>
                    <label class="field"><span>Reference <span class="help">(optional)</span></span><input class="input" type="text" wire:model="reference" maxlength="120" placeholder="Order #1234"></label>
                    <label class="field" style="grid-column:1/-1"><span>Note <span class="help">(optional)</span></span><input class="input" type="text" wire:model="note" maxlength="255"></label>
                </div>
                <div style="padding:16px 20px;border-top:1px solid var(--line);display:flex;justify-content:flex-end;gap:12px"><button type="button" wire:click="cancel" class="btn btn-ghost">Cancel</button><button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="save">Record due</button></div>
            </form>
        </div>
    @elseif ($paying && $payingEntry)
        <div class="modal-bg" x-data x-on:keydown.escape.window="$wire.cancel()" role="dialog" aria-modal="true" aria-labelledby="pay-title">
            <form wire:submit="savePay" class="modal">
                <div class="card-h"><span id="pay-title">{{ $payingEntry->kind === 'receivable' ? 'Collect from ' : 'Pay ' }}{{ $payingEntry->displayName() }}</span><button type="button" wire:click="cancel" class="icon-btn icon-btn-sm sp" aria-label="Close"><x-admin.lucide name="x" /></button></div>
                <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
                    <p class="help">Still owed: <strong>{{ Money::format($payingEntry->remaining()) }}</strong> of {{ Money::format($payingEntry->amount) }}. Paying through a cash account moves the money there automatically.</p>
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:16px">
                        <label class="field"><span>Amount (৳)</span><input class="input" type="text" inputmode="decimal" wire:model="payAmount" autofocus>@error('payAmount')<span class="err">{{ $message }}</span>@enderror</label>
                        <label class="field"><span>Date</span><input class="input" type="date" wire:model="payDate">@error('payDate')<span class="err">{{ $message }}</span>@enderror</label>
                        <label class="field"><span>Method</span><select class="input" wire:model="payMethod">@foreach (DuePayment::METHODS as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select>@error('payMethod')<span class="err">{{ $message }}</span>@enderror</label>
                        <label class="field"><span>Cash account <span class="help">(optional)</span></span><select class="input" wire:model="payAccount"><option value="">No account (just the ledger)</option>@foreach ($accounts as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select>@error('payAccount')<span class="err">{{ $message }}</span>@enderror</label>
                        <label class="field" style="grid-column:1/-1"><span>Note <span class="help">(optional)</span></span><input class="input" type="text" wire:model="payNote" maxlength="255"></label>
                    </div>
                    @if ($payingEntry->payments->isNotEmpty())
                        <div><p class="sub">Earlier payments</p>@foreach ($payingEntry->payments as $p)<p class="k">{{ $p->paid_on->format('j M Y') }} — {{ Money::format($p->amount) }} ({{ $p->methodLabel() }})</p>@endforeach</div>
                    @endif
                </div>
                <div style="padding:16px 20px;border-top:1px solid var(--line);display:flex;justify-content:flex-end;gap:12px"><button type="button" wire:click="cancel" class="btn btn-ghost">Cancel</button><button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="savePay">Record payment</button></div>
            </form>
        </div>
    @elseif ($asked)
        <div class="modal-bg" x-data x-on:keydown.escape.window="$wire.cancel()" role="dialog" aria-modal="true" aria-labelledby="due-del">
            <div class="modal"><div class="card-h" id="due-del">Delete this due?</div>
                <div style="padding:20px;display:flex;flex-direction:column;gap:16px"><p>“{{ $asked->party_name }}” — {{ Money::format($asked->amount) }}. Dues with payments cannot be deleted, so the history stays true.</p>
                    @error('deleting')<p class="err">{{ $message }}</p>@enderror
                    <div style="display:flex;justify-content:flex-end;gap:12px"><button type="button" wire:click="cancel" class="btn btn-ghost">Cancel</button><button type="button" wire:click="delete" class="btn btn-danger-solid">Delete</button></div></div></div>
        </div>
    @endif
</div>
