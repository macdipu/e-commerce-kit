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
<body @class(["flex min-h-dvh flex-col text-[#232930]", "bg-white pb-16 lg:pb-0" => ! $phoneMinimal, "bg-[#f4f4f4] md:bg-white" => $phoneMinimal])>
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
        <a href="{{ $announcementLink }}" class="block bg-accent px-4 py-1.5 text-center text-xs font-medium text-white hover:underline sm:text-[13px]">{{ $announcement }}</a>
    @else
        <div class="bg-accent px-4 py-1.5 text-center text-xs font-medium text-white sm:text-[13px]">{{ $announcement }}</div>
    @endif
@endif

<header class="relative z-40 bg-white" x-data="{ drawer: false, search: false }" x-on:open-drawer.window="drawer = true" x-on:open-search.window="search = true; $nextTick(() => $refs.qm.focus())">
    {{-- Top row --}}
    <div class="relative z-[45] mx-auto flex h-[53px] max-w-[1512px] items-center gap-3 px-3 lg:h-[86px] lg:gap-0 lg:px-4">
        <button type="button" class="-ml-[9px] grid size-10 place-items-center rounded-md text-[#232930] lg:hidden" x-on:click="drawer = true" aria-label="{{ __('Menu') }}">
            <x-icon name="menu" class="size-[22px]" />
        </button>
        {{-- Logo + search share the space left of the icons; the search is centred in what the logo leaves. --}}
        <div class="flex min-w-0 flex-1 items-center">
        <a href="{{ route('home') }}" class="absolute left-1/2 flex min-w-0 shrink-0 -translate-x-1/2 items-center gap-2 lg:static lg:mr-5 lg:w-[144px] lg:translate-x-0" aria-label="{{ $siteName }} — {{ __('Home') }}">
            <x-logo />
        </a>

        @if ($showSearch)
        <form action="{{ route('search') }}" method="get" role="search" class="relative mx-auto hidden w-full max-w-[448px] flex-1 lg:block" x-data="hsLiveSearch(@js((string) request('q')))" x-on:submit="submit($event)" x-on:click.outside="open = false" x-on:keydown.escape="open = false">
            <label for="q-desktop" class="sr-only">{{ __('Search products') }}</label>
            <input id="q-desktop" name="q" type="search" x-model="q" x-on:input="type()" x-on:focus="if (items.length) open = true" x-on:keydown.arrow-down.prevent="move(1)" x-on:keydown.arrow-up.prevent="move(-1)" autocomplete="off" role="combobox" :aria-expanded="open" placeholder="{{ __('Search in...') }}"
                   class="h-[46px] w-full rounded-lg border border-transparent bg-[#f4f4f4] py-2 pr-11 pl-4 text-sm text-[#232930] placeholder:text-[#232930] focus:border-accent focus:bg-white focus:outline-none">
            <button type="submit" class="absolute top-1/2 right-3 -translate-y-1/2 text-[#232930]" aria-label="{{ __('Search') }}">
                <x-icon name="search" class="size-6" />
            </button>
            @include('storefront.partials.live-search-results')
        </form>
        @endif
        </div>

        <nav class="ml-auto flex items-center gap-1 lg:ml-5 lg:gap-[23px]" aria-label="{{ __('Shop links') }}">
            <a href="{{ route('orders.track') }}" class="hidden flex-col items-center gap-1 text-[14px] text-[#232930] hover:text-accent lg:flex">
                <x-icon name="map-pin" class="size-6" />{{ __('Track Order') }}
            </a>
            <a href="{{ route('account') }}" class="hidden flex-col items-center gap-1 text-[14px] text-[#232930] hover:text-accent lg:flex">
                <x-icon name="user" class="size-6" />{{ auth('customer')->check() ? __('Account') : __('Sign In') }}
            </a>
            <a href="{{ route('wishlist') }}" x-data class="hidden flex-col items-center gap-1 text-[14px] text-[#232930] hover:text-accent lg:flex">
                <span class="relative">
                    <x-icon name="heart" class="size-6" />
                    <span x-show="$store.wishlist.ids.length" x-cloak x-text="$store.wishlist.ids.length" class="absolute -top-1.5 -right-2 grid min-w-[17px] place-items-center rounded-full bg-accent px-1 text-[10px] leading-[17px] font-bold text-white"></span>
                </span>{{ __('Wishlist') }}
            </a>
            <a href="{{ route('cart') }}" x-data="{ count: {{ $cartCount }} }" x-on:cart-updated.window="count = $event.detail.count" x-on:click.prevent="$dispatch('open-cart')"
               class="relative flex flex-col items-center gap-1 py-2 pr-1.5 pl-2 text-[14px] text-[#232930] hover:text-accent lg:p-0" aria-label="{{ __('Cart') }}">
                <span class="relative">
                    <x-icon name="cart" class="size-[22px] lg:size-6" />
                    <span x-text="count" class="absolute -top-1.5 -right-2 grid min-w-[17px] place-items-center rounded-full bg-accent px-1 text-[10px] leading-[17px] font-bold text-white">{{ $cartCount }}</span>
                </span>
                <span class="hidden lg:inline">{{ __('Cart') }}</span>
            </a>
            <div class="relative hidden lg:block" x-data="{ open: false }" x-on:click.outside="open = false" x-on:keydown.escape="open = false">
                <button type="button" class="flex flex-col items-center gap-1 text-[14px] text-[#232930] hover:text-accent" x-on:click="open = !open" :aria-expanded="open">
                    <x-icon name="more" class="size-6" />{{ __('More') }}
                </button>
                <div x-cloak x-show="open" x-transition.origin.top.right class="absolute top-full right-0 z-50 mt-3 w-60 rounded-md border border-stone-200 bg-white py-2 text-sm shadow-lg">
                    @if ($phone)<a href="tel:{{ $phone }}" class="flex items-center gap-2 px-4 py-2 font-semibold text-[#232930] hover:bg-stone-50 hover:text-accent"><x-icon name="phone" class="size-4" />{{ __('Hotline') }}: {{ $phone }}</a>@endif
                    @if ($waNumber)<a href="https://wa.me/{{ $waNumber }}" target="_blank" rel="noopener" class="flex items-center gap-2 px-4 py-2 text-[#232930] hover:bg-stone-50 hover:text-accent"><x-icon name="chat" class="size-4" />WhatsApp</a>@endif
                    <a href="{{ route('orders.track') }}" class="block px-4 py-2 text-[#232930] hover:bg-stone-50 hover:text-accent">{{ __('Track Order') }}</a>
                    <div class="my-1 border-t border-stone-100"></div>
                    @foreach (array_merge($footerPages['help'] ?? [], $footerPages['policies'] ?? []) as $link)
                        <a href="{{ route('pages.show', $link['slug']) }}" class="block px-4 py-2 text-[#232930] hover:bg-stone-50 hover:text-accent">{{ $link['title'] }}</a>
                    @endforeach
                </div>
            </div>
        </nav>
    </div>

    {{-- Mobile search (opened from the bottom bar): a panel drops from the top, the page behind is dimmed. --}}
    <div x-cloak x-show="search" class="fixed inset-0 z-50 lg:hidden" role="dialog" aria-modal="true" aria-labelledby="search-title" x-on:keydown.escape.window="search = false">
        <div class="absolute inset-0 bg-black/50" x-on:click="search = false" x-show="search" x-transition:enter="transition-opacity duration-300" x-transition:enter-start="opacity-0" x-transition:leave="transition-opacity duration-300" x-transition:leave-end="opacity-0"></div>
        <div class="absolute inset-x-0 top-0 bg-white shadow-[0_4px_8px_rgba(0,0,0,.2)]" x-show="search" x-transition:enter="transition-transform duration-300" x-transition:enter-start="-translate-y-full" x-transition:leave="transition-transform duration-300" x-transition:leave-end="-translate-y-full">
            <div class="flex h-[37px] items-center justify-between border-b border-[#ddd] px-4">
                <p id="search-title" class="text-[14px] font-bold text-[#232930]">{{ __('Search Products') }}</p>
                <button type="button" x-on:click="search = false" class="grid size-7 place-items-center rounded-full bg-[#ff1818]/[.07] text-[#ff1818]" aria-label="{{ __('Close') }}">
                    <svg viewBox="0 0 10 10" class="size-2.5" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" aria-hidden="true"><path d="m1 1 8 8M9 1 1 9"/></svg>
                </button>
            </div>
            <form action="{{ route('search') }}" method="get" role="search" class="relative mx-4 py-3" x-data="hsLiveSearch(@js((string) request('q')))" x-on:submit="submit($event)" x-on:click.outside="open = false" x-on:keydown.escape="open = false">
                <label for="q-mobile" class="sr-only">{{ __('Search products') }}</label>
                <input id="q-mobile" x-ref="qm" name="q" type="search" x-model="q" x-on:input="type()" x-on:focus="if (items.length) open = true" x-on:keydown.arrow-down.prevent="move(1)" x-on:keydown.arrow-up.prevent="move(-1)" autocomplete="off" role="combobox" :aria-expanded="open" placeholder="{{ __('Search in...') }}"
                       class="h-[41px] w-full rounded-[5px] border border-[#ddd] bg-white py-3 pr-12 pl-3 text-[13px] text-[#232930] placeholder:text-[#646464] focus:border-accent focus:outline-none">
                <button type="submit" class="absolute top-3 right-0 grid h-[41px] w-[49px] place-items-center rounded-r-[4px] bg-accent text-white" aria-label="{{ __('Search') }}"><x-icon name="search" class="size-4 stroke-2" /></button>
                @include('storefront.partials.live-search-results')
            </form>
        </div>
    </div>

    {{-- Category bar (desktop) --}}
    {{-- Desktop category bar: pins to the top (sliding in) once the page scrolls past it; the wrapper keeps its space. --}}
    <div class="hidden h-[50px] lg:block" x-data="{ pinned: false }" x-init="pinned = window.scrollY > $el.offsetTop" x-on:scroll.window.passive="pinned = window.scrollY > $el.offsetTop">
    <nav id="category-bar" aria-label="{{ __('Categories') }}" class="bg-brand-900" :class="pinned && 'hs-pinned'">
        <ul class="mx-auto flex h-[50px] max-w-[1512px] items-center gap-[16px] px-4 text-[13px] whitespace-nowrap text-white xl:gap-[30px] xl:text-[14px]">
            @foreach ($menu as $nav)
                @php $kids = $nav['children']; @endphp
                <li @if ($kids) class="group relative" @endif>
                    <a href="{{ $nav['url'] }}" @class(['flex items-center gap-1 py-4 hover:text-accent', 'text-accent' => $nav['slug'] && $currentCategory === $nav['slug']])>
                        {{ $nav['name'] }}@if ($kids)<svg viewBox="0 0 10 6" class="mt-px h-[6px] w-[10px]" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m1 1 4 4 4-4"/></svg>@endif
                    </a>
                    @if ($kids)
                        <ul class="invisible absolute top-full left-0 z-40 w-56 rounded-b-md border border-stone-200 bg-white py-2 text-[#232930] opacity-0 shadow-lg transition group-focus-within:visible group-focus-within:opacity-100 group-hover:visible group-hover:opacity-100">
                            @foreach ($kids as $kid)
                                <li><a href="{{ $kid['url'] }}" class="block px-4 py-2 hover:bg-stone-50 hover:text-accent">{{ $kid['name'] }}</a></li>
                            @endforeach
                        </ul>
                    @endif
                </li>
            @endforeach
        </ul>
    </nav>
    </div>

    {{-- Mobile drawer: a 296 px panel, the close cross floats on the dimmed page beside it. --}}
    <div x-cloak x-show="drawer" class="fixed inset-0 z-50 lg:hidden" role="dialog" aria-modal="true" aria-label="{{ __('Menu') }}" x-on:keydown.escape.window="drawer = false">
        <div class="absolute inset-0 bg-black/50" x-on:click="drawer = false" x-show="drawer" x-transition:enter="transition-opacity duration-400" x-transition:enter-start="opacity-0" x-transition:leave="transition-opacity duration-400" x-transition:leave-end="opacity-0"></div>
        <button type="button" x-on:click="drawer = false" x-show="drawer" x-transition.opacity.duration.300ms
                class="fixed top-[25px] left-[min(325px,calc(100%-35px))] z-10 size-[30px]" aria-label="{{ __('Close') }}">
            <span class="relative block size-[30px] rotate-45" aria-hidden="true">
                <span class="absolute top-[14px] left-0 h-[2px] w-[30px] bg-[#ccc]"></span>
                <span class="absolute top-0 left-[14px] h-[30px] w-[2px] bg-[#ccc]"></span>
            </span>
        </button>
        <div class="absolute inset-y-0 left-0 w-[296px] max-w-[calc(100%-44px)] overflow-y-auto bg-white px-[15px] pt-5 pb-20"
             x-show="drawer" x-transition:enter="transition-transform duration-400" x-transition:enter-start="-translate-x-full" x-transition:leave="transition-transform duration-400" x-transition:leave-end="-translate-x-full">
            {{-- Greeting card --}}
            @php $signedIn = auth('customer')->check(); @endphp
            <div class="mb-4 flex h-16 items-center gap-3 rounded-[11px] bg-accent p-3">
                <span class="grid size-10 shrink-0 place-items-center overflow-hidden rounded-full bg-[#cfe3f7]" aria-hidden="true">
                    <svg viewBox="0 0 40 40" class="size-10"><circle cx="20" cy="15" r="7" fill="#fff"/><path d="M6 38c1.5-8 7-12 14-12s12.5 4 14 12z" fill="#fff"/></svg>
                </span>
                <div class="min-w-0">
                    <p class="truncate text-[15px] leading-[18px] font-medium text-white">{{ __('Hello there!') }}</p>
                    <a href="{{ route('account') }}" class="block text-[14px] leading-[17px] text-[#f8f8f8]">{{ $signedIn ? __('My account') : __('Sign in') }}</a>
                </div>
            </div>

            {{-- Categories --}}
            <div class="py-[13px]">
                <ul class="rounded-lg bg-[#f4f4f4] px-4 py-2 text-[12px] leading-[18px] text-[#232930]">
                    @foreach ($menu as $nav)
                        @php $kids = $nav['children']; @endphp
                        <li class="border-b border-[#ddd] last:border-b-0" @if ($kids) x-data="{ open: false }" @endif>
                            <div class="relative">
                                <a href="{{ $nav['url'] }}" @class(['block py-2 pr-8', 'text-accent' => $nav['slug'] && $currentCategory === $nav['slug']]) @if ($kids) :class="open && 'text-accent'" @endif>{{ $nav['name'] }}</a>
                                @if ($kids)
                                    <button type="button" x-on:click="open = !open" :aria-expanded="open" aria-label="{{ __('Show more') }}"
                                            class="absolute top-1/2 right-0 grid size-[26px] -translate-y-1/2 place-items-center opacity-60" :class="open && 'text-accent opacity-100'">
                                        <x-icon name="chevron-right" class="size-[14px] stroke-2 transition-transform" ::class="open && '-rotate-90'" />
                                    </button>
                                @endif
                            </div>
                            @if ($kids)
                                <ul x-cloak x-show="open">
                                    @foreach ($kids as $kid)
                                        <li><a href="{{ $kid['url'] }}" class="block py-2 pr-1.5 pl-6">{{ $kid['name'] }}</a></li>
                                    @endforeach
                                </ul>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>

            {{-- Quick links --}}
            @php
                $quickIcons = ['faq' => 'question', 'about' => 'info', 'contact' => 'phone'];
                $quickLinks = array_merge(
                    [['label' => __('Wishlists'), 'href' => route('wishlist'), 'icon' => 'heart'], ['label' => __('Track Order'), 'href' => route('orders.track'), 'icon' => 'map-pin']],
                    array_map(fn ($l) => ['label' => $l['title'], 'href' => route('pages.show', $l['slug']), 'icon' => $quickIcons[$l['slug']] ?? 'info'], $footerPages['help'] ?? []),
                );
            @endphp
            <p class="relative mb-3 pb-2 text-[15px] leading-7 font-semibold text-[#646464] before:absolute before:bottom-0 before:left-0 before:h-[2px] before:w-8 before:bg-accent">{{ __('Quick Links') }}</p>
            <ul class="rounded-lg bg-[#f4f4f4] p-3">
                @foreach ($quickLinks as $link)
                    <li class="mb-3 last:mb-0"><a href="{{ $link['href'] }}" class="flex items-center gap-2 text-[14px] leading-[17px] text-[#232930] hover:text-accent"><x-icon :name="$link['icon']" class="size-6" />{{ $link['label'] }}</a></li>
                @endforeach
            </ul>
        </div>
    </div>
</header>

<main id="content" class="flex-1">
    {{ $slot }}
</main>

<footer @class(["border-t border-stone-100 bg-white text-[14px]", "hidden md:block" => $phoneMinimal])>
    {{-- Columns the owner switched off (Settings → Storefront → Footer & buttons) are left out; the bottom line always stays. --}}
    @if (\App\Domain\Content\ShopLayoutOptions::anyColumn())
    <div class="mx-auto grid max-w-[1512px] grid-cols-2 gap-x-3 gap-y-8 px-3 pt-4 pb-14 md:grid-cols-4 md:px-4 lg:grid-cols-[1.95fr_1fr_1fr_1fr_1fr] lg:gap-10 lg:pt-[72px] lg:pb-10">
        @if (\App\Domain\Content\ShopLayoutOptions::column('about'))
        <div class="col-span-2 md:col-span-4 lg:col-span-1">
            <a href="{{ route('home') }}" class="inline-flex items-center gap-2">
                <x-logo size="footer" />
            </a>
            @if ($tagline = settings('business.tagline'))<p class="mt-4 max-w-md leading-relaxed text-[#646464]">{{ $tagline }}</p>@endif
            <ul class="mt-5 space-y-2.5 text-[16px] text-[#444]">
                @if ($address = settings('business.address'))<li class="flex items-start gap-2.5"><x-icon name="map-pin" class="mt-0.5 size-5 text-[#646464]" />{{ $address }}</li>@endif
                @if ($phone)<li><a href="tel:{{ $phone }}" class="flex items-center gap-2.5 hover:text-accent"><x-icon name="phone" class="size-5 text-[#646464]" />{{ $phone }}</a></li>@endif
                @if ($email = settings('business.email'))<li><a href="mailto:{{ $email }}" class="flex items-center gap-2.5 hover:text-accent"><x-icon name="envelope" class="size-5 text-[#646464]" />{{ $email }}</a></li>@endif
            </ul>
            <div class="mt-6 flex gap-3">
                @foreach (['facebook_url' => 'F', 'instagram_url' => 'IG', 'youtube_url' => 'YT', 'tiktok_url' => 'TT'] as $key => $short)
                    @if ($url = settings('business.'.$key))
                        <a href="{{ $url }}" target="_blank" rel="noopener" class="grid size-10 place-items-center rounded-full bg-accent-50 text-xs font-bold text-accent hover:bg-accent hover:text-white" aria-label="{{ Str::headline(Str::before($key, '_url')) }}">{{ $short }}</a>
                    @endif
                @endforeach
            </div>
        </div>
        @endif
        @if (\App\Domain\Content\ShopLayoutOptions::column('information'))
        <div>
            <p class="text-[16px] font-medium text-[#232930] lg:text-[17px]">{{ __('Information') }}</p>
            <ul class="mt-4 space-y-2 text-[#646464]">
                @foreach ($footerPages['help'] ?? [] as $link)
                    <li><a href="{{ route('pages.show', $link['slug']) }}" class="hover:text-accent">{{ $link['title'] }}</a></li>
                @endforeach
            </ul>
        </div>
        @endif
        @if (\App\Domain\Content\ShopLayoutOptions::column('shop_by'))
        <div>
            <p class="text-[16px] font-medium text-[#232930] lg:text-[17px]">{{ __('Shop By') }}</p>
            <ul class="mt-4 space-y-2 text-[#646464]">
                @foreach ($navCategories->take(7) as $nav)
                    <li><a href="{{ route('categories.show', $nav->slug) }}" class="hover:text-accent">{{ $nav->name }}</a></li>
                @endforeach
            </ul>
        </div>
        @endif
        @if (\App\Domain\Content\ShopLayoutOptions::column('support'))
        <div>
            <p class="text-[16px] font-medium text-[#232930] lg:text-[17px]">{{ __('Support') }}</p>
            <ul class="mt-4 space-y-2 text-[#646464]">
                <li><a href="{{ route('orders.track') }}" class="hover:text-accent">{{ __('Order Tracking') }}</a></li>
                @if ($phone)<li><a href="tel:{{ $phone }}" class="hover:text-accent">{{ __('Call us') }}</a></li>@endif
                @if ($waNumber)<li><a href="https://wa.me/{{ $waNumber }}" target="_blank" rel="noopener" class="hover:text-accent">WhatsApp</a></li>@endif
                <li><a href="{{ route('cart') }}" class="hover:text-accent">{{ __('Cart') }}</a></li>
                <li><a href="{{ route('shop', ['offers' => 1]) }}" class="hover:text-accent">{{ __('Offer Zone') }}</a></li>
                @stack('footer-links')
            </ul>
        </div>
        @endif
        @if (\App\Domain\Content\ShopLayoutOptions::column('policies'))
        <div>
            <p class="text-[16px] font-medium text-[#232930] lg:text-[17px]">{{ __('Consumer Policy') }}</p>
            <ul class="mt-4 space-y-2 text-[#646464]">
                @foreach ($footerPages['policies'] ?? [] as $link)
                    <li><a href="{{ route('pages.show', $link['slug']) }}" class="hover:text-accent">{{ $link['title'] }}</a></li>
                @endforeach
            </ul>
        </div>
        @endif
    </div>
    @endif
    <div class="mx-auto max-w-[1512px] px-4">
        <div class="flex flex-col-reverse items-center justify-between gap-4 border-t border-stone-200 py-6 text-[#646464] lg:flex-row">
            <div class="text-center lg:text-left">
                <p>{{ __('Copyright') }} © {{ date('Y') }} {{ settings('business.name') }}</p>
                @if (settings('business.attribution_placement', 'footer') === 'footer')
                    <x-attribution class="mt-1 text-xs text-stone-400" />
                @endif
            </div>
            {{-- Marks the owner ticked in Settings → Payments (default: follows the methods switched on). --}}
            @if ($payWith = app(\App\Domain\Payments\PaymentBadges::class)->shown())
                <div class="flex flex-wrap items-center justify-center gap-2">
                    <span class="mr-1 font-semibold text-[#232930]">{{ __('Pay With') }}</span>
                    @foreach ($payWith as $method)
                        <x-payment-badge :method="$method" />
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</footer>

{{-- Floating cart (right edge) --}}
@if (\App\Domain\Content\ShopLayoutOptions::button('floating_cart'))
<a href="{{ route('cart') }}" x-on:click.prevent="$dispatch('open-cart')" x-data="{ count: {{ $cartCount }}, total: @js($cartTotal) }" x-on:cart-updated.window="count = $event.detail.count; if ($event.detail.subtotal) total = $event.detail.subtotal"
   data-kb-hide class="fixed top-1/2 right-0 z-30 {{ $phoneMinimal ? 'hidden md:block' : 'block' }} w-[71px] -translate-y-1/2 overflow-hidden rounded-l-md text-center shadow-[0_12px_24px_rgba(34,87,122,.24)] lg:w-[66px]" aria-label="{{ __('Cart') }}">
    <span class="block bg-accent px-1 pt-2 pb-1.5 text-white">
        <x-icon name="bag" class="mx-auto size-5 lg:size-6" />
        <span class="mt-1 block text-[12px] lg:text-[11px]"><span x-text="count">{{ $cartCount }}</span> {{ __('Items') }}</span>
    </span>
    <span class="block rounded-bl-[6px] bg-white px-1 py-1 text-[14px] font-semibold text-accent lg:py-1.5 lg:text-[13px] lg:font-bold" x-text="total">{{ $cartTotal }}</span>
</a>
@endif

{{-- Back to top --}}
@if (\App\Domain\Content\ShopLayoutOptions::button('back_to_top'))
<button type="button" x-data="{ show: false }" x-on:scroll.window.throttle.200ms="show = window.scrollY > 600" x-show="show" x-cloak x-transition
        x-on:click="window.scrollTo({ top: 0, behavior: 'smooth' })"
        data-kb-hide class="fixed right-5 bottom-36 z-30 grid size-10 place-items-center rounded-full bg-accent text-white shadow-lg ring-4 ring-accent/20 md:bottom-24" aria-label="{{ __('Back to top') }}">
    <x-icon name="chevron-up" class="size-5 stroke-2" />
</button>
@endif

{{-- Toast for quick "Add To Cart" --}}
<div x-data="{ show: false, msg: '', error: false, t: null }"
     x-on:hs-toast.window="msg = $event.detail.message; error = !!$event.detail.error; show = true; clearTimeout(t); t = setTimeout(() => show = false, 2500)"
     x-show="show" x-cloak x-transition role="status" aria-live="polite"
     class="fixed inset-x-0 top-4 z-50 mx-auto w-fit max-w-[90vw] rounded-md px-4 py-2.5 text-sm font-medium text-white shadow-lg"
     :class="error ? 'bg-red-600' : 'bg-emerald-600'">
    <span x-text="msg"></span> <a x-show="!error" href="{{ route('cart') }}" class="ml-2 underline">{{ __('View cart') }}</a>
</div>

{{-- Mobile bottom navigation (or a page-specific bar such as "Order now") --}}
@if ($bottomBar)
    {{ $bottomBar }}
@else
    <nav data-kb-hide class="fixed inset-x-0 bottom-0 z-30 bg-accent pb-[env(safe-area-inset-bottom)] text-white lg:hidden" aria-label="{{ __('Quick links') }}">
        <ul @class(['grid text-[10px] font-medium tracking-wide uppercase', 'grid-cols-5' => $showSearch, 'grid-cols-4' => ! $showSearch])>
            <li><a href="{{ route('home') }}" class="flex flex-col items-center gap-0.5 pt-2 pb-1.5"><x-icon name="home" class="size-[22px]" />{{ __('Home') }}</a></li>
            <li><button type="button" x-data x-on:click="$dispatch('open-drawer')" class="flex w-full flex-col items-center gap-0.5 pt-2 pb-1.5 uppercase"><x-icon name="grid" class="size-[22px]" />{{ __('Menu') }}</button></li>
            <li>@include('storefront.partials.cart-button', ['mobile' => true])</li>
            @if ($showSearch)
            <li><button type="button" x-data x-on:click="$dispatch('open-search')" class="flex w-full flex-col items-center gap-0.5 pt-2 pb-1.5 uppercase"><x-icon name="search" class="size-[22px]" />{{ __('Search') }}</button></li>
            @endif
            <li><a href="{{ route('account') }}" class="flex flex-col items-center gap-0.5 pt-2 pb-1.5"><x-icon name="user" class="size-[22px]" />{{ __('Account') }}</a></li>
        </ul>
    </nav>
@endif

@if ($waNumber && settings('storefront.show_whatsapp_button', true))
    <a href="https://wa.me/{{ $waNumber }}?text={{ rawurlencode(__('Hello, I would like to order.')) }}" target="_blank" rel="noopener"
       data-kb-hide class="fixed right-4 bottom-20 z-30 grid size-12 place-items-center rounded-full bg-accent text-white shadow-lg ring-4 ring-white transition hover:scale-105 lg:bottom-6"
       aria-label="{{ __('Chat on WhatsApp') }}">
        <svg viewBox="0 0 24 24" class="size-7" fill="currentColor" aria-hidden="true"><path d="M17.47 14.38c-.3-.15-1.75-.86-2.02-.96-.27-.1-.47-.15-.67.15-.2.3-.77.96-.94 1.16-.17.2-.35.22-.64.07-.3-.15-1.25-.46-2.38-1.47-.88-.79-1.47-1.76-1.65-2.06-.17-.3-.02-.46.13-.6.13-.13.3-.35.45-.52.15-.17.2-.3.3-.5.1-.2.05-.37-.03-.52-.07-.15-.67-1.62-.92-2.22-.24-.58-.49-.5-.67-.51h-.57c-.2 0-.52.07-.79.37-.27.3-1.04 1.02-1.04 2.48s1.06 2.88 1.21 3.08c.15.2 2.1 3.2 5.08 4.48.71.31 1.26.49 1.69.63.71.22 1.36.19 1.87.12.57-.09 1.75-.72 2-1.41.25-.7.25-1.29.17-1.41-.07-.13-.27-.2-.57-.35M12.05 21.79h-.01a9.87 9.87 0 0 1-5.03-1.38l-.36-.21-3.74.98 1-3.65-.24-.37a9.86 9.86 0 0 1-1.51-5.26c0-5.45 4.44-9.88 9.9-9.88a9.83 9.83 0 0 1 6.99 2.9 9.82 9.82 0 0 1 2.89 6.99c0 5.45-4.44 9.88-9.89 9.88m8.41-18.3A11.81 11.81 0 0 0 12.05 0C5.5 0 .16 5.34.16 11.89c0 2.1.55 4.14 1.59 5.94L.06 24l6.31-1.65a11.88 11.88 0 0 0 5.68 1.45h.01c6.55 0 11.89-5.34 11.89-11.89a11.82 11.82 0 0 0-3.48-8.41"/></svg>
    </a>
@endif
<livewire:storefront.cart-drawer />

{{-- Always load Livewire + Alpine: buttons, menus and carousels use Alpine even on pages without a Livewire component. --}}
@livewireScripts
</body>
</html>
