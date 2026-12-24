// Livewire 4 injects Alpine.js automatically. Small helpers live here.

/**
 * hsTrack(name, data, eventId) — send one shop event to every enabled platform with the SAME
 * event id the server uses (deduplication).
 * name: any event of the shop's list (App\Domain\Tracking\Tracking::EVENTS), which also gives the
 *       name each platform knows it by: cfg.events[name] = [Meta, GA4, TikTok], cfg.metaStandard.
 * data: { value, items: [{ id, name, price, quantity, variant }], order_id, search_term, category, method }
 */

window.hsTrack = function (name, data, eventId) {
    const cfg = window.HS_TRACKING;
    if (!cfg) return;
    data = data || {};
    const items = data.items || [];
    const currency = cfg.currency || 'BDT';

    const names = (cfg.events || {})[name];
    if (!names) return;
    const [metaName, gaName, ttBase] = names;
    const hasValue = data.value !== undefined && data.value !== null;

    if (cfg.meta && window.fbq && metaName) {
        const params = { content_type: 'product', content_ids: items.map((i) => i.id), contents: items.map((i) => ({ id: i.id, quantity: i.quantity, item_price: i.price })) };
        if (hasValue) { params.value = data.value; params.currency = currency; }
        if (name === 'Search') params.search_string = data.search_term;
        if (data.order_id) params.order_id = data.order_id;
        if (data.category || data.method) params.content_category = data.category || data.method;
        if (items.length === 1) params.content_name = items[0].name;
        if (items.length) params.num_items = items.reduce((n, i) => n + (i.quantity || 1), 0);
        if (!items.length) { delete params.content_type; delete params.content_ids; delete params.contents; }
        window.fbq((cfg.metaStandard || []).includes(metaName) ? 'track' : 'trackCustom', metaName, params, { eventID: eventId });
    }

    if (gaName) {
        const gaParams = { items: items.map((i, n) => ({ item_id: i.id, item_name: i.name, item_variant: i.variant, price: i.price, quantity: i.quantity, index: n, item_list_name: data.category })) };
        if (hasValue) { gaParams.value = data.value; gaParams.currency = currency; }
        if (!items.length) delete gaParams.items;
        if (name === 'Search') gaParams.search_term = data.search_term;
        if (data.category) gaParams.item_list_name = data.category;
        if (data.method) gaParams.method = data.method;
        if (data.order_id) gaParams.transaction_id = data.order_id;
        // A purchase the shop's server already reports to GA4 is not sent again from the browser.
        if (cfg.ga4 && window.gtag && (name !== 'Purchase' || cfg.ga4Purchase !== false)) window.gtag('event', gaName, gaParams);
        if (cfg.gtm && window.dataLayer) {
            window.dataLayer.push({ ecommerce: null });
            window.dataLayer.push({ event: gaName, event_id: eventId, ecommerce: gaParams });
        }
    }

    if (name === 'Purchase' && cfg.gads && window.gtag) {
        window.gtag('event', 'conversion', { send_to: cfg.gads, value: data.value, currency, transaction_id: data.order_id });
    }

    if (cfg.tiktok && window.ttq && ttBase) {
        const ttName = name === 'Purchase' ? cfg.ttPurchase : ttBase;
        const ttParams = { content_type: 'product', contents: items.map((i) => ({ content_id: i.id, content_name: i.name, quantity: i.quantity, price: i.price })) };
        if (hasValue) { ttParams.value = data.value; ttParams.currency = currency; }
        if (!items.length) { delete ttParams.content_type; delete ttParams.contents; }
        if (name === 'Search') ttParams.query = data.search_term;
        if (data.category || data.method) ttParams.description = data.category || data.method;
        window.ttq.track(ttName, ttParams, { event_id: eventId });
    }
};

// An event that begins in the browser: the shop's server names the product and its price, sends
// its own copy, and answers with the event to fire here (same id). body: { name, product, method, event_id }
window.hsShopEvent = (body, fireFirst = false) => {
    if (!window.HS_TRACKING) return;
    if (fireFirst) window.hsTrack(body.name, { method: body.method }, body.event_id);
    fetch('/shop-event', {
        method: 'POST',
        keepalive: true,
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' },
        body: JSON.stringify(body),
    }).then((r) => (r.ok ? r.json() : null)).then((d) => {
        if (!fireFirst && d && d.track) window.hsTrack(d.track.name, d.track.data, d.track.eventId);
    }).catch(() => {});
};

// "Contact": a shopper taps a call, WhatsApp or Messenger link in the shop (Meta standard event).
document.addEventListener('click', (e) => {
    const a = e.target.closest && e.target.closest('a[href]');
    if (!a || !window.HS_TRACKING || location.pathname.startsWith('/admin')) return;
    const href = a.getAttribute('href') || '';
    const via = href.startsWith('tel:') ? 'call' : /wa\.me|api\.whatsapp\.com|whatsapp:/.test(href) ? 'whatsapp' : /m\.me\/|messenger\.com/.test(href) ? 'messenger' : null;
    if (via) window.hsShopEvent({ name: 'Contact', method: via, event_id: 'contact.' + Date.now().toString(36) + Math.random().toString(36).slice(2, 8) }, true);
}, true);

// Events sent from Livewire components: $this->dispatch('hs-track', name: ..., data: ..., eventId: ...)
window.addEventListener('hs-track', (e) => {
    const d = e.detail || {};
    window.hsTrack(d.name, d.data, d.eventId);
});

// "Add To Cart" / "Buy now" on product cards (routes/web.php: cart.quick-add).
// The server decides price and stock; products with options answer with their page.
window.hsQuickAdd = async (productId, buyNow = false) => {
    const token = document.querySelector('meta[name="csrf-token"]')?.content;
    try {
        const res = await fetch('/cart/quick-add', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token },
            body: JSON.stringify({ product: productId, buy_now: buyNow }),
        });
        const data = await res.json().catch(() => ({}));
        if (data.track) window.hsTrack(data.track.name, data.track.data, data.track.eventId);
        if (data.count !== undefined) {
            window.dispatchEvent(new CustomEvent('cart-updated', { detail: { count: data.count, subtotal: data.subtotal_formatted } }));
        }
        if (data.redirect) {
            window.location.href = data.redirect;
            return;
        }
        window.dispatchEvent(new CustomEvent('hs-toast', { detail: { message: data.message || 'Error', error: !res.ok } }));
    } catch {
        window.dispatchEvent(new CustomEvent('hs-toast', { detail: { message: 'Network error', error: true } }));
    }
};

// Scroll-snap carousel used on the home page (components/carousel.blade.php).
// step 'page' moves a whole screen; 'item' moves one card (used for autoplaying rows).
window.hsCarousel = (autoplay = 0, step = 'page') => ({
    page: 0,
    pages: 1,
    timer: null,
    init() {
        this.$nextTick(() => this.update());
        window.addEventListener('resize', () => this.update());
        if (autoplay && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            this.timer = setInterval(() => this.next(), autoplay);
        }
    },
    update() {
        const t = this.$refs.track;
        if (!t) return;
        this.pages = Math.max(1, Math.ceil((t.scrollWidth - 4) / (t.clientWidth || t.scrollWidth || 1)));
        this.page = Math.min(this.pages - 1, Math.round(t.scrollLeft / (t.clientWidth || 1)));
    },
    atEnd() {
        const t = this.$refs.track;
        return t.scrollLeft + t.clientWidth >= t.scrollWidth - 4;
    },
    next() {
        const t = this.$refs.track;
        if (step === 'item' && t.firstElementChild) {
            if (this.atEnd()) return t.scrollTo({ left: 0, behavior: 'smooth' });
            const gap = parseFloat(getComputedStyle(t).columnGap) || 0;
            return t.scrollBy({ left: t.firstElementChild.offsetWidth + gap, behavior: 'smooth' });
        }
        this.go(this.page + 1 >= this.pages ? 0 : this.page + 1);
    },
    prev() {
        const t = this.$refs.track;
        if (step === 'item' && t.firstElementChild) {
            const gap = parseFloat(getComputedStyle(t).columnGap) || 0;
            return t.scrollBy({ left: -(t.firstElementChild.offsetWidth + gap), behavior: 'smooth' });
        }
        this.go(this.page - 1);
    },
    go(i) {
        const t = this.$refs.track;
        this.page = (i + this.pages) % this.pages;
        t.scrollTo({ left: this.page * t.clientWidth, behavior: 'smooth' });
    },
    stop() {
        clearInterval(this.timer);
    },
});

// Wishlist kept in the visitor's browser (no account needed). Alpine store: $store.wishlist.
document.addEventListener('alpine:init', () => {
    const KEY = 'hs-wishlist';
    const read = () => { try { return (JSON.parse(localStorage.getItem(KEY)) || []).filter(Number.isInteger).slice(0, 60); } catch { return []; } };
    // Signed-in shoppers: the list is also saved on the server (follows them to other devices).
    const signedIn = document.querySelector('meta[name="hs-customer"]')?.content === '1';
    const sync = (ids, merge = false) => {
        if (!signedIn) return Promise.resolve(null);
        return fetch('/wishlist/sync', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' },
            body: JSON.stringify({ ids, merge }),
        }).then((r) => (r.ok ? r.json() : null)).catch(() => null);
    };
    window.Alpine.store('wishlist', {
        ids: read(),
        init() {
            sync(this.ids, true).then((data) => {
                if (data && Array.isArray(data.ids)) { this.ids = data.ids; localStorage.setItem(KEY, JSON.stringify(this.ids)); }
            });
        },
        has(id) { return this.ids.includes(id); },
        toggle(id) {
            if (!this.has(id)) window.hsShopEvent({ name: 'AddToWishlist', product: id });
            this.ids = this.has(id) ? this.ids.filter((x) => x !== id) : [id, ...this.ids].slice(0, 60);
            localStorage.setItem(KEY, JSON.stringify(this.ids));
            sync(this.ids);
        },
    });
});

// Live search: results drop down under the search box while the shopper types.
window.hsLiveSearch = (initial = '') => ({
    q: initial,
    items: [],
    open: false,
    loading: false,
    active: -1,
    timer: null,
    ctrl: null,
    type() {
        clearTimeout(this.timer);
        this.active = -1;
        const q = this.q.trim();
        if (q.length < 2) { this.items = []; this.open = false; return; }
        this.timer = setTimeout(() => this.fetch(q), 220);
    },
    async fetch(q) {
        this.ctrl?.abort();
        this.ctrl = new AbortController();
        this.loading = true;
        this.open = true;
        try {
            const r = await fetch('/search/suggest?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' }, signal: this.ctrl.signal });
            if (r.ok && this.q.trim() === q) this.items = (await r.json()).items || [];
        } catch { /* aborted or offline: keep what is shown */ }
        this.loading = false;
    },
    move(step) {
        if (!this.open || !this.items.length) return;
        this.active = (this.active + step + this.items.length) % this.items.length;
    },
    submit(e) {
        if (this.open && this.active >= 0 && this.items[this.active]) {
            e.preventDefault();
            window.location.href = this.items[this.active].url;
        }
    },
    get allUrl() {
        return '/search?q=' + encodeURIComponent(this.q.trim());
    },
});

// Admin select menus (x-admin.select-menu, order status): the menu lines up with the button's
// right edge, or its left edge when that would push it off the screen (e.g. phones);
// arrow keys move between rows.
window.hsSelMenu = (extra = {}) => ({
    open: false,
    left: false,
    toggle() {
        this.open = !this.open;
        if (!this.open) return;
        this.$nextTick(() => {
            const btn = this.$refs.btn.getBoundingClientRect();
            this.left = btn.right - this.$refs.menu.offsetWidth < 8;
            (this.$refs.menu.querySelector('[aria-selected=true]') || this.$refs.menu.querySelector('[role=option],[role=menuitem]'))?.focus();
        });
    },
    go(step) {
        const rows = [...this.$refs.menu.querySelectorAll('[role=option],[role=menuitem]')];
        const i = rows.indexOf(document.activeElement);
        rows[(i + step + rows.length) % rows.length]?.focus();
    },
    ...extra,
});

// Admin top bar order search: the 3 newest matches drop down while staff type,
// with "See all N results" when more match (route admin.orders.search).
window.hsOrderSearch = (url, allUrl, initial = '') => ({
    q: initial,
    items: [],
    total: 0,
    open: false,
    loading: false,
    active: -1,
    timer: null,
    ctrl: null,
    type() {
        clearTimeout(this.timer);
        this.active = -1;
        const q = this.q.trim();
        if (q.length < 2) { this.items = []; this.total = 0; this.open = false; return; }
        this.timer = setTimeout(() => this.fetch(q), 250);
    },
    async fetch(q) {
        this.ctrl?.abort();
        this.ctrl = new AbortController();
        this.loading = true;
        this.open = true;
        try {
            const r = await fetch(url + '?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' }, signal: this.ctrl.signal });
            if (r.ok && this.q.trim() === q) {
                const data = await r.json();
                this.items = data.items || [];
                this.total = data.total || 0;
            }
        } catch { /* aborted or offline: keep what is shown */ }
        this.loading = false;
    },
    move(step) {
        if (!this.open || !this.items.length) return;
        this.active = (this.active + step + this.items.length) % this.items.length;
    },
    submit(e) {
        if (this.open && this.active >= 0 && this.items[this.active]) {
            e.preventDefault();
            window.location.href = this.items[this.active].url;
        }
    },
    get allHref() {
        return allUrl + '?search=' + encodeURIComponent(this.q.trim());
    },
});

// Admin shell (layouts/admin.blade.php): phone/tablet menu, collapsed sidebar
// and light/dark theme, remembered in this browser only.
window.hsAdminShell = () => ({
    nav: false,
    col: localStorage.getItem('hs-side-col') === '1',
    dark: document.documentElement.classList.contains('dark'),
    // The menu scrolls on its own. Keep its place from page to page (wire:navigate
    // or a full reload), on every device: the phone/tablet drawer and the rail or
    // full sidebar each remember their own spot for this browser tab.
    // The item you click is put back at the same height on screen on the next
    // page, even when a fold-out group (Settings…) opened or closed and the menu
    // changed length; otherwise the saved scroll spot is used.
    init() {
        const side = this.$root.querySelector('.shell > .side');
        if (!side) return;
        const key = () => 'hs-side-scroll-' + (this.nav ? 'drawer' : 'side');
        const offsetOf = (el) => el.getBoundingClientRect().top - side.getBoundingClientRect().top;
        // Not saved while the place is being put back (the menu may still be
        // shorter then, e.g. the Settings drawer not yet open, and the browser
        // would cut the spot down and overwrite the good one).
        let restoring = true;
        const restore = () => {
            restoring = true;
            const y = parseInt(sessionStorage.getItem(key()) ?? '', 10);
            if (!Number.isNaN(y)) side.scrollTop = y;
            let anchor = null;
            try { anchor = JSON.parse(sessionStorage.getItem(key() + '-link') || 'null'); } catch {}
            const clicked = anchor && [...side.querySelectorAll('a[href]')].find((a) => a.getAttribute('href') === anchor.href && a.offsetParent);
            if (clicked) side.scrollTop += offsetOf(clicked) - anchor.y;
            // The page's own menu item (the sub-item, if in a fold-out group) must be in view.
            const on = side.querySelector('.sub-nav [aria-current="page"]') || side.querySelector('[aria-current="page"]');
            if (on && on.offsetParent) {
                const r = offsetOf(on);
                if (r < 0 || r + on.offsetHeight > side.clientHeight) side.scrollTop += r - (side.clientHeight - on.offsetHeight) / 2;
            }
            requestAnimationFrame(() => requestAnimationFrame(() => { restoring = false; }));
        };
        // Put it back once the whole menu (with its open Settings drawer) is laid out.
        const later = () => this.$nextTick(() => requestAnimationFrame(restore));
        side.addEventListener('scroll', () => {
            if (restoring || !(side.offsetParent || this.nav)) return;
            sessionStorage.setItem(key(), String(Math.round(side.scrollTop)));
            sessionStorage.removeItem(key() + '-link'); // scrolled by hand: the scroll spot wins
        }, { passive: true });
        // Remember where on screen the clicked menu link was (capture: before the drawer closes).
        side.addEventListener('click', (e) => {
            const a = e.target.closest('a[href]');
            if (a && !a.target) sessionStorage.setItem(key() + '-link', JSON.stringify({ href: a.getAttribute('href'), y: Math.round(offsetOf(a)) }));
        }, true);
        // Drawer opened: put its place back as soon as it is shown (no visible jump).
        this.$watch('nav', (open) => { if (open) { restoring = true; this.$nextTick(restore); } });
        restore();
        later();
    },
    toggleCol() {
        this.col = !this.col;
        localStorage.setItem('hs-side-col', this.col ? '1' : '0');
    },
    toggleTheme() {
        this.dark = !this.dark;
        document.documentElement.classList.toggle('dark', this.dark);
        localStorage.setItem('hs-theme', this.dark ? 'dark' : 'light');
    },
});

// Drag-to-reorder list (admin), for mouse and touch: x-data="hsSortable('moveSection')" on the
// list, data-sort-row on each row, and on the row's handle:
// @pointerdown="start($event, i)" @pointermove="move($event)" @pointerup="drop()" @pointercancel="cancel()".
// On drop it calls the Livewire method (from, to); the server checks and applies the move.
window.hsSortable = (method) => ({
    from: null,
    to: null,
    rows() { return [...this.$root.querySelectorAll('[data-sort-row]')]; },
    start(e, i) {
        if (e.button !== undefined && e.button !== 0) return;
        e.preventDefault();
        this.from = i;
        this.to = i;
        e.currentTarget.setPointerCapture?.(e.pointerId);
        this.paint();
    },
    move(e) {
        if (this.from === null) return;
        // New place = how many other rows sit above the pointer.
        const others = this.rows().filter((_, k) => k !== this.from);
        this.to = others.filter((r) => { const b = r.getBoundingClientRect(); return b.top + b.height / 2 < e.clientY; }).length;
        // Scroll the page when dragging near its top or bottom edge.
        const edge = 60;
        if (e.clientY < edge) window.scrollBy(0, -12);
        else if (e.clientY > window.innerHeight - edge) window.scrollBy(0, 12);
        this.paint();
    },
    drop() {
        if (this.from === null) return;
        const [from, to] = [this.from, this.to];
        this.cancel();
        if (to !== null && to !== from) this.$wire.call(method, from, to);
    },
    cancel() { this.from = null; this.to = null; this.paint(); },
    // Show which row moves and where it will land.
    paint() {
        const rows = this.rows();
        rows.forEach((r) => r.classList.remove('is-dragging', 'drop-before', 'drop-after'));
        if (this.from === null || this.to === this.from) { if (this.from !== null) rows[this.from]?.classList.add('is-dragging'); return; }
        rows[this.from]?.classList.add('is-dragging');
        const others = rows.filter((_, k) => k !== this.from);
        if (this.to < others.length) others[this.to].classList.add('drop-before');
        else others[others.length - 1]?.classList.add('drop-after');
    },
});

// Landing page builder (admin/landing/edit): live preview of the real page beside the editor,
// blocks dragged in from the palette (HTML drag and drop; on phones blocks are tapped instead),
// and clicks in the preview that open the block. The server stores the unsaved edits for the
// preview (LandingDraft) and changes previewHash; the preview then reloads, keeping its scroll.
window.hsLandingBuilder = (src) => ({
    device: localStorage.getItem('hs-lp-device') === 'computer' ? 'computer' : 'phone',
    dragType: null,
    dropAt: null,
    scale: 1,
    frameH: 640,
    keepY: 0,
    init() {
        this.$wire.$watch('previewHash', () => this.reload());
        this.onMessage = (e) => {
            if (e.origin !== location.origin || !e.data) return;
            if (e.data.lp === 'select') this.$wire.selectSection(e.data.index);
            if (e.data.lp === 'ready') this.mark(false);
        };
        window.addEventListener('message', this.onMessage);
        this.$wire.on('lp-show', ({ index }) => this.mark(true, index));
        this.ro = new ResizeObserver(() => this.fit());
        this.ro.observe(this.$refs.frameBox);
        this.fit();
    },
    destroy() {
        window.removeEventListener('message', this.onMessage);
        this.ro?.disconnect();
    },
    frameWidth() { return this.device === 'phone' ? 390 : 1200; },
    fit() {
        const box = this.$refs.frameBox;
        if (!box) return;
        this.scale = Math.min(1, box.clientWidth / this.frameWidth());
        this.frameH = Math.round(box.clientHeight / this.scale);
    },
    setDevice(d) {
        this.device = d;
        localStorage.setItem('hs-lp-device', d);
        this.$nextTick(() => this.fit());
    },
    reload() {
        clearTimeout(this.timer);
        this.timer = setTimeout(() => {
            const f = this.$refs.frame;
            try { this.keepY = f.contentWindow.scrollY; } catch { this.keepY = 0; }
            f.src = src + (src.includes('?') ? '&' : '?') + 'v=' + Date.now();
        }, 200);
    },
    loaded() {
        try { if (this.keepY) this.$refs.frame.contentWindow.scrollTo(0, this.keepY); } catch { /* not ready */ }
        this.mark(false);
    },
    mark(scroll, index = null) {
        const i = index ?? this.$wire.openSection;
        if (i === null || i === undefined) return;
        this.$refs.frame?.contentWindow?.postMessage({ lp: 'show', index: i, scroll }, location.origin);
    },
    // Palette: drag a block onto the list of page blocks (or onto the preview).
    pick(e, type) {
        this.dragType = type;
        e.dataTransfer.effectAllowed = 'copy';
        e.dataTransfer.setData('text/plain', type);
    },
    over(e) {
        if (!this.dragType) return;
        e.preventDefault();
        const rows = [...e.currentTarget.querySelectorAll('[data-sort-row]')];
        this.dropAt = rows.filter((r) => { const b = r.getBoundingClientRect(); return b.top + b.height / 2 < e.clientY; }).length;
    },
    dropBlock(e, at = undefined) {
        if (!this.dragType) return;
        e.preventDefault();
        this.$wire.insertSection(this.dragType, at === undefined ? this.dropAt : at);
        this.endDrag();
    },
    endDrag() { this.dragType = null; this.dropAt = null; },
});

// Video upload for a landing block, in small pieces (Admin\LandingVideoController). On the
// last piece the server returns the stored path, which is put into the block's field.
window.hsVideoUpload = (path, url, token, chunk, max) => ({
    pct: null,
    err: '',
    async send(file) {
        this.err = '';
        if (!file) return;
        if (!/^video\/(mp4|webm)$/.test(file.type)) { this.err = 'Please choose an MP4 or WebM video.'; return; }
        if (file.size > max) { this.err = `The video is too large (at most ${Math.round(max / 1048576)} MB).`; return; }
        const id = [...crypto.getRandomValues(new Uint8Array(16))].map((b) => b.toString(16).padStart(2, '0')).join('');
        const total = Math.max(1, Math.ceil(file.size / chunk));
        this.pct = 0;
        for (let i = 0; i < total; i++) {
            const body = new FormData();
            body.append('upload_id', id);
            body.append('index', i);
            body.append('total', total);
            body.append('chunk', file.slice(i * chunk, (i + 1) * chunk), 'part');
            let data = {};
            let ok = false;
            try {
                const res = await fetch(url, { method: 'POST', body, credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': token, Accept: 'application/json' } });
                data = await res.json().catch(() => ({}));
                ok = res.ok;
            } catch { ok = false; }
            if (!ok) { this.err = data.message || 'The video could not be uploaded. Please check the internet and try again.'; this.pct = null; return; }
            this.pct = Math.round(((i + 1) * 100) / total);
            if (data.done) { this.$wire.set(path, data.path); this.pct = null; }
        }
    },
});

// A file customers get after paying (Admin\ProductFileController), sent in small pieces like the videos above.
window.hsFileUpload = (url, token, chunk, max) => ({
    pct: null,
    err: '',
    async send(file) {
        this.err = '';
        if (!file) return;
        if (file.size > max) { this.err = `The file is too large (at most ${Math.round(max / 1048576)} MB).`; return; }
        const id = [...crypto.getRandomValues(new Uint8Array(16))].map((b) => b.toString(16).padStart(2, '0')).join('');
        const total = Math.max(1, Math.ceil(file.size / chunk));
        this.pct = 0;
        for (let i = 0; i < total; i++) {
            const body = new FormData();
            Object.entries({ upload_id: id, index: i, total, name: file.name }).forEach(([k, v]) => body.append(k, v));
            body.append('chunk', file.slice(i * chunk, (i + 1) * chunk), 'part');
            let data = {};
            let ok = false;
            try {
                const res = await fetch(url, { method: 'POST', body, credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': token, Accept: 'application/json' } });
                data = await res.json().catch(() => ({}));
                ok = res.ok;
            } catch { ok = false; }
            if (!ok) { this.err = data.message || 'The file could not be uploaded. Please check the internet and try again.'; this.pct = null; return; }
            this.pct = Math.round(((i + 1) * 100) / total);
        }
        this.pct = null;
        this.$wire.$refresh();
    },
});

// Copy text to the clipboard from admin buttons: x-on:click="hsCopy('text', $el)".
window.hsCopy = async (text, el) => {
    try {
        await navigator.clipboard.writeText(text);
        window.dispatchEvent(new CustomEvent('hs-toast', { detail: { message: 'Copied' } }));
    } catch {
        window.prompt('Copy this:', text);
    }
    if (el) el.blur();
};

/*
 * Top bar bell: mark items read without reloading the page. The forms still work
 * without JavaScript (they post and come back). The server decides what is unread.
 */
window.hsBell = (initial) => ({
    open: false,
    unread: { ...initial },
    unreadCount() {
        return Object.values(this.unread).filter(Boolean).length;
    },
    async send(form) {
        const res = await fetch(form.action, {
            method: 'POST',
            body: new FormData(form),
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
        });
        if (!res.ok) {
            window.dispatchEvent(new CustomEvent('hs-toast', { detail: { message: 'Could not update. Please refresh the page.', error: true } }));
            return;
        }
        const data = await res.json();
        this.unread = { ...this.unread, ...data.unread };
        Object.keys(this.unread).forEach((k) => { if (!(k in data.unread)) this.unread[k] = false; });
        window.dispatchEvent(new CustomEvent('hs-attention-read', { detail: { unread: this.unread } }));
    },
    markAll(form) {
        return this.send(form);
    },
    mark(form, key) {
        this.unread[key] = false;
        return this.send(form);
    },
});

/*
 * Phones: when a text box is tapped, put it in the middle of the space above the keyboard
 * (like Instagram's sign-in). Same on every page: shop, checkout, account and admin.
 * It jumps straight there (no slow slide) as soon as the keyboard changes the visible area,
 * so every page moves at the same moment and speed. html.hs-kb is set while typing.
 */
(() => {
    const touch = window.matchMedia('(pointer: coarse)');
    const typing = (el) => el instanceof HTMLElement && (el.isContentEditable || el.matches('textarea, select, input:not([type=checkbox]):not([type=radio]):not([type=range]):not([type=file]):not([type=color]):not([type=submit]):not([type=button]):not([type=reset]):not([type=image]):not([type=hidden])'));
    const vv = window.visualViewport;

    const place = (el) => {
        if (!el.isConnected || document.activeElement !== el) return;
        const view = vv ? vv.height : window.innerHeight;
        const box = el.getBoundingClientRect();
        // Already in the middle (within a few pixels): leave it, so the page does not twitch.
        if (Math.abs(box.top + box.height / 2 - view / 2) < 12) return;
        el.scrollIntoView({ block: 'center', inline: 'nearest', behavior: 'instant' });
    };

    document.addEventListener('focusin', (e) => {
        if (!touch.matches || !typing(e.target)) return;
        document.documentElement.classList.add('hs-kb');
        // Keyboard already open (moving to the next box): place now. Otherwise the resize below places it.
        requestAnimationFrame(() => place(e.target));
    });

    document.addEventListener('focusout', () => {
        setTimeout(() => {
            if (!typing(document.activeElement)) document.documentElement.classList.remove('hs-kb');
        }, 50);
    });

    // The keyboard opening (or switching to emoji/numbers) changes the visible area: follow it straight away.
    vv?.addEventListener('resize', () => {
        const el = document.activeElement;
        if (touch.matches && typing(el)) requestAnimationFrame(() => place(el));
    });
})();

/*
 * Every photo upload in the project (admin and shop): a big phone photo is made smaller in the
 * browser before it is sent: at most 2560 px on the long side, WebP where the browser can make it
 * (JPEG otherwise; PNG kept for pictures with a transparent background). A 6 MB photo becomes a few
 * hundred KB, so uploads are quick on mobile data and always fit the server's limit. The server still
 * checks and re-encodes everything (App\Domain\Media\UploadRules, ImageProcessor).
 * Runs before Livewire sees the file. Add data-no-shrink to an input to send files untouched.
 */
(() => {
    const MAX_SIDE = 2560;
    const SMALL_ENOUGH = 1.2 * 1024 * 1024; // smaller files with small dimensions go as they are
    const TARGET = 1.8 * 1024 * 1024; // what is sent fits even a 2 MB hosting limit
    const PHOTO = /^image\/(jpeg|png|webp)$/;

    const load = (file) => new Promise((resolve, reject) => {
        const url = URL.createObjectURL(file);
        const img = new Image();
        img.onload = () => { URL.revokeObjectURL(url); resolve(img); };
        img.onerror = () => { URL.revokeObjectURL(url); reject(new Error('not an image')); };
        img.src = url;
    });

    const blob = (canvas, type, quality) => new Promise((resolve) => canvas.toBlob(resolve, type, quality));

    const shrink = async (file) => {
        if (!PHOTO.test(file.type)) return file; // not a photo: the server will refuse it with a clear message
        const img = await load(file);
        const scale = Math.min(1, MAX_SIDE / Math.max(img.naturalWidth, img.naturalHeight));
        if (scale === 1 && file.size <= SMALL_ENOUGH) return file;

        // Keep going smaller until it fits even a 2 MB hosting limit (very detailed photos).
        let out = null;
        let side = scale;
        for (const quality of [0.85, 0.78, 0.7, 0.62]) {
            const canvas = document.createElement('canvas');
            canvas.width = Math.round(img.naturalWidth * side);
            canvas.height = Math.round(img.naturalHeight * side);
            const ctx = canvas.getContext('2d');
            ctx.imageSmoothingQuality = 'high';
            ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
            out = await blob(canvas, 'image/webp', quality);
            if (!out || out.type !== 'image/webp') {
                // Older Safari cannot make WebP: JPEG for photos, PNG where transparency matters.
                out = file.type === 'image/png' ? await blob(canvas, 'image/png') : await blob(canvas, 'image/jpeg', quality);
            }
            if (!out || out.size <= TARGET) break;
            side *= 0.8;
        }
        if (!out || out.size >= file.size) return file; // never send a bigger file
        const ext = { 'image/webp': 'webp', 'image/jpeg': 'jpg', 'image/png': 'png' }[out.type];
        const name = (file.name.replace(/\.[^.]+$/, '') || 'photo') + '.' + ext;

        return new File([out], name, { type: out.type, lastModified: Date.now() });
    };

    document.addEventListener('change', async (e) => {
        const input = e.target;
        if (!(input instanceof HTMLInputElement) || input.type !== 'file' || !input.files?.length) return;
        if (input.dataset.noShrink !== undefined || input._hsShrunk) {
            input._hsShrunk = false;
            return;
        }
        if (typeof DataTransfer === 'undefined') return; // very old browser: send as is
        e.stopImmediatePropagation(); // Livewire uploads after the smaller copies are ready
        const files = [...input.files];
        const ready = await Promise.all(files.map((f) => shrink(f).catch(() => f)));
        const list = new DataTransfer();
        ready.forEach((f) => list.items.add(f));
        input.files = list.files;
        input._hsShrunk = true;
        input.dispatchEvent(new Event('change', { bubbles: true }));
    }, true);
})();

// Every <select> in the project (admin and shop) opens this menu instead of the
// browser's own list: as wide as the box (at least), lined up under it, chosen row
// ticked, kept on screen, with a search box for long lists. The <select> itself stays
// and keeps its value, so wire:model, x-model, onchange and form posts work unchanged.
// Opt out with data-native. Nothing is added inside Livewire components (the menu
// lives on <body>), so Livewire updates cannot break it.
(() => {
    const SEARCH_FROM = 10; // lists this long get a search box
    let menu = null; // { el, select, rows, active, input }

    const usable = (s) => s instanceof HTMLSelectElement && !s.multiple && !s.disabled && !s.hasAttribute('data-native') && (s.size || 0) <= 1;

    const close = (refocus = false) => {
        if (!menu) return;
        const { el, select } = menu;
        menu = null;
        el.remove();
        select.removeAttribute('aria-expanded');
        if (refocus) select.focus({ preventScroll: true });
    };

    const place = () => {
        if (!menu) return;
        const { el, select } = menu;
        const r = select.getBoundingClientRect();
        const vw = document.documentElement.clientWidth;
        const vh = window.innerHeight;
        el.style.minWidth = Math.min(r.width, vw - 16) + 'px';
        el.style.maxWidth = vw - 16 + 'px';
        const w = el.offsetWidth;
        // Line up with the box's left edge; if that runs off the right, line up with its right edge; never off screen.
        let left = r.left + w <= vw - 8 ? r.left : r.right - w;
        left = Math.max(8, Math.min(left, vw - 8 - w));
        const below = vh - r.bottom - 8;
        const above = r.top - 8;
        const up = below < Math.min(el.scrollHeight, 240) && above > below;
        el.style.maxHeight = Math.max(160, Math.min(360, (up ? above : below) - 6)) + 'px';
        el.style.left = left + 'px';
        el.style.top = (up ? Math.max(8, r.top - 6 - el.offsetHeight) : r.bottom + 6) + 'px';
    };

    const highlight = (i, scroll = true) => {
        if (!menu) return;
        const shown = menu.rows.filter((b) => !b.hidden && !b.disabled);
        if (!shown.length) { menu.active = -1; return; }
        i = (i + shown.length) % shown.length;
        menu.rows.forEach((b) => b.classList.remove('is-active'));
        shown[i].classList.add('is-active');
        menu.active = i;
        if (scroll) shown[i].scrollIntoView({ block: 'nearest' });
    };

    const pick = (value) => {
        if (!menu) return;
        const { select } = menu;
        close(true);
        if (select.value === value) return;
        select.value = value;
        select.dispatchEvent(new Event('input', { bubbles: true }));
        select.dispatchEvent(new Event('change', { bubbles: true }));
    };

    const open = (select) => {
        close();
        const el = document.createElement('div');
        el.className = 'hs-sel-pop';
        el.setAttribute('role', 'listbox');
        const label = select.getAttribute('aria-label') || (select.id && document.querySelector('label[for="' + CSS.escape(select.id) + '"]')?.textContent.trim()) || '';
        if (label) el.setAttribute('aria-label', label);

        const opts = [...select.options];
        let input = null;
        if (opts.length >= SEARCH_FROM) {
            input = document.createElement('input');
            input.type = 'search';
            input.className = 'hs-sel-search';
            input.placeholder = 'Search…';
            input.setAttribute('aria-label', 'Search ' + (label || 'options'));
            input.autocomplete = 'off';
            el.append(input);
        }
        const list = document.createElement('div');
        list.className = 'hs-sel-list';
        const rows = opts.map((o) => {
            const b = document.createElement('button');
            b.type = 'button';
            b.className = 'hs-sel-row';
            b.setAttribute('role', 'option');
            b.tabIndex = -1;
            b.dataset.value = o.value;
            b.disabled = o.disabled;
            const chosen = o.selected;
            b.setAttribute('aria-selected', chosen ? 'true' : 'false');
            if (chosen) b.classList.add('is-chosen');
            const t = document.createElement('span');
            t.textContent = o.textContent.trim() || ' ';
            b.append(t);
            if (chosen) b.insertAdjacentHTML('beforeend', '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>');
            b.addEventListener('click', () => pick(o.value));
            b.addEventListener('mousemove', () => {
                const shown = rows.filter((x) => !x.hidden && !x.disabled);
                const i = shown.indexOf(b);
                if (i >= 0 && i !== menu?.active) highlight(i, false);
            });
            list.append(b);
            return b;
        });
        const empty = document.createElement('p');
        empty.className = 'hs-sel-empty';
        empty.textContent = 'No match';
        empty.hidden = true;
        list.append(empty);
        el.append(list);

        // Inside the admin shell, follow its light/dark theme and font.
        document.body.append(el);
        select.setAttribute('aria-expanded', 'true');
        menu = { el, select, rows, active: -1, input };
        place();
        const chosenIdx = rows.filter((b) => !b.hidden && !b.disabled).findIndex((b) => b.classList.contains('is-chosen'));
        highlight(Math.max(0, chosenIdx));

        if (input) {
            input.addEventListener('input', () => {
                const q = input.value.trim().toLowerCase();
                rows.forEach((b) => { b.hidden = q !== '' && !b.textContent.toLowerCase().includes(q); });
                empty.hidden = rows.some((b) => !b.hidden);
                highlight(0);
                place();
            });
            // Phones: no keyboard pop-up unless they tap the search box.
            if (!matchMedia('(pointer: coarse)').matches) input.focus({ preventScroll: true });
        }
    };

    const keys = (e) => {
        if (!menu) return;
        if (e.key === 'ArrowDown') { e.preventDefault(); highlight(menu.active + 1); }
        else if (e.key === 'ArrowUp') { e.preventDefault(); highlight(menu.active - 1); }
        else if (e.key === 'Home') { e.preventDefault(); highlight(0); }
        else if (e.key === 'End') { e.preventDefault(); highlight(-1); }
        else if (e.key === 'Enter' || (e.key === ' ' && document.activeElement !== menu.input)) {
            e.preventDefault();
            const row = menu.rows.filter((b) => !b.hidden && !b.disabled)[menu.active];
            if (row) pick(row.dataset.value);
        } else if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); close(true); }
        else if (e.key === 'Tab') close();
        else if (!menu.input && e.key.length === 1) {
            // Type-to-jump on short lists.
            const shown = menu.rows.filter((b) => !b.hidden && !b.disabled);
            const k = e.key.toLowerCase();
            const from = menu.active + 1;
            const i = [...shown.slice(from), ...shown.slice(0, from)].findIndex((b) => b.textContent.trim().toLowerCase().startsWith(k));
            if (i >= 0) highlight((from + i) % shown.length);
        }
    };

    // Mouse / pen: stop the browser's list and open ours.
    document.addEventListener('mousedown', (e) => {
        const s = e.target.closest?.('select');
        if (menu && !menu.el.contains(e.target) && s !== menu.select) close();
        if (!usable(s) || e.button !== 0) return;
        e.preventDefault();
        s.focus({ preventScroll: true });
        menu?.select === s ? close() : open(s);
    }, true);

    // Touch: a tap (not a scroll) opens ours; stopping touchend also stops the phone's own picker.
    let touch = null;
    document.addEventListener('touchstart', (e) => {
        const s = e.target.closest?.('select');
        if (menu && !menu.el.contains(e.target) && s !== menu.select) close();
        touch = usable(s) ? { s, x: e.touches[0].clientX, y: e.touches[0].clientY } : null;
    }, { capture: true, passive: true });
    document.addEventListener('touchend', (e) => {
        if (!touch) return;
        const t = e.changedTouches[0];
        const { s, x, y } = touch;
        touch = null;
        if (Math.abs(t.clientX - x) > 10 || Math.abs(t.clientY - y) > 10) return;
        e.preventDefault();
        menu?.select === s ? close() : open(s);
    }, { capture: true, passive: false });

    // Keyboard on the box: Enter, Space, Alt+Down or F4 open the list.
    document.addEventListener('keydown', (e) => {
        if (menu) { keys(e); return; }
        const s = e.target;
        if (!usable(s)) return;
        if (e.key === 'Enter' || e.key === ' ' || e.key === 'F4' || (e.altKey && (e.key === 'ArrowDown' || e.key === 'ArrowUp'))) {
            e.preventDefault();
            open(s);
        }
    }, true);

    // Keep it under its box while the page scrolls or resizes; close when the box goes away.
    window.addEventListener('resize', place);
    document.addEventListener('scroll', (e) => {
        if (!menu || menu.el.contains(e.target)) return;
        if (!menu.select.isConnected) close(); else place();
    }, true);
    document.addEventListener('focusin', (e) => {
        if (menu && !menu.el.contains(e.target) && e.target !== menu.select) close();
    });
    document.addEventListener('livewire:navigating', () => close());
    document.addEventListener('livewire:init', () => {
        // A Livewire update can replace or disable the box under an open menu.
        window.Livewire?.hook('commit', ({ succeed }) => succeed(() => queueMicrotask(() => {
            if (menu && (!menu.select.isConnected || !usable(menu.select))) close();
        })));
    });
})();

// Keep every popover on screen (admin .pop menus: Filter, row "⋯" menus,
// notifications, account; any element with data-fit). They are pinned to one
// edge of their button in CSS; on a phone that edge can sit near the other side
// of the screen, so when one opens we measure it and slide it back inside the
// window with an 8px margin, narrowing it if the screen is smaller than it.
(() => {
    const M = 8;
    const SEL = '.pop, [data-fit]';
    const shown = (el) => el.getClientRects().length > 0 && getComputedStyle(el).display !== 'none';
    // The nearest parent that cuts its content off (a table that scrolls sideways, a card),
    // and on which sides: the page frame only cuts sideways, a table on all sides.
    const clipper = (el) => {
        for (let e = el.parentElement; e && e !== document.body; e = e.parentElement) {
            const cs = getComputedStyle(e);
            const x = cs.overflowX !== 'visible';
            const y = cs.overflowY !== 'visible';
            if (x || y) return { r: e.getBoundingClientRect(), x, y };
        }
        return null;
    };
    const KEEP = ['position', 'left', 'top', 'right', 'bottom', 'width', 'minWidth', 'maxWidth', 'maxHeight', 'overflowY', 'translate'];
    const fit = (el) => {
        // Put back the menu's own position before measuring it again.
        if (el._fit) Object.assign(el.style, el._fit);
        else el._fit = Object.fromEntries(KEEP.map((k) => [k, el.style[k]]));
        if (!shown(el)) return;
        const vw = document.documentElement.clientWidth;
        const vh = window.innerHeight;
        let r = el.getBoundingClientRect();
        if (r.width > vw - 2 * M) {
            el.style.maxWidth = (vw - 2 * M) + 'px';
            r = el.getBoundingClientRect();
        }
        // Too far left or right: line it up with the other edge of its button
        // (its positioned parent), and if that still does not fit, with the screen edge.
        const anchor = el.offsetParent?.getBoundingClientRect();
        let dx = 0;
        if (r.left < M) dx = Math.max(M, anchor ? anchor.left : M) - r.left;
        else if (r.right > vw - M) dx = Math.min(vw - M, anchor ? anchor.right : vw - M) - r.right;
        if (r.left + dx < M) dx = M - r.left;
        if (r.right + dx > vw - M) dx = vw - M - r.right;
        // Runs past the bottom of the window: if there is fair room below, make it shorter
        // (it scrolls); open it upwards only when below is cramped and above has more room.
        let up = false;
        let height = 0;
        if (anchor && r.top >= anchor.bottom - 1 && r.bottom > vh - M) {
            const below = vh - M - r.top;
            const above = anchor.top - 6 - M;
            if (below >= Math.min(r.height, 220) || below >= above) height = Math.max(120, below);
            else { up = true; if (r.height > above) height = above; }
        }
        if (height) {
            el.style.maxHeight = height + 'px';
            el.style.overflowY = 'auto';
            r = el.getBoundingClientRect();
        }
        // Inside a table or card that cuts off what sticks out of it?
        const c = clipper(el);
        const top = up ? Math.max(M, anchor.top - 6 - r.height) : r.top;
        const clipped = c && ((c.x && (r.left + dx < c.r.left - 1 || r.right + dx > c.r.right + 1))
            || (c.y && (top < c.r.top - 1 || top + r.height > c.r.bottom + 1)));
        if (!clipped && !up) {
            if (Math.abs(dx) >= 1) el.style.translate = Math.round(dx) + 'px 0';
            return;
        }
        // Float it above the page at the right spot, so nothing can cut it off.
        const left = r.left + dx;
        Object.assign(el.style, { position: 'fixed', left: left + 'px', top: top + 'px', right: 'auto', bottom: 'auto', width: r.width + 'px', minWidth: '0', translate: '' });
        const n = el.getBoundingClientRect(); // a moved parent shifts fixed boxes too
        if (Math.abs(n.left - left) >= 1 || Math.abs(n.top - top) >= 1) {
            el.style.left = (2 * left - n.left) + 'px';
            el.style.top = (2 * top - n.top) + 'px';
        }
    };
    const fitAll = () => document.querySelectorAll(SEL).forEach((el) => shown(el) && fit(el));
    let queued = false;
    let obs;
    const later = () => {
        if (queued) return;
        queued = true;
        requestAnimationFrame(() => {
            queued = false;
            fitAll();
            obs.takeRecords(); // our own style writes are not new changes
        });
    };
    obs = new MutationObserver((list) => {
        if (list.some((m) => m.target.matches?.(SEL) || (m.type === 'childList' && [...m.addedNodes].some((n) => n.matches?.(SEL) || n.querySelector?.(SEL))))) later();
    });
    obs.observe(document.documentElement, { subtree: true, childList: true, attributes: true, attributeFilter: ['style', 'class'] });
    window.addEventListener('resize', later);
    window.addEventListener('scroll', later, { capture: true, passive: true });
    window.hsFitPop = fit;
})();

// Shop visitor activity for the admin dashboard (Reports\StoreVisits): clicks and
// seconds the page was on screen, sent when the page is hidden or closed. Only on
// shop pages (they carry <meta name="hs-visit">); no personal data is sent.
(() => {
    const url = document.querySelector('meta[name="hs-visit"]')?.content;
    if (!url || !navigator.sendBeacon) return;
    let clicks = 0;
    let shownMs = 0;
    let since = document.visibilityState === 'visible' ? Date.now() : 0;
    document.addEventListener('click', () => { clicks++; }, { capture: true, passive: true });
    const send = () => {
        if (since) { shownMs += Date.now() - since; since = 0; }
        const s = Math.round(shownMs / 1000);
        if (!clicks && !s) return;
        const data = new FormData();
        data.append('c', String(clicks));
        data.append('s', String(s));
        if (navigator.sendBeacon(url, data)) { clicks = 0; shownMs = 0; }
    };
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'hidden') send();
        else since = Date.now();
    });
    window.addEventListener('pagehide', send);
})();

// Admin sticky page heads (e.g. the product form): the top bar's and the sticky head's heights as CSS
// variables (--hs-topbar-h, --hs-head-h), so a sticky head sits right under the top bar and sticky side
// columns right under the head, on every screen size (the top bar is taller on phones).
const hsStickyObserver = typeof ResizeObserver === 'undefined' ? null : new ResizeObserver(hsMeasureSticky);
function hsMeasureSticky() {
    const root = document.documentElement.style;
    const bar = document.querySelector('.hs .shell-main > .topbar');
    const head = document.querySelector('.hs .sticky-head');
    root.setProperty('--hs-topbar-h', (bar && getComputedStyle(bar).position === 'sticky' ? bar.offsetHeight : 0) + 'px');
    root.setProperty('--hs-head-h', (head ? head.offsetHeight : 0) + 'px');
}
function hsWatchSticky() {
    hsMeasureSticky();
    if (! hsStickyObserver) return;
    hsStickyObserver.disconnect();
    document.querySelectorAll('.hs .shell-main > .topbar, .hs .sticky-head').forEach((el) => hsStickyObserver.observe(el));
}
document.addEventListener('DOMContentLoaded', hsWatchSticky);
document.addEventListener('livewire:navigated', hsWatchSticky);
