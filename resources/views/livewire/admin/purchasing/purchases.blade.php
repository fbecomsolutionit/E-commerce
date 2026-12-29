@php use App\Domain\Support\Money; @endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end">
        <div style="display:flex;flex-direction:column;gap:4px">
            <h1 class="h1">Purchase orders</h1>
            <p class="help" style="margin:0">What the shop bought, from which supplier, at what cost — and what is still owed on each purchase. Receiving a purchase puts the goods into stock.</p>
        </div>
        <div style="display:flex;gap:12px;flex-wrap:wrap">
            <a class="btn btn-outline" href="{{ route('admin.suppliers.index') }}"><x-admin.lucide name="store" /> Suppliers</a>
            <button type="button" wire:click="create" class="btn btn-primary"><x-admin.lucide name="plus" /> New purchase order</button>
        </div>
    </div>

    @if (session('status'))<div class="card" style="padding:12px 16px">{{ session('status') }}</div>@endif
    @if ($error)<div class="card" style="padding:12px 16px;color:var(--bad-ink)">{{ $error }}</div>@endif

    @if ($forming)
        <section class="card" style="padding:16px 20px;display:flex;flex-direction:column;gap:16px">
            <h2 class="h1" style="font-size:18px">{{ $purchaseId ? 'Change purchase order' : 'New purchase order' }}</h2>
            <form wire:submit="save" style="display:flex;flex-direction:column;gap:16px">
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">
                    <label class="field"><span>Supplier</span>
                        <select class="input" wire:model="supplierId">
                            <option value="">Choose a supplier…</option>
                            @foreach ($suppliers as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach
                            @if ($purchaseId && ! $suppliers->contains('id', (int) $supplierId))
                                @foreach ($allSuppliers->where('id', (int) $supplierId) as $s)<option value="{{ $s->id }}">{{ $s->name }} (inactive)</option>@endforeach
                            @endif
                        </select>
                        @error('supplierId')<span class="err">{{ $message }}</span>@enderror
                    </label>
                    <label class="field"><span>Note <span class="help">(optional)</span></span><input class="input" type="text" wire:model="note" maxlength="1000" placeholder="Invoice no., delivery date…">@error('note')<span class="err">{{ $message }}</span>@enderror</label>
                </div>

                <label class="field"><span>Add a product <span class="help">(name or SKU — pick from the list)</span></span>
                    <input class="input" type="text" wire:model.live.debounce.300ms="productQuery" placeholder="Type at least 2 letters…" autocomplete="off">
                </label>
                @if ($productResults !== [] && $productResults->isNotEmpty())
                    <div class="scroll-x"><table class="tbl" style="min-width:480px"><tbody>
                        @foreach ($productResults as $p)
                            <tr wire:key="pr-{{ $p->id }}">
                                <td><b>{{ $p->name }}</b><div class="help">{{ $p->sku }} · stock {{ $p->availableStock() ?? '—' }}</div></td>
                                <td class="v" style="white-space:nowrap">{{ Money::format($p->cost_price ?? 0) }} cost</td>
                                <td style="white-space:nowrap"><button type="button" wire:click="addProduct({{ $p->id }})" class="btn btn-outline">Add</button></td>
                            </tr>
                        @endforeach
                    </tbody></table></div>
                @endif

                <div class="scroll-x"><table class="tbl" style="min-width:640px">
                    <thead><tr><th scope="col">Product</th><th scope="col" style="width:22%">Variant</th><th scope="col" style="width:12%">Qty</th><th scope="col" style="width:16%">Cost each (৳)</th><th scope="col" style="width:14%">Line total</th><th scope="col" style="width:6%"><span style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)">Remove</span></th></tr></thead>
                    <tbody>
                        @forelse ($formItems as $index => $row)
                            @php $p = $rowProducts[$row['product_id']] ?? null; @endphp
                            <tr wire:key="fi-{{ $row['key'] }}">
                                <td><b>{{ $p?->name ?? 'Product #'.$row['product_id'] }}</b><div class="help">stock {{ $p?->availableStock() ?? '—' }}</div></td>
                                <td>
                                    @if ($p?->isVariable())
                                        <select class="input" wire:model="formItems.{{ $index }}.variant_id">
                                            <option value="">Pick a variant…</option>
                                            @foreach (($rowVariants[$row['product_id']] ?? []) as $v)<option value="{{ $v->id }}">{{ $v->title }} (stock {{ $v->stock }})</option>@endforeach
                                        </select>
                                    @else
                                        <span class="help">—</span>
                                    @endif
                                </td>
                                <td><input class="input" type="number" min="1" max="10000" wire:model="formItems.{{ $index }}.quantity"></td>
                                <td><input class="input" type="text" inputmode="decimal" wire:model="formItems.{{ $index }}.cost"></td>
                                <td class="v" style="white-space:nowrap">{{ Money::format((int) ($row['quantity'] ?? 0) * (preg_match('/^\d{1,7}(\.\d{1,2})?$/', $row['cost'] ?? '') ? Money::toPoisha($row['cost']) : 0)) }}</td>
                                <td><button type="button" wire:click="removeFormItem({{ $index }})" class="icon-btn icon-btn-sm" style="color:var(--bad-ink)" aria-label="Remove"><x-icon name="trash" class="i i-sm" /></button></td>
                            </tr>
                        @empty
                            <tr><td colspan="6"><div class="empty"><x-admin.lucide name="package" class="i i-lg" width="22" height="22" /><p>No products yet. Search above and add what you are buying.</p></div></td></tr>
                        @endforelse
                    </tbody>
                </table></div>
                @error('formItems')<span class="err">{{ $message }}</span>@enderror

                <div style="display:flex;justify-content:space-between;align-items:baseline;border-top:1px solid var(--line);padding-top:12px">
                    <b>Total cost</b><b class="num">{{ Money::format($formTotal) }}</b>
                </div>
                <div style="display:flex;justify-content:flex-end;gap:12px">
                    <button type="button" wire:click="cancelForm" class="btn btn-ghost">Cancel</button>
                    <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="save">Save purchase order</button>
                </div>
            </form>
        </section>
    @endif

    <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:center">
        <label class="field" style="flex:1 1 200px"><span>Search PO number</span><input class="input" type="text" wire:model.live.debounce.300ms="search" placeholder="PO-000001"></label>
        <x-admin.select-menu label="Supplier:" model="supplier" :value="$supplier" :options="['' => 'All'] + $allSuppliers->pluck('name', 'id')->all()" />
        <x-admin.select-menu label="Status:" model="status" :value="$status" :options="['' => 'All', 'draft' => 'Draft', 'received' => 'Received', 'cancelled' => 'Cancelled']" />
    </div>

    <section class="card" style="overflow:hidden"><div class="scroll-x">
        <table class="tbl" style="min-width:860px">
            <thead><tr><th scope="col" style="width:12%">PO no.</th><th scope="col" style="width:20%">Supplier</th><th scope="col" style="width:11%">Date</th><th scope="col" style="width:7%">Items</th><th scope="col" style="width:11%">Total</th><th scope="col" style="width:11%">Paid</th><th scope="col" style="width:11%">Still due</th><th scope="col" style="width:9%">Status</th><th scope="col" style="width:8%"><span style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)">Actions</span></th></tr></thead>
            <tbody>
                @forelse ($orders as $o)
                    <tr wire:key="po-{{ $o->id }}">
                        <td><button type="button" wire:click="toggle({{ $o->id }})" class="btn btn-ghost btn-sm"><b>{{ $o->po_number }}</b></button></td>
                        <td>{{ $o->supplier->name }}</td>
                        <td style="white-space:nowrap">{{ $o->created_at->format('j M Y') }}</td>
                        <td class="v">{{ $o->items->count() }}</td>
                        <td class="v" style="white-space:nowrap">{{ Money::format($o->subtotal) }}</td>
                        <td class="v" style="white-space:nowrap">{{ Money::format($o->total_paid) }}</td>
                        <td class="v" style="white-space:nowrap">{{ Money::format($o->balance_due) }}</td>
                        <td>{{ $o->statusLabel() }}</td>
                        <td style="white-space:nowrap">
                            @if ($o->isDraft())
                                <button type="button" wire:click="edit({{ $o->id }})" class="icon-btn icon-btn-sm" aria-label="Change"><x-icon name="pencil" class="i i-sm" /></button>
                                <button type="button" wire:click="askReceive({{ $o->id }})" class="btn btn-outline btn-sm">Receive</button>
                                <button type="button" wire:click="askCancel({{ $o->id }})" class="icon-btn icon-btn-sm" style="color:var(--bad-ink)" aria-label="Cancel"><x-icon name="trash" class="i i-sm" /></button>
                            @endif
                            @if ($o->balance_due > 0 && $o->status !== 'cancelled')
                                <button type="button" wire:click="askPay({{ $o->id }})" class="btn btn-outline btn-sm">Pay</button>
                            @endif
                        </td>
                    </tr>
                    @if ($expanded === $o->id)
                        <tr wire:key="po-items-{{ $o->id }}"><td colspan="9" style="background:var(--surface-muted, #f8fafc)">
                            <table class="tbl" style="min-width:560px">
                                <thead><tr><th scope="col">Product</th><th scope="col" style="width:12%">Qty</th><th scope="col" style="width:18%">Cost each</th><th scope="col" style="width:18%">Line total</th></tr></thead>
                                <tbody>
                                    @foreach ($o->items as $item)
                                        <tr><td>{{ $item->displayName() }}</td><td class="v">{{ $item->quantity }}</td><td class="v">{{ Money::format($item->cost_price) }}</td><td class="v">{{ Money::format($item->line_total) }}</td></tr>
                                    @endforeach
                                </tbody>
                            </table>
                            @if ($o->note)<p class="help" style="margin:8px 0 0">{{ $o->note }}</p>@endif
                            @if ($o->isReceived())<p class="help" style="margin:4px 0 0">Received {{ $o->received_at?->format('j M Y, g:i a') }} — stock increased.</p>@endif
                        </td></tr>
                    @endif
                @empty
                    <tr><td colspan="9"><div class="empty"><x-admin.lucide name="package" class="i i-lg" width="22" height="22" /><p>No purchase orders yet. Create one when you buy stock from a supplier.</p></div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div></section>
    <x-admin.list-pager :paginator="$orders" noun="purchase orders" one="purchase order" />

    @if ($receiveOrder)
        <div class="modal-bg" x-data x-on:keydown.escape.window="$wire.cancelForm()" role="dialog" aria-modal="true">
            <div class="modal"><div class="card-h"><span>Receive {{ $receiveOrder->po_number }}?</span><button type="button" wire:click="cancelForm" class="icon-btn icon-btn-sm sp" aria-label="Close"><x-admin.lucide name="x" /></button></div>
            <div style="padding:20px">
                <p>Goods arrived from <b>{{ $receiveOrder->supplier->name }}</b> — {{ $receiveOrder->items->count() }} line(s), {{ Money::format($receiveOrder->subtotal) }}. Receiving adds every item to stock. This cannot be undone (a received order stays received).</p>
            </div>
            <div style="padding:16px 20px;border-top:1px solid var(--line);display:flex;justify-content:flex-end;gap:12px"><button type="button" wire:click="cancelForm" class="btn btn-ghost">Cancel</button><button type="button" wire:click="receive" class="btn btn-primary">Receive goods</button></div></div>
        </div>
    @endif

    @if ($payOrder)
        <div class="modal-bg" x-data x-on:keydown.escape.window="$wire.cancelForm()" role="dialog" aria-modal="true">
            <form wire:submit="recordPayment" class="modal"><div class="card-h"><span>Pay supplier — {{ $payOrder->po_number }}</span><button type="button" wire:click="cancelForm" class="icon-btn icon-btn-sm sp" aria-label="Close"><x-admin.lucide name="x" /></button></div>
            <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
                <p style="margin:0">{{ $payOrder->supplier->name }} · total {{ Money::format($payOrder->subtotal) }}, paid {{ Money::format($payOrder->total_paid) }}, <b>still due {{ Money::format($payOrder->balance_due) }}</b>.</p>
                <label class="field"><span>Amount paid now (৳)</span><input class="input" type="text" inputmode="decimal" wire:model="payAmount" placeholder="0" autofocus>@error('payAmount')<span class="err">{{ $message }}</span>@enderror</label>
                <label class="field"><span>Cash account <span class="help">(optional — records the cash movement)</span></span><select class="input" wire:model="payAccountId"><option value="">No account (just the ledger)</option>@foreach ($cashAccounts as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select>@error('payAccountId')<span class="err">{{ $message }}</span>@enderror</label>
            </div>
            <div style="padding:16px 20px;border-top:1px solid var(--line);display:flex;justify-content:flex-end;gap:12px"><button type="button" wire:click="cancelForm" class="btn btn-ghost">Cancel</button><button type="submit" class="btn btn-primary">Record payment</button></div></form>
        </div>
    @endif

    @if ($confirmCancel)
        <div class="modal-bg" x-data x-on:keydown.escape.window="$wire.cancelForm()" role="dialog" aria-modal="true">
            <div class="modal"><div class="card-h"><span>Cancel purchase order?</span><button type="button" wire:click="cancelForm" class="icon-btn icon-btn-sm sp" aria-label="Close"><x-admin.lucide name="x" /></button></div>
            <div style="padding:20px"><p>Cancel this draft? No stock moves — the record stays for the books.</p></div>
            <div style="padding:16px 20px;border-top:1px solid var(--line);display:flex;justify-content:flex-end;gap:12px"><button type="button" wire:click="cancelForm" class="btn btn-ghost">Keep it</button><button type="button" wire:click="cancelOrder" class="btn btn-primary" style="background:var(--bad-ink)">Cancel order</button></div></div>
        </div>
    @endif
</div>
