@php
    $disk = Storage::disk(config('hellosquare.media_disk'));
    $url = (string) $section->get('youtube_url');
    $file = $section->get('source') === 'upload' ? (string) $section->get('video_file') : '';
    $youtube = $file === '' && preg_match('~(?:youtu\.be/|v=|shorts/|embed/)([A-Za-z0-9_-]{11})~', $url, $m) ? $m[1] : null;
    $facebook = $file === '' && ! $youtube && preg_match('~^https://(www\.|m\.|web\.)?(facebook\.com|fb\.watch)/~i', $url) ? $url : null;
    $poster = $section->get('poster') ? $disk->url($section->get('poster')) : null;
    $autoplay = (bool) $section->get('autoplay');
@endphp
@if ($file !== '' || $youtube || $facebook)
    <section class="mx-auto max-w-3xl px-4 py-10">
        @if ($h = $section->get('heading'))<h2 class="mb-6 text-center text-2xl font-bold sm:text-3xl">{{ $h }}</h2>@endif
        @if ($file !== '')
            <video class="w-full rounded-2xl bg-stone-900" src="{{ $disk->url($file) }}" @if ($poster) poster="{{ $poster }}" @endif playsinline preload="metadata"
                   @if ($autoplay) autoplay muted loop @else controls @endif></video>
        @else
            <div class="aspect-video overflow-hidden rounded-2xl bg-stone-900" x-data="{ play: false }">
                <button type="button" x-show="!play" x-on:click="play = true" class="relative size-full" aria-label="{{ __('Play video') }}">
                    @if ($poster || $youtube)<img src="{{ $poster ?: 'https://i.ytimg.com/vi/'.$youtube.'/hqdefault.jpg' }}" alt="" loading="lazy" class="size-full object-cover opacity-80">@endif
                    <span class="absolute inset-0 grid place-items-center"><span class="grid size-16 place-items-center rounded-full bg-white/90 text-2xl text-red-600">▶</span></span>
                </button>
                <template x-if="play">
                    @if ($youtube)
                        <iframe class="size-full" src="https://www.youtube-nocookie.com/embed/{{ $youtube }}?autoplay=1" title="Video" allow="autoplay; encrypted-media; picture-in-picture" allowfullscreen></iframe>
                    @else
                        <iframe class="size-full" src="https://www.facebook.com/plugins/video.php?href={{ urlencode($facebook) }}&show_text=false&autoplay=true" title="Video" allow="autoplay; encrypted-media; picture-in-picture" allowfullscreen></iframe>
                    @endif
                </template>
            </div>
        @endif
    </section>
@elseif ($builder ?? false)
    @include('landing.sections.empty', ['text' => $section->get('source') === 'upload' ? 'Upload a video file.' : 'Add a YouTube or Facebook video link.'])
@endif
