{{-- Home section "reviews" (App\Domain\Content\HomeLayout): what customers say --}}
@if ($testimonials->isNotEmpty())
    <section class="shop-band mt-14 bg-brand-100 lg:mt-24" aria-labelledby="say-heading">
        <div class="shop-wrap py-12 lg:py-20">
        <h2 id="say-heading" class="shop-h2">{{ __('What our customers say') }}</h2>
        <x-carousel class="mt-6" :label="__('What our customers say')">
            @foreach ($testimonials as $review)
                <figure class="flex w-full shrink-0 snap-start flex-col rounded-3xl bg-white p-6 lg:p-8 sm:w-[calc((100%-16px)/2)] lg:w-[calc((100%-40px)/3)]">
                    <blockquote class="line-clamp-4 order-2 mt-3 text-[16px] leading-relaxed text-ink">{{ $review->body }}</blockquote>
                    <x-stars :rating="$review->rating" size="size-5" class="order-1 self-start" />
                    <figcaption class="order-3 mt-auto flex items-center gap-3 pt-5">
                        @if ($review->avatar_path)<img src="{{ $review->avatarUrl() }}" alt="" width="48" height="48" loading="lazy" class="size-12 rounded-full object-cover">@else<span class="grid size-12 place-items-center rounded-full bg-accent-50 text-lg font-bold text-accent-ink">{{ mb_substr($review->name, 0, 1) }}</span>@endif
                        <span>
                            <span class="block text-[15px] text-ink">{{ $review->name }}</span>
                            <span class="block text-[12px] text-muted">{{ $review->is_verified ? __('Verified buyer') : __('Customer') }}@if ($review->source) · {{ $review->source->via() }}@endif</span>
                        </span>
                    </figcaption>
                </figure>
            @endforeach
        </x-carousel>
        </div>
    </section>
@endif
