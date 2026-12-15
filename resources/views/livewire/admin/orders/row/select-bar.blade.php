{{-- Card layouts have no table header: a slim "select all" line above the list instead. --}}
@if ($rows && $canUpdate)
    <label class="ol-sel">@include('livewire.admin.orders.row.check-all') Select all on this page</label>
@endif
