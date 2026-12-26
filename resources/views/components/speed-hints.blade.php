{{--
    Next page before the tap (Chrome, Edge, Samsung Internet): shop links are fetched when the shopper
    points at them, so the page opens at once. Pages that count something or belong to one person
    (checkout, orders, account, landing pages) are never fetched early. When the shop sends PageView and
    ViewContent from the server (Meta/TikTok), links are fetched only on the tap itself, so the ad
    platforms never hear about a page nobody opened.
--}}
@php
    use App\Domain\Tracking\Tracking;
    $serverEvents = Tracking::live() && (Tracking::serverEnabled('meta') || Tracking::serverEnabled('tiktok'));
    $never = ['/checkout*', '/cart*', '/order/*', '/pay/*', '/account*', '/landing/*', '/setup*', '/preview/*', '/search*', '/wishlist*'];
@endphp
<script type="speculationrules">{!! json_encode(['prefetch' => [[
    'source' => 'document',
    'where' => ['and' => [['href_matches' => '/*'], ['not' => ['href_matches' => $never]], ['not' => ['selector_matches' => '[rel~=nofollow],[target=_blank],[download],[wire\\:navigate]']]]],
    'eagerness' => $serverEvents ? 'conservative' : 'moderate',
]]], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
