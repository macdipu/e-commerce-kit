{{-- "Select all on this page" checkbox. Uses $pageIds and $selected from the page. --}}
<input type="checkbox" class="cb" aria-label="Select all orders on this page" @checked($pageIds && count(array_intersect($pageIds, array_map('strval', $selected))) === count($pageIds)) x-on:change="$wire.set('selected', $event.target.checked ? @js($pageIds) : [])">
