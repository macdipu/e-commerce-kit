@php use App\Domain\Support\Money; $list = $section->get('layout') === 'list'; @endphp
@if ($page->products->contains(fn ($lp) => $lp->product))
<section class="mx-auto max-w-5xl px-4 py-10">
    @if ($h = $section->get('heading'))<h2 class="text-center text-2xl font-bold sm:text-3xl">{{ $h }}</h2>@endif
    @if ($s = $section->get('subheading'))<p class="mx-auto mt-2 max-w-2xl text-center text-stone-600">{{ $s }}</p>@endif
    <div @class(['mt-8 grid gap-4', 'sm:grid-cols-2 lg:grid-cols-3' => ! $list, 'mx-auto max-w-3xl' => $list])>
        @foreach ($page->products as $lp)
            @continue(! $lp->product)
            @php
                $regular = $lp->variant->price ?? $lp->product->price;
                $price = $lp->offer_price ?? $regular;
            @endphp
            <div @class(['overflow-hidden rounded-2xl border border-stone-200 bg-white', 'sm:flex' => $list])>
                @if ($lp->product->primaryImage)<img src="{{ $lp->product->primaryImage->url('card') }}" alt="{{ $lp->product->name }}" width="480" height="480" loading="lazy" @class(['aspect-square w-full object-cover', 'sm:w-64 sm:shrink-0' => $list])>@endif
                <div class="p-4 {{ $list ? 'sm:self-center sm:p-6' : '' }}">
                    @if ($lp->label)<p class="mb-1 text-xs font-bold tracking-wide text-accent-700 uppercase">{{ $lp->label }}</p>@endif
                    <h3 @class(['font-semibold', 'text-xl' => $list])>{{ $lp->product->name }}@if ($lp->variant) — {{ $lp->variant->title }}@endif</h3>
                    <p class="mt-2"><span class="text-xl font-bold text-brand-700">{{ Money::format($price) }}</span>
                        @if ($price < $regular)<span class="ml-1 text-sm text-stone-400 line-through">{{ Money::format($regular) }}</span>@endif</p>
                    @if ($list)<a href="#order" class="mt-4 inline-flex rounded-xl bg-accent px-5 py-2.5 font-bold text-white">{{ $buttonText }}</a>@endif
                </div>
            </div>
        @endforeach
    </div>
</section>
@elseif ($builder ?? false)
    @include('landing.sections.empty', ['text' => 'Connect a product (Products tab).'])
@endif
