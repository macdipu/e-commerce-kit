@props(['items', 'max' => 3, 'layout' => 'list'])
{{--
    What was ordered. layout "list": photo (or first letter) + name + variant · Qty per line (order rows).
    layout "thumbs": photos only with a ×quantity badge (very tight spaces).
--}}
@php $items = collect($items); $more = $items->count() - $max; @endphp
@if ($layout === 'thumbs')
    <div {{ $attributes->merge(['class' => 'flex flex-wrap items-center gap-2']) }}>
        @foreach ($items->take($max) as $item)
            @php $img = $item->photo(); @endphp
            <span class="relative" title="{{ $item->name }}{{ $item->variant_title ? ' ('.$item->variant_title.')' : '' }} × {{ $item->quantity }}">
                <span class="thumb thumb-sm">@if ($img)<img src="{{ $img->url('thumb') }}" alt="{{ $item->name }}" loading="lazy">@else{{ mb_strtoupper(mb_substr($item->name, 0, 1)) }}@endif</span>
                <span class="count absolute -right-1.5 -bottom-1.5" style="background:var(--ink);color:var(--surface)">×{{ $item->quantity }}</span>
            </span>
        @endforeach
        @if ($more > 0)<span class="k">+{{ $more }} more</span>@endif
    </div>
@else
    <ul {{ $attributes->merge(['class' => 'space-y-2.5']) }}>
        @foreach ($items->take($max) as $item)
            @php $img = $item->photo(); @endphp
            <li class="flex items-center gap-3">
                <span class="thumb">@if ($img)<img src="{{ $img->url('thumb') }}" alt="" loading="lazy">@else{{ mb_strtoupper(mb_substr($item->name, 0, 1)) }}@endif</span>
                <span class="min-w-0 flex-1 leading-snug" title="{{ $item->name }}{{ $item->variant_title ? ' ('.$item->variant_title.')' : '' }} × {{ $item->quantity }}">
                    <span class="v line-clamp-2 block">{{ $item->name }}</span>
                    <span class="sub block text-[13.5px]">@if ($item->variant_title){{ $item->variant_title }} · @endif Qty: {{ $item->quantity }}</span>
                    <x-answers :list="$item->answers" class="sub text-[13px]" />
                </span>
            </li>
        @endforeach
        @if ($more > 0)<li class="sub pl-[60px] text-[13.5px]">+{{ $more }} more {{ $more === 1 ? 'item' : 'items' }}</li>@endif
    </ul>
@endif
