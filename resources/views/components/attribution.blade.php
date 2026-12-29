{{--
    Licence attribution (NOTICE, AGPL-3.0 section 7(b)). Required: do not remove.
    The owner may choose footer or About page placement in Business settings.
    FB Ecom Solution IT shop branding is shown alongside, not instead of, this credit.
--}}
@php $a = config('fbecomsolutionit.attribution'); @endphp
<p {{ $attributes->merge(['class' => 'text-xs']) }}>
    <span class="font-semibold">Powered by FB Ecom Solution IT | Developed by <a href="https://wa.me/8801943264454" target="_blank" rel="noopener" class="hover:underline" title="WhatsApp: 01943-264454">MD Torikul Islam</a></span><br>
    <a href="{{ $a['url'] }}" target="_blank" rel="noopener" class="hover:underline">{{ $a['text'] }}</a>, by {{ $a['author'] }}@if (! empty($a['source_url'])) · <a href="{{ $a['source_url'] }}" target="_blank" rel="noopener" class="hover:underline">{{ __('Source code') }}</a>@endif

</p>
