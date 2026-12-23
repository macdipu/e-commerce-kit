{{-- Money summary. Params: $o (PrintableOrder), $totCls (extra class: grid), $totDue (label for the last line). --}}
<div class="tot {{ $totCls ?? '' }}">
    <div><span>Subtotal</span><span class="nw">{{ $k->money($o->subtotal) }}</span></div>
    @if ($o->discount)<div><span>Discount{{ $o->coupon ? ' ('.$o->coupon.')' : '' }}</span><span class="nw">−{{ $k->money($o->discount) }}</span></div>@endif
    <div><span>Delivery</span><span class="nw">{{ $k->money($o->delivery) }}</span></div>@if ($o->gift)<div><span>Gift wrap</span><span class="nw">{{ $k->money($o->gift) }}</span></div>@endif
    @if ($o->paid)
        <div><span>Total</span><span class="nw">{{ $k->money($o->total) }}</span></div>
        <div><span>Paid</span><span class="nw">−{{ $k->money($o->paid) }}</span></div>
    @endif
    @if ($o->vat)<div><span>VAT included</span><span>{{ $k->money($o->vat) }}</span></div>@endif
    <div class="due"><span>{{ $totDue ?? ($o->isCod() ? 'Amount due' : $o->paidWord('Paid in full')) }}</span><span class="nw">{{ $k->money($o->due) }}</span></div>
</div>
