{{-- Open the order (icon). Needs $r. --}}
<a href="{{ $r['url'] }}" wire:navigate class="icon-btn icon-btn-sm ol-ai" title="Open order #{{ $r['number'] }}" aria-label="Open order #{{ $r['number'] }}"><x-admin.lucide name="external" class="i i-sm" /></a>
