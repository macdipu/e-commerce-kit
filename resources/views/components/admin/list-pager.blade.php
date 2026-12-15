@props([
    'paginator',
    'noun' => 'items',      // plural, e.g. "products"
    'one' => null,          // singular, e.g. "product"
])
{{-- The design's list footer: "Showing 10 of 248 orders" + Previous / page numbers / Next. --}}
@php
    $p = $paginator;
    $pageName = $p->getPageName();
    $current = $p->currentPage();
    $last = $p->lastPage();
    $from = max(1, min($current - 2, $last - 4));
    $to = min($last, $from + 4);
@endphp
@if ($p->total() > 0 && $p->count() === 0)
    {{-- Past the last page (e.g. the last row on it was deleted, or a typed ?page=999). --}}
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px">
        <span class="sub">This page is empty. There are {{ number_format($p->total()) }} {{ $p->total() === 1 && $one ? $one : $noun }} on {{ $last }} {{ $last === 1 ? 'page' : 'pages' }}.</span>
        <button type="button" class="btn btn-primary btn-sm" wire:click="gotoPage({{ $last }}, '{{ $pageName }}')">Go to page {{ $last }}</button>
    </div>
@elseif ($p->total() > 0)
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px">
        <span class="sub">Showing {{ number_format($p->count()) }} of {{ number_format($p->total()) }} {{ $p->total() === 1 && $one ? $one : $noun }}</span>
        @if ($last > 1)
            <span style="display:flex;gap:8px;flex-wrap:wrap">
                <button type="button" class="btn btn-ghost btn-sm" wire:click="previousPage('{{ $pageName }}')" @disabled($p->onFirstPage())>Previous</button>
                @for ($n = $from; $n <= $to; $n++)
                    <button type="button" class="btn {{ $n === $current ? 'btn-primary' : 'btn-ghost' }} btn-sm" wire:click="gotoPage({{ $n }}, '{{ $pageName }}')" @if ($n === $current) aria-current="page" @endif>{{ $n }}</button>
                @endfor
                <button type="button" class="btn btn-ghost btn-sm" wire:click="nextPage('{{ $pageName }}')" @disabled(! $p->hasMorePages())>Next</button>
            </span>
        @endif
    </div>
@endif
