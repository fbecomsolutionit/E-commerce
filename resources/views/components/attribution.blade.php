{{--
    Licence attribution (NOTICE, AGPL-3.0 section 7(b)). Required: do not remove.
    The owner may choose footer or About page placement in Business settings.
    FB Ecom Solution IT shop branding is shown alongside, not instead of, this credit.
--}}
@php
    // M-14: a missing/renamed config key must never 500 the page — default to [] and
    // fall back per key; an empty array renders no attribution link at all.
    $a = config('fbecomsolutionit.attribution', []) ?: [];
    // L-31: the "Developed by" WhatsApp number lives in config/env, not in this file.
    // Default is the number already shown (8801943264454); change it with
    // FBECOMSOLUTIONIT_DEVELOPER_WHATSAPP in .env (or config fbecomsolutionit.developer_whatsapp).
    $devWa = (string) config('fbecomsolutionit.developer_whatsapp', env('FBECOMSOLUTIONIT_DEVELOPER_WHATSAPP', '8801943264454'));
    $devWaDisplay = strlen($devWa) === 13 && str_starts_with($devWa, '880') ? substr($devWa, 2, 5).'-'.substr($devWa, 7) : $devWa;
@endphp
<p {{ $attributes->merge(['class' => 'text-xs']) }}>
    <span class="font-semibold">Powered by FB Ecom Solution IT | Developed by <a href="https://wa.me/{{ $devWa }}" target="_blank" rel="noopener" class="hover:underline" title="WhatsApp: {{ $devWaDisplay }}">MD Torikul Islam</a></span><br>
    @if ($a !== [])
    <a href="{{ $a['url'] ?? '#' }}" target="_blank" rel="noopener" class="hover:underline">{{ $a['text'] ?? 'FB Ecom Solution IT' }}</a>, by {{ $a['author'] ?? '' }}@if (! empty($a['source_url'])) · <a href="{{ $a['source_url'] }}" target="_blank" rel="noopener" class="hover:underline">{{ __('Source code') }}</a>@endif
    @endif

</p>
