{{-- The row's buttons (worked out in OrderRows: only moves this status allows, only for staff who may), ending with Open.
     Needs $r; $actMode: 'icons' (small square icon buttons), 'buttons' (icon + label) or 'rail' (big stacked buttons). --}}
@php
    $actMode ??= 'buttons';
    $btnCls = fn ($a) => match ($actMode) {
        'icons' => 'icon-btn icon-btn-sm ol-ai ol-ai-'.$a['style'],
        'rail' => 'ol-rb ol-rb-'.$a['style'],
        default => 'btn btn-sm '.['primary' => 'btn-primary', 'danger' => 'btn-danger', 'ghost' => 'btn-ghost'][$a['style']],
    };
    $id = $r['id'];
@endphp
@foreach ($r['actions'] as $a)
    @php
        $isOpen = ! empty($a['always']); // the Open button: keeps its word even among icons, so it is easy to find
        $cls = $isOpen && $actMode === 'icons' ? 'btn btn-ghost btn-sm ol-open' : $btnCls($a);
        $tip = $actMode === 'icons' && ! $isOpen ? $a['label'] : null;
    @endphp
    @switch($a['kind'])
        @case('status')
            <button type="button" wire:click="quickAction({{ $id }}, '{{ $a['to'] }}')" wire:loading.attr="disabled" wire:target="quickAction({{ $id }}, '{{ $a['to'] }}')" @if (! empty($a['confirm'])) wire:confirm="{{ $a['confirm'] }}" @endif class="{{ $cls }}" @if ($tip) title="{{ $tip }}" aria-label="{{ $tip }}" @endif><x-admin.lucide :name="$a['icon']" class="i i-sm" />@unless ($tip)<span>{{ $a['label'] }}</span>@endunless</button>
            @break
        @case('book')
            <button type="button" wire:click="bookOne({{ $id }})" wire:confirm="Send {{ $r['number'] }} to {{ $sendTo }}?" wire:loading.attr="disabled" wire:target="bookOne({{ $id }})" class="{{ $cls }}" title="Send to {{ $sendTo }}" @if ($tip) aria-label="{{ $tip }}" @endif><x-admin.lucide :name="$a['icon']" class="i i-sm" />@unless ($tip)<span>{{ $a['label'] }}</span>@endunless</button>
            @break
        @case('label')
            <a href="{{ route('admin.orders.invoices', ['ids' => $id, 'type' => 'label']) }}" target="_blank" class="{{ $cls }}" @if ($tip) title="{{ $tip }}" aria-label="{{ $tip }}" @endif><x-admin.lucide :name="$a['icon']" class="i i-sm" />@unless ($tip)<span>{{ $a['label'] }}</span>@endunless</a>
            @break
        @case('invoice')
            <a href="{{ route('admin.orders.invoices', ['ids' => $id]) }}" target="_blank" class="{{ $cls }}" @if ($tip) title="{{ $tip }}" aria-label="{{ $tip }}" @endif><x-admin.lucide :name="$a['icon']" class="i i-sm" />@unless ($tip)<span>{{ $a['label'] }}</span>@endunless</a>
            @break
        @default
            <a href="{{ $r['url'] }}" wire:navigate class="{{ $cls }}" @if ($isOpen) title="Open order #{{ $r['number'] }}" aria-label="Open order #{{ $r['number'] }}" @endif @if ($tip) title="{{ $tip }}" aria-label="{{ $tip }}" @endif><x-admin.lucide :name="$a['icon']" class="i i-sm" />@unless ($tip)<span>{{ $a['label'] }}</span>@endunless</a>
    @endswitch
@endforeach
