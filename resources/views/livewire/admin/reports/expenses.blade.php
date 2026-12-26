@php use App\Domain\Support\Money; @endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end">
        <div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Expenses</h1></div>
        <div style="display:flex;gap:12px;flex-wrap:wrap">
            @if ($expenses->total())<button type="button" wire:click="export" class="btn btn-outline"><x-admin.lucide name="download" /> Export</button>@endif
            <button type="button" wire:click="create" class="btn btn-primary"><x-admin.lucide name="plus" /> Add expense</button>
        </div>
    </div>

    <section style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:16px" aria-label="Expense numbers">
        <div class="card" style="padding:16px 20px"><p class="sub">{{ $category === '' ? 'Total' : ($categories[$category] ?? 'Total') }}, {{ mb_strtolower($periods[$period] ?? 'this month') }}</p><p class="num">{{ Money::format($total) }}</p></div>
        @foreach ($category === '' ? $byCategory->take(3) : [] as $key => $amount)
            <div class="card" style="padding:16px 20px"><p class="sub">{{ $categories[$key] ?? $key }}</p><p class="num">{{ Money::format((int) $amount) }}</p></div>
        @endforeach
    </section>

    <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:center">
        <p class="help" style="flex:1 1 260px">Do not add what you paid for products. That comes from “Cost per item” on each product.</p>
        <span style="margin-left:auto;display:flex;gap:12px;flex-wrap:wrap">
            <x-admin.select-menu label="Period:" model="period" :value="$period" :options="$periods" lead="calendar" />
            <x-admin.select-menu label="Type:" model="category" :value="$category" :options="['' => 'All'] + $categories" />
        </span>
    </div>

    <section class="card" style="overflow:hidden"><div class="scroll-x">
        <table class="tbl" style="min-width:720px">
            <thead><tr><th scope="col" style="width:14%">Date</th><th scope="col" style="width:20%">Type</th><th scope="col">Note</th><th scope="col" style="width:16%">Added by</th><th scope="col" style="width:14%">Amount</th><th scope="col" style="width:12%"><span style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)">Actions</span></th></tr></thead>
            <tbody>
                @forelse ($expenses as $e)
                    <tr wire:key="e-{{ $e->id }}">
                        <td style="white-space:nowrap">{{ $e->spent_on->format('j M Y') }}</td>
                        <td>{{ $e->category->label() }}</td>
                        <td>{{ $e->note ?: '—' }}</td>
                        <td>{{ $e->user?->name ?? '—' }}</td>
                        <td class="v" style="white-space:nowrap">{{ Money::format($e->amount) }}</td>
                        <td style="white-space:nowrap"><button type="button" wire:click="edit({{ $e->id }})" class="icon-btn icon-btn-sm" aria-label="Change"><x-icon name="pencil" class="i i-sm" /></button><button type="button" wire:click="askDelete({{ $e->id }})" class="icon-btn icon-btn-sm" style="color:var(--bad-ink)" aria-label="Delete"><x-icon name="trash" class="i i-sm" /></button></td>
                    </tr>
                @empty
                    <tr><td colspan="6"><div class="empty"><x-admin.lucide name="wallet" class="i i-lg" width="22" height="22" /><p>No expenses here yet. Add ads, salaries, packaging and other costs to see your real profit.</p></div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div></section>
    <x-admin.list-pager :paginator="$expenses" noun="expenses" one="expense" />

    @if ($editing)
        <div class="modal-bg" x-data x-on:keydown.escape.window="$wire.cancel()" role="dialog" aria-modal="true" aria-labelledby="e-title">
            <form wire:submit="save" class="modal">
                <div class="card-h"><span id="e-title">{{ $expenseId ? 'Change expense' : 'Add expense' }}</span><button type="button" wire:click="cancel" class="icon-btn icon-btn-sm sp" aria-label="Close"><x-admin.lucide name="x" /></button></div>
                <div style="padding:20px;display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:16px">
                    <label class="field"><span>Amount (৳)</span><input class="input" type="text" inputmode="decimal" wire:model="amount" placeholder="1500" autofocus>@error('amount')<span class="err">{{ $message }}</span>@enderror</label>
                    <label class="field"><span>Type</span><select class="input" wire:model="kind">@foreach ($categories as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select>@error('kind')<span class="err">{{ $message }}</span>@enderror</label>
                    <label class="field"><span>Date</span><input class="input" type="date" wire:model="spentOn">@error('spentOn')<span class="err">{{ $message }}</span>@enderror</label>
                    <label class="field" style="grid-column:1/-1"><span>Note <span class="help">(optional)</span></span><input class="input" type="text" wire:model="note" maxlength="255" placeholder="Facebook ads, week 3">@error('note')<span class="err">{{ $message }}</span>@enderror</label>
                </div>
                <div style="padding:16px 20px;border-top:1px solid var(--line);display:flex;justify-content:flex-end;gap:12px"><button type="button" wire:click="cancel" class="btn btn-ghost">Cancel</button><button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="save">Save expense</button></div>
            </form>
        </div>
    @elseif ($asked)
        <div class="modal-bg" x-data x-on:keydown.escape.window="$wire.cancel()" role="dialog" aria-modal="true" aria-labelledby="e-del">
            <div class="modal"><div class="card-h" id="e-del">Delete this expense?</div>
                <div style="padding:20px;display:flex;flex-direction:column;gap:16px"><p>{{ $asked->category->label() }}, {{ Money::format($asked->amount) }} on {{ $asked->spent_on->format('j M Y') }}{{ $asked->note ? ' ('.$asked->note.')' : '' }}.</p>
                    <div style="display:flex;justify-content:flex-end;gap:12px"><button type="button" wire:click="cancel" class="btn btn-ghost">Cancel</button><button type="button" wire:click="delete" class="btn btn-danger-solid">Delete</button></div></div></div>
        </div>
    @endif
</div>
