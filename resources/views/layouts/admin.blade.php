@php
    use App\Domain\Access\Permission as P;
    use App\Domain\Reports\Attention;
    use Illuminate\Support\Facades\Storage;

    // Sidebar navigation, in sections. Each item shows only if the user has its
    // permission (routes enforce the same permission on the server); a section
    // with no visible items is hidden. A "fold" section opens like a drawer.
    $groups = [
        ['label' => null, 'items' => [
            ['label' => 'Dashboard', 'icon' => 'dashboard', 'route' => 'admin.dashboard', 'can' => P::ViewDashboard],
            ['label' => 'Orders', 'icon' => 'cart', 'route' => 'admin.orders.index', 'match' => 'admin.orders.*', 'can' => P::ManageOrders, 'badge' => 'pending'],
            ['label' => 'Bookings', 'icon' => 'calendar', 'route' => 'admin.bookings', 'match' => 'admin.bookings', 'can' => P::ManageOrders, 'module' => 'bookings'],
            ['label' => 'Customer requests', 'icon' => 'undo', 'route' => 'admin.requests', 'can' => P::ManageOrders, 'badge' => 'requests'],
            ['label' => 'Counter', 'icon' => 'bag', 'route' => 'admin.counter', 'match' => 'admin.counter*', 'can' => P::SellAtCounter, 'module' => 'counter'],
            ['label' => 'Kitchen', 'icon' => 'coffee', 'route' => 'admin.kitchen', 'can' => P::UseKitchen, 'module' => 'restaurant'],
            ['label' => 'Tables', 'icon' => 'layout', 'route' => 'admin.tables', 'can' => P::ManageSettings, 'module' => 'restaurant'],
        ]],
        ['label' => 'Products', 'items' => [
            ['label' => 'Products', 'icon' => 'package', 'route' => 'admin.products.index', 'match' => 'admin.products.*', 'can' => P::ManageProducts],
            ['label' => 'Categories', 'icon' => 'folder', 'route' => 'admin.categories.index', 'can' => P::ManageCategories],
            ['label' => 'Specifications', 'icon' => 'info', 'route' => 'admin.details.index', 'can' => P::ManageCategories],
        ]],
        ['label' => 'Stock', 'items' => [
            ['label' => 'Stock history', 'icon' => 'clock', 'route' => 'admin.stock-history', 'can' => P::ManageInventory],
            ['label' => 'Stock counts', 'icon' => 'check-circle', 'route' => 'admin.stock-counts', 'match' => 'admin.stock-counts*', 'can' => P::ManageInventory],
            ['label' => 'Purchases', 'icon' => 'truck', 'route' => 'admin.purchases', 'match' => ['admin.purchases*', 'admin.suppliers*'], 'can' => P::ManagePurchases],
            ['label' => 'Branches', 'icon' => 'store', 'route' => 'admin.branches', 'match' => 'admin.branches*', 'can' => P::ManageInventory, 'module' => 'branches'],
            ['label' => 'Expiry dates', 'icon' => 'calendar', 'route' => 'admin.expiry', 'match' => 'admin.expiry', 'can' => P::ManageInventory, 'module' => 'expiry'],
        ]],
        ['label' => 'Delivery', 'items' => [
            ['label' => 'My deliveries', 'icon' => 'map-pin', 'route' => 'admin.my-deliveries', 'can' => P::DeliverOrders, 'module' => 'riders'],
            ['label' => 'Delivery staff', 'icon' => 'truck', 'route' => 'admin.riders', 'can' => P::ManageRiders, 'module' => 'riders'],
            ['label' => 'Courier cash', 'icon' => 'wallet', 'route' => 'admin.courier-cash.index', 'match' => 'admin.courier-cash.*', 'can' => P::ManageCourierPayouts],
            ['label' => 'Fraud check', 'icon' => 'shield-check', 'route' => 'admin.customers.check', 'can' => P::CheckCourierRecords],
            ['label' => 'Warranty check', 'icon' => 'shield-check', 'route' => 'admin.warranty', 'can' => P::ManageOrders],
        ]],
        ['label' => 'Money', 'items' => [
            ['label' => 'Profit', 'icon' => 'chart', 'route' => 'admin.profit', 'can' => P::ViewProfit],
            ['label' => 'Expenses', 'icon' => 'banknote', 'route' => 'admin.expenses', 'can' => P::ManageExpenses],
        ]],
        ['label' => 'Customers', 'items' => [
            ['label' => 'Customers', 'icon' => 'users', 'route' => 'admin.customers.index', 'match' => ['admin.customers.index', 'admin.customers.show'], 'can' => P::ManageCustomers],
            ['label' => 'Wholesale prices', 'icon' => 'tag', 'route' => 'admin.wholesale', 'match' => 'admin.wholesale*', 'can' => P::ManageWholesale, 'module' => 'wholesale'],
            ['label' => 'Money owed', 'icon' => 'wallet', 'route' => 'admin.credit', 'match' => 'admin.credit*', 'can' => P::ManageCredit, 'module' => 'due'],
            ['label' => 'Carts & wishlists', 'icon' => 'heart', 'route' => 'admin.customers.carts', 'can' => P::ManageCustomers],
            ['label' => 'Reviews', 'icon' => 'star', 'route' => 'admin.reviews.index', 'can' => P::ManageReviews, 'badge' => 'reviews'],
            ['label' => 'Product questions', 'icon' => 'question', 'route' => 'admin.questions.index', 'can' => P::ManageQuestions, 'badge' => 'questions'],
        ]],
        ['label' => 'Marketing', 'items' => [
            ['label' => 'Landing pages', 'icon' => 'file', 'route' => 'admin.landing.index', 'match' => 'admin.landing.*', 'can' => P::ManageLandingPages],
            ['label' => 'Bundle offers', 'icon' => 'bag', 'route' => 'admin.offers.index', 'can' => P::ManageCoupons],
            ['label' => 'Coupons', 'icon' => 'tag', 'route' => 'admin.coupons.index', 'can' => P::ManageCoupons],
            ['label' => 'Banners', 'icon' => 'megaphone', 'route' => 'admin.content.banners', 'can' => P::ManageContent],
            ['label' => 'Pages', 'icon' => 'file', 'route' => 'admin.content.pages', 'match' => 'admin.content.pages*', 'can' => P::ManageContent],
        ]],
        ['label' => 'Team', 'items' => [
            ['label' => 'Employees', 'icon' => 'user', 'route' => 'admin.employees.index', 'match' => 'admin.employees.*', 'can' => P::ManageEmployees],
            ['label' => 'Roles & permissions', 'icon' => 'shield', 'route' => 'admin.roles.index', 'match' => 'admin.roles.*', 'can' => P::ManagePermissions],
            ['label' => 'Audit log', 'icon' => 'archive', 'route' => 'admin.audit-log', 'can' => P::ViewAuditLog],
        ]],
        ...(config('ecom.test_menu') ? [['label' => 'Test drawer', 'fold' => true, 'icon' => 'archive', 'items' => [
            ['label' => 'New order', 'route' => 'admin.orders.create', 'can' => P::ManageOrders],
            ['label' => 'New product', 'route' => 'admin.products.create', 'can' => P::ManageProducts],
            ['label' => 'New employee', 'route' => 'admin.employees.create', 'can' => P::ManageEmployees],
        ]]] : []),
        ['label' => 'Settings', 'fold' => true, 'icon' => 'settings', 'items' => [
            ['label' => 'Business', 'route' => 'admin.settings.business', 'can' => P::ManageSettings],
            ['label' => 'Shop setup', 'route' => 'admin.settings.shop-setup', 'can' => P::ManageSettings],
            ['label' => 'Website & domain', 'route' => 'admin.settings.website', 'can' => P::ManageSettings],
            ['label' => 'Storefront', 'route' => 'admin.settings.storefront', 'can' => P::ManageContent],
            ['label' => 'Top menu', 'route' => 'admin.settings.menu', 'can' => P::ManageContent],
            ['label' => 'Delivery & checkout', 'route' => 'admin.settings.delivery', 'can' => P::ManageSettings],
            ['label' => 'Opening & times', 'route' => 'admin.settings.times', 'can' => P::ManageSettings, 'module' => ['restaurant', 'slots']],
            ['label' => 'Order questions', 'route' => 'admin.settings.order-questions', 'can' => P::ManageSettings],
            ['label' => 'Shop words', 'route' => 'admin.settings.words', 'can' => P::ManageContent],
            ['label' => 'Printing', 'route' => 'admin.settings.printing', 'can' => P::ManageSettings],
            ['label' => 'Order management', 'route' => 'admin.settings.order-management', 'can' => P::ManageOrderSync],
            ['label' => 'Payments', 'route' => 'admin.settings.payments', 'can' => P::ManagePaymentGateways],
            ['label' => 'Couriers', 'route' => 'admin.settings.couriers', 'can' => P::ManageCourierIntegrations],
            ['label' => 'Courier records', 'route' => 'admin.settings.courier-records', 'can' => P::ManageFraudRules],
            ['label' => 'Fraud rules', 'route' => 'admin.settings.fraud', 'can' => P::ManageFraudRules],
            ['label' => 'SMS', 'route' => 'admin.settings.sms', 'can' => P::ManageSms],
            ['label' => 'Email', 'route' => 'admin.settings.email', 'can' => P::ManageSettings],
            ['label' => 'Telegram', 'route' => 'admin.settings.telegram', 'can' => P::ManageSms],
            ['label' => 'Customer sign-in', 'route' => 'admin.settings.sign-in', 'can' => P::ManageSettings],
            ['label' => 'AI assistant', 'route' => 'admin.settings.ai', 'can' => P::ManageSettings],
            ['label' => 'Tracking & pixels', 'route' => 'admin.settings.tracking', 'can' => P::ManageTracking],
            ['label' => 'Resource usage', 'route' => 'admin.resources', 'can' => P::ViewResources],
            ['label' => 'Updates', 'route' => 'admin.updates', 'can' => P::ManageUpdates],
        ]],
    ];
    // Add-ons add their own items (App\Addons\Hooks::menuItem).
    $groups = app(\App\Addons\Hooks::class)->applyMenu($groups);
    $user = auth()->user();
    $attention = Attention::for($user);
    $counts = $attention->counts();
    $unreadBadges = $attention->unread();
    $nav = [];
    foreach ($groups as $g) {
        $items = array_values(array_filter($g['items'], fn ($i) => Route::has($i['route']) && (! isset($i['module']) || collect((array) $i['module'])->contains(fn ($m) => \App\Domain\ShopTypes\Modules::on($m))) && (array_key_exists('show', $i) ? $i['show'] : $user->can($i['can'] instanceof \BackedEnum ? $i['can']->value : $i['can']))));
        if (! $items) { continue; }
        foreach ($items as &$i) {
            $i['active'] = request()->routeIs($i['match'] ?? $i['route']);
            $i['count'] = isset($i['badge']) ? (int) ($counts[$i['badge']] ?? 0) : 0;
            $i['unread'] = isset($i['badge']) && ($unreadBadges[$i['badge']] ?? false);
        }
        unset($i);
        $g['items'] = $items;
        $g['active'] = collect($items)->contains('active', true);
        $nav[] = $g;
    }
    $alerts = $attention->items();
    $unreadMap = array_map(fn ($a) => $a['unread'], array_column($alerts, null, 'key'));
    $unreadTotal = count(array_filter($unreadMap));
    $shopName = settings('business.name', config('app.name'));
    $mark = settings('business.favicon_path');
    $canSearch = $user->can(P::ManageOrders->value);
    $canFraud = $user->can(P::CheckCourierRecords->value);
    // Header search: orders by number/phone, or (without order access) a fraud check on a phone number.
    $search = $canSearch
        ? ['action' => route('admin.orders.index'), 'name' => 'search', 'placeholder' => 'Search orders by number, phone or name', 'value' => request()->routeIs('admin.orders.index') ? request('search') : '']
        : ($canFraud ? ['action' => route('admin.customers.check'), 'name' => 'phone', 'placeholder' => 'Phone number to check', 'value' => request()->routeIs('admin.customers.check') ? request('phone') : ''] : null);
    $roleName = $user->getRoleNames()->first();
    $initials = collect(preg_split('/\s+/', trim($user->name)) ?: [])->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');
    $toneClass = ['brand' => 't-brand', 'bad' => 't-red', 'accent' => 't-orange'];
@endphp
<!DOCTYPE html>
<html lang="en" class="hs">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, interactive-widget=resizes-content">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ isset($title) ? $title.' · ' : '' }}{{ $shopName }} Admin</title>
    {{-- Light or dark before the first paint: the saved choice, else the device setting. --}}
    <script>(function(){try{var t=localStorage.getItem('hs-theme');var d=t?t==='dark':matchMedia('(prefers-color-scheme: dark)').matches;document.documentElement.classList.toggle('dark',d);}catch(e){}})();</script>
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <x-brand-style />
</head>
<body x-data="hsAdminShell()" @keydown.escape.window="nav = false">
<a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-[80] focus:rounded focus:bg-[var(--surface)] focus:px-3 focus:py-2">Skip to content</a>

<div class="shell">
    <div class="side-backdrop" :class="nav && 'open'" @click="nav = false" aria-hidden="true"></div>
    <aside class="side" :class="{ 'col': col && !nav, 'open': nav }" aria-label="Admin menu" @click="if ($event.target.closest('a')) nav = false">
        @include('layouts.partials.admin-sidebar')
    </aside>

    <div class="shell-main">
        {{-- Top bar (design component "Top bar"): menu button, search, date, store, theme, alerts, account --}}
        <header class="topbar">
            <button type="button" class="icon-btn menu-btn" aria-label="Open menu" @click="nav = true"><x-admin.lucide name="menu" /></button>
            @if ($search)
                @if ($canSearch)
                {{-- Orders: the 3 newest matches drop down while typing; Enter (nothing picked) opens the full list. --}}
                <form method="GET" action="{{ $search['action'] }}" role="search" class="search" style="flex:1 1 280px;max-width:420px;display:flex;gap:8px"
                    x-data="hsOrderSearch(@js(route('admin.orders.search')), @js($search['action']), @js($search['value']))"
                    @submit="submit($event)" @click.outside="open = false" @keydown.escape="open = false">
                    <label for="tb-s" class="sr" style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)">{{ $search['placeholder'] }}</label>
                    <input id="tb-s" class="input" type="search" name="{{ $search['name'] }}" value="{{ $search['value'] }}" placeholder="{{ $search['placeholder'] }}" autocomplete="off"
                        x-model="q" @input="type()" @focus="if (items.length) open = true" @keydown.arrow-down.prevent="move(1)" @keydown.arrow-up.prevent="move(-1)"
                        role="combobox" aria-controls="tb-s-list" aria-autocomplete="list" :aria-expanded="open">
                    <x-admin.lucide name="search" />
                    <div x-cloak x-show="open && q.trim().length >= 2" x-transition.opacity.duration.100ms id="tb-s-list" role="listbox" aria-label="Matching orders"
                        class="pop" style="left:0;right:0;top:calc(100% + 6px);padding:6px">
                        <template x-for="(item, i) in items" :key="item.url">
                            <a :href="item.url" wire:navigate role="option" :aria-selected="active === i" @mouseenter="active = i" class="pop-i"
                                :style="active === i ? 'background:var(--hover)' : ''" style="align-items:flex-start">
                                <span style="flex:1;min-width:0">
                                    <span class="v" style="display:flex;gap:8px;align-items:center"><b x-text="item.number"></b><span :class="item.chip" x-text="item.status"></span></span>
                                    <span class="k" style="display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" x-text="[item.name, item.phone, item.when].filter(Boolean).join(' · ')"></span>
                                </span>
                                <b style="white-space:nowrap" x-text="item.total"></b>
                            </a>
                        </template>
                        <p x-show="loading && !items.length" class="k" style="padding:10px">Searching…</p>
                        <p x-show="!loading && !items.length" class="k" style="padding:10px">No orders found.</p>
                        <template x-if="total > items.length">
                            <div>
                                <div class="sep" style="margin:6px 0"></div>
                                <a :href="allHref" wire:navigate class="pop-i" style="justify-content:center;color:var(--link);font-weight:600" x-text="'See all ' + total + ' results'"></a>
                            </div>
                        </template>
                    </div>
                </form>
                @else
                <form method="GET" action="{{ $search['action'] }}" role="search" class="search" style="flex:1 1 280px;max-width:420px;display:flex;gap:8px">
                    <label for="tb-s" class="sr" style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)">{{ $search['placeholder'] }}</label>
                    <input id="tb-s" class="input" type="search" name="{{ $search['name'] }}" value="{{ $search['value'] }}" placeholder="{{ $search['placeholder'] }}" autocomplete="off">
                    <x-admin.lucide name="search" />
                </form>
                @endif
            @endif
            <div style="margin-left:auto;display:flex;align-items:center;gap:4px;flex-wrap:wrap">
                @if (\App\Domain\Settings\AppMode::isDemo())
                    <span class="chip c-pending tb-demo" style="margin-right:8px" title="Demo mode: sample data, nothing is sent to real services">Demo</span>
                @endif
                <span class="sub tb-date" style="display:inline-flex;align-items:center;gap:8px;padding:0 12px"><x-admin.lucide name="calendar" /> {{ bn_today() }}</span>
                <a href="{{ url('/') }}" target="_blank" rel="noopener" class="icon-btn" aria-label="View store" title="View store"><x-admin.lucide name="store" /></a>
                <button type="button" class="icon-btn" aria-label="Switch light or dark theme" :aria-pressed="dark" title="Light or dark" @click="toggleTheme()">
                    <x-admin.lucide name="sun" x-show="dark" />
                    <x-admin.lucide name="moon" x-show="!dark" x-cloak />
                </button>

                {{-- Alerts: live counts of work waiting, only what this user may act on. The red dot shows only
                     for something new since this person last read it (attention_reads); read items stay listed. --}}
                <div style="position:relative" x-data="hsBell(@js($unreadMap))" @click.outside="open = false" @keydown.escape="open = false">
                    <button type="button" class="icon-btn" style="position:relative" @click="open = !open" :aria-expanded="open" aria-haspopup="true"
                        :aria-label="unreadCount() ? 'Notifications: ' + unreadCount() + ' new' : 'Notifications'" aria-label="Notifications{{ $unreadTotal ? ': '.$unreadTotal.' new' : '' }}"><x-admin.lucide name="bell" /><span x-show="unreadCount() > 0" @if (! $unreadTotal) x-cloak @endif style="position:absolute;top:9px;right:10px;width:8px;height:8px;border-radius:50%;background:#D92D20"></span></button>
                    <div x-cloak x-show="open" x-transition.opacity.duration.100ms class="pop tb-pop" style="right:0;top:calc(100% + 6px);width:380px;max-width:calc(100vw - 24px);padding:0">
                        <div class="card-h" style="padding:12px 16px;font-size:15px;gap:8px;white-space:nowrap">
                            Needs your attention
                            <span class="sp" style="display:flex;align-items:center;gap:8px">
                                <span class="count" x-show="unreadCount() > 0" x-text="unreadCount() + ' new'" @if (! $unreadTotal) x-cloak @endif>{{ $unreadTotal }} new</span>
                                @if ($alerts)
                                    <form method="POST" action="{{ route('admin.attention.read-all') }}" @submit.prevent="markAll($el)" x-show="unreadCount() > 0" @if (! $unreadTotal) x-cloak @endif>
                                        @csrf
                                        <button type="submit" class="btn btn-ghost btn-xs" style="color:var(--link)">Mark all as read</button>
                                    </form>
                                @endif
                            </span>
                        </div>
                        @forelse ($alerts as $a)
                            <div @style(['display:flex;align-items:center', 'background:var(--active)' => $a['unread']]) :style="{ background: unread['{{ $a['key'] }}'] ? 'var(--active)' : '' }">
                                <form method="POST" action="{{ route('admin.attention.open', $a['key']) }}" style="flex:1;min-width:0">
                                    @csrf
                                    <button type="submit" class="pop-i" style="padding:10px 8px 10px 16px;border-radius:0;width:100%;text-align:left">
                                        <span class="tile {{ $toneClass[$a['tone']] ?? 't-soft' }}" style="width:32px;height:32px;border-radius:8px"><x-icon :name="$a['icon']" class="i i-sm" /></span>
                                        <span style="flex:1;min-width:0"><span class="v" @style(['display:block', 'font-weight:600' => $a['unread']]) :style="{ fontWeight: unread['{{ $a['key'] }}'] ? 600 : 500 }">{{ $a['label'] }}</span><span class="k">{{ $a['hint'] }}</span></span>
                                        <b style="font-size:15px">{{ $a['count'] }}</b>
                                    </button>
                                </form>
                                <form method="POST" action="{{ route('admin.attention.read', $a['key']) }}" @submit.prevent="mark($el, '{{ $a['key'] }}')" style="padding-right:10px;width:40px;flex:none">
                                    @csrf
                                    <button type="submit" class="icon-btn icon-btn-sm" x-show="unread['{{ $a['key'] }}']" @if (! $a['unread']) x-cloak @endif title="Mark as read" aria-label="Mark {{ $a['label'] }} as read"><x-admin.lucide name="check" /></button>
                                </form>
                            </div>
                        @empty
                            <div class="empty" style="padding:28px 16px"><x-admin.lucide name="check-circle" class="i i-lg" /><span>All caught up. Nothing is waiting.</span></div>
                        @endforelse
                    </div>
                </div>

                <span style="width:1px;height:32px;background:var(--line);margin:0 8px" aria-hidden="true"></span>

                <div style="position:relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false">
                    <button type="button" style="display:flex;align-items:center;gap:10px;padding:4px 8px;border-radius:999px;text-align:left" aria-label="Account menu" @click="open = !open" :aria-expanded="open" aria-haspopup="menu">
                        <span class="ava">@if ($user->avatar_url ?? false)<img src="{{ $user->avatar_url }}" alt="">@else{{ $initials ?: '?' }}@endif</span>
                        <span class="tb-user-txt" style="display:flex;flex-direction:column;line-height:1.2"><span class="v">{{ $user->name }}</span>@if ($roleName)<span class="k">{{ $roleName }}</span>@endif</span>
                    </button>
                    <div x-cloak x-show="open" x-transition.opacity.duration.100ms role="menu" class="pop tb-pop" style="right:0;top:calc(100% + 6px);width:240px">
                        <div style="padding:8px 10px 10px"><p class="v" style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap">{{ $user->name }}</p><p class="k" style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap">{{ $user->email }}</p></div>
                        <div class="sep" style="margin-bottom:6px"></div>
                        <a href="{{ route('admin.profile') }}" wire:navigate role="menuitem" class="pop-i"><x-admin.lucide name="user" /> My profile &amp; security</a>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" role="menuitem" class="pop-i"><x-admin.lucide name="logout" /> Sign out</button>
                        </form>
                    </div>
                </div>
            </div>
        </header>
        <main id="main">
            @php $slotHtml = (string) $slot; @endphp
            @if (! str_contains($slotHtml, 'data-page-head') && ! request()->routeIs('admin.dashboard') && isset($title))
                <div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">{{ $title }}</h1></div>
            @endif
            @if (\App\Domain\Settings\PublicDemo::enabled())
                <div class="banner-note warn" role="note" data-demo-admin-note><x-admin.lucide name="eye" /> <span><strong>Demo admin: view only.</strong> You can open every page and look around, but saving, deleting and other changes are turned off.</span></div>
                @error('demo')<div class="banner-note bad" role="alert"><x-admin.lucide name="alert" /> <span>{{ $message }}</span></div>@enderror
            @endif
            @if (session('status'))
                <div class="banner-note good" role="status"><x-admin.lucide name="check-circle" style="color:var(--good-ink)" /> <span>{{ session('status') }}</span></div>
            @endif
            {!! $slotHtml !!}
        </main>
    </div>
</div>

{{-- Add-ons: things on every admin page (e.g. the office phone). --}}
@addons('admin.body.end')

{{-- Short confirmations: window event "hs-toast" (or $this->dispatch('hs-toast', message: '…', error: false) from Livewire). --}}
<div x-data="{ show: false, msg: '', bad: false, t: null }"
     @hs-toast.window="msg = $event.detail.message || ''; bad = !!$event.detail.error; show = true; clearTimeout(t); t = setTimeout(() => show = false, 3200)"
     x-cloak x-show="show" x-transition.opacity class="toast" :class="bad && 'bad'" role="status" aria-live="polite">
    <span x-text="msg"></span>
</div>
</body>
</html>
