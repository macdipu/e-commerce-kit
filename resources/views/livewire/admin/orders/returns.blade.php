@php use App\Domain\Support\Money; @endphp
<div id="requests">
@if ($requests->isNotEmpty() || $returns->isNotEmpty() || $canRecord)
    <section class="card" aria-label="Requests and returns">
        <div class="card-h">Requests and returns
            @if ($canRecord && ! $receiving)<button type="button" class="btn btn-ghost btn-sm sp" wire:click="startReceive">Record items that came back</button>@endif
        </div>
        <div style="padding:20px;display:flex;flex-direction:column;gap:20px">
            @if ($requests->isEmpty() && $returns->isEmpty())<p class="help">Nothing came back yet{{ $order->status->value === 'partial_delivered' ? '. This order was partly delivered: record what came back, so stock and profit are right' : '' }}.</p>@endif

            @foreach ($requests as $r)
                <div style="display:flex;flex-direction:column;gap:8px" wire:key="request-{{ $r->id }}">
                    <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center"><span class="v">{{ $r->typeLabel() }} request</span><span class="{{ $r->chipClass() }}">{{ $r->statusLabel() }}</span><span class="help">{{ $r->created_at->format('d M, g:i a') }}</span></div>
                    @if ($r->items->isNotEmpty())<p>{{ $r->items->map(fn ($i) => $i->quantity.' × '.$i->orderItem?->name.($i->orderItem?->variant_title ? ' ('.$i->orderItem->variant_title.')' : ''))->implode(', ') }}</p>@endif
                    <p><span class="k">Why:</span> {{ $r->reason }}</p>
                    @if ($r->details)<p style="white-space:pre-line">{{ $r->details }}</p>@endif
                    @if ($r->photos)
                        <div style="display:flex;gap:8px;flex-wrap:wrap">@foreach ($r->photoUrls() as $n => $photo)<a href="{{ $photo['large'] }}" target="_blank" rel="noopener"><img src="{{ $photo['thumb'] }}" alt="Photo {{ $n + 1 }} from the customer" style="width:72px;height:72px;object-fit:cover;border-radius:8px;border:1px solid var(--line)"></a>@endforeach</div>
                    @endif
                    @if ($r->reply)<p><span class="k">Your answer:</span> {{ $r->reply }}@if ($r->decider) <span class="help">({{ $r->decider->name }})</span>@endif</p>@endif

                    @if ($canDecide && in_array($r->status, ['waiting', 'approved'], true) && ! $receiving)
                        <label class="field"><span>Answer to the customer <span class="help">({{ $r->status === 'waiting' ? 'needed when you refuse' : 'only to refuse after all' }})</span></span>
                            <input id="rq-reply-{{ $r->id }}" class="input" type="text" maxlength="500" wire:model="replies.{{ $r->id }}" placeholder="{{ $r->type === 'cancel' ? 'e.g. It is already packed and leaves today' : 'e.g. Send it to our shop in Mirpur 10, we pay the courier' }}">
                            @error('replies.'.$r->id)<span class="err" role="alert">{{ $message }}</span>@enderror
                        </label>
                        <div style="display:flex;gap:8px;flex-wrap:wrap">
                            @if ($r->status === 'waiting')
                                <button type="button" class="btn btn-primary btn-sm" wire:click="approve({{ $r->id }})" wire:loading.attr="disabled" @if ($r->type === 'cancel') wire:confirm="Cancel order {{ $order->order_number }}? Its stock goes back." @endif>{{ $r->type === 'cancel' ? 'Yes, cancel the order' : 'Accept' }}</button>
                            @else
                                <button type="button" class="btn btn-primary btn-sm" wire:click="startReceive({{ $r->id }})">The goods arrived</button>
                            @endif
                            <button type="button" class="btn btn-ghost btn-sm" wire:click="refuse({{ $r->id }})" wire:loading.attr="disabled">Refuse</button>
                        </div>
                    @endif
                    @if ($r->type === 'exchange' && in_array($r->status, ['approved', 'done'], true) && $canCreate)<p class="help">Send the other goods as a <a class="link" href="{{ route('admin.orders.create') }}" wire:navigate>new order</a>. Give a discount for what is already paid.</p>@endif
                </div>
            @endforeach

            @if ($receiving)
                <form wire:submit="receive" style="display:flex;flex-direction:column;gap:16px" aria-label="Items that came back">
                    <div class="scroll-x"><table class="tbl" style="min-width:420px">
                        <thead><tr><th scope="col">Came back</th><th scope="col" style="width:110px">Good</th><th scope="col" style="width:110px">Damaged</th></tr></thead>
                        <tbody>
                            @foreach ($order->items as $item)
                                @if (($left[$item->id] ?? 0) > 0)
                                    <tr wire:key="back-{{ $item->id }}">
                                        <td class="v">{{ $item->name }}@if ($item->variant_title) ({{ $item->variant_title }})@endif<span class="help" style="display:block">The customer has {{ $left[$item->id] }}</span></td>
                                        <td><input class="input" type="number" min="0" max="{{ $left[$item->id] }}" inputmode="numeric" wire:model.live.debounce.400ms="good.{{ $item->id }}" aria-label="Good units of {{ $item->name }}"></td>
                                        <td><input class="input" type="number" min="0" max="{{ $left[$item->id] }}" inputmode="numeric" wire:model.live.debounce.400ms="damaged.{{ $item->id }}" aria-label="Damaged units of {{ $item->name }}"></td>
                                    </tr>
                                @endif
                            @endforeach
                        </tbody>
                    </table></div>
                    @error('good.*')<p class="err">{{ $message }}</p>@enderror
                    @error('damaged.*')<p class="err">{{ $message }}</p>@enderror
                    <p class="help">Good items go back into stock. Damaged ones are recorded as a loss.</p>
                    @if (! $requestId)<label style="display:flex;gap:8px;align-items:center;cursor:pointer"><input type="checkbox" class="cb" wire:model.live="exchange"> The customer gets something else instead (exchange)</label>@endif
                    @if ($canMoney)
                        <label class="field"><span>Money you gave back by hand ({{ \App\Domain\Support\Money::symbol() }}) <span class="help">(optional)</span></span>
                            <input id="rq-amount" class="input" type="text" inputmode="decimal" maxlength="10" wire:model="amount" style="max-width:220px" @error('amount') aria-invalid="true" @enderror>
                            <span class="help">These items were sold for {{ Money::format($worth) }}. To send money back through a payment gateway, leave this empty and use Refund under Payment status.</span>
                            @error('amount')<span class="err">{{ $message }}</span>@enderror
                        </label>
                    @endif
                    <label class="field"><span>Note <span class="help">(optional)</span></span><input id="rq-note" class="input" type="text" maxlength="255" wire:model="note"></label>
                    @error('receive')<p class="err" role="alert">{{ $message }}</p>@enderror
                    <div style="display:flex;gap:8px"><button type="submit" class="btn btn-primary btn-sm" wire:loading.attr="disabled" wire:target="receive">Save</button><button type="button" class="btn btn-ghost btn-sm" wire:click="cancelReceive">Cancel</button></div>
                </form>
            @endif

            @if ($returns->isNotEmpty())
                <div>
                    <p class="v" style="margin-bottom:8px">Items that came back</p>
                    <ul style="display:flex;flex-direction:column;gap:8px;list-style:none;padding:0;margin:0">
                        @foreach ($returns as $back)
                            <li wire:key="return-{{ $back->id }}">{{ $back->items->map(fn ($i) => $i->quantity.' × '.$i->orderItem?->name.($i->damaged ? ' ('.$i->damaged.' damaged)' : ''))->implode(', ') }}{{ $back->is_exchange ? ' · exchange' : '' }}@if ($back->amount) · {{ Money::format($back->amount) }} given back @endif
                                <span class="help" style="display:block">{{ $back->created_at->format('d M, g:i a') }}@if ($back->user) · {{ $back->user->name }}@endif @if ($back->note) · {{ $back->note }}@endif</span></li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>
    </section>
@endif
</div>
