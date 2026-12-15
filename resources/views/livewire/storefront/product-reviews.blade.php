@php
    $avg = $product->review_count > 0 ? $product->rating_avg / 100 : 0;
    $recommended = $total > 0 ? round(($breakdown[5] + $breakdown[4]) / $total * 100, 2) : 0;
@endphp
<section class="rounded-md bg-white p-5 shadow-[0_2px_4px_rgba(0,0,0,.08)] sm:p-6" aria-labelledby="reviews-heading">
    <h2 id="reviews-heading" class="sr-only">{{ __('Customer reviews') }}</h2>
    <div class="grid gap-10 lg:grid-cols-[1fr_2fr]">
        {{-- Summary --}}
        <div class="pt-4">
            <div class="flex items-center gap-4">
                <span class="text-[56px] leading-none font-bold text-[#232930]">{{ number_format($avg, 1) }}</span>
                <span>
                    <span class="block text-[14px] text-[#646464]">{{ __('Average Rating') }}</span>
                    <span class="flex items-center gap-1.5 text-[12px] text-[#888]"><x-stars :rating="$avg" size="size-3.5" /> ({{ __(':count Reviews', ['count' => $total]) }})</span>
                </span>
            </div>
            <p class="mt-3 flex items-baseline gap-4"><span class="text-[24px] font-semibold text-[#232930]">{{ number_format($recommended, 2) }}%</span> <span class="text-[14px] text-[#646464]">{{ __('Recommended') }}</span></p>
            <ul class="mt-4 space-y-2.5">
                @foreach ($breakdown as $stars => $count)
                    <li class="flex items-center gap-4 text-[12px] text-[#646464]">
                        <x-stars :rating="$stars" size="size-3.5" />
                        <span class="h-1.5 flex-1 overflow-hidden rounded-full bg-stone-200"><span class="block h-full rounded-full bg-amber-400" style="width: {{ $total ? round($count / $total * 100) : 0 }}%"></span></span>
                        <span class="w-9 text-right">{{ $total ? round($count / $total * 100) : 0 }}%</span>
                    </li>
                @endforeach
            </ul>
        </div>

        {{-- Submit a review --}}
        <div>
            <h3 class="relative inline-block pb-2 text-[20px] font-bold text-[#232930] after:absolute after:bottom-0 after:left-0 after:h-[3px] after:w-[60px] after:bg-accent">{{ __('Submit Your Review') }}</h3>
            @if ($submitted)
                <p class="mt-5 rounded-md bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">{{ __('Thank you! Your review will appear after we check it.') }}</p>
            @elseif (! $enabled)
                <p class="mt-5 text-sm text-[#646464]">{{ __('Reviews are closed for now.') }}</p>
            @elseif (! $signedIn)
                <p class="mt-5 text-[14px] text-[#646464]">{{ __('Sign in to review this product. Customers who received it get a “Verified purchase” badge.') }}</p>
                <a href="{{ $signInUrl }}" class="mt-3 inline-flex h-11 items-center rounded-md bg-accent px-6 text-[14px] font-semibold text-white hover:bg-accent-700">{{ __('Sign in to review') }}</a>
            @else
                <form wire:submit="submit" class="mt-5 grid gap-4 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label for="rv-body" class="mb-2 block text-[15px] text-[#232930]">{{ __('Write your opinion about the product') }}</label>
                        <textarea id="rv-body" wire:model="body" rows="5" maxlength="2000" placeholder="{{ __('Write your review here...') }}" class="w-full rounded-[4px] border border-stone-300 px-4 py-3 text-[14px] focus:border-accent focus:outline-none"></textarea>
                        @error('body')<p class="hs-error">{{ $message }}</p>@enderror
                    </div>
                    <div class="sm:col-span-2">
                        <label for="rv-name" class="mb-2 block text-[14px] text-[#232930]">{{ __('Name shown with your review') }} *</label>
                        <input id="rv-name" type="text" wire:model="name" maxlength="80" autocomplete="name" class="h-11 w-full rounded-[4px] border border-stone-300 px-4 text-[14px] focus:border-accent focus:outline-none sm:max-w-sm">
                        @error('name')<p class="hs-error">{{ $message }}</p>@enderror
                    </div>
                    <div class="sm:col-span-2">
                        <span class="mb-2 block text-[14px] text-[#232930]">{{ __('Upload Images (Optional)') }}</span>
                        <label for="rv-photos" class="flex cursor-pointer flex-col items-center justify-center rounded-md border-2 border-dashed border-stone-300 px-4 py-7 text-center hover:border-accent">
                            <svg viewBox="0 0 24 24" class="size-8 text-blue-600" fill="currentColor" aria-hidden="true"><path d="M19.35 10.04A7.49 7.49 0 0 0 12 4C9.11 4 6.6 5.64 5.35 8.04A5.994 5.994 0 0 0 0 14c0 3.31 2.69 6 6 6h13c2.76 0 5-2.24 5-5 0-2.64-2.05-4.78-4.65-4.96M14 13v4h-4v-4H7l5-5 5 5z"/></svg>
                            <span class="mt-2 text-[15px] font-semibold text-[#232930]">{{ __('Drag & Drop Images Here') }}</span>
                            <span class="mt-2 text-[13px] text-[#646464]">{{ __('or click to browse files (3 max)') }}</span>
                            <span wire:loading wire:target="photos" class="mt-2 text-[12px] text-accent">{{ __('Uploading…') }}</span>
                            @if ($photos)<span class="mt-2 text-[12px] text-emerald-700">{{ __(':count selected', ['count' => count($photos)]) }}</span>@endif
                        </label>
                        <input id="rv-photos" type="file" wire:model="photos" multiple accept="image/jpeg,image/png,image/webp" class="sr-only">
                        @error('photos')<p class="hs-error">{{ $message }}</p>@enderror
                        @error('photos.*')<p class="hs-error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="rv-rating" class="mb-2 block text-[14px] text-[#232930]">{{ __('Your Rating') }}:</label>
                        <select id="rv-rating" wire:model="rating" class="h-11 w-full rounded-[4px] border border-stone-300 px-4 text-[14px] text-[#444] focus:border-accent focus:outline-none">
                            @for ($i = 5; $i >= 1; $i--)<option value="{{ $i }}">{{ __(':n stars', ['n' => $i]) }}</option>@endfor
                        </select>
                    </div>
                    <div class="flex items-end justify-end">
                        <button type="submit" wire:loading.attr="disabled" class="h-11 rounded-[4px] bg-[#444] px-8 text-[14px] font-semibold text-white uppercase hover:bg-[#232930]">{{ __('Submit Review') }}</button>
                    </div>
                </form>
            @endif
        </div>
    </div>

    @if ($reviews->isNotEmpty())
        <div class="mt-8 divide-y divide-stone-100 border-t border-stone-100">
            @foreach ($reviews as $review)
                <article class="py-5" wire:key="rv-{{ $review->id }}">
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                        @if ($review->avatarUrl())
                            <img src="{{ $review->avatarUrl() }}" alt="" width="36" height="36" loading="lazy" class="size-9 rounded-full object-cover">
                        @else
                            <span class="grid size-9 place-items-center rounded-full bg-accent-50 text-sm font-bold text-accent">{{ mb_substr($review->name, 0, 1) }}</span>
                        @endif
                        <p class="font-semibold text-[#232930]">{{ $review->name }}</p>
                        <x-stars :rating="$review->rating" size="size-3.5" />
                        @if ($review->is_verified)<span class="rounded-[4px] bg-emerald-50 px-1.5 py-0.5 text-[11px] font-semibold text-emerald-700">{{ __('Verified purchase') }}</span>@endif
                        @if ($review->source)
                            @if ($review->source_link)<a href="{{ $review->source_link }}" target="_blank" rel="noopener nofollow" class="rounded-[4px] bg-stone-100 px-1.5 py-0.5 text-[11px] font-semibold text-[#555] hover:underline">{{ $review->source->via() }}</a>@else<span class="rounded-[4px] bg-stone-100 px-1.5 py-0.5 text-[11px] font-semibold text-[#555]">{{ $review->source->via() }}</span>@endif
                        @endif
                        @if ($review->is_demo)<span class="rounded-[4px] bg-amber-50 px-1.5 py-0.5 text-[11px] font-semibold text-amber-700">{{ __('Sample review') }}</span>@endif
                        <time class="text-xs text-[#888]" datetime="{{ $review->created_at->toDateString() }}">{{ $review->created_at->translatedFormat('j M Y') }}</time>
                    </div>
                    <p class="mt-2 text-[14px] leading-relaxed whitespace-pre-line text-[#444]">{{ $review->body }}</p>
                    @if ($review->images || $review->screenshot)
                        <div class="mt-3 flex flex-wrap gap-2">
                            @if ($shot = $review->screenshotUrls())
                                <a href="{{ $shot['large'] }}" target="_blank" rel="noopener" class="relative"><img src="{{ $shot['thumb'] }}" alt="{{ __('Screenshot of the original review') }}" width="120" height="80" loading="lazy" class="h-20 w-[120px] rounded border border-stone-200 object-cover object-top"><span class="absolute bottom-1 left-1 rounded bg-black/60 px-1 text-[10px] text-white">{{ __('Original') }}</span></a>
                            @endif
                            @foreach ($review->imageUrls() as $img)
                                <a href="{{ $img['large'] }}" target="_blank" rel="noopener"><img src="{{ $img['thumb'] }}" alt="{{ __('Customer photo') }}" width="80" height="80" loading="lazy" class="size-20 rounded object-cover"></a>
                            @endforeach
                        </div>
                    @endif
                    @if ($review->reply)
                        <div class="mt-3 rounded-md bg-[#f4f4f4] px-4 py-3 text-sm">
                            <p class="font-semibold text-[#232930]">{{ __('Reply from the shop') }}</p>
                            <p class="mt-1 whitespace-pre-line text-[#444]">{{ $review->reply }}</p>
                        </div>
                    @endif
                </article>
            @endforeach
        </div>
        @if ($total > $reviews->count())
            <button type="button" wire:click="more" class="mt-2 text-[14px] font-semibold text-accent underline">{{ __('Show more reviews') }}</button>
        @endif
    @endif
</section>
