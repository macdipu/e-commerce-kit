{{-- Phone (masked for staff without the phone permission) with Call + WhatsApp. Needs $r; optional $contactSize (xs, sm). --}}
<span class="ol-line">{{ $r['phone'] }}@if ($r['canContact'])<x-admin.contact-buttons :phone="$r['order']->shipping_phone" :name="$r['name']" :order="$r['number']" :order-id="$r['order']->id" :size="$contactSize ?? 'xs'" />@endif</span>
