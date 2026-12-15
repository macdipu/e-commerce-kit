@php use App\Domain\Support\Money; @endphp
{{-- Product search for Create order / Edit order. Its own component: typing here does not re-run the order form. --}}
<div class="pp" x-data="{ open: false }" @click.outside="open = false; if ($wire.browse) $wire.close()" @keydown.escape="open = false; if ($wire.browse) $wire.close()">
    <div class="pp-bar">
        <div class="search pp-search">
            <input class="input" type="search" placeholder="Search product or SKU" aria-label="Search product or SKU" autocomplete="off" maxlength="80"
                wire:model.live.debounce.250ms="search" @focus="open = true" @input="open = true"
                @keydown.enter.prevent="$el.closest('.pp').querySelector('.pp-row')?.click()"
                @keydown.arrow-down.prevent="$el.closest('.pp').querySelector('.pp-row')?.focus()">
            <svg class="i" wire:loading.remove wire:target="search,browse" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><path d="m20 20-3.5-3.5"></path></svg>
            <span class="pp-spin" wire:loading wire:target="search,browse" aria-label="Searching"></span>
        </div>
        <button type="button" class="btn btn-outline pp-browse" wire:click="$toggle('browse')" @click="open = true" aria-haspopup="listbox"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"></path><path d="m3.3 7 8.7 5 8.7-5"></path><path d="M12 22V12"></path></svg> Browse products</button>
    </div>
    @if ($rows->isNotEmpty())
        <div x-show="open" x-cloak class="pop pp-list" role="listbox" aria-label="Products"
            @keydown.arrow-down.prevent="$event.target.nextElementSibling?.focus()"
            @keydown.arrow-up.prevent="($event.target.previousElementSibling ?? $el.closest('.pp').querySelector('input')).focus()">
            @foreach ($rows as $row)
                <button type="button" role="option" class="pop-i pp-row" wire:key="pp-{{ $row['product'] }}-{{ $row['variant'] ?? 0 }}" wire:click="pick({{ $row['product'] }}, {{ $row['variant'] ?? 'null' }})" @click="open = false">
                    <span class="thumb thumb-sm">@if ($row['thumb'])<img src="{{ $row['thumb'] }}" alt="" loading="lazy" decoding="async">@else{{ mb_strtoupper(mb_substr($row['name'], 0, 1)) }}@endif</span>
                    <span class="pp-txt"><span class="pp-name">{{ $row['name'] }}</span><span class="k">@if ($row['sku']){{ $row['sku'] }} · @endif @if ($row['stock'] === null)In stock @elseif ($row['stock'] > 0){{ $row['stock'] }} left @else<span class="bad">Out of stock</span>@endif</span></span>
                    <span class="pp-price">{{ Money::format($row['price']) }}</span>
                </button>
            @endforeach
        </div>
    @elseif (trim($search) !== '')
        <div x-show="open" x-cloak class="pop pp-list" role="status" wire:loading.remove wire:target="search"><p class="sub" style="padding:10px 12px">No product matches “{{ $search }}”.</p></div>
    @endif
</div>
