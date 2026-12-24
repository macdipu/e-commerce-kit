{{-- A home section the owner made (App\Domain\Content\HomeBlocks): text, photo or chosen products. Plain text only. --}}
@php
    $heading = $block['title'];
    $outside = $block['url'] && ! str_starts_with($block['url'], '/');
    $cards = $block['kind'] === 'products' ? collect($block['products'])->map(fn ($id) => $ownProducts->firstWhere('id', $id))->filter() : collect();
@endphp
@if ($block['kind'] === 'products' && $cards->isNotEmpty())
    <section class="shop-wrap pt-12 lg:pt-20" @if ($heading) aria-labelledby="{{ $key }}" @else aria-label="{{ __('Products') }}" @endif>
        @if ($heading)@include('storefront.partials.section-head', ['id' => $key, 'title' => $heading, 'href' => $block['url']])@endif
        <x-carousel :arrows="true" :dots="false" class="mt-6" gap="gap-4 lg:gap-6" :label="$heading ?: __('Products')">
            @foreach ($cards as $product)
                <x-product-card :product="$product" class="w-[calc((100%-16px)/2)] shrink-0 snap-start sm:w-[calc((100%-32px)/3)] lg:w-[calc((100%-96px)/5)]" />
            @endforeach
        </x-carousel>
    </section>
@elseif ($block['kind'] === 'photo' && $block['image'])
    <section class="shop-wrap pt-12 lg:pt-20">
        @if ($block['url'])<a href="{{ $block['url'] }}" @if ($outside) target="_blank" rel="noopener" @endif class="block">@endif
        <img src="{{ Storage::disk(config('ecom.media_disk'))->url($block['image']) }}" alt="{{ $heading }}" loading="{{ $first ? 'eager' : 'lazy' }}" class="h-auto w-full rounded-3xl">
        @if ($block['url'])</a>@endif
    </section>
@elseif ($block['kind'] === 'text' && ($heading || $block['body']))
    <section class="mx-auto max-w-3xl px-4 pt-10 text-center">
        @if ($heading)<h2 class="shop-h2 break-words">{{ $heading }}</h2>@endif
        @if ($block['body'])<p class="mt-3 text-[15px] leading-7 break-words whitespace-pre-line text-muted">{{ $block['body'] }}</p>@endif
        @if ($block['url'] && $block['button'])<a href="{{ $block['url'] }}" @if ($outside) target="_blank" rel="noopener" @endif class="shop-btn mt-5">{{ $block['button'] }}</a>@endif
    </section>
@endif
