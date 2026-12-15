@props(['c' => null, 'phone', 'ring' => 44, 'orderId' => null, 'error' => null])
{{-- Saved courier records, compact: ring + Carrybee name, Pathao rating, Steadfast record, fraud reports. --}}
@if ($c)
    <div {{ $attributes->merge(['class' => 'flex items-center gap-3']) }}>
        <x-admin.success-ring :percent="$c['percent']" :size="$ring" :title="$c['total'] ? $c['delivered'].' of '.$c['total'].' parcels received at couriers' : 'Couriers did not share counts'" />
        <dl class="min-w-0 space-y-0.5 text-[12.5px] leading-snug" style="color:var(--ink-2)">
            @if ($c['name'])<div class="truncate"><dt class="sr-only">Name at Carrybee</dt><dd class="truncate font-medium" style="color:var(--ink)" title="Name at Carrybee">{{ $c['name'] }}</dd></div>@endif
            @if ($c['pathao'] || ($c['pathaoCount'] ?? null))<div class="flex gap-1" title="{{ ($c['pathaoCount'] ?? null) ? 'Pathao: received / total parcels, and its rating' : 'Pathao rating (count not available on this Pathao account)' }}"><dt class="muted">Pathao</dt><dd @class(['truncate font-medium', 'good' => $c['pathaoLevel'] === 'good', 'bad' => $c['pathaoLevel'] === 'bad'])>{{ implode(' · ', array_filter([$c['pathaoCount'] ?? null, $c['pathao']])) }}</dd></div>@endif
            @if ($c['steadfast'])<div class="flex gap-1" title="Steadfast: received / total parcels"><dt class="muted">Steadfast</dt><dd class="font-medium tabular-nums" style="color:var(--ink)">{{ $c['steadfast'] }}</dd></div>@endif
            @if ($c['reports'])<div class="bad flex items-center gap-1 font-medium"><x-icon name="warning" class="size-3.5" /><dt class="sr-only">Fraud reports</dt><dd>{{ $c['reports'] }} fraud {{ $c['reports'] === 1 ? 'report' : 'reports' }}</dd></div>@endif
        </dl>
    </div>
@elseif ($orderId)
    {{-- Ask the couriers right here; the ring replaces this button when the answer is saved. --}}
    <div {{ $attributes }}>
        <button type="button" wire:click="checkCourier({{ $orderId }})" wire:loading.attr="disabled" wire:target="checkCourier({{ $orderId }})" class="btn btn-ghost btn-xs">
            <x-icon name="shield-check" class="size-4" wire:loading.remove wire:target="checkCourier({{ $orderId }})" />
            <x-icon name="arrow-path" class="size-4 animate-spin" wire:loading wire:target="checkCourier({{ $orderId }})" />
            <span wire:loading.remove wire:target="checkCourier({{ $orderId }})">Check record</span>
            <span wire:loading wire:target="checkCourier({{ $orderId }})">Checking…</span>
        </button>
        @if ($error)<p class="mt-1 text-[12.5px]" style="color:var(--warn-ink)" role="status">{{ $error }}</p>@endif
    </div>
@else
    <a href="{{ route('admin.customers.check', ['phone' => $phone]) }}" wire:navigate {{ $attributes->merge(['class' => 'btn btn-ghost btn-xs']) }}>
        <x-icon name="shield-check" class="size-4" /> Check record
    </a>
@endif
