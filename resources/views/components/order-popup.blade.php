{{--
    Recent-order popup (social proof), controlled from
    Admin → Settings → Storefront → Order notification popup.
    Real recent orders only; first name and district only, never phone or
    address. Cached for five minutes as plain arrays, no extra requests,
    no libraries: one small inline script loops the popups.
--}}
@php
    $mxPopupOn = (bool) settings('storefront.order_popup_enabled', true);
    $mxPopupInterval = max(6, min(30, (int) settings('storefront.order_popup_interval', 9)));
    $mxPopupProduct = (bool) settings('storefront.order_popup_show_product', true);
    $mxOrders = [];
    if ($mxPopupOn && ! config('fbecomsolutionit.setup')) {
        try {
            $mxOrders = cache()->remember('fbecomsolutionit.order_popup.v2', 300, function () {
                return \App\Domain\Orders\Models\Order::query()
                    ->whereNotIn('status', ['cancelled', 'duplicate', 'fraud', 'returned'])
                    ->where('placed_at', '>=', now()->subDays(30))
                    ->latest('placed_at')
                    ->limit(8)
                    ->with(['items' => fn ($q) => $q->select(['id', 'order_id', 'product_id', 'name'])->limit(1), 'items.product.primaryImage'])
                    ->get(['id', 'shipping_name', 'district_name', 'placed_at'])
                    ->map(fn ($o) => [
                        'name' => \Illuminate\Support\Str::of($o->shipping_name)->trim()->explode(' ')->first(),
                        'district' => $o->district_name,
                        'product' => $o->items->first()?->name,
                        'image' => $o->items->first()?->product?->primaryImage?->url('card'),
                        'at' => $o->placed_at?->timestamp,
                    ])->all();
            });
        } catch (\Throwable) {
            $mxOrders = [];
        }
    }
@endphp
@if ($mxPopupOn && count($mxOrders))
<div id="mx-order-popup" data-kb-hide role="status" aria-live="polite" hidden
     style="position:fixed;left:16px;bottom:92px;z-index:44;max-width:min(340px,calc(100vw - 32px));
            display:flex;gap:12px;align-items:center;padding:12px 38px 12px 12px;border-radius:20px;
            background:rgb(255 255 255 / .78);border:1px solid rgb(255 255 255 / .7);
            -webkit-backdrop-filter:blur(18px) saturate(165%);backdrop-filter:blur(18px) saturate(165%);
            box-shadow:0 18px 44px rgb(4 47 36 / .18),inset 0 1px 0 rgb(255 255 255 / .8);
            opacity:0;transform:translateY(-16px) scale(.96);
            transition:opacity .45s cubic-bezier(.22,1,.36,1),transform .55s cubic-bezier(.22,1,.36,1)">
    <span id="mx-pop-avatar" aria-hidden="true"
          style="position:relative;flex:none;width:42px;height:42px;border-radius:50%;display:grid;place-items:center;overflow:hidden;
                 background:linear-gradient(145deg,var(--accent),var(--brand));color:#fff;font-weight:700;font-size:16px;
                 box-shadow:0 8px 18px rgb(6 95 70 / .35)"><span id="mx-pop-initial"></span><img id="mx-pop-img" alt="" style="width:100%;height:100%;object-fit:cover;border-radius:50%;display:none"></span>
    <span style="min-width:0;font-size:13px;line-height:1.45;color:#1d2b24">
        <span id="mx-pop-text" style="display:block"></span>
        <span id="mx-pop-time" style="display:block;font-size:11.5px;color:#5f7267;margin-top:1px"></span>
    </span>
    <button type="button" id="mx-pop-close" aria-label="{{ __('Close') }}"
            style="position:absolute;top:6px;right:6px;width:26px;height:26px;border-radius:50%;border:0;
                   background:rgb(6 95 70 / .08);color:#33544a;font-size:15px;line-height:1;cursor:pointer">×</button>
</div>
<style>
    @media (min-width: 1024px) {
        /* Laptop/desktop: small and compact, bottom-left. */
        #mx-order-popup { bottom: 24px; left: 16px; max-width: 300px !important; padding: 10px 34px 10px 10px !important; gap: 10px !important; }
        #mx-order-popup #mx-pop-avatar { width: 36px !important; height: 36px !important; font-size: 14px !important; }
        #mx-order-popup > span:nth-of-type(2) { font-size: 12.5px !important; }
        #mx-pop-time { font-size: 11px !important; }
        #mx-pop-close { width: 24px !important; height: 24px !important; }
    }
    @media (max-width: 1023px) {
        /* Mobile: tiny, bottom-left corner, just above the mobile bottom nav
           (~52px tall + safe-area inset; 12px clearance). Right-side buttons
           (WhatsApp / chatbot / back-to-top) are on the opposite side. */
        #mx-order-popup { top: auto !important; bottom: calc(64px + env(safe-area-inset-bottom)) !important; left: 12px !important; right: auto !important; max-width: min(280px, calc(100vw - 24px)) !important; padding: 8px 30px 8px 8px !important; gap: 8px !important; }
        #mx-order-popup #mx-pop-avatar { width: 32px !important; height: 32px !important; font-size: 13px !important; }
        #mx-order-popup > span:nth-of-type(2) { font-size: 12px !important; }
        #mx-pop-time { font-size: 10.5px !important; }
        #mx-pop-close { width: 22px !important; height: 22px !important; }
    }
    @media (prefers-reduced-transparency: reduce) { #mx-order-popup { background: #fff; -webkit-backdrop-filter: none; backdrop-filter: none; } }
</style>
<script>
(function () {
    var box = document.getElementById('mx-order-popup');
    if (!box || sessionStorage.getItem('mx-order-popup-closed')) return;
    var orders = @js($mxOrders), showProduct = @js($mxPopupProduct);
    var interval = {{ $mxPopupInterval }} * 1000, i = 0, timer = null, paused = false;
    var avatar = document.getElementById('mx-pop-avatar');
    var text = document.getElementById('mx-pop-text');
    var time = document.getElementById('mx-pop-time');
    function ago(ts) {
        if (!ts) return '{{ __('Recent order') }}';
        var m = Math.max(1, Math.round((Date.now() / 1000 - ts) / 60));
        if (m < 60) return m + ' {{ __('minutes ago') }} · {{ __('Recent order') }}';
        var h = Math.round(m / 60);
        if (h < 24) return h + ' {{ __('hours ago') }} · {{ __('Recent order') }}';
        return Math.round(h / 24) + ' {{ __('days ago') }} · {{ __('Recent order') }}';
    }
    function show() {
        if (paused || document.hidden) { timer = setTimeout(show, 2000); return; }
        var o = orders[i % orders.length]; i++;
        var img = document.getElementById('mx-pop-img'); if (o.image) { img.src = o.image; img.style.display = 'block'; } else { img.style.display = 'none'; } document.getElementById('mx-pop-initial').textContent = o.image ? '' : (o.name || 'M').charAt(0).toUpperCase();
        text.textContent = '';
        var b = document.createElement('b'); b.textContent = o.name || '{{ __('A customer') }}';
        text.appendChild(b);
        text.appendChild(document.createTextNode(
            (o.district ? ' {{ __('from') }} ' + o.district : '') + ' {{ __('just ordered') }}' +
            (showProduct && o.product ? ' ' : '.')));
        if (showProduct && o.product) {
            var p = document.createElement('b'); p.textContent = o.product; text.appendChild(p);
            text.appendChild(document.createTextNode('.'));
        }
        time.textContent = ago(o.at);
        box.hidden = false;
        requestAnimationFrame(function () {
            box.style.opacity = '1'; box.style.transform = 'translateY(0) scale(1)';
        });
        timer = setTimeout(hide, 5500);
    }
    function hide() {
        box.style.opacity = '0'; box.style.transform = 'translateY(-12px) scale(.97)';
        timer = setTimeout(function () { box.hidden = true; timer = setTimeout(show, interval); }, 480);
    }
    box.addEventListener('mouseenter', function () { paused = true; });
    box.addEventListener('mouseleave', function () { paused = false; });
    document.getElementById('mx-pop-close').addEventListener('click', function () {
        sessionStorage.setItem('mx-order-popup-closed', '1');
        clearTimeout(timer); box.hidden = true;
    });
    timer = setTimeout(show, 4000);
})();
</script>
@endif
