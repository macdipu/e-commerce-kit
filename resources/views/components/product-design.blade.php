@props(['design', 'product'])
@php
    // The owner's own design for this product (D-060). It sits in a shadow root: its CSS cannot reach the
    // header, the buy box or checkout, and the shop's CSS does not change it. "contain" keeps anything
    // positioned "fixed" inside this box, so a design can never cover the page. HTML was cleaned on save
    // (no scripts, forms or unknown iframes); CSS cannot leave its <style> tag (no "<").
    $disk = Storage::disk(config('hellosquare.media_disk'));
    $css = \App\Domain\Content\CustomCss::clean($design['css']);
@endphp
<div id="product-design" {{ $attributes->merge(['class' => 'scroll-mt-4']) }} data-product-design>
    <template shadowrootmode="open">
        <style>
            :host { display: block; contain: layout paint; }
            .hs-page { background: #fff; border-radius: 6px; padding: 24px; box-shadow: 0 2px 4px rgba(0,0,0,.08); color: #232930; font-size: 15px; line-height: 1.65; overflow-wrap: anywhere; }
            .hs-page > * + * { margin-top: 16px; }
            .hs-page img, .hs-page video, .hs-page iframe { max-width: 100%; }
            .hs-page img, .hs-page video { height: auto; }
            .hs-page iframe { border: 0; }
            .hs-page a { color: var(--color-accent, #f2852a); }
            .hs-page table { border-collapse: collapse; width: 100%; }
            .hs-page td, .hs-page th { border: 1px solid #e7e5e4; padding: 8px; }
            .hs-text > :first-child, .hs-html > :first-child { margin-top: 0; }
            .hs-img { display: block; margin-left: auto; margin-right: auto; }
            .hs-img img { display: block; width: 100%; border-radius: 4px; }
            .hs-img.wide { max-width: 800px; }
            .hs-img.narrow { max-width: 480px; }
            .hs-cta { text-align: center; }
            .hs-btn { display: inline-block; background: var(--color-accent, #f2852a); color: #fff !important; padding: 14px 32px; border-radius: 6px; font-weight: 700; font-size: 16px; text-decoration: none; }
            .hs-btn:hover { filter: brightness(.95); }
            @media (max-width: 640px) { .hs-page { padding: 16px; } }
        </style>
        @if ($css !== '')<style>{!! $css !!}</style>@endif
        <div class="hs-page" part="page">
            @foreach ($design['blocks'] as $block)
                @switch($block['type'])
                    @case('text')
                        @if ($block['html'] !== '')<div class="hs-block hs-text">{!! $block['html'] !!}</div>@endif
                        @break
                    @case('html')
                        @if ($block['html'] !== '')<div class="hs-block hs-html">{!! $block['html'] !!}</div>@endif
                        @break
                    @case('image')
                        @if ($block['path'] !== '')
                            @php $img = '<img src="'.e($disk->url($block['path'])).'" alt="'.e($block['alt'] ?: $product->name).'" loading="lazy" decoding="async">'; @endphp
                            <figure class="hs-block hs-img {{ $block['width'] }}" style="margin:0 auto">
                                @if ($block['link'] !== '')<a href="{{ $block['link'] }}" @if (str_starts_with($block['link'], 'http')) target="_blank" rel="noopener" @endif>{!! $img !!}</a>@else{!! $img !!}@endif
                            </figure>
                        @endif
                        @break
                    @case('button')
                        <p class="hs-block hs-cta"><a class="hs-btn" href="{{ $block['link'] }}">{{ $block['text'] }}</a></p>
                        @break
                @endswitch
            @endforeach
        </div>
    </template>
</div>
{{-- Browsers without declarative shadow DOM: attach the same content by script (same isolation). --}}
<script>(function (h) { var t = h && !h.shadowRoot && h.querySelector(':scope > template[shadowrootmode]'); if (t) { h.attachShadow({ mode: 'open' }).appendChild(t.content); t.remove(); } })(document.currentScript.previousElementSibling);</script>
