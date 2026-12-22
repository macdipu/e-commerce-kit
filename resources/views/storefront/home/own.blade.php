{{-- A home section the owner made (App\Domain\Content\HomeBlocks): text, photo or chosen products. Plain text only. --}}
@php
    $heading = $block['title'];
    $outside = $block['url'] && ! str_starts_with($block['url'], '/');
    $cards = $block['kind'] === 'products' ? collect($block['products'])->map(fn ($id) => $ownProducts->firstWhere('id', $id))->filter() : collect();
@endphp
@if ($block['kind'] === 'products' && $cards->isNotEmpty())
    <section class="mx-auto max-w-[1512px] px-3 pt-8 lg:px-4" @if ($heading) aria-labelledby="{{ $key }}" @else aria-label="{{ __('Products') }}" @endif>
        @if ($heading)@include('storefront.partials.section-head', ['id' => $key, 'title' => $heading, 'href' => $block['url']])@endif
        <x-carousel class="mt-7" gap="gap-5" :label="$heading ?: __('Products')">
            @foreach ($cards as $product)
                <x-product-card :product="$product" class="w-[calc((100%-20px)/2)] shrink-0 snap-start sm:w-[calc((100%-40px)/3)] lg:w-[calc((100%-80px)/5)]" />
            @endforeach
        </x-carousel>
    </section>
@elseif ($block['kind'] === 'photo' && $block['image'])
    <section class="mx-auto max-w-[1512px] px-3 pt-8 lg:px-4">
        @if ($block['url'])<a href="{{ $block['url'] }}" @if ($outside) target="_blank" rel="noopener" @endif class="block">@endif
        <img src="{{ Storage::disk(config('hellosquare.media_disk'))->url($block['image']) }}" alt="{{ $heading }}" loading="{{ $first ? 'eager' : 'lazy' }}" class="h-auto w-full rounded-lg">
        @if ($block['url'])</a>@endif
    </section>
@elseif ($block['kind'] === 'text' && ($heading || $block['body']))
    <section class="mx-auto max-w-3xl px-4 pt-10 text-center">
        @if ($heading)<h2 class="text-[20px] leading-7 font-semibold break-words text-[#232930] sm:text-[28px] sm:leading-9">{{ $heading }}</h2>@endif
        @if ($block['body'])<p class="mt-3 text-[15px] leading-7 break-words whitespace-pre-line text-[#646464]">{{ $block['body'] }}</p>@endif
        @if ($block['url'] && $block['button'])<a href="{{ $block['url'] }}" @if ($outside) target="_blank" rel="noopener" @endif class="mt-5 inline-block rounded-md bg-accent px-6 py-3 text-[14px] font-semibold text-white hover:bg-accent-700">{{ $block['button'] }}</a>@endif
    </section>
@endif
