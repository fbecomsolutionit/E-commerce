// Shop motion (styles: resources/css/motion.css). Runs only on shop pages (<meta name="hs-visit">) and
// never for visitors who prefer less motion. Content is never hidden unless this script is running,
// and nothing already on screen is hidden, so the first view appears at full speed.
const onShop = () => document.querySelector('meta[name="hs-visit"]');
const calm = window.matchMedia('(prefers-reduced-motion: reduce)');

function reveal() {
    if (!onShop() || calm.matches || typeof IntersectionObserver === 'undefined') return;
    const main = document.getElementById('content') || document.querySelector('main');
    if (!main) return;

    const show = new IntersectionObserver((entries) => {
        for (const e of entries) {
            if (!e.isIntersecting) continue;
            show.unobserve(e.target);
            e.target.classList.add('hs-in');
            // Leave no trace behind: hover effects and Livewire updates work on clean elements.
            e.target.addEventListener('animationend', () => {
                e.target.classList.remove('hs-reveal', 'hs-in');
                e.target.style.removeProperty('--hs-delay');
            }, { once: true });
        }
    }, { rootMargin: '0px 0px -6% 0px', threshold: 0.01 });

    const fold = window.innerHeight * 0.95;
    const cards = [...main.querySelectorAll('.hs-pcard')].filter((c) => !c.closest('.overflow-x-auto'));
    const blocks = [...main.querySelectorAll('section h2, section .overflow-x-auto, section figure')].filter((b) => !b.closest('.hs-pcard') && !b.parentElement.closest('.overflow-x-auto'));
    // Read all positions first, then write all classes (no layout thrashing).
    const below = [...cards, ...blocks]
        .map((el) => ({ el, box: el.getBoundingClientRect() }))
        .filter(({ box }) => box.height > 8 && box.top > fold);
    for (const { el, box } of below) {
        el.style.setProperty('--hs-delay', Math.round((box.left / window.innerWidth) * 180) + 'ms');
        el.classList.add('hs-reveal');
        show.observe(el);
    }
}

// "Add to cart": the product photo flies to the cart, then the counter bounces.
let lastPhoto = null;
document.addEventListener('click', (e) => {
    const button = e.target.closest?.('button');
    if (!button || !onShop()) return;
    const card = button.closest('.hs-pcard');
    lastPhoto = (card || document.getElementById('content'))?.querySelector('img') || null;
}, true);

const visible = (el) => el && el.offsetParent !== null && el.getBoundingClientRect().width > 0;

window.addEventListener('cart-updated', (e) => {
    if (!onShop() || calm.matches) return;
    const carts = [...document.querySelectorAll('[data-cart-icon]')].filter(visible);
    const bump = () => carts.forEach((c) => {
        const badge = c.querySelector('[data-cart-count]') || c;
        badge.classList.remove('hs-bump');
        void badge.offsetWidth;
        badge.classList.add('hs-bump');
    });
    const target = carts[0];
    const from = lastPhoto?.getBoundingClientRect();
    if (!target || !from || !e.detail?.count || from.bottom < 0 || from.top > window.innerHeight || !lastPhoto.animate) return bump();

    const to = target.getBoundingClientRect();
    const size = Math.min(from.width, 120);
    const fly = document.createElement('img');
    fly.src = lastPhoto.currentSrc || lastPhoto.src;
    fly.alt = '';
    fly.className = 'hs-fly';
    const left = from.left + (from.width - size) / 2;
    const top = from.top + (from.height - size) / 2;
    fly.style.cssText = `left:${left}px;top:${top}px;width:${size}px;height:${size}px`;
    document.body.append(fly);
    const x = to.left + to.width / 2 - (left + size / 2);
    const y = to.top + to.height / 2 - (top + size / 2);
    fly.animate([
        { transform: 'none', opacity: 1 },
        { transform: `translate(${x * 0.45}px, ${y * 0.45 - 60}px) scale(.7)`, opacity: 0.95, offset: 0.5 },
        { transform: `translate(${x}px, ${y}px) scale(.12)`, opacity: 0.3 },
    ], { duration: 650, easing: 'cubic-bezier(.5, 0, .3, 1)' }).finished.finally(() => { fly.remove(); bump(); });
    lastPhoto = null;
});

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', reveal);
else reveal();
