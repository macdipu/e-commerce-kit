@php use App\Domain\Checkout\OrderQuestions; use App\Domain\Support\Money; @endphp
<div style="display:flex;flex-direction:column;gap:20px" wire:poll.10s.keep-alive="look"
     x-data="{
        sound: false, ctx: null,
        turn() { this.sound = ! this.sound; if (this.sound) { this.ctx ??= new (window.AudioContext || window.webkitAudioContext)(); this.ctx.resume(); this.ring(); } },
        ring() {
            if (! this.sound || ! this.ctx) return;
            [0, .25, .5].forEach((wait) => { const o = this.ctx.createOscillator(), g = this.ctx.createGain(); o.frequency.value = 880; g.gain.value = .25; o.connect(g); g.connect(this.ctx.destination); o.start(this.ctx.currentTime + wait); o.stop(this.ctx.currentTime + wait + .15); });
        },
     }" x-on:kitchen-new-order.window="ring()">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end">
        <div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Kitchen</h1><p class="sub">New orders show here by themselves.</p></div>
        <button type="button" class="btn btn-outline" x-on:click="turn()" :aria-pressed="sound.toString()"><x-admin.lucide name="bell" class="i" width="18" height="18" /> <span x-text="sound ? 'Sound is on' : 'Turn on sound'">Turn on sound</span></button>
    </div>
    @if ($error)<div class="banner-note bad" role="alert"><span>{{ $error }}</span></div>@endif
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,270px),1fr));gap:16px;align-items:start">
        @foreach ($columns as $key => $column)
            <section class="card" aria-label="{{ $column['name'] }}" data-kitchen="{{ $key }}">
                <div class="card-h">{{ $column['name'] }} <span class="chip c-info no-dot sp">{{ $column['orders']->count() }}</span></div>
                <div style="padding:14px;display:flex;flex-direction:column;gap:14px">
                    @forelse ($column['orders'] as $order)
                        @php $due = $order->amountDue(); $since = (int) ($order->wanted_from ?? $order->placed_at)->diffInMinutes(now()); @endphp
                        <article class="ocard" style="padding:14px;display:flex;flex-direction:column;gap:10px" wire:key="k-{{ $order->id }}">
                            <div style="display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap"><b style="font-size:17px">{{ $order->handoverText() }}</b><span class="k">{{ $order->order_number }}</span></div>
                            <p class="k">{{ $order->shipping_name }} · @if ($order->wanted_from)<b class="v">{{ $order->wantedText() }}</b>@else<span @if ($since >= 30) style="color:var(--bad)" @endif>{{ $since < 1 ? 'just now' : $since.' min ago' }}</span>@endif</p>
                            <ul style="display:flex;flex-direction:column;gap:8px;font-size:16px">
                                @foreach ($order->items as $item)
                                    <li><b>{{ $item->quantity }} ×</b> {{ $item->name }}@if ($item->variant_title) ({{ $item->variant_title }})@endif
                                        @foreach ($item->answers ?? [] as $a)<span class="k" style="display:block;font-size:14px">{{ $a['question'] }}: <b class="v">{{ $a['answer'] }}</b></span>@endforeach
                                    </li>
                                @endforeach
                            </ul>
                            @if ($text = OrderQuestions::text($order->answers))<p class="k">{{ $text }}</p>@endif
                            @if ($order->customer_note)<div class="banner-note" role="note"><span>{{ $order->customer_note }}</span></div>@endif
                            @if ($key === 'new')
                                <button type="button" class="btn btn-primary" wire:click="start({{ $order->id }})" wire:loading.attr="disabled">Start cooking</button>
                            @elseif ($key === 'cooking')
                                <button type="button" class="btn btn-primary" wire:click="ready({{ $order->id }})" wire:loading.attr="disabled">Ready</button>
                            @else
                                @if (! $order->isDelivery())
                                    @if ($due === 0 || $canTakeMoney)
                                        <button type="button" class="btn btn-primary" wire:click="handOver({{ $order->id }})" wire:loading.attr="disabled" @if ($due > 0) wire:confirm="Did you take {{ Money::format($due) }} from the customer?" @endif>{{ $due > 0 ? 'Take '.Money::format($due).' and hand over' : 'Handed over' }}</button>
                                    @else
                                        <p class="k">To pay: {{ Money::format($due) }}</p>
                                    @endif
                                @elseif ($order->rider)
                                    <p class="k">Waiting for {{ $order->rider->name }}</p>
                                @elseif ($order->has_parcel)
                                    <p class="k">Waiting for the courier</p>
                                @elseif ($riders)
                                    <p class="k">No delivery person chosen yet</p>
                                @else
                                    <button type="button" class="btn btn-outline" wire:click="sent({{ $order->id }})" wire:loading.attr="disabled">On the way</button>
                                @endif
                                <button type="button" class="link" style="align-self:flex-start" wire:click="start({{ $order->id }})">Back to cooking</button>
                            @endif
                        </article>
                    @empty
                        <p class="help">Nothing here.</p>
                    @endforelse
                </div>
            </section>
        @endforeach
    </div>
    @if ($later->isNotEmpty())
        <section class="card" aria-label="Later"><div class="card-h">Later <span class="chip c-info no-dot sp">{{ $later->count() }}</span></div>
            <ul style="padding:14px 20px;display:flex;flex-direction:column;gap:10px">
                @foreach ($later as $order)<li wire:key="later-{{ $order->id }}"><b>{{ $order->wantedText() }}</b> · {{ $order->handoverText() }} · {{ $order->items->map(fn ($i) => $i->quantity.' × '.$i->name)->implode(', ') }} <span class="k">{{ $order->order_number }}</span></li>@endforeach
            </ul>
        </section>
    @endif
</div>
