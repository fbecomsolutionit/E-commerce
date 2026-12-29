@php use App\Domain\Support\Money; @endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end">
        <div style="display:flex;flex-direction:column;gap:4px">
            <h1 class="h1">POS — দোকানে বিক্রি</h1>
            <p class="help" style="margin:0">Counter sale: scan or search, take cash or bKash, hand the goods over. The sale is a normal order (source: POS) and stock goes out through the inventory service. Needs internet — there is no offline mode.</p>
        </div>
        <a class="btn btn-outline" href="{{ route('admin.orders.index') }}"><x-admin.lucide name="file" /> Orders</a>
    </div>

    @if ($notice)
        <div class="card" style="padding:12px 16px;border-color:var(--ok-line, #bbf7d0)">{{ $notice }}</div>
    @endif
    @if ($error)
        <div class="card" style="padding:12px 16px;color:var(--bad-ink)">{{ $error }}</div>
    @endif

    @if ($completedOrderId)
        <section class="card" style="padding:16px 20px;display:flex;flex-wrap:wrap;gap:12px;align-items:center">
            <div style="flex:1 1 260px">
                <p class="sub" style="margin:0">Sale complete</p>
                <p class="num" style="margin:0">{{ $completedOrderNumber }}</p>
                @if ($completedChange > 0)
                    <p class="help" style="margin:4px 0 0">Change given: {{ Money::format($completedChange) }}</p>
                @endif
            </div>
            <a class="btn btn-primary" href="{{ $receiptUrl }}" target="_blank" rel="noopener"><x-admin.lucide name="printer" /> Print 80mm receipt</a>
            <a class="btn btn-outline" href="{{ route('admin.orders.show', ['order' => $completedOrderNumber]) }}">View order</a>
            <button type="button" wire:click="dismissCompleted" class="btn btn-ghost">New sale</button>
        </section>
    @endif

    <div style="display:grid;grid-template-columns:minmax(0,1.5fr) minmax(320px,1fr);gap:20px;align-items:start">
        {{-- Left: scan, search, cart --}}
        <section class="card" style="padding:16px 20px;display:flex;flex-direction:column;gap:16px">
            <form wire:submit="scan" style="display:flex;gap:12px">
                <label class="field" style="flex:1">
                    <span>Scan barcode <span class="help">(scanner types the code — press Enter)</span></span>
                    <input class="input" type="text" wire:model="scan" placeholder="Scan or type a barcode / SKU" autofocus autocomplete="off">
                </label>
                <button type="submit" class="btn btn-outline" style="align-self:flex-end">Add</button>
            </form>
            <label class="field">
                <span>Search products <span class="help">(name or SKU)</span></span>
                <input class="input" type="text" wire:model.live.debounce.300ms="query" placeholder="Type at least 2 letters…" autocomplete="off">
            </label>

            @if ($results !== [])
                <div class="scroll-x"><table class="tbl" style="min-width:480px">
                    <tbody>
                        @foreach ($results as $row)
                            <tr wire:key="sr-{{ $row['product']->id }}-{{ $row['variant']?->id ?? 0 }}">
                                <td>
                                    <b>{{ $row['product']->name }}</b>
                                    @if ($row['variant'])<span class="help"> · {{ $row['variant']->title }}</span>@endif
                                    <div class="help">{{ $row['variant']?->sku ?? $row['product']->sku }}</div>
                                </td>
                                <td class="v" style="white-space:nowrap">{{ Money::format($row['variant']?->price ?? $row['product']->price) }}</td>
                                <td class="v" style="white-space:nowrap">{{ $row['variant'] ? $row['variant']->stock : ($row['product']->availableStock() ?? '—') }} in stock</td>
                                <td style="white-space:nowrap"><button type="button" wire:click="addItem({{ $row['product']->id }}, {{ $row['variant']?->id ?? 'null' }})" class="btn btn-outline">Add</button></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table></div>
            @endif

            <div class="scroll-x"><table class="tbl" style="min-width:480px">
                <thead><tr><th scope="col">Item</th><th scope="col" style="width:18%">Qty</th><th scope="col" style="width:16%">Price</th><th scope="col" style="width:16%">Total</th><th scope="col" style="width:8%"><span style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)">Remove</span></th></tr></thead>
                <tbody>
                    @forelse ($lines as $row)
                        <tr wire:key="cart-{{ $row['index'] }}">
                            <td><b>{{ $row['line']->product->name }}</b>@if ($row['line']->variant)<div class="help">{{ $row['line']->variant->title }}</div>@endif</td>
                            <td>
                                <div style="display:flex;gap:4px;align-items:center">
                                    <button type="button" wire:click="setQuantity({{ $row['index'] }}, {{ $row['line']->quantity - 1 }})" class="icon-btn icon-btn-sm" aria-label="One less">−</button>
                                    <span style="min-width:28px;text-align:center">{{ $row['line']->quantity }}</span>
                                    <button type="button" wire:click="setQuantity({{ $row['index'] }}, {{ $row['line']->quantity + 1 }})" class="icon-btn icon-btn-sm" aria-label="One more">+</button>
                                </div>
                            </td>
                            <td class="v" style="white-space:nowrap">{{ Money::format($row['line']->unitPrice) }}</td>
                            <td class="v" style="white-space:nowrap">{{ Money::format($row['line']->total()) }}</td>
                            <td><button type="button" wire:click="removeItem({{ $row['index'] }})" class="icon-btn icon-btn-sm" style="color:var(--bad-ink)" aria-label="Remove"><x-admin.lucide name="x" /></button></td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><div class="empty"><x-admin.lucide name="search" class="i i-lg" width="22" height="22" /><p>Cart is empty. Scan a barcode or search for a product.</p></div></td></tr>
                    @endforelse
                </tbody>
            </table></div>

            <div style="display:flex;gap:12px;flex-wrap:wrap">
                <button type="button" wire:click="holdSale" class="btn btn-outline" @if ($lines->isEmpty()) disabled @endif><x-admin.lucide name="pause" /> Hold sale</button>
                <button type="button" wire:click="clearSale" class="btn btn-ghost" @if ($lines->isEmpty()) disabled @endif>Clear</button>
            </div>
        </section>

        {{-- Right: customer, payment, totals --}}
        <section class="card" style="padding:16px 20px;display:flex;flex-direction:column;gap:16px">
            <div style="display:flex;flex-direction:column;gap:4px">
                <p class="sub" style="margin:0">Subtotal</p>
                <p class="num" style="margin:0">{{ Money::format($totals['subtotal']) }}</p>
                @if ($totals['discount'] > 0)<p class="help" style="margin:0">Offers: −{{ Money::format($totals['discount']) }}</p>@endif
            </div>

            <form wire:submit="complete" style="display:flex;flex-direction:column;gap:16px">
                <label class="field"><span>Customer name</span><input class="input" type="text" wire:model="name" maxlength="120">@error('name')<span class="err">{{ $message }}</span>@enderror</label>
                <label class="field"><span>Customer mobile <span class="help">(for the receipt and order record)</span></span><input class="input" type="tel" wire:model="phone" placeholder="01XXXXXXXXX" autocomplete="off">@error('phone')<span class="err">{{ $message }}</span>@enderror</label>

                @if ($canDiscount)
                    <label class="field"><span>Discount (৳) <span class="help">(optional)</span></span><input class="input" type="text" inputmode="decimal" wire:model="staffDiscount" placeholder="0">@error('staffDiscount')<span class="err">{{ $message }}</span>@enderror</label>
                @endif

                <fieldset style="border:0;padding:0;margin:0;display:flex;flex-direction:column;gap:8px">
                    <legend class="field"><span>Payment</span></legend>
                    <label style="display:flex;gap:8px;align-items:center"><input type="radio" wire:model.live="payMethod" value="cash"> Cash at the counter</label>
                    <label style="display:flex;gap:8px;align-items:center"><input type="radio" wire:model.live="payMethod" value="bkash"> bKash Send Money</label>
                </fieldset>

                @if ($payMethod === 'cash')
                    <label class="field"><span>Cash received (৳)</span><input class="input" type="text" inputmode="decimal" wire:model="tendered" placeholder="{{ number_format($totals['total'] / 100, 2) }}">@error('tendered')<span class="err">{{ $message }}</span>@enderror</label>
                    @if ($tendered !== '' && preg_match('/^\d{1,6}(\.\d{1,2})?$/', $tendered) && Money::toPoisha($tendered) >= $totals['total'])
                        <p class="help" style="margin:0">Change: <b>{{ Money::format(Money::toPoisha($tendered) - $totals['total']) }}</b></p>
                    @endif
                @else
                    <label class="field"><span>bKash TrxID <span class="help">(required)</span></span><input class="input" type="text" wire:model="trxId" placeholder="e.g. 9HX7…" autocomplete="off">@error('trxId')<span class="err">{{ $message }}</span>@enderror</label>
                    <label class="field"><span>Sender number <span class="help">(optional)</span></span><input class="input" type="tel" wire:model="senderNumber" placeholder="01XXXXXXXXX" autocomplete="off">@error('senderNumber')<span class="err">{{ $message }}</span>@enderror</label>
                @endif

                <div style="border-top:1px solid var(--line);padding-top:12px;display:flex;justify-content:space-between;align-items:baseline">
                    <b>Total to pay</b><b class="num">{{ Money::format($totals['total']) }}</b>
                </div>
                <p class="help" style="margin:0">No delivery charge — the customer takes the goods now. The order is marked paid and delivered.</p>
                <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" @if ($lines->isEmpty()) disabled @endif><x-admin.lucide name="check" /> Complete sale · {{ Money::format($totals['total']) }}</button>
            </form>
        </section>
    </div>

    {{-- Held sales + day-close --}}
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:20px;align-items:start">
        <section class="card" style="padding:16px 20px">
            <h2 class="h1" style="font-size:18px">Held sales</h2>
            @forelse ($holds as $hold)
                <div wire:key="hold-{{ $hold['id'] }}" style="display:flex;gap:12px;align-items:center;padding:10px 0;border-top:1px solid var(--line)">
                    <div style="flex:1;min-width:0"><b>{{ $hold['label'] }}</b><div class="help">Held {{ $hold['saved_at'] }}</div></div>
                    <button type="button" wire:click="resumeHold('{{ $hold['id'] }}')" class="btn btn-outline">Resume</button>
                    <button type="button" wire:click="deleteHold('{{ $hold['id'] }}')" class="icon-btn icon-btn-sm" style="color:var(--bad-ink)" aria-label="Discard held sale"><x-icon name="trash" class="i i-sm" /></button>
                </div>
            @empty
                <p class="help">No held sales. Hold pauses a sale so another customer can be served first.</p>
            @endforelse
        </section>

        <section class="card" style="padding:16px 20px">
            <h2 class="h1" style="font-size:18px">Today — day-close</h2>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(120px,1fr));gap:16px">
                <div><p class="sub">POS sales</p><p class="num">{{ $day['count'] }}</p></div>
                <div><p class="sub">Total sold</p><p class="num">{{ Money::format($day['total']) }}</p></div>
                <div><p class="sub">Cash in drawer</p><p class="num">{{ Money::format($day['cash']) }}</p></div>
                <div><p class="sub">bKash received</p><p class="num">{{ Money::format($day['bkash']) }}</p></div>
            </div>
            <p class="help">Cash in the drawer is today's cash sales total (cash taken minus change given). Count the drawer against this number at closing. Opening float is not tracked — start the day by counting the drawer.</p>
        </section>
    </div>
</div>
