{{-- Home-page flash-sale strip: live deals with a countdown to the soonest end.
     Expects $flashSales (live deals, soonest-ending first). Renders nothing when empty. --}}
@if ($flashSales->isNotEmpty())
    @php
        $endsAt = $flashSales->filter(fn ($d) => $d->ends_at !== null)->min('ends_at');
    @endphp
    <section class="mx-auto max-w-7xl px-4 py-6" aria-label="{{ __('Flash sales') }}"
        @if ($endsAt) x-data="{ end: {{ $endsAt->getTimestamp() * 1000 }}, h: 0, m: 0, s: 0,
            tick() { const t = Math.max(0, this.end - Date.now()) / 1000; this.h = Math.floor(t / 3600); this.m = Math.floor(t % 3600 / 60); this.s = Math.floor(t % 60); } }"
            x-init="tick(); setInterval(() => tick(), 1000)" @endif>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h2 class="text-xl font-bold text-[#232930] sm:text-2xl">{{ __('Flash Sale') }}</h2>
                <p class="text-sm text-stone-500">{{ __('Limited-time prices — when the time runs out, the normal price returns.') }}</p>
            </div>
            <div class="flex items-center gap-3">
                @if ($endsAt)
                    <p class="text-sm font-semibold tabular-nums text-red-600" role="timer">
                        {{ __('Ends in') }} <span x-text="String(h).padStart(2, '0') + ':' + String(m).padStart(2, '0') + ':' + String(s).padStart(2, '0')">--:--:--</span>
                    </p>
                @endif
                <a href="{{ route('flash-deals') }}" class="text-sm font-semibold text-accent hover:underline">{{ __('See all flash deals') }} →</a>
            </div>
        </div>
        <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
            @foreach ($flashSales as $deal)
                @if ($deal->product)
                    <x-product-card :product="$deal->product" :flash-sale="$deal" />
                @endif
            @endforeach
        </div>
    </section>
@endif
