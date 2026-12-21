@php
    // A page drawn from the owner's own design file. How it is kept from harming the shop:
    //  - The design is two pieces, before and after the order form. Each sits in its own shadow root, so
    //    its CSS cannot reach the header, the order form or anything else on the page.
    //  - The shop's real order form stands between the two pieces as an ordinary part of the page. It is
    //    not inside the design, so the design cannot cover it, restyle it or pass anything down to it.
    //  - The "guard" rules pin each piece in place (no fixed or shifted box, no negative margin, always
    //    "contain"), so nothing the design draws can leave its own box. They sit in a cascade layer with
    //    a name made new for every visit and are marked important: important rules in a layer always beat
    //    important rules outside one, and the design cannot add to a layer whose name it cannot know.
    //  - The design has no scripts and loads nothing from other sites (removed when the file was checked).
    use App\Domain\Landing\Design\DesignCss;
    use App\Domain\Landing\Design\DesignRenderer;
    [$before, $after] = DesignRenderer::parts($design, $page, $showSlots);
    // Cleaned again on the way out, in case the saved text was not written by the check.
    $designCss = DesignCss::clean((string) $design->css)[0];
    $guard = 'g'.bin2hex(random_bytes(8));
@endphp
@foreach ([$before, $after] as $n => $piece)
    @if ($n === 1)
        @include('landing.sections.order_form', ['section' => new App\Domain\Landing\Models\LandingPageSection(['data' => []]), 'page' => $page, 'buttonText' => $buttonText, 'hasBg' => false, 'dark' => false, 'builder' => false, 'mock' => false])
    @endif
    @continue(trim($piece) === '')
    <div data-lp-design>
        <template shadowrootmode="open">
            <style>
                @layer {{ $guard }} {
                    :host {
                        display: block !important; position: static !important; float: none !important; inset: auto !important;
                        margin: 0 !important; transform: none !important; translate: none !important; scale: none !important; rotate: none !important;
                        z-index: auto !important; contain: layout paint !important; visibility: visible !important; opacity: 1 !important;
                        filter: none !important; backdrop-filter: none !important; clip-path: none !important; mask: none !important; zoom: 1 !important;
                        width: auto !important; min-width: 0 !important; max-width: none !important;
                        height: auto !important; min-height: 0 !important; max-height: none !important;
                        pointer-events: auto !important; mix-blend-mode: normal !important; view-transition-name: none !important;
                    }
                }
                *, *::before, *::after { box-sizing: border-box; }
                .hs-body { color: #1c1917; font-size: 16px; line-height: 1.6; overflow-wrap: anywhere; overflow-x: clip; }
                img { max-width: 100%; display: block; }
                .hs-slider { display: flex; gap: 12px; overflow-x: auto; scroll-snap-type: x mandatory; scrollbar-width: none; }
                .hs-slider::-webkit-scrollbar { display: none; }
                .hs-slider > img { flex: 0 0 86%; width: 86%; scroll-snap-align: center; border-radius: 14px; }
                .hs-slider > .hs-slot-empty { flex: 1 1 auto; }
                .hs-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
                .hs-grid > img { width: 100%; border-radius: 12px; }
                .hs-grid > .hs-slot-empty { grid-column: 1 / -1; aspect-ratio: auto !important; min-height: 140px; }
                @media (min-width: 700px) {
                    .hs-slider > img { flex-basis: 46%; width: 46%; }
                    .hs-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); }
                }
                .hs-video { position: relative; aspect-ratio: 16 / 9; border-radius: 14px; overflow: hidden; background: #000; }
                .hs-video iframe { position: absolute; inset: 0; width: 100%; height: 100%; border: 0; }
                .hs-slot-empty { display: grid; place-items: center; width: 100%; padding: 12px; text-align: center; border: 2px dashed #a8a29e; border-radius: 12px; background: #f5f5f4; color: #57534e; font: 600 13px/1.4 system-ui, sans-serif; }
                @media (prefers-reduced-motion: no-preference) {
                    .hs-anim [data-animate] { opacity: 0; transition: opacity .7s ease, transform .7s ease; }
                    .hs-anim [data-animate='up'] { transform: translateY(28px); }
                    .hs-anim [data-animate='zoom'] { transform: scale(.94); }
                    .hs-anim [data-animate='left'] { transform: translateX(-40px); }
                    .hs-anim [data-animate='right'] { transform: translateX(40px); }
                    .hs-anim [data-animate].hs-in { opacity: 1; transform: none; }
                }
            </style>
            @if ($designCss !== '')<style>{!! $designCss !!}</style>@endif
            <div class="hs-body">{!! $piece !!}</div>
        </template>
    </div>
    {{-- Browsers without declarative shadow DOM: attach the same content by script (same isolation). --}}
    <script>(function (h) { var t = h && !h.shadowRoot && h.querySelector(':scope > template[shadowrootmode]'); if (t) { h.attachShadow({ mode: 'open' }).appendChild(t.content); t.remove(); } })(document.currentScript.previousElementSibling);</script>
@endforeach
@if (trim($after) === '' && trim($before) === '')
    @include('landing.sections.order_form', ['section' => new App\Domain\Landing\Models\LandingPageSection(['data' => []]), 'page' => $page, 'buttonText' => $buttonText, 'hasBg' => false, 'dark' => false, 'builder' => false, 'mock' => false])
@endif
{{-- The shop's own script for the design: appear-on-scroll, slideshows that move, links to places on the page. --}}
<script>
    (() => {
        const roots = [...document.querySelectorAll('[data-lp-design]')].map((h) => h.shadowRoot).filter(Boolean);
        const still = matchMedia('(prefers-reduced-motion: reduce)').matches;
        roots.forEach((root) => {
            const body = root.querySelector('.hs-body');
            if (!body) return;
            if ('IntersectionObserver' in window) {
                body.classList.add('hs-anim');
                const seen = new IntersectionObserver((entries) => entries.forEach((e) => {
                    if (e.isIntersecting) { e.target.classList.add('hs-in'); seen.unobserve(e.target); }
                }), { threshold: 0.12 });
                root.querySelectorAll('[data-animate]').forEach((el) => seen.observe(el));
            }
            if (!still) {
                root.querySelectorAll('.hs-slider').forEach((s) => {
                    const timer = setInterval(() => {
                        const end = s.scrollLeft + s.clientWidth >= s.scrollWidth - 4;
                        s.scrollTo({ left: end ? 0 : s.scrollLeft + s.clientWidth * 0.9, behavior: 'smooth' });
                    }, 4000);
                    ['pointerdown', 'touchstart', 'wheel'].forEach((ev) => s.addEventListener(ev, () => clearInterval(timer), { passive: true, once: true }));
                });
            }
            root.addEventListener('click', (e) => {
                const a = e.target.closest && e.target.closest('a[href^="#"]');
                if (!a) return;
                e.preventDefault();
                const id = a.getAttribute('href').slice(1);
                if (!/^[A-Za-z0-9_-]+$/.test(id)) return;
                const target = id === 'order' ? document.getElementById('order') : roots.map((r) => r.getElementById(id)).find(Boolean);
                if (target) target.scrollIntoView({ behavior: 'smooth', block: 'start' });
            });
        });
        @if ($showSlots)
        // Staff preview inside the admin: report anything wider than the screen.
        if (parent !== window) {
            const report = () => {
                const width = document.documentElement.clientWidth;
                let wide = 0;
                roots.forEach((root) => root.querySelectorAll('.hs-body *').forEach((el) => {
                    // Not counted: slideshows (they scroll on purpose) and blocks still waiting to slide in.
                    if (el.closest('.hs-slider') || el.closest('[data-animate]:not(.hs-in)')) return;
                    const r = el.getBoundingClientRect();
                    if (r.width > 0 && (r.right > width + 2 || r.left < -2)) wide++;
                }));
                parent.postMessage({ lp: 'fit', wide, width }, location.origin);
            };
            window.addEventListener('load', () => setTimeout(report, 300));
        }
        @endif
    })();
</script>
