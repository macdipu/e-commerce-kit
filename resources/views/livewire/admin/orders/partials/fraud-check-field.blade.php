{{-- Next to the phone number on Create order: the courier delivery record (all couriers) and this shop's own orders. --}}
<div class="field"><span>{{ $canCheck ? 'Fraud check' : 'Customer type' }}</span>
    @if ($canCheck)
        <div class="oc-rec" aria-live="polite">
            @if (! $lookupPhone)
                <span class="muted">Type the phone number to see the customer's delivery record.</span>
            @else
                <div class="oc-rec-h" wire:loading.remove wire:target="phone,checkCourier">
                    @if ($courierSummary && $courierSummary['total'])
                        @php $p = $courierSummary['percent']; @endphp
                        <span class="risk {{ $p === null ? 'none' : ($p < 50 ? 'high' : ($p < 70 ? 'med' : '')) }}"><b>{{ $p === null ? 'Unknown' : ($p < 50 ? 'High risk' : ($p < 70 ? 'Medium risk' : 'Low risk')) }}</b></span>
                        <span>Delivered <b>{{ $courierSummary['delivered'] }}</b> of {{ $courierSummary['total'] }} parcels{{ $p !== null ? ' ('.$p.'%)' : '' }}</span>
                    @elseif ($courierSummary)
                        <span class="risk none">No parcels with any courier yet</span>
                    @elseif ($courierError)
                        <span class="bad">{{ $courierError }}</span>
                    @else
                        <span class="muted">No courier record for this number yet.</span>
                    @endif
                    @if (! $courierSummary)
                        <button type="button" class="btn btn-outline btn-sm" wire:click="checkCourier">Check now</button>
                    @elseif ($canSeePhone)
                        <a href="{{ route('admin.customers.check', ['phone' => $lookupPhone]) }}" target="_blank" class="btn btn-outline btn-sm">Open full check</a>
                    @endif
                </div>
                <span class="muted" wire:loading.flex wire:target="phone,checkCourier" style="align-items:center;gap:8px"><span class="pp-spin" style="position:static"></span> Checking the couriers…</span>
                @if ($courierSummary && $courierSummary['reports'])<span class="bad"><b>{{ $courierSummary['reports'] }} fraud {{ $courierSummary['reports'] === 1 ? 'report' : 'reports' }}</b> from other shops</span>@endif
                <span class="k">
                    @if ($existingCustomer)
                        This shop: {{ $existingCustomer->orders_count }} {{ $existingCustomer->orders_count === 1 ? 'order' : 'orders' }}, {{ $existingCustomer->delivered_count }} delivered, <span @class(['bad' => $existingCustomer->returned_count > 0])>{{ $existingCustomer->returned_count }} returned</span>@if ($existingCustomer->is_blocked) · <b class="bad">BLOCKED</b>@endif
                    @else
                        This shop: new customer
                    @endif
                </span>
            @endif
        </div>
    @elseif ($existingCustomer)
        <p class="input" style="display:flex;align-items:center" title="Found from the phone number">Existing customer: {{ $existingCustomer->orders_count }} orders</p>
        <span class="help">{{ $existingCustomer->delivered_count }} delivered, <span @class(['bad' => $existingCustomer->returned_count > 0])>{{ $existingCustomer->returned_count }} returned</span>@if ($existingCustomer->is_blocked) · <b class="bad">BLOCKED</b>@endif</span>
    @else
        <p class="input muted" style="display:flex;align-items:center" title="Found from the phone number">{{ $lookupPhone ? 'New customer' : 'Type the phone number first' }}</p>
    @endif
</div>
