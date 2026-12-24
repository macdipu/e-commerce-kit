{{-- Layout "Call centre": made for the confirmation call. Phone first, then what to read out, what to check, the decision. --}}
<div class="ol-list">
    @include('livewire.admin.orders.row.select-bar')
    @forelse ($rows as $r)
        <article class="ol-card ol-cc" wire:key="order-{{ $r['id'] }}">
            <div>
                <span class="sub sm ol-line">@include('livewire.admin.orders.row.check'){{ $r['name'] }}</span>
                <span class="ol-phn">{{ $r['phone'] }}</span>
                @if ($r['canContact'])
                    @php $wa = \App\Domain\Support\Phone::toE164Digits((string) $r['order']->shipping_phone); $waText = trim('Hello '.$r['name'].', about your order '.$r['number'].'.'); @endphp
                    <div class="ol-big">
                        <a href="tel:{{ $r['order']->shipping_phone }}" data-hs-call data-number="{{ $r['order']->shipping_phone }}" data-order="{{ $r['order']->id }}" data-name="{{ $r['name'] }}" class="c" aria-label="Call {{ $r['name'] }}"><x-admin.lucide name="phone" class="i i-sm" />Call</a>
                        <a href="https://wa.me/{{ $wa }}?text={{ rawurlencode($waText) }}" target="_blank" rel="noopener" class="w" aria-label="WhatsApp {{ $r['name'] }}"><x-admin.whatsapp-icon class="i-sm" />WhatsApp</a>
                    </div>
                @endif
                @include('livewire.admin.orders.row.source', ['src' => $r['source'], 'srcSize' => 16, 'srcLabel' => 'kind'])
                @include('livewire.admin.orders.row.meta')
            </div>
            <div>
                <span class="k">Read out</span>
                <span>@include('livewire.admin.orders.row.stack', ['stkSize' => 40, 'stkMax' => 4])</span>
                <span class="ol-say">
                    @foreach ($r['items'] as $item)
                        <span>{{ $item['name'] }} @if ($item['variant'])<span class="muted">{{ $item['variant'] }}</span>@endif × {{ $item['qty'] }}</span>
                    @endforeach
                </span>
                <span class="ol-say"><b>{{ $r['total'] }}</b><span class="muted">incl. {{ $r['charge'] }} delivery · {{ $r['payText'] }} · {{ $r['collect'] }}</span></span>
            </div>
            <div>
                <span class="k">Check</span>
                @include('livewire.admin.orders.row.place', ['addrClamp' => false, 'zoneShort' => false])
                @include('livewire.admin.orders.row.trust', ['ringSize' => 38, 'trustMode' => 'pair'])
            </div>
            <div class="ol-dec">
                <span class="{{ $r['status']['class'] }}" title="{{ $r['status']['hint'] }}">{{ $r['status']['label'] }}</span>
                @include('livewire.admin.orders.row.actions', ['actMode' => 'buttons'])
                <span class="sub xs" style="text-align:center"><a href="{{ $r['url'] }}" wire:navigate class="ol-oid link">#{{ $r['number'] }}</a> · {{ $r['time'] }}, {{ $r['day'] }}</span>
            </div>
        </article>
    @empty
        <div class="card">@include('livewire.admin.orders.row.empty')</div>
    @endforelse
</div>
