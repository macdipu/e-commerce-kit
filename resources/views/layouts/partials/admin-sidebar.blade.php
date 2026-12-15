{{-- Admin sidebar contents (layouts/admin.blade.php), mirrors the design component "Sidebar". Needs $nav, $shopName, $mark. --}}
<div class="side-h">
    <a href="{{ route('admin.dashboard') }}" wire:navigate class="logo" aria-label="{{ $shopName }} dashboard">
        @if ($mark)
            <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($mark) }}" alt="">
        @else
            <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><rect x="3" y="3" width="8" height="8" rx="2" fill="#fff"></rect><rect x="13" y="3" width="8" height="8" rx="2" fill="#fff" opacity=".6"></rect><rect x="3" y="13" width="8" height="8" rx="2" fill="#fff" opacity=".6"></rect><rect x="13" y="13" width="8" height="8" rx="2" fill="#fff"></rect></svg>
        @endif
    </a>
    <a href="{{ route('admin.dashboard') }}" wire:navigate class="shop" style="font-size:17px;font-weight:600;color:var(--link);flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">{{ $shopName }}</a>
    <button type="button" class="icon-btn collapse-btn" style="width:32px;height:32px;border:1px solid var(--line);border-radius:50%" aria-label="Collapse menu" title="Collapse menu" @click="toggleCol()"><x-admin.lucide name="chevrons-left" class="i i-sm" width="16" height="16" /></button>
    <button type="button" class="icon-btn" style="width:32px;height:32px" x-show="nav" x-cloak @click="nav = false" aria-label="Close menu"><x-admin.lucide name="x" /></button>
</div>
<nav aria-label="Admin" style="flex:1;padding:12px">
    {{-- Collapsed rail: open the full menu again --}}
    <button type="button" class="nav-i" x-show="col && !nav" x-cloak @click="toggleCol()" style="margin-bottom:8px" aria-label="Expand menu" title="Expand menu"><x-admin.lucide name="chevrons-right" /></button>
    @foreach ($nav as $g)
        @if ($g['fold'] ?? false)
            <div style="margin-top:16px" x-data="{ open: @js($g['active']) }">
                <button type="button" class="nav-i" @click="if (col && !nav) { toggleCol(); open = true } else { open = !open }" :aria-expanded="open" title="{{ $g['label'] }}"><x-admin.lucide :name="$g['icon']" /><span class="lbl">{{ $g['label'] }}</span><span class="lbl" style="margin-left:auto;display:flex"><x-admin.lucide name="chevron-down" class="i i-sm" width="16" height="16" ::style="open && 'transform:rotate(180deg)'" /></span></button>
                <div class="sub-nav" x-show="open" @if (! $g['active']) x-cloak @endif>@foreach ($g['items'] as $i)<a href="{{ route($i['route']) }}" wire:navigate @class(['on' => $i['active']]) @if ($i['active']) aria-current="page" @endif>{{ $i['label'] }}</a>@endforeach</div>
            </div>
        @else
            @if ($g['label'])
                <p class="lbl-caps">{{ $g['label'] }}</p>
            @endif
            <div style="display:flex;flex-direction:column;gap:2px">
                @foreach ($g['items'] as $i)
                    <a href="{{ route($i['route']) }}" wire:navigate @class(['nav-i', 'on' => $i['active']]) @if ($i['active']) aria-current="page" @endif title="{{ $i['label'] }}"><x-admin.lucide :name="$i['icon']" /><span class="lbl">{{ $i['label'] }}</span>@if ($i['count'])<span x-data="{ unread: @js($i['unread']) }" @hs-attention-read.window="unread = !! $event.detail.unread[@js($i['badge'])]" style="display:contents"><span @class(['count', 'read' => ! $i['unread']]) :class="{ read: ! unread }" style="margin-left:auto" aria-label="{{ $i['count'] }} waiting{{ $i['unread'] ? ', new' : '' }}">{{ $i['count'] > 99 ? '99+' : $i['count'] }}</span><span class="dot" aria-hidden="true" x-show="unread" @if (! $i['unread']) x-cloak @endif></span></span>@endif</a>
                @endforeach
            </div>
        @endif
    @endforeach
</nav>
<div style="padding:12px;border-top:1px solid var(--line);display:flex;flex-direction:column;gap:8px">
    <a href="{{ route('admin.profile') }}" wire:navigate @class(['nav-i', 'on' => request()->routeIs('admin.profile')]) @if (request()->routeIs('admin.profile')) aria-current="page" @endif title="My profile"><x-admin.lucide name="user" /><span class="lbl">My profile</span></a>
    @if (filled($supportUrl = config('hellosquare.support_url')))
        <a href="{{ $supportUrl }}" target="_blank" rel="noopener" class="nav-i" title="Support HelloSquare: buy the team a tea"><x-admin.lucide name="coffee" /><span class="lbl">Support HelloSquare</span><span class="lbl" style="margin-left:auto;display:flex"><x-admin.lucide name="external" class="i i-sm" width="14" height="14" /></span></a>
    @endif
    <a href="{{ url('/') }}" target="_blank" rel="noopener" class="btn btn-primary" style="width:100%" title="View store"><x-admin.lucide name="store" /><span class="lbl">View store</span></a>
    {{-- Licence attribution (NOTICE, AGPL-3.0 section 7(b)): keep. --}}
    <x-attribution class="credit k" style="text-align:center;padding-top:4px" />
</div>
