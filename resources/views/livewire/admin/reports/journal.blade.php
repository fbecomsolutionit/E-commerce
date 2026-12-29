@php use App\Domain\Support\Money; @endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end">
        <div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Journal</h1></div>
        <button type="button" wire:click="create" class="btn btn-primary"><x-admin.lucide name="plus" /> New entry</button>
    </div>

    <p class="help" style="max-width:720px">Double-entry records for anything the other pages do not cover. Every entry must balance — total debit equals total credit — and each line is either a debit or a credit, never both.</p>

    <section class="card" style="overflow:hidden"><div class="scroll-x">
        <table class="tbl" style="min-width:760px">
            <thead><tr><th scope="col" style="width:16%">Entry</th><th scope="col" style="width:12%">Date</th><th scope="col">Lines</th><th scope="col" style="width:14%">Debit</th><th scope="col" style="width:14%">Credit</th><th scope="col" style="width:8%"><span style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)">Actions</span></th></tr></thead>
            <tbody>
                @forelse ($entries as $e)
                    <tr wire:key="je-{{ $e->id }}">
                        <td><div class="v">{{ $e->entry_no }}</div>@if ($e->memo)<div class="k">{{ $e->memo }}</div>@endif</td>
                        <td style="white-space:nowrap">{{ $e->entry_date->format('j M Y') }}</td>
                        <td>@foreach ($e->lines as $l)<div style="display:flex;gap:8px;justify-content:space-between"><span>{{ $l->account }}</span><span style="white-space:nowrap">{{ $l->debit > 0 ? 'Dr '.Money::format($l->debit) : 'Cr '.Money::format($l->credit) }}</span></div>@endforeach</td>
                        <td class="v" style="white-space:nowrap">{{ Money::format($e->totalDebit()) }}</td>
                        <td class="v" style="white-space:nowrap">{{ Money::format($e->totalCredit()) }}</td>
                        <td><button type="button" wire:click="askDelete({{ $e->id }})" class="icon-btn icon-btn-sm" style="color:var(--bad-ink)" aria-label="Delete"><x-icon name="trash" class="i i-sm" /></button></td>
                    </tr>
                @empty
                    <tr><td colspan="6"><div class="empty"><x-admin.lucide name="archive" class="i i-lg" width="22" height="22" /><p>No journal entries yet. Record one when money moves in a way no other page covers — for example owner money put into the shop.</p></div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div></section>
    <x-admin.list-pager :paginator="$entries" noun="entries" one="entry" />

    @if ($creating)
        <div class="modal-bg" x-data x-on:keydown.escape.window="$wire.cancel()" role="dialog" aria-modal="true" aria-labelledby="j-title">
            <form wire:submit="save" class="modal" style="max-width:720px">
                <div class="card-h"><span id="j-title">New journal entry</span><button type="button" wire:click="cancel" class="icon-btn icon-btn-sm sp" aria-label="Close"><x-admin.lucide name="x" /></button></div>
                <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:16px">
                        <label class="field"><span>Date</span><input class="input" type="date" wire:model="entryDate">@error('entryDate')<span class="err">{{ $message }}</span>@enderror</label>
                        <label class="field"><span>Memo <span class="help">(optional)</span></span><input class="input" type="text" wire:model="memo" maxlength="255" placeholder="Owner deposited cash"></label>
                    </div>
                    @foreach ($lines as $i => $line)
                        <div wire:key="jl-{{ $i }}" style="display:grid;grid-template-columns:2fr 1fr 1fr auto;gap:12px;align-items:end">
                            <label class="field"><span>Account</span><input class="input" type="text" wire:model="lines.{{ $i }}.account" maxlength="120" placeholder="Cash — drawer">@error('lines.'.$i.'.account')<span class="err">{{ $message }}</span>@enderror</label>
                            <label class="field"><span>Debit (৳)</span><input class="input" type="text" inputmode="decimal" wire:model="lines.{{ $i }}.debit" placeholder="0">@error('lines.'.$i.'.debit')<span class="err">{{ $message }}</span>@enderror</label>
                            <label class="field"><span>Credit (৳)</span><input class="input" type="text" inputmode="decimal" wire:model="lines.{{ $i }}.credit" placeholder="0">@error('lines.'.$i.'.credit')<span class="err">{{ $message }}</span>@enderror</label>
                            <button type="button" wire:click="removeLine({{ $i }})" class="icon-btn icon-btn-sm" style="color:var(--bad-ink)" aria-label="Remove line" @disabled(count($lines) <= 2)><x-icon name="trash" class="i i-sm" /></button>
                        </div>
                    @endforeach
                    @error('lines')<p class="err">{{ $message }}</p>@enderror
                    <div><button type="button" wire:click="addLine" class="btn btn-ghost btn-sm">+ Add line</button></div>
                </div>
                <div style="padding:16px 20px;border-top:1px solid var(--line);display:flex;justify-content:flex-end;gap:12px"><button type="button" wire:click="cancel" class="btn btn-ghost">Cancel</button><button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="save">Save entry</button></div>
            </form>
        </div>
    @elseif ($asked)
        <div class="modal-bg" x-data x-on:keydown.escape.window="$wire.cancel()" role="dialog" aria-modal="true" aria-labelledby="j-del">
            <div class="modal"><div class="card-h" id="j-del">Delete this entry?</div>
                <div style="padding:20px;display:flex;flex-direction:column;gap:16px"><p>“{{ $asked->entry_no }}” on {{ $asked->entry_date->format('j M Y') }}. Its lines go with it.</p>
                    <div style="display:flex;justify-content:flex-end;gap:12px"><button type="button" wire:click="cancel" class="btn btn-ghost">Cancel</button><button type="button" wire:click="delete" class="btn btn-danger-solid">Delete</button></div></div></div>
        </div>
    @endif
</div>
