@php
    $heading = e((string) $section->get('heading'));
    // Highlighted words: found in the escaped headline and wrapped, so nothing typed can become markup.
    $mark = e(trim((string) $section->get('highlight')));
    if ($mark !== '' && str_contains($heading, $mark)) {
        $heading = \Illuminate\Support\Str::replaceFirst($mark, '<span class="text-accent">'.$mark.'</span>', $heading);
    }
    $left = $section->get('align', 'center') === 'left';
    $size = ['normal' => 'text-2xl sm:text-3xl', 'huge' => 'text-4xl sm:text-5xl'][$section->get('size', 'large')] ?? 'text-3xl sm:text-4xl';
@endphp
<section @class(['mx-auto max-w-3xl px-4 py-8', 'text-center' => ! $left])>
    @if ($eyebrow = $section->get('eyebrow'))<p class="mb-2 text-sm font-bold tracking-wide text-accent">{{ $eyebrow }}</p>@endif
    <h2 class="{{ $size }} leading-tight font-extrabold">{!! $heading !!}</h2>
    @if ($section->get('underline'))<span @class(['mt-4 block h-1.5 w-20 rounded-full bg-accent', 'mx-auto' => ! $left])></span>@endif
    @if ($sub = $section->get('subheading'))<p class="mt-4 text-lg leading-relaxed whitespace-pre-line text-stone-600">{{ $sub }}</p>@endif
</section>
