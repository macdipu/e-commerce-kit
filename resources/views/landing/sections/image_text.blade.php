@php
    $disk = Storage::disk(config('hellosquare.media_disk'));
    // No photo of its own: the first product's photo.
    $img = $section->get('image') ? $disk->url($section->get('image')) : $page->products->first()?->product?->primaryImage?->url('large');
    $shape = \App\Domain\Landing\SectionTypes::SHAPE_CLASSES[$section->get('shape', 'natural')] ?? '';
    $right = $section->get('side', 'left') === 'right';
@endphp
<section class="mx-auto max-w-5xl px-4 py-10">
    <div @class(['items-center gap-8', 'grid md:grid-cols-2' => $img])>
        @if ($img)<img src="{{ $img }}" alt="" loading="lazy" @class([$shape, 'w-full rounded-2xl shadow-lg', 'md:order-2' => $right])>@endif
        <div>
            <h2 class="text-2xl leading-snug font-bold sm:text-3xl">{{ $section->get('heading') }}</h2>
            @if ($t = $section->get('text'))<p class="mt-4 text-lg leading-relaxed whitespace-pre-line text-stone-600">{{ $t }}</p>@endif
            @if ($section->get('show_button'))
                <a href="#order" class="mt-6 inline-flex rounded-xl bg-accent px-7 py-3.5 text-lg font-bold text-white shadow-lg">{{ $section->get('button_text') ?: $buttonText }}</a>
            @endif
        </div>
    </div>
</section>
