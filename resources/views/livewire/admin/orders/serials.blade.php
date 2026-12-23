@php use App\Domain\Warranty\Warranty; @endphp
<div>
@if ($items->isNotEmpty())
    <section class="card" aria-label="Serial numbers and warranty">
        <div class="card-h">Serial numbers and warranty</div>
        <div style="padding:20px;display:flex;flex-direction:column;gap:20px">
            @foreach ($items as $item)
                @php $until = Warranty::until($order, $item); @endphp
                <div style="display:flex;flex-direction:column;gap:8px" wire:key="serials-{{ $item->id }}">
                    <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center"><span class="v">{{ $item->quantity }} × {{ $item->name }}@if ($item->variant_title) ({{ $item->variant_title }})@endif</span>
                        @if ($until)<span class="chip {{ $until->isFuture() ? 'c-delivered' : 'c-draft' }}">{{ $until->isFuture() ? 'Covered until' : 'Warranty ended' }} {{ $until->format('d M Y') }}</span>
                        @elseif ($item->warranty_months)<span class="help">{{ Warranty::length($item->warranty_months, 'en') }} warranty, from the day of delivery</span>@endif
                    </div>
                    @if ($item->product?->has_serials || $item->serials->isNotEmpty())
                        <form wire:submit="save({{ $item->id }})" style="display:flex;flex-direction:column;gap:8px">
                            <label class="field"><span>Serial numbers <span class="help">(one on each line; a scanner works too)</span></span><textarea class="input" style="font-family:ui-monospace,monospace" rows="{{ min(8, max(2, $item->quantity)) }}" wire:model="lists.{{ $item->id }}" aria-label="Serial numbers of {{ $item->name }}"></textarea>@error('lists.'.$item->id)<span class="err" role="alert">{{ $message }}</span>@enderror</label>
                            <button type="submit" class="btn btn-ghost btn-sm" style="align-self:flex-start" wire:loading.attr="disabled">Save serial numbers</button>
                        </form>
                        @foreach ($item->serials as $s)
                            @if ($s->returned_at)
                                <p class="help" wire:key="s-{{ $s->id }}">{{ $s->serial }} came back on {{ $s->returned_at->format('d M Y') }}. <button type="button" class="link" wire:click="setReturned({{ $s->id }}, false)">Undo</button></p>
                            @elseif (in_array($order->status->value, ['delivered', 'partial_delivered', 'returned'], true))
                                <p class="help" wire:key="s-{{ $s->id }}">{{ $s->serial }} <button type="button" class="link" wire:click="setReturned({{ $s->id }}, true)">It came back</button></p>
                            @endif
                        @endforeach
                    @endif
                </div>
            @endforeach
        </div>
    </section>
@endif
</div>
