{{-- No orders (for this filter). Uses $filtered and $clearAll from the page. --}}
<div class="ol-empty">
    <p class="sub">{{ $filtered ? 'No orders match. Try another status or clear the search.' : 'No orders yet.' }}</p>
    @if ($filtered)<button type="button" class="btn btn-ghost btn-sm" wire:click="{{ $clearAll }}">Clear filters</button>@endif
</div>
