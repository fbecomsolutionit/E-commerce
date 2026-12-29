{{-- Flash-sale badge for a product: flash price, countdown and stock bar.
     Expects $product; $flashSale may be passed when the caller already has it.
     Renders nothing when the product has no live (or just sold-out) deal. --}}
@php
    use App\Domain\Promotions\FlashSaleService;
    use App\Domain\Support\Money;
    $flashSale = $flashSale ?? FlashSaleService::displayForProduct($product->id);
@endphp
@if ($flashSale)
    @if ($flashSale->isLive())
        <div class="mt-2 rounded-md border border-red-200 bg-red-50 p-2.5" x-data="{ end: {{ $flashSale->ends_at ? $flashSale->ends_at->getTimestamp() * 1000 : 'null' }}, h: 0, m: 0, s: 0,
            tick() { if (!this.end) return; const t = Math.max(0, this.end - Date.now()) / 1000; this.h = Math.floor(t / 3600); this.m = Math.floor(t % 3600 / 60); this.s = Math.floor(t % 60); } }"
            x-init="tick(); if (end) setInterval(() => tick(), 1000)">
            <p class="flex flex-wrap items-baseline gap-x-2 text-[13px]">
                <span class="font-bold text-red-600">{{ __('Flash sale') }}: {{ Money::format($flashSale->flash_price) }}</span>
                <span class="text-[#aaa] line-through">{{ Money::format($product->price) }}</span>
            </p>
            @if ($flashSale->ends_at)
                <p class="mt-1 text-xs font-semibold tabular-nums text-red-600" role="timer">
                    {{ __('Ends in') }} <span x-text="String(h).padStart(2, '0') + ':' + String(m).padStart(2, '0') + ':' + String(s).padStart(2, '0')">--:--:--</span>
                </p>
            @endif
            @if ($flashSale->soldFraction() !== null)
                @php $pct = (int) round($flashSale->soldFraction() * 100); @endphp
                <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-red-100" role="progressbar" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100" aria-label="{{ __('Sold') }}">
                    <div class="h-full rounded-full bg-red-500" style="width: {{ $pct }}%"></div>
                </div>
                <p class="mt-1 text-[11px] text-stone-500">{{ __(':sold of :cap sold', ['sold' => $flashSale->sold_count, 'cap' => $flashSale->stock_cap]) }}</p>
            @endif
        </div>
    @else
        <p class="mt-2 rounded-md border border-stone-200 bg-stone-50 px-2.5 py-2 text-xs font-semibold text-stone-500">{{ __('Flash sale sold out') }}</p>
    @endif
@endif
