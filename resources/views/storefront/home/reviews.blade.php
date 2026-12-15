{{-- Home section "reviews" (App\Domain\Content\HomeLayout): what customers say --}}
@if ($testimonials->isNotEmpty())
    <section class="mx-auto max-w-[1512px] px-3 pt-12 lg:px-4 lg:pt-16" aria-labelledby="say-heading">
        <h2 id="say-heading" class="sr-only">{{ __('What our customers say') }}</h2>
        <x-carousel :label="__('What our customers say')">
            @foreach ($testimonials as $review)
                <figure class="flex w-full shrink-0 snap-start flex-col rounded-xl border border-stone-200 bg-white p-6 sm:w-[calc((100%-16px)/2)] lg:w-[calc((100%-40px)/3)]">
                    <blockquote class="line-clamp-4 text-[15px] leading-relaxed text-[#555]">{{ $review->body }}</blockquote>
                    <x-stars :rating="$review->rating" size="size-5" class="mt-4" />
                    <figcaption class="mt-4 flex items-center gap-3">
                        @if ($review->avatar_path)<img src="{{ $review->avatarUrl() }}" alt="" width="48" height="48" loading="lazy" class="size-12 rounded-full object-cover">@else<span class="grid size-12 place-items-center rounded-full bg-accent-50 text-lg font-bold text-accent">{{ mb_substr($review->name, 0, 1) }}</span>@endif
                        <span>
                            <span class="block text-[15px] text-[#232930]">{{ $review->name }}</span>
                            <span class="block text-[12px] text-[#888]">{{ $review->is_verified ? __('Verified buyer') : __('Customer') }}@if ($review->source) · {{ $review->source->via() }}@endif</span>
                        </span>
                    </figcaption>
                </figure>
            @endforeach
        </x-carousel>
    </section>
@endif
