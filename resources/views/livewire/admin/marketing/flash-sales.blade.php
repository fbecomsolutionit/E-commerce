@php use App\Domain\Support\Money; @endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end"><div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Flash sales</h1><p class="k">One product at one flash price, for a set time. The cart charges the flash price while the sale is live; when it ends or sells out, the normal price returns by itself.</p></div><div style="display:flex;gap:12px;flex-wrap:wrap"><button type="button" wire:click="create" class="btn btn-primary"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"></path></svg> New flash sale</button></div></div>

    <section class="card" style="overflow:hidden;">
        <div class="card-h">Flash sales <a href="{{ route('flash-deals') }}" target="_blank" rel="noopener" class="sp" style="font-weight:400">View the public page →</a></div>
        @if ($sales->isEmpty())
            <div class="empty"><x-icon name="fire" class="i-lg" /><p>No flash sales yet. Pick a product, set a lower price and a time window — it shows on the home page with a countdown.</p></div>
        @else
            <div class="scroll-x">
                <table class="tbl" style="min-width:760px">
                    <thead><tr><th scope="col" style="width:26%">Product</th><th scope="col" style="width:18%">Flash price</th><th scope="col" style="width:16%">Sold / cap</th><th scope="col" style="width:12%">Status</th><th scope="col" style="width:14%">Ends</th><th scope="col" style="width:14%"><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody>
                        @foreach ($sales as $sale)
                            @php
                                $state = $sale->state();
                                [$label, $chip] = ['active' => ['Active', 'c-active'], 'scheduled' => ['Scheduled', 'c-draft'], 'ended' => ['Ended', 'c-cancelled'], 'soldout' => ['Sold out', 'c-cancelled'], 'off' => ['Off', 'c-draft']][$state];
                            @endphp
                            <tr wire:key="flash-{{ $sale->id }}" @if ($flashSaleId === $sale->id) style="background: var(--active)" @endif>
                                <td><span class="v">{{ $sale->product?->name ?? 'Deleted product' }}</span></td>
                                <td><b>{{ Money::format($sale->flash_price) }}</b> <span class="k" style="text-decoration:line-through">{{ Money::format($sale->product?->price ?? 0) }}</span></td>
                                <td>
                                    @if ($sale->stock_cap !== null)
                                        {{ $sale->sold_count }} / {{ $sale->stock_cap }}
                                        <span class="k">({{ $sale->stock_cap > 0 ? (int) round($sale->sold_count / $sale->stock_cap * 100) : 0 }}%)</span>
                                    @else
                                        {{ $sale->sold_count }} sold · no cap
                                    @endif
                                </td>
                                <td><span class="chip {{ $chip }}">{{ $label }}</span></td>
                                <td>@if ($state === 'scheduled')Starts {{ $sale->starts_at->format('j M, g:i a') }}@elseif ($sale->ends_at){{ $sale->ends_at->format('j M, g:i a') }}@else No end date @endif</td>
                                <td style="white-space:nowrap"><div style="display:flex;align-items:center;justify-content:flex-end;gap:8px"><button type="button" wire:click="edit({{ $sale->id }})" class="btn btn-ghost btn-sm"><x-icon name="pencil" class="i-sm" /> Edit</button><button type="button" wire:click="toggle({{ $sale->id }})" class="btn btn-ghost btn-sm"><x-icon :name="$sale->is_active ? 'eye-slash' : 'eye'" class="i-sm" /> {{ $sale->is_active ? 'Turn off' : 'Turn on' }}</button></div></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($sales->hasPages())<div style="padding:12px 16px;border-top:1px solid var(--line)"><x-admin.list-pager :paginator="$sales" noun="flash sales" one="flash sale" /></div>@endif
        @endif
    </section>

    @if ($formOpen)
    <div class="modal-bg" wire:key="flash-modal" x-data x-on:keydown.escape.window="$wire.cancel()" role="dialog" aria-modal="true" aria-labelledby="flash-title">
        <form wire:submit="save" class="modal modal-lg">
            <div class="card-h"><span id="flash-title">{{ $flashSaleId ? 'Edit flash sale' : 'New flash sale' }}</span>
                <button type="button" wire:click="cancel" class="icon-btn icon-btn-sm sp" aria-label="Close"><x-icon name="x" class="i" /></button>
            </div>
            <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
                <label class="field">
                    <span>Product</span>
                    <select id="productId" wire:model="productId" class="input" @error('productId') aria-invalid="true" @enderror>
                        <option value="">Choose product…</option>
                        @foreach ($products as $p)<option value="{{ $p->id }}">{{ $p->name }} — {{ Money::format($p->price) }}</option>@endforeach
                    </select>
                    @error('productId')<span class="err">{{ $message }}</span>@enderror
                </label>
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">
                    <label class="field">
                        <span>Flash price (৳)</span>
                        <input id="flashPrice" class="input" type="text" inputmode="numeric" wire:model="flashPrice" placeholder="e.g. 799" @error('flashPrice') aria-invalid="true" @enderror>
                        @error('flashPrice')<span class="err">{{ $message }}</span>@enderror
                    </label>
                    <label class="field">
                        <span>Stock cap (optional)</span>
                        <input id="stockCap" class="input" type="number" min="1" wire:model="stockCap" placeholder="e.g. 20 — empty means no cap" @error('stockCap') aria-invalid="true" @enderror>
                        @error('stockCap')<span class="err">{{ $message }}</span>@enderror
                    </label>
                </div>
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">
                    <label class="field">
                        <span>Starts</span>
                        <input id="startsAt" class="input" type="datetime-local" wire:model="startsAt">
                        @error('startsAt')<span class="err">{{ $message }}</span>@enderror
                    </label>
                    <label class="field">
                        <span>Ends</span>
                        <input id="endsAt" class="input" type="datetime-local" wire:model="endsAt" @error('endsAt') aria-invalid="true" @enderror>
                        @error('endsAt')<span class="err">{{ $message }}</span>@enderror
                    </label>
                </div>
                <p class="help">Leave the dates empty to start now and never end. One live deal per product at a time. The flash price replaces the price of every variation of the product, and applies only while the whole cart quantity fits in the units left.</p>
                <div class="row">
                    <div style="min-width:0"><p class="v">Active</p><p class="help">Turn off to pause the sale without deleting it.</p></div>
                    <label class="swl"><input type="checkbox" wire:model="isActive" aria-label="Flash sale active"><span class="sw"></span></label>
                </div>
                <div style="display:flex;gap:8px;justify-content:flex-end">
                    <button type="button" wire:click="cancel" class="btn btn-ghost">Cancel</button>
                    <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="save">{{ $flashSaleId ? 'Save changes' : 'Save flash sale' }}</button>
                </div>
            </div>
        </form>
    </div>
    @endif
</div>
