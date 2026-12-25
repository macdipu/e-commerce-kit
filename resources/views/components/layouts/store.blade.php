@props([
    'title' => null,
    // Whole <title> as given (home page: Settings → Website & domain → Search engines).
    'fullTitle' => null,
    'description' => null,
    'image' => null,
    'canonical' => null,
    'noindex' => false,
    'bottomBar' => null,
    // Checkout on phones: no footer and no floating cart; both come back from tablet size.
    'phoneMinimal' => false,
])
@php
    use App\Domain\Catalog\Models\Category;
    use Illuminate\Support\Facades\Storage;

    $siteName = settings('business.site_name', config('app.name'));
    $pageTitle = filled($fullTitle) ? $fullTitle : ($title ? $title.' | '.$siteName : $siteName);
    // Owner switched search engines off: every shop page asks not to be listed.
    $noindex = $noindex || ! settings('seo.allow_indexing', true);
    $metaDescription = Str::limit(strip_tags($description ?? (string) settings('business.tagline')), 160);
    $logo = settings('business.logo_path');
    $favicon = settings('business.favicon_path');
    $phone = settings('business.phone');
    $whatsapp = settings('business.whatsapp');
    // Cached as plain arrays (Laravel refuses to unserialize models from cache). Top level + one level of children.
    $navCategories = collect(cache()->remember(Category::NAV_CACHE_KEY, 600, fn () => Category::query()->active()->whereNull('parent_id')->ordered()->limit(12)
        ->with(['children' => fn ($q) => $q->where('is_active', true)->orderBy('position')->select(['id', 'parent_id', 'name', 'slug'])])
        ->get(['id', 'name', 'slug'])->map(fn ($c) => ['name' => $c->name, 'slug' => $c->slug, 'children' => $c->children->map(fn ($ch) => ['name' => $ch->name, 'slug' => $ch->slug])->all()])->all()))
        ->map(fn ($c) => (object) $c);
    $menu = \App\Domain\Content\ShopMenu::items($navCategories);
    $cartService = app(\App\Domain\Cart\CartService::class);
    $cartCount = $cartService->count();
    $cartTotal = \App\Domain\Support\Money::format($cartCount ? $cartService->subtotal() : 0);
    $currentCategory = request()->route('category')?->slug;
    $footerPages = \App\Domain\Content\Models\Page::footerLinks();
    $showSearch = (bool) settings('storefront.show_search', true);
    $waNumber = ($wa = \App\Domain\Support\Phone::normalize($whatsapp)) ? \App\Domain\Support\Phone::toE164Digits($wa) : null;
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover, interactive-widget=resizes-content">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="hs-visit" content="{{ route('visit.beat') }}">
    @if (auth('customer')->check())<meta name="hs-customer" content="1">@endif
    <title>{{ $pageTitle }}</title>
    <meta name="description" content="{{ $metaDescription }}">
    @if ($noindex)<meta name="robots" content="{{ settings('seo.allow_indexing', true) ? 'noindex, follow' : 'noindex, nofollow' }}">@endif
    <link rel="canonical" href="{{ $canonical ?? url()->current() }}">
    <meta property="og:site_name" content="{{ $siteName }}">
    <meta property="og:title" content="{{ $fullTitle ?: ($title ?? $siteName) }}">
    <meta property="og:description" content="{{ $metaDescription }}">
    <meta property="og:url" content="{{ $canonical ?? url()->current() }}">
    <meta property="og:type" content="{{ $attributes->get('og-type', 'website') }}">
    @if ($image)<meta property="og:image" content="{{ $image }}">@endif
    <meta name="twitter:card" content="summary_large_image">
    @if ($favicon)
        <link rel="icon" type="image/png" href="{{ Storage::disk('public')->url($favicon) }}">
    @else
        {{-- No favicon uploaded: the logo mark (accent square + first letter). --}}
        @php $mark = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" rx="14" fill="'.(preg_match('/^#[0-9a-fA-F]{6}$/', (string) settings('business.accent_color')) ? settings('business.accent_color') : '#f2852a').'"/><text x="32" y="45" font-family="Arial,sans-serif" font-size="38" font-weight="700" fill="#fff" text-anchor="middle">'.e(mb_strtoupper(mb_substr($siteName, 0, 1))).'</text></svg>'; @endphp
        <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,{{ rawurlencode($mark) }}">
    @endif
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
    <x-brand-style />
    <x-tracking.scripts />
    <script type="application/ld+json">{!! json_encode([
        "\x40context" => 'https://schema.org', // \x40 is the at sign (a bare at-context is a Blade directive)
        '@type' => 'Organization',
        'name' => settings('business.name'),
        'url' => url('/'),
        'logo' => $logo ? Storage::disk('public')->url($logo) : null,
        'telephone' => $phone,
        'sameAs' => array_values(array_filter([settings('business.facebook_url'), settings('business.instagram_url'), settings('business.youtube_url'), settings('business.tiktok_url')])),
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
    {{ $head ?? '' }}
    {{-- The owner's own CSS (Settings → Storefront → Custom CSS), last so it wins; "<" is removed, so it cannot leave this tag. Off with ?safe-mode=1. --}}
    @if (($customCss = \App\Domain\Content\CustomCss::forPage()) !== '')
        <style id="hs-custom-css">{!! $customCss !!}</style>
    @endif
    {{-- CSS of one page's own design (a product's "whole page CSS", D-060), after the shop's CSS. --}}
    @stack('page-css')
</head>
<body @class(["shop flex min-h-dvh flex-col bg-white text-ink", "max-lg:[&>footer]:pb-16" => ! $phoneMinimal])>
<a href="#content" class="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-50 focus:rounded focus:bg-white focus:px-3 focus:py-2">{{ __('Skip to content') }}</a>

{{-- Staff previewing unsaved storefront changes (Settings → Storefront → Preview); customers never see this. --}}
@if (\App\Domain\Content\StorefrontPreview::active())
    <div class="sticky top-0 z-[60] flex flex-wrap items-center justify-center gap-x-3 gap-y-1 bg-[#1d4ed8] px-3 py-2 text-center text-[13px] font-medium text-white" role="status" data-preview-bar>
        <span>{{ __('Preview: these changes are not saved yet. Only you can see them.') }}</span>
        {{-- Not inside the admin's preview window (closing that window is enough there). --}}
        <form method="POST" action="{{ route('storefront-preview.exit') }}" x-data x-show="window.self === window.top">@csrf<button type="submit" class="underline">{{ __('Exit preview') }}</button></form>
    </div>
@endif

{{-- Public demo: tell visitors the shop is sample data and where the admin is. --}}
@if (\App\Domain\Settings\PublicDemo::enabled())
    <div class="flex flex-wrap items-center justify-center gap-x-3 gap-y-1 bg-[#fef3c7] px-3 py-2 text-center text-[13px] text-[#78350f]" role="note" data-demo-bar>
        <span>{{ __('Demo shop: sample products, no real orders or payments. Please do not enter your real phone number or address.') }}</span>
        <a href="{{ route('login') }}" class="font-semibold underline">{{ __('Try the admin') }}</a>
    </div>
@endif

{{-- Restaurant: outside opening hours, and the table whose code was scanned. --}}
@if (! \App\Domain\Handover\OpeningHours::isOpen())
    <div class="bg-[#fef3c7] px-3 py-2 text-center text-[13px] font-medium text-[#78350f]" role="status" data-closed-bar>{{ \App\Domain\Handover\OpeningHours::closedMessage() }}</div>
@endif
@if ($atTable = \App\Domain\Handover\AtTable::current())
    <div class="flex flex-wrap items-center justify-center gap-x-3 bg-[#ecfdf5] px-3 py-2 text-center text-[13px] font-medium text-[#065f46]" role="status" data-table-bar>
        <span>{{ __('You are ordering at table :name.', ['name' => $atTable->name]) }}</span>
        <form method="POST" action="{{ route('table.leave') }}">@csrf<button type="submit" class="underline">{{ __('Not at the table?') }}</button></form>
    </div>
@endif

{{-- Announcement bar (Admin → Banners → Announcement bar). The link was checked when saved: /path or http(s) only. --}}
@if (settings('storefront.announcement_enabled', true) && ($announcement = settings('storefront.announcement')))
    @php $announcementLink = settings('storefront.announcement_link'); @endphp
    @if (is_string($announcementLink) && preg_match('#^(/(?!/)|https?://)#i', $announcementLink))
        <a href="{{ $announcementLink }}" class="block bg-brand px-4 py-2 text-center text-[13px] font-medium text-on-brand hover:underline">{{ $announcement }}</a>
    @else
        <div class="bg-brand px-4 py-2 text-center text-[13px] font-medium text-on-brand">{{ $announcement }}</div>
    @endif
@endif

<header @class(['shop-sign sticky z-40 lg:top-0', '-top-14' => $showSearch && ! $phoneMinimal, 'top-0' => ! $showSearch || $phoneMinimal]) x-data="{ drawer: false, search: false }" x-on:open-drawer.window="drawer = true" x-on:open-search.window="search = true; $nextTick(() => document.getElementById('q-mobile')?.focus())">
    {{-- Logo, search, account links and cart; the categories in a row below. It stays at the top while scrolling (phones: only the search box). --}}
    <div class="shop-awning" aria-hidden="true"></div>
    <div class="shop-wrap relative flex h-16 items-center gap-1 lg:h-[78px] lg:gap-6">
        <button type="button" class="shop-icon -ml-2.5 lg:hidden" x-on:click="drawer = true" aria-label="{{ __('Menu') }}">
            <x-icon name="menu" class="size-6" />
        </button>
        <a href="{{ route('home') }}" class="flex min-w-0 items-center" aria-label="{{ $siteName }} — {{ __('Home') }}">
            <x-logo />
        </a>

        @if ($showSearch)
        <form action="{{ route('search') }}" method="get" role="search" class="relative hidden min-w-0 flex-1 lg:block" x-data="hsLiveSearch(@js((string) request('q')))" x-on:submit="submit($event)" x-on:click.outside="open = false" x-on:keydown.escape="open = false">
            <label for="q-desktop" class="sr-only">{{ __('Search products') }}</label>
            <button type="submit" class="absolute top-1 right-1 inline-flex h-[42px] items-center gap-2 rounded-full bg-accent px-6 text-[15px] font-bold text-on-accent transition hover:brightness-95">
                <x-icon name="search" class="size-5" />{{ __('Search') }}
            </button>
            <input id="q-desktop" name="q" type="search" x-model="q" x-on:input="type()" x-on:focus="if (items.length) open = true" x-on:keydown.arrow-down.prevent="move(1)" x-on:keydown.arrow-up.prevent="move(-1)" autocomplete="off" role="combobox" :aria-expanded="open" placeholder="{{ __('Search products') }}"
                   class="h-[50px] w-full rounded-full border border-line bg-white pr-36 pl-5 text-[15px] text-ink placeholder:text-muted focus:border-ink focus:bg-white focus:outline-none">
            @include('storefront.partials.live-search-results')
        </form>
        @endif

        <nav class="ml-auto flex shrink-0 items-center" aria-label="{{ __('Shop links') }}">
            @if ($showSearch && $phoneMinimal)
            <button type="button" class="shop-icon lg:hidden" x-on:click="$dispatch('open-search')" aria-label="{{ __('Search') }}"><x-icon name="search" class="size-6" /></button>
            @endif
            <a href="{{ route('orders.track') }}" class="hidden h-11 items-center gap-2 rounded-full px-3 text-[15px] font-medium text-ink-2 transition hover:bg-wash hover:text-ink lg:flex">
                <x-icon name="truck" class="size-[22px]" />{{ __('Track Order') }}
            </a>
            <a href="{{ route('account') }}" class="hidden h-11 items-center gap-2 rounded-full px-3 text-[15px] font-medium text-ink-2 transition hover:bg-wash hover:text-ink lg:flex">
                <x-icon name="user" class="size-[22px]" />{{ auth('customer')->check() ? __('Account') : __('Sign In') }}
            </a>
            <a href="{{ route('wishlist') }}" x-data class="shop-icon hidden! lg:grid!" aria-label="{{ __('Wishlist') }}" title="{{ __('Wishlist') }}">
                <x-icon name="heart" class="size-[22px]" />
                <span x-show="$store.wishlist.ids.length" x-cloak x-text="$store.wishlist.ids.length" class="shop-dot"></span>
            </a>
            <div class="relative hidden lg:block" x-data="{ open: false }" x-on:click.outside="open = false" x-on:keydown.escape="open = false">
                <button type="button" class="shop-icon" x-on:click="open = !open" :aria-expanded="open" aria-label="{{ __('More') }}" title="{{ __('More') }}">
                    <x-icon name="question" class="size-[22px]" />
                </button>
                <div x-cloak x-show="open" x-transition.opacity.duration.150ms class="shop-menu absolute top-full right-0 z-50 mt-2 w-64 rounded-2xl border border-line bg-white p-2 text-[15px]">
                    @if ($phone)<a href="tel:{{ $phone }}" class="flex items-center gap-2.5 rounded-xl px-3 py-2.5 font-semibold text-ink hover:bg-wash"><x-icon name="phone" class="size-5" />{{ $phone }}</a>@endif
                    @if ($waNumber)<a href="https://wa.me/{{ $waNumber }}" target="_blank" rel="noopener" class="flex items-center gap-2.5 rounded-xl px-3 py-2.5 text-ink hover:bg-wash"><x-icon name="chat" class="size-5" />WhatsApp</a>@endif
                    @foreach (array_merge($footerPages['help'] ?? [], $footerPages['policies'] ?? []) as $link)
                        <a href="{{ route('pages.show', $link['slug']) }}" class="block rounded-xl px-3 py-2 text-ink-2 hover:bg-wash hover:text-ink">{{ $link['title'] }}</a>
                    @endforeach
                </div>
            </div>
            <a href="{{ route('cart') }}" x-data="{ count: {{ $cartCount }} }" x-on:cart-updated.window="count = $event.detail.count" x-on:click.prevent="$dispatch('open-cart')"
               class="shop-icon -mr-2.5" aria-label="{{ __('Cart') }}" title="{{ __('Cart') }}">
                <x-icon name="bag" class="size-6 lg:size-[22px]" />
                <span x-text="count" x-show="count > 0" @if (! $cartCount) x-cloak @endif class="shop-dot">{{ $cartCount }}</span>
            </a>
        </nav>
    </div>

    {{-- Categories (computers): everything in a panel under the header, then as many links as fit on one line. --}}
    <nav id="category-bar" aria-label="{{ __('Categories') }}" class="shop-wrap relative hidden items-center gap-1 pb-2 lg:flex" x-data="{ open: false }" x-on:click.outside="open = false" x-on:keydown.escape="open = false; $refs.all.focus()">
        <button type="button" x-ref="all" x-on:click="open = ! open" :aria-expanded="open" aria-expanded="false" aria-controls="category-panel" class="-ml-4 inline-flex h-11 shrink-0 items-center gap-2 rounded-full px-4 text-[15px] font-semibold text-ink transition hover:bg-wash">
            <x-icon name="grid" class="size-[18px]" />{{ __('All categories') }}
            <x-icon name="chevron-down" class="size-3.5 stroke-2 transition-transform" ::class="open && 'rotate-180'" />
        </button>
        <div id="category-panel" x-cloak x-show="open" x-transition.opacity.duration.150ms class="shop-menu absolute inset-x-0 top-full max-h-[calc(100dvh-140px)] overflow-y-auto rounded-b-3xl border border-line bg-white p-8">
            <ul class="grid grid-cols-4 gap-x-8 gap-y-7 xl:grid-cols-5">
                @foreach ($menu as $nav)
                    <li>
                        <a href="{{ $nav['url'] }}" @class(['text-[16px] font-semibold hover:underline', 'text-accent-ink' => $nav['slug'] && $currentCategory === $nav['slug'], 'text-ink' => ! ($nav['slug'] && $currentCategory === $nav['slug'])]) @if ($nav['slug'] && $currentCategory === $nav['slug']) aria-current="page" @endif>{{ $nav['name'] }}</a>
                        @if ($nav['children'])
                            <ul class="mt-2 space-y-1">
                                @foreach ($nav['children'] as $kid)
                                    <li><a href="{{ $kid['url'] }}" class="block py-1 text-[15px] text-ink-2 hover:text-ink hover:underline">{{ $kid['name'] }}</a></li>
                                @endforeach
                            </ul>
                        @endif
                    </li>
                @endforeach
            </ul>
        </div>
        <ul class="flex h-11 min-w-0 flex-1 flex-wrap items-center overflow-hidden">
            @foreach (array_slice($menu, 0, 9) as $nav)
                <li><a href="{{ $nav['url'] }}" class="block max-w-[190px] truncate rounded-full px-3.5 py-2.5 text-[15px] leading-6 font-medium text-ink transition hover:bg-wash">{{ $nav['name'] }}</a></li>
            @endforeach
        </ul>
    </nav>

    {{-- Phones: a search box that is always there; it opens the search panel below. --}}
    @if ($showSearch && ! $phoneMinimal)
        <div class="shop-wrap pb-3 lg:hidden">
            <button type="button" x-on:click="$dispatch('open-search')" class="flex h-[46px] w-full items-center rounded-full bg-white p-1 pl-4 text-left text-[16px] text-muted">
                <span class="min-w-0 flex-1 truncate">{{ request('q') && is_string(request('q')) ? request('q') : __('Search products') }}</span>
                <span class="grid h-full w-12 shrink-0 place-items-center rounded-full bg-accent text-on-accent"><x-icon name="search" class="size-5 stroke-2" /></span>
            </button>
        </div>
    @endif


    {{-- Phone search: a panel over the top of the page, the page behind is dimmed. --}}
    <div x-cloak x-show="search" class="fixed inset-0 z-50 lg:hidden" role="dialog" aria-modal="true" aria-label="{{ __('Search products') }}" x-on:keydown.escape.window="search = false">
        <div class="absolute inset-0 bg-ink/40" x-on:click="search = false" x-show="search" x-transition.opacity.duration.200ms></div>
        <div class="absolute inset-x-0 top-0 rounded-b-3xl bg-white p-3" x-show="search" x-transition:enter="transition-transform duration-200" x-transition:enter-start="-translate-y-full" x-transition:leave="transition-transform duration-200" x-transition:leave-end="-translate-y-full">
            <form action="{{ route('search') }}" method="get" role="search" class="relative flex items-center gap-1" x-data="hsLiveSearch(@js((string) request('q')))" x-on:submit="submit($event)" x-on:click.outside="open = false" x-on:keydown.escape="open = false">
                <label for="q-mobile" class="sr-only">{{ __('Search products') }}</label>
                <input id="q-mobile" x-ref="qm" name="q" type="search" x-model="q" x-on:input="type()" x-on:focus="if (items.length) open = true" x-on:keydown.arrow-down.prevent="move(1)" x-on:keydown.arrow-up.prevent="move(-1)" autocomplete="off" role="combobox" :aria-expanded="open" placeholder="{{ __('Search products') }}"
                       class="h-12 min-w-0 flex-1 rounded-full border border-line bg-wash px-5 text-[16px] text-ink placeholder:text-muted focus:border-ink focus:bg-white focus:outline-none">
                <button type="submit" class="grid size-12 shrink-0 place-items-center rounded-full bg-accent text-on-accent" aria-label="{{ __('Search') }}"><x-icon name="search" class="size-5 stroke-2" /></button>
                <button type="button" x-on:click="search = false" class="shop-icon" aria-label="{{ __('Close') }}"><x-icon name="x" class="size-6" /></button>
                @include('storefront.partials.live-search-results')
            </form>
        </div>
    </div>

    {{-- Phone menu --}}
    <div x-cloak x-show="drawer" class="fixed inset-0 z-50 lg:hidden" role="dialog" aria-modal="true" aria-label="{{ __('Menu') }}" x-on:keydown.escape.window="drawer = false">
        <div class="absolute inset-0 bg-ink/40" x-on:click="drawer = false" x-show="drawer" x-transition.opacity.duration.200ms></div>
        <div class="absolute inset-y-0 left-0 flex w-[320px] max-w-[calc(100%-44px)] flex-col overflow-y-auto bg-white pb-10"
             x-show="drawer" x-transition:enter="transition-transform duration-200" x-transition:enter-start="-translate-x-full" x-transition:leave="transition-transform duration-200" x-transition:leave-end="-translate-x-full">
            @php $signedIn = auth('customer')->check(); @endphp
            <div class="sticky top-0 z-10 flex h-[60px] shrink-0 items-center justify-between border-b border-line bg-white pr-2 pl-5">
                <a href="{{ route('account') }}" class="inline-flex items-center gap-2.5 text-[16px] font-semibold text-ink"><x-icon name="user" class="size-6" />{{ $signedIn ? __('My account') : __('Sign in') }}</a>
                <button type="button" x-on:click="drawer = false" class="shop-icon" aria-label="{{ __('Close') }}"><x-icon name="x" class="size-6" /></button>
            </div>

            <p class="px-5 pt-5 pb-1 text-[13px] font-medium text-muted">{{ __('Categories') }}</p>
            <ul class="px-5 text-[17px] text-ink">
                @foreach ($menu as $nav)
                    @php $kids = $nav['children']; @endphp
                    <li class="border-b border-line" @if ($kids) x-data="{ open: false }" @endif>
                        <div class="flex items-center">
                            <a href="{{ $nav['url'] }}" @class(['min-w-0 flex-1 py-3 font-medium', 'text-accent-ink' => $nav['slug'] && $currentCategory === $nav['slug']])>{{ $nav['name'] }}</a>
                            @if ($kids)
                                <button type="button" x-on:click="open = !open" :aria-expanded="open" aria-label="{{ __('Show more') }}: {{ $nav['name'] }}" class="shop-icon -mr-3">
                                    <x-icon name="chevron-down" class="size-4 stroke-2 transition-transform" ::class="open && 'rotate-180'" />
                                </button>
                            @endif
                        </div>
                        @if ($kids)
                            <ul x-cloak x-show="open" class="pb-3 pl-4 text-[16px] text-ink-2">
                                @foreach ($kids as $kid)
                                    <li><a href="{{ $kid['url'] }}" class="block py-2">{{ $kid['name'] }}</a></li>
                                @endforeach
                            </ul>
                        @endif
                    </li>
                @endforeach
            </ul>

            @php
                $quickIcons = ['faq' => 'question', 'about' => 'info', 'contact' => 'phone'];
                $quickLinks = array_merge(
                    [['label' => __('Track Order'), 'href' => route('orders.track'), 'icon' => 'truck'], ['label' => __('Wishlists'), 'href' => route('wishlist'), 'icon' => 'heart']],
                    array_map(fn ($l) => ['label' => $l['title'], 'href' => route('pages.show', $l['slug']), 'icon' => $quickIcons[$l['slug']] ?? 'info'], $footerPages['help'] ?? []),
                );
            @endphp
            <p class="px-5 pt-6 pb-1 text-[13px] font-medium text-muted">{{ __('Quick Links') }}</p>
            <ul class="px-5 text-[16px] text-ink-2">
                @foreach ($quickLinks as $link)
                    <li><a href="{{ $link['href'] }}" class="flex items-center gap-3 py-2.5"><x-icon :name="$link['icon']" class="size-[22px]" />{{ $link['label'] }}</a></li>
                @endforeach
            </ul>
        </div>
    </div>
</header>

<main id="content" @class(['flex-1', 'shop-under-awning' => ! request()->routeIs('home')])>
    {{ $slot }}
</main>

<footer @class(["shop-foot mt-20 text-[15px]", "hidden md:block" => $phoneMinimal])>
    {{-- Columns the owner switched off (Settings → Storefront → Footer & buttons) are left out; the bottom line always stays. --}}
    @if (\App\Domain\Content\ShopLayoutOptions::anyColumn())
    <div class="shop-wrap grid grid-cols-2 gap-x-4 gap-y-10 pt-12 pb-12 md:grid-cols-4 lg:grid-cols-[1.95fr_1fr_1fr_1fr_1fr] lg:gap-10 lg:pt-16">
        @if (\App\Domain\Content\ShopLayoutOptions::column('about'))
        <div class="col-span-2 md:col-span-4 lg:col-span-1">
            <a href="{{ route('home') }}" class="inline-flex items-center gap-2">
                <x-logo size="footer" />
            </a>
            @if ($tagline = settings('business.tagline'))<p class="mt-4 max-w-md leading-relaxed text-ink-2">{{ $tagline }}</p>@endif
            <ul class="mt-5 space-y-2.5 text-ink-2">
                @if ($address = settings('business.address'))<li class="flex items-start gap-2.5"><x-icon name="map-pin" class="mt-0.5 size-5 text-muted" />{{ $address }}</li>@endif
                @if ($phone)<li><a href="tel:{{ $phone }}" class="flex items-center gap-2.5 hover:text-ink hover:underline"><x-icon name="phone" class="size-5 text-muted" />{{ $phone }}</a></li>@endif
                @if ($email = settings('business.email'))<li><a href="mailto:{{ $email }}" class="flex items-center gap-2.5 hover:text-ink hover:underline"><x-icon name="envelope" class="size-5 text-muted" />{{ $email }}</a></li>@endif
            </ul>
            <div class="mt-6 flex gap-3">
                @foreach (['facebook_url' => 'F', 'instagram_url' => 'IG', 'youtube_url' => 'YT', 'tiktok_url' => 'TT'] as $key => $short)
                    @if ($url = settings('business.'.$key))
                        <a href="{{ $url }}" target="_blank" rel="noopener" class="grid size-10 place-items-center rounded-full border border-stone-300 bg-white text-xs font-bold text-ink transition hover:border-ink" aria-label="{{ Str::headline(Str::before($key, '_url')) }}">{{ $short }}</a>
                    @endif
                @endforeach
            </div>
        </div>
        @endif
        @if (\App\Domain\Content\ShopLayoutOptions::column('information'))
        <div>
            <p class="font-semibold text-ink">{{ __('Information') }}</p>
            <ul class="mt-3 space-y-1 text-ink-2 [&_a]:inline-block [&_a]:py-1">
                @foreach ($footerPages['help'] ?? [] as $link)
                    <li><a href="{{ route('pages.show', $link['slug']) }}" class="hover:text-ink hover:underline">{{ $link['title'] }}</a></li>
                @endforeach
            </ul>
        </div>
        @endif
        @if (\App\Domain\Content\ShopLayoutOptions::column('shop_by'))
        <div>
            <p class="font-semibold text-ink">{{ __('Shop By') }}</p>
            <ul class="mt-3 space-y-1 text-ink-2 [&_a]:inline-block [&_a]:py-1">
                @foreach ($navCategories->take(7) as $nav)
                    <li><a href="{{ route('categories.show', $nav->slug) }}" class="hover:text-ink hover:underline">{{ $nav->name }}</a></li>
                @endforeach
            </ul>
        </div>
        @endif
        @if (\App\Domain\Content\ShopLayoutOptions::column('support'))
        <div>
            <p class="font-semibold text-ink">{{ __('Support') }}</p>
            <ul class="mt-3 space-y-1 text-ink-2 [&_a]:inline-block [&_a]:py-1">
                <li><a href="{{ route('orders.track') }}" class="hover:text-ink hover:underline">{{ __('Order Tracking') }}</a></li>
                @if ($phone)<li><a href="tel:{{ $phone }}" class="hover:text-ink hover:underline">{{ __('Call us') }}</a></li>@endif
                @if ($waNumber)<li><a href="https://wa.me/{{ $waNumber }}" target="_blank" rel="noopener" class="hover:text-ink hover:underline">WhatsApp</a></li>@endif
                <li><a href="{{ route('cart') }}" class="hover:text-ink hover:underline">{{ __('Cart') }}</a></li>
                <li><a href="{{ route('shop', ['offers' => 1]) }}" class="hover:text-ink hover:underline">{{ __('Offer Zone') }}</a></li>
                @stack('footer-links')
            </ul>
        </div>
        @endif
        @if (\App\Domain\Content\ShopLayoutOptions::column('policies'))
        <div>
            <p class="font-semibold text-ink">{{ __('Consumer Policy') }}</p>
            <ul class="mt-3 space-y-1 text-ink-2 [&_a]:inline-block [&_a]:py-1">
                @foreach ($footerPages['policies'] ?? [] as $link)
                    <li><a href="{{ route('pages.show', $link['slug']) }}" class="hover:text-ink hover:underline">{{ $link['title'] }}</a></li>
                @endforeach
            </ul>
        </div>
        @endif
    </div>
    @endif
    <div class="shop-wrap">
        <div class="flex flex-col-reverse items-center justify-between gap-4 border-t border-line py-6 text-muted lg:flex-row">
            <div class="text-center lg:text-left">
                <p>{{ __('Copyright') }} © {{ date('Y') }} {{ settings('business.name') }}</p>
                {{-- Licence credit (NOTICE, AGPL-3.0 section 7(b)): keep. --}}
                <x-attribution class="mt-1 text-xs text-muted" />
            </div>
            {{-- Marks the owner ticked in Settings → Payments (default: follows the methods switched on). --}}
            @if ($payWith = app(\App\Domain\Payments\PaymentBadges::class)->shown())
                <div class="flex flex-wrap items-center justify-center gap-2">
                    <span class="mr-1 font-semibold text-ink">{{ __('Pay With') }}</span>
                    @foreach ($payWith as $method)
                        <x-payment-badge :method="$method" />
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</footer>

{{-- Floating cart (right edge). Computers only: phones and tablets have the cart in the header, and it would cover the buttons. --}}
@if (\App\Domain\Content\ShopLayoutOptions::button('floating_cart'))
<a href="{{ route('cart') }}" x-on:click.prevent="$dispatch('open-cart')" x-data="{ count: {{ $cartCount }}, total: @js($cartTotal) }" x-on:cart-updated.window="count = $event.detail.count; if ($event.detail.subtotal) total = $event.detail.subtotal"
   data-kb-hide class="shop-menu fixed top-1/2 right-0 z-30 hidden lg:flex -translate-y-1/2 flex-col items-center gap-0.5 rounded-l-2xl border border-r-0 border-line bg-white px-2.5 py-3 text-ink transition hover:bg-wash" x-show="count > 0" @if (! $cartCount) x-cloak @endif aria-label="{{ __('Cart') }}">
    <x-icon name="bag" class="size-5" />
    <span class="text-[12px] text-muted"><span x-text="count">{{ $cartCount }}</span> {{ __('Items') }}</span>
    <span class="text-[13px] font-semibold" x-text="total">{{ $cartTotal }}</span>
</a>
@endif

{{-- Back to top --}}
@if (\App\Domain\Content\ShopLayoutOptions::button('back_to_top'))
<button type="button" x-data="{ show: false }" x-on:scroll.window.throttle.200ms="show = window.scrollY > 600" x-show="show" x-cloak x-transition
        x-on:click="window.scrollTo({ top: 0, behavior: 'smooth' })"
        data-kb-hide class="fixed right-4 bottom-36 z-30 grid size-12 place-items-center rounded-full border border-line bg-white text-ink transition hover:bg-wash lg:bottom-22" aria-label="{{ __('Back to top') }}">
    <x-icon name="chevron-up" class="size-5 stroke-2" />
</button>
@endif

{{-- Toast for quick "Add To Cart" --}}
<div x-data="{ show: false, msg: '', error: false, t: null }"
     x-on:hs-toast.window="msg = $event.detail.message; error = !!$event.detail.error; show = true; clearTimeout(t); t = setTimeout(() => show = false, 2500)"
     x-show="show" x-cloak x-transition role="status" aria-live="polite"
     class="fixed inset-x-0 top-20 z-50 mx-auto w-fit max-w-[90vw] rounded-full px-5 py-3 text-[15px] font-medium text-white"
     :class="error ? 'bg-red-700' : 'bg-ink'">
    <span x-text="msg"></span> <a x-show="!error" href="{{ route('cart') }}" class="ml-2 underline">{{ __('View cart') }}</a>
</div>

{{-- Mobile bottom navigation (or a page-specific bar such as "Order now") --}}
@if ($bottomBar)
    {{ $bottomBar }}
@else
    @php $tab = fn (string ...$r) => request()->routeIs(...$r) ? 'text-ink font-semibold' : 'text-muted'; @endphp
    <nav data-kb-hide class="fixed inset-x-0 bottom-0 z-30 border-t border-line bg-white pb-[env(safe-area-inset-bottom)] lg:hidden" aria-label="{{ __('Quick links') }}">
        <ul class="grid grid-cols-4 text-[12px] font-medium">
            <li><a href="{{ route('home') }}" class="flex h-16 flex-col items-center justify-center gap-1 {{ $tab('home') }}" @if (request()->routeIs('home')) aria-current="page" @endif><x-icon name="home" class="size-6" />{{ __('Home') }}</a></li>
            <li><button type="button" x-data x-on:click="$dispatch('open-drawer')" class="flex h-16 w-full flex-col items-center justify-center gap-1 {{ $tab('categories.show', 'shop') }}"><x-icon name="grid" class="size-6" />{{ __('Categories') }}</button></li>
            <li>@include('storefront.partials.cart-button', ['mobile' => true])</li>
            <li><a href="{{ route('account') }}" class="flex h-16 flex-col items-center justify-center gap-1 {{ $tab('account*') }}"><x-icon name="user" class="size-6" />{{ __('Account') }}</a></li>
        </ul>
    </nav>
@endif

@if ($waNumber && settings('storefront.show_whatsapp_button', true))
    <a href="https://wa.me/{{ $waNumber }}?text={{ rawurlencode(__('Hello, I would like to order.')) }}" target="_blank" rel="noopener"
       data-kb-hide class="fixed right-4 bottom-20 z-30 grid size-12 place-items-center rounded-full bg-[#1c9d53] text-white transition hover:brightness-95 lg:bottom-6"
       aria-label="{{ __('Chat on WhatsApp') }}">
        <svg viewBox="0 0 24 24" class="size-7" fill="currentColor" aria-hidden="true"><path d="M17.47 14.38c-.3-.15-1.75-.86-2.02-.96-.27-.1-.47-.15-.67.15-.2.3-.77.96-.94 1.16-.17.2-.35.22-.64.07-.3-.15-1.25-.46-2.38-1.47-.88-.79-1.47-1.76-1.65-2.06-.17-.3-.02-.46.13-.6.13-.13.3-.35.45-.52.15-.17.2-.3.3-.5.1-.2.05-.37-.03-.52-.07-.15-.67-1.62-.92-2.22-.24-.58-.49-.5-.67-.51h-.57c-.2 0-.52.07-.79.37-.27.3-1.04 1.02-1.04 2.48s1.06 2.88 1.21 3.08c.15.2 2.1 3.2 5.08 4.48.71.31 1.26.49 1.69.63.71.22 1.36.19 1.87.12.57-.09 1.75-.72 2-1.41.25-.7.25-1.29.17-1.41-.07-.13-.27-.2-.57-.35M12.05 21.79h-.01a9.87 9.87 0 0 1-5.03-1.38l-.36-.21-3.74.98 1-3.65-.24-.37a9.86 9.86 0 0 1-1.51-5.26c0-5.45 4.44-9.88 9.9-9.88a9.83 9.83 0 0 1 6.99 2.9 9.82 9.82 0 0 1 2.89 6.99c0 5.45-4.44 9.88-9.89 9.88m8.41-18.3A11.81 11.81 0 0 0 12.05 0C5.5 0 .16 5.34.16 11.89c0 2.1.55 4.14 1.59 5.94L.06 24l6.31-1.65a11.88 11.88 0 0 0 5.68 1.45h.01c6.55 0 11.89-5.34 11.89-11.89a11.82 11.82 0 0 0-3.48-8.41"/></svg>
    </a>
@endif
<livewire:storefront.cart-drawer />

{{-- Always load Livewire + Alpine: buttons, menus and carousels use Alpine even on pages without a Livewire component. --}}
@livewireScripts
</body>
</html>
