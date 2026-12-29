@php $title = __('Flash Sale'); @endphp
<x-layouts.store :title="$title" :canonical="route('flash-deals')">
    <div class="bg-[#f4f4f4] pb-14">
        <div class="mx-auto max-w-[1512px] px-4">
            <div class="flex flex-wrap items-center justify-between gap-2 py-4">
                <h1 class="text-[22px] font-medium text-[#232930] sm:text-[26px]">{{ __('Flash Sale') }}</h1>
                <nav aria-label="{{ __('Breadcrumb') }}" class="text-[13px] text-[#444]">
                    <ol class="flex flex-wrap items-center gap-1.5">
                        <li><a href="{{ route('home') }}" class="hover:text-accent">{{ __('Home') }}</a></li>
                        <li aria-hidden="true"><x-icon name="chevron-right" class="size-3" /></li>
                        <li aria-current="page" class="text-[#232930]">{{ __('Flash Sale') }}</li>
                    </ol>
                </nav>
            </div>

            @if ($deals->isEmpty())
                <div class="rounded-xl bg-white px-4 py-16 text-center shadow-sm">
                    <p class="text-lg font-semibold text-[#232930]">{{ __('No flash sale right now') }}</p>
                    <p class="mt-1 text-sm text-stone-500">{{ __('Check back soon — new deals start regularly.') }}</p>
                    <a href="{{ route('shop') }}" class="mt-4 inline-block rounded-md bg-accent px-4 py-2 text-sm font-semibold text-white">{{ __('Browse all products') }}</a>
                </div>
            @else
                <div @if ($endsAt) x-data="{ end: {{ $endsAt->getTimestamp() * 1000 }}, h: 0, m: 0, s: 0,
                    tick() { const t = Math.max(0, this.end - Date.now()) / 1000; this.h = Math.floor(t / 3600); this.m = Math.floor(t % 3600 / 60); this.s = Math.floor(t % 60); } }"
                    x-init="tick(); setInterval(() => tick(), 1000)" @endif>
                    <p class="mb-4 text-sm text-stone-600">
                        {{ __('Limited-time prices — when the time runs out, the normal price returns.') }}
                        @if ($endsAt)
                            <span class="font-semibold tabular-nums text-red-600" role="timer">{{ __('First deal ends in') }} <span x-text="String(h).padStart(2, '0') + ':' + String(m).padStart(2, '0') + ':' + String(s).padStart(2, '0')">--:--:--</span></span>
                        @endif
                    </p>
                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                        @foreach ($deals as $deal)
                            @if ($deal->product)
                                <x-product-card :product="$deal->product" :flash-sale="$deal" />
                            @endif
                        @endforeach
                    </div>
                </div>
            @endif

            @if ($soldOut->isNotEmpty())
                <h2 class="mt-10 mb-4 text-lg font-bold text-[#232930]">{{ __('Just sold out') }}</h2>
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                    @foreach ($soldOut as $deal)
                        @if ($deal->product)
                            <x-product-card :product="$deal->product" :flash-sale="$deal" />
                        @endif
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</x-layouts.store>
