@php use App\Livewire\Admin\Inventory\Index as InventoryIndex; @endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end">
        <div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Inventory</h1><p class="help">Stock levels, every stock change, and stock-takes. Stock is only ever changed through the stock service, so the history below is complete.</p></div>
        <div style="display:flex;gap:12px;flex-wrap:wrap">
            @if ($canExport)
                <button type="button" wire:click="export('{{ $tab === 'ledger' ? 'ledger' : 'stock' }}')" class="btn btn-outline"><x-icon name="download" class="i i-sm" /> Export {{ $tab === 'ledger' ? 'history' : 'stock list' }}</button>
            @endif
        </div>
    </div>

    {{-- Tabs --}}
    <div style="display:flex;gap:8px;flex-wrap:wrap" role="tablist" aria-label="Inventory sections">
        @foreach (InventoryIndex::TABS as $key => $label)
            <button type="button" wire:click="setTab('{{ $key }}')" role="tab" aria-selected="{{ $tab === $key ? 'true' : 'false' }}"
                class="btn {{ $tab === $key ? 'btn-primary' : 'btn-outline' }} btn-sm">{{ $label }}</button>
        @endforeach
    </div>

    @error('general')<div class="banner-note bad" role="alert">{{ $message }}</div>@enderror

    <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:center">
        <div class="search" style="flex:1 1 280px;max-width:420px"><label for="inv-s" style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)">Search</label><input id="inv-s" class="input" type="search" placeholder="{{ $tab === 'ledger' ? 'Search product or variation' : 'Search product, variation or SKU' }}" wire:model.live.debounce.300ms="search"><x-icon name="search" class="i i-sm" /></div>
        @if ($tab === 'stock')
            <span style="margin-left:auto;display:flex;gap:12px"><x-admin.select-menu label="Show:" model="stockFilter" :value="$stockFilter" :options="InventoryIndex::STOCK_FILTERS" /></span>
        @elseif ($tab === 'ledger')
            <span style="margin-left:auto;display:flex;gap:12px"><x-admin.select-menu label="Reason:" model="reason" :value="$reason" :options="['' => 'All reasons'] + array_combine($reasons, $reasons)" /></span>
        @endif
    </div>

    @if ($tab === 'stock')
        @if ($stock->isEmpty())
            <div class="card empty"><x-icon name="cube" class="i-lg" /><p class="v">No stock matches.</p></div>
        @else
            <div class="scroll-x" style="border:1px solid var(--line);border-radius:8px">
                <table class="tbl">
                    <thead><tr><th>Product</th><th>Variation</th><th>SKU</th><th>Stock</th><th>Low-stock alert at</th><th>Status</th><th><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody>
                        @foreach ($stock as $row)
                            <tr wire:key="stock-{{ $row['product']->id }}-{{ $row['variant']?->id ?? 0 }}">
                                <td class="v"><a href="{{ route('admin.products.edit', $row['product']) }}" wire:navigate class="link">{{ $row['product']->name }}</a></td>
                                <td>{{ $row['variant']?->title ?? '—' }}</td>
                                <td class="k">{{ $row['sku'] ?? '—' }}</td>
                                <td class="v">{{ $row['stock'] }}</td>
                                <td>{{ $row['threshold'] }}</td>
                                <td>
                                    @if ($row['status'] === 'out')<span class="chip c-blocked">Out of stock</span>
                                    @elseif ($row['status'] === 'low')<span class="chip c-hold">Low stock</span>
                                    @elseif ($row['status'] === 'not-tracked')<span class="chip">Not tracked</span>
                                    @else<span class="chip c-delivered">In stock</span>@endif
                                </td>
                                <td style="white-space:nowrap"><button type="button" wire:click="setTab('count'); startCount({{ $row['product']->id }})" class="btn btn-outline btn-sm">Count</button></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <x-admin.list-pager :paginator="$stock" noun="stock rows" one="stock row" />
        @endif
    @elseif ($tab === 'ledger')
        @if ($ledger->isEmpty())
            <div class="card empty"><x-icon name="clipboard" class="i-lg" /><p class="v">No stock changes yet.</p></div>
        @else
            <div class="scroll-x" style="border:1px solid var(--line);border-radius:8px">
                <table class="tbl">
                    <thead><tr><th>When</th><th>Product</th><th>Variation</th><th>Change</th><th>Balance after</th><th>Reason</th><th>By</th><th>Note</th></tr></thead>
                    <tbody>
                        @foreach ($ledger as $m)
                            <tr wire:key="mov-{{ $m->id }}">
                                <td style="white-space:nowrap">{{ $m->created_at?->format('Y-m-d H:i') }}</td>
                                <td class="v">{{ $m->product?->name ?? '—' }}</td>
                                <td>{{ $m->variant?->title ?? '—' }}</td>
                                <td class="v" style="color:{{ $m->change > 0 ? 'var(--good-ink)' : 'var(--bad-ink)' }}">{{ $m->change > 0 ? '+' : '' }}{{ $m->change }}</td>
                                <td>{{ $m->balance_after }}</td>
                                <td><span class="chip">{{ $m->reason }}</span></td>
                                <td>{{ $m->user?->name ?? 'System' }}</td>
                                <td class="k">{{ $m->note ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <x-admin.list-pager :paginator="$ledger" noun="changes" one="change" />
        @endif
    @else
        {{-- Stock take --}}
        @if (! $countProduct)
            <div class="card" style="padding:20px">
                <p class="v" style="margin-bottom:12px">Pick a product to count. Type what you actually find on the shelf — only rows that differ from the system stock are written, as a “correction” in the history.</p>
                @if ($countChoices->isEmpty())
                    <p class="help">{{ $search !== '' ? 'No product matches your search.' : 'Type a product name or SKU in the search above.' }}</p>
                @else
                    <div style="display:flex;flex-direction:column;gap:8px">
                        @foreach ($countChoices as $c)
                            <button type="button" wire:click="startCount({{ $c->id }})" class="btn btn-outline" style="justify-content:flex-start">{{ $c->name }} @if ($c->isVariable())<span class="k">· has variations</span>@endif</button>
                        @endforeach
                    </div>
                @endif
            </div>
        @else
            <form wire:submit="saveCount" class="card" style="padding:20px;display:flex;flex-direction:column;gap:16px">
                <div style="display:flex;justify-content:space-between;gap:12px;align-items:flex-start;flex-wrap:wrap">
                    <div><p class="v" style="font-size:16px">Counting: {{ $countProduct->name }}</p><p class="help">System stock is shown for comparison; type the counted quantity.</p></div>
                    <button type="button" wire:click="cancelCount" class="btn btn-outline btn-sm">Pick another product</button>
                </div>
                <div class="scroll-x" style="border:1px solid var(--line);border-radius:8px">
                    <table class="tbl">
                        <thead><tr><th>Row</th><th>SKU</th><th>System stock</th><th>Counted</th></tr></thead>
                        <tbody>
                            @foreach ($countRows as $row)
                                <tr wire:key="count-{{ $row['key'] }}">
                                    <td class="v">{{ $row['label'] }}</td>
                                    <td class="k">{{ $row['sku'] ?? '—' }}</td>
                                    <td>{{ $row['stock'] }}</td>
                                    <td><input type="number" min="0" wire:model="counts.{{ $row['key'] }}" class="input input-sm" style="width:110px" aria-label="Counted stock for {{ $row['label'] }}">@error('counts.'.$row['key'])<span class="err">{{ $message }}</span>@enderror</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div style="display:flex;gap:12px;justify-content:flex-end">
                    <button type="button" wire:click="cancelCount" class="btn btn-outline">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save stock take</button>
                </div>
            </form>
        @endif
    @endif
</div>
