{{-- Section title (left, accent underline) with "View all items" (right). --}}
<div class="flex items-end justify-between border-b border-[#ddd]">
    <h2 id="{{ $id }}" class="relative pb-3 text-[16px] leading-[19px] font-semibold text-[#232930] after:absolute after:-bottom-[2px] after:left-0 after:h-1 after:w-10 after:bg-accent sm:text-[20px] sm:leading-6 sm:font-bold">{{ $title }}</h2>
    @if (! empty($href))
        <a href="{{ $href }}" class="mb-3 inline-flex items-center gap-2 text-[12px] font-medium tracking-[.7px] text-accent uppercase hover:text-accent-700">{{ __('View all items') }} <x-icon name="arrow-right" class="size-4" /></a>
    @endif
</div>
