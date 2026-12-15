@php
    $disk = Storage::disk(config('hellosquare.media_disk'));
    $before = $section->get('before');
    $after = $section->get('after');
@endphp
@if ($before && $after)
    <section class="mx-auto max-w-4xl px-4 py-10">
        @if ($h = $section->get('heading'))<h2 class="mb-6 text-center text-2xl font-bold sm:text-3xl">{{ $h }}</h2>@endif
        <div class="grid grid-cols-2 gap-3 sm:gap-5">
            @foreach ([[$before, $section->get('before_label')], [$after, $section->get('after_label')]] as [$img, $label])
                <figure class="relative overflow-hidden rounded-2xl">
                    <img src="{{ $disk->url($img) }}" alt="{{ $label }}" loading="lazy" class="aspect-[4/5] w-full object-cover">
                    @if ($label)<figcaption class="absolute top-3 left-3 rounded-full bg-black/70 px-3 py-1 text-sm font-bold text-white">{{ $label }}</figcaption>@endif
                </figure>
            @endforeach
        </div>
    </section>
@elseif ($builder ?? false)
    @include('landing.sections.empty', ['text' => 'Add the before and after photos.'])
@endif
