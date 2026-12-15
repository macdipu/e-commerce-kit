{{-- Row checkbox for the selection bar (only for staff who can act on a selection). Needs $r. --}}
@if ($canUpdate)<input type="checkbox" class="cb" value="{{ $r['id'] }}" wire:model.live="selected" aria-label="Select order {{ $r['number'] }}">@endif
