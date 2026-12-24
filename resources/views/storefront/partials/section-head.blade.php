{{-- Section title (left) with "View all items" (right). --}}
<div class="flex items-baseline justify-between gap-4">
    <h2 id="{{ $id }}" class="shop-h2">{{ $title }}</h2>
    @if (! empty($href))
        <a href="{{ $href }}" class="group/all inline-flex shrink-0 items-center gap-1.5 py-2 text-[15px] font-medium text-ink-2 hover:text-ink">{{ __('View all items') }} <x-icon name="arrow-right" class="size-4 transition-transform group-hover/all:translate-x-0.5" /></a>
    @endif
</div>
