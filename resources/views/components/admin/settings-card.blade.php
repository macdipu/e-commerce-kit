{{-- A settings section, built like the design's cards:
     <section class="card"><div class="card-h">Title<span class="sp">actions</span></div><div style="padding:20px;…">body</div></section>
     :flush="true" for tables that run edge to edge; pad="16px" for the design's narrower switch lists;
     a <x-slot:head> replaces the plain title (e.g. icon + name). "sub" is shown as a help line at the top of the body. --}}
@props(['title' => null, 'sub' => null, 'flush' => false, 'pad' => '20px'])
<section {{ $attributes->merge(['class' => 'card']) }} @if ($flush) style="overflow:hidden;" @endif>
    @if ($title || isset($head) || isset($actions))
        <div class="card-h">@isset($head){{ $head }}@else{{ $title }}@endisset @isset($actions)<span class="sp" style="display:flex;flex-wrap:wrap;align-items:center;gap:8px">{{ $actions }}</span>@endisset</div>
    @endif
    @if ($flush)
        @if ($sub)<p class="help" style="padding:12px 20px 0">{{ $sub }}</p>@endif
        {{ $slot }}
    @else
        <div style="padding:{{ $pad }};display:flex;flex-direction:column;gap:16px">
            @if ($sub)<p class="help">{{ $sub }}</p>@endif
            {{ $slot }}
        </div>
    @endif
</section>
