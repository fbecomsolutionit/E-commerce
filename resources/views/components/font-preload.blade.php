{{--
    Only the fonts the top of the page needs are fetched early. The others load by themselves when a
    page really uses that weight or script (resources/css/fonts.css).
--}}
@php
    $early = app()->getLocale() === 'bn'
        ? ['resources/fonts/hind-siliguri-400-bengali.woff2', 'resources/fonts/open-sans-400-latin.woff2']
        : ['resources/fonts/open-sans-400-latin.woff2', 'resources/fonts/open-sans-600-latin.woff2'];
@endphp
@foreach ($early as $font)
<link rel="preload" as="font" type="font/woff2" href="{{ \Illuminate\Support\Facades\Vite::asset($font) }}" crossorigin>
@endforeach
