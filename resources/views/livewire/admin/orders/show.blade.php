@php
    use App\Domain\Orders\Enums\OrderStatus;
    use App\Domain\Support\Money;
    use App\Domain\Support\Phone;
    use Illuminate\Support\Str;

    $phone = $canSeePhone ? $order->shipping_phone : Phone::mask($order->shipping_phone);
    $method = strtolower((string) $order->payment_method) === 'cod' ? 'Cash on delivery' : $order->methodName();
    $active = $shipments->firstWhere('is_active', true);
    $asking = OrderStatus::tryFrom($askStatus);
    $cancelTo = collect($transitions)->first(fn ($t) => $t === OrderStatus::Cancelled);
    $initials = collect(preg_split('/\s+/', trim((string) $order->shipping_name)) ?: [])->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('') ?: '?';
    $itemCount = (int) $order->items->sum('quantity');
    $due = $order->amountDue();
    $payChip = match (true) {
        $order->payment_status === 'refunded' => ['c-draft', 'Refunded'],
        $order->owed() > 0 => ['c-pending', 'On account, owes '.Money::format($order->owed())],
        $due === 0 => ['c-paid', 'Paid'],
        $order->paid_amount > 0 => ['c-pending', 'Part paid'],
        strtolower((string) $order->payment_method) === 'cod' => ['c-unpaid', 'Due on delivery'],
        default => ['c-unpaid', 'Unpaid'],
    };
    $toneDot = ['done' => 'tl-dot done', 'bad' => 'tl-dot bad', 'note' => 'tl-dot', 'todo' => 'tl-dot'];
    $big = 'font-size:18px;font-weight:600';
    $chev = '<svg class="i i-sm" width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path d="m9 6 6 6-6 6"></path></svg>';
    $svgPhone = '<path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.13.96.36 1.9.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.91.34 1.85.57 2.81.7A2 2 0 0 1 22 16.92z"></path>';
    $svgTruck = '<path d="M14 18V6a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2v11a1 1 0 0 0 1 1h2"></path><path d="M15 18H9"></path><path d="M19 18h2a1 1 0 0 0 1-1v-3.65a1 1 0 0 0-.22-.62l-3.48-4.35A1 1 0 0 0 17.52 8H14"></path><circle cx="17" cy="18" r="2"></circle><circle cx="7" cy="18" r="2"></circle>';
    $svgCheck = '<path d="M20 6 9 17l-5-5"></path>';
    $svgX = '<path d="M18 6 6 18M6 6l12 12"></path>';
    $svgNote = '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path>';
    $dotIcon = fn ($a) => match (true) {
        $a['tone'] === 'done' => $svgCheck,
        $a['tone'] === 'bad' => $svgX,
        $a['icon'] === 'phone' => $svgPhone,
        $a['icon'] === 'truck' => $svgTruck,
        default => $svgNote,
    };
@endphp

<div style="display:flex;flex-direction:column;gap:20px">
    <nav class="crumb" aria-label="Breadcrumb"><a href="{{ route('admin.dashboard') }}" wire:navigate>Home</a>{!! $chev !!}<a href="{{ route('admin.orders.index') }}" wire:navigate>Orders</a>{!! $chev !!}<b>Order #{{ $order->order_number }}</b></nav>
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:center">
        <div style="display:flex;gap:12px;align-items:center;flex-wrap:wrap"><h1 class="h1">Order #{{ $order->order_number }}</h1><span class="{{ $order->status->chipClass() }}" title="{{ $order->status->hint() }}">{{ $order->stepLabel() }}</span>@if ($order->staff_discount > 0)<span class="ol-tag xs" title="Given by {{ $order->discountGiver?->name ?? 'staff' }}">Staff discount {{ Money::format($order->staff_discount) }}</span>@endif @if ($order->edited_at)<span class="ol-tag ol-tag-edit xs" title="{{ $order->edited_at->format('d M, h:i A') }} · see History for what changed">Edited{{ $order->editor ? ' by '.$order->editor->name : '' }}</span>@endif</div>
        <div class="no-print" style="display:flex;gap:12px;flex-wrap:wrap;align-items:center">
            @if ($canUpdate && $transitions)
                {{-- Same look as x-admin.select-menu; picking a row changes the status (voiding ones ask first). --}}
                <div style="position:relative" x-data="hsSelMenu({ voids: @js(OrderStatus::voidValues()),
                        pick(v, label) { this.open = false; if (v === 'cancelled') { this.$wire.askCancel(); return; } if (this.voids.includes(v) && ! confirm('Mark this order as ' + label + '? Its stock goes back to inventory.')) return; this.$wire.changeStatus(v); } })"
                     x-on:click.outside="open = false" x-on:keydown.escape="open = false; $refs.btn.focus()">
                    <button type="button" class="select" x-ref="btn" x-on:click="toggle()" x-on:keydown.arrow-down.prevent="if (! open) toggle(); else go(1)"
                        aria-haspopup="menu" x-bind:aria-expanded="open" aria-label="Change order status, now {{ $order->stepLabel() }}">
                        Status: <b>{{ $order->stepLabel() }}</b><svg class="i i-sm" width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path d="m6 9 6 6 6-6"></path></svg>
                    </button>
                    <div class="pop sel-menu" x-bind:class="left && 'to-left'" x-ref="menu" role="menu" aria-label="Change status to" x-show="open" x-cloak x-transition.opacity.duration.100ms
                         x-on:keydown.arrow-down.prevent="go(1)" x-on:keydown.arrow-up.prevent="go(-1)">
                        <p class="k" style="padding:6px 10px 4px">Change to</p>
                        @foreach ($transitions as $t)
                            <button type="button" role="menuitem" class="pop-i" x-on:click="pick(@js($t->value), @js($order->stepLabel($t)))">{{ $order->stepLabel($t) }}</button>
                        @endforeach
                    </div>
                </div>
            @endif
            <a href="{{ route('admin.orders.invoices', ['ids' => $order->id, 'type' => 'label']) }}" target="_blank" class="btn btn-primary"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9V2h12v7"></path><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path><rect x="6" y="14" width="12" height="8"></rect></svg> Print sticker</a>
            @if ($canUpdate && $cancelTo)
                <button type="button" wire:click="askCancel" class="btn btn-danger">Cancel order</button>
            @endif
        </div>
    </div>

    @error('status')<div class="banner-note bad" role="alert"><span>{{ $message }}</span></div>@enderror
    @if ($editBlocked)
        <div class="banner-note" role="status"><span>{{ $editBlocked }}</span></div>
    @endif
    @if ($notice)
        <div class="banner-note good" role="status"><span>{{ $notice }}</span></div>
    @endif

    {{-- A status that needs one more answer (Scheduled: date, Returned: good or damaged) --}}
    @if ($asking && $canUpdate)
        <section class="card" wire:key="ask-{{ $asking->value }}">
            <div class="card-h">{{ $asking === OrderStatus::Cancelled ? 'Cancel this order?' : 'Mark as '.$order->stepLabel($asking) }}</div>
            <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
                @if ($asking === OrderStatus::Scheduled)
                    <div class="field" style="max-width:320px">
                        <label for="followUpAt">When should we follow up?</label>
                        <input id="followUpAt" type="datetime-local" wire:model="followUpAt" class="input">
                        <p class="help">On this date the order goes back to Pending so it shows up in the call list again.</p>
                        @error('followUpAt')<p class="err">{{ $message }}</p>@enderror
                    </div>
                @elseif ($asking === OrderStatus::Cancelled)
                    <p>Its stock goes back to inventory.</p>
                    @if ($cancelReasons)
                        <div class="field" style="max-width:320px">
                            <label for="cancelReason">Why? (optional)</label>
                            <select id="cancelReason" wire:model="cancelReason" class="input"><option value="">No reason given</option>@foreach ($cancelReasons as $reason)<option value="{{ $reason }}">{{ $reason }}</option>@endforeach</select>
                            @error('cancelReason')<p class="err">{{ $message }}</p>@enderror
                        </div>
                    @endif
                @else
                    <fieldset style="display:flex;flex-direction:column;gap:8px">
                        <legend class="v" style="margin-bottom:8px">How did the returned parcel come back?</legend>
                        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:8px">
                            <label class="opt">
                                <input type="radio" wire:model="returnCondition" value="restock" class="cb">
                                <span><span class="v" style="display:block">Good, back in stock</span><span class="help" style="display:block">The items are added back to inventory.</span></span>
                            </label>
                            <label class="opt">
                                <input type="radio" wire:model="returnCondition" value="damaged" class="cb">
                                <span><span class="v" style="display:block">Damaged</span><span class="help" style="display:block">Recorded as a loss in stock history. Stock is not added back.</span></span>
                            </label>
                        </div>
                        @error('returnCondition')<p class="err">{{ $message }}</p>@enderror
                    </fieldset>
                @endif
                <div style="display:flex;gap:8px">
                    <button type="button" wire:click="changeStatus('{{ $asking->value }}', {{ $askCorrection ? 'true' : 'false' }})" @class(['btn btn-sm', 'btn-danger' => $asking === OrderStatus::Cancelled, 'btn-primary' => $asking !== OrderStatus::Cancelled])>{{ $asking === OrderStatus::Cancelled ? 'Yes, cancel order' : 'Save as '.$asking->label() }}</button>
                    <button type="button" wire:click="cancelAsk" class="btn btn-ghost btn-sm">{{ $asking === OrderStatus::Cancelled ? 'Keep order' : 'Cancel' }}</button>
                </div>
            </div>
        </section>
    @endif

    @if ($editing)
        {{-- Edit right here: products, quantities, customer, address, delivery charge, discount --}}
        <div class="banner-note"><span>Editing this order. Save or cancel when done.</span></div>
        <livewire:admin.orders.edit :order="$order" :inline="true" :key="'inline-edit-'.$order->id" />
    @else
        @if ($wanted = $order->wantedText())
            <div class="banner-note" role="note"><span><b>{{ $order->isDelivery() ? 'Deliver' : 'Collect' }}: {{ $wanted }}</b></span></div>
        @endif
        @if ($order->min_age)<div class="banner-note"><span>Only for people of {{ $order->min_age }} and older. The customer confirmed it; check it when you hand over the order.</span></div>@endif
        @if ($order->is_gift)
            <div class="banner-note" role="note"><span style="flex:1;min-width:0"><b>This is a gift: wrap it.</b> Put the gift slip inside, not the invoice.@if ($order->gift_message)<br><span style="white-space:pre-line;overflow-wrap:anywhere">Message: {{ $order->gift_message }}</span>@endif</span><a href="{{ route('admin.orders.invoices', ['ids' => $order->id, 'type' => 'gift']) }}" target="_blank" class="btn btn-ghost btn-sm">Print gift slip</a></div>
        @endif
        <section class="card" aria-label="Basic details">
            <div class="card-h">Basic details</div>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:20px;padding:20px">
                <div><p class="k">Order ID</p><p class="v" style="{{ $big }}">{{ $order->order_number }}</p></div>
                <div><p class="k">Order date</p><p class="v" style="{{ $big }}" title="{{ $order->placed_at->format('g:i a') }}">{{ $order->placed_at->format('j M Y') }}</p></div>
                <div><p class="k">Payment</p><p class="v" style="{{ $big }}">{{ $method }}</p></div>
                <div><p class="k">Source</p><p class="v" style="{{ $big }}">{{ $sourceLabel }}</p></div>
                <div><p class="k">Courier</p><p class="v" style="{{ $big }}">{{ $active ? Str::headline($active->courier) : ($syncRecord?->courier ?: ($order->isDelivery() ? 'Not booked' : 'Not needed')) }}</p>@if ($active)<p class="k">{{ $active->consignment_id }}</p>@endif</div>
            </div>
        </section>

        <div style="display:flex;flex-wrap:wrap;gap:20px;align-items:flex-start">
            <div style="flex:2 1 520px;min-width:0;display:flex;flex-direction:column;gap:20px">
                <section class="card" aria-label="Product information">
                    <div class="card-h">Product information
                        @if ($canEdit)<button type="button" wire:click="startEdit" class="btn btn-ghost btn-sm sp" title="Change products, quantities, prices and discount">Edit products & price</button>@endif
                    </div>
                    <div class="scroll-x">
                        <table class="tbl" style="min-width:560px">
                            <thead><tr><th scope="col" style="width:16%">SKU</th><th scope="col" style="width:40%">Product</th><th scope="col" style="width:16%">Variation</th><th scope="col" style="width:10%">Qty</th><th scope="col" style="width:18%">Total</th></tr></thead>
                            <tbody>
                                @foreach ($order->items as $item)
                                    <tr wire:key="item-{{ $item->id }}">
                                        <td>{{ $item->sku ?: '—' }}</td>
                                        <td><div style="display:flex;gap:12px;align-items:center"><span class="thumb" style="width:40px;height:40px">@if ($item->photo())<img src="{{ $item->photo()->url('thumb') }}" alt="">@else{{ mb_strtoupper(mb_substr($item->name, 0, 1)) }}@endif</span>
                                            <span style="display:flex;flex-direction:column;min-width:0"><span class="v">{{ $item->name }}</span>
                                                @if ($item->bundle_components)<span class="k">Contains: {{ collect($item->bundle_components)->map(fn ($c) => $c['quantity'].'× '.$c['name'])->implode(', ') }}</span>@endif<x-answers :list="$item->answers" class="k" /></span></div></td>
                                        <td>{{ $item->variant_title ?: '—' }}</td>
                                        <td title="{{ Money::format($item->unit_price) }} each">x{{ $item->quantity }}</td>
                                        <td>{{ Money::format($item->line_total) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>

                <livewire:admin.orders.serials :order="$order" :key="'serials-'.$order->id.'-'.$order->status->value" />

                @unless ($order->isCounterSale())<livewire:admin.orders.returns :order="$order" :key="'returns-'.$order->id.'-'.$order->status->value" />@endunless

                <section class="card" aria-label="Payment status">
                    <div class="card-h">Payment status <span class="chip {{ $payChip[0] }} sp">{{ $payChip[1] }}</span></div>
                    <div style="padding:20px;display:flex;flex-direction:column;gap:12px">
                        <div style="display:flex;justify-content:space-between;gap:12px"><span class="sub">Subtotal <span class="muted">({{ $itemCount }} {{ $itemCount === 1 ? 'item' : 'items' }})</span></span><span class="v">{{ Money::format($order->subtotal) }}</span></div>
                        <div style="display:flex;justify-content:space-between;gap:12px"><span class="sub">Delivery charge @if ($order->zone)({{ $order->zone->name }})@endif</span><span class="v">{{ Money::format($order->delivery_charge) }}</span></div>
                        @if ($order->is_gift)<div style="display:flex;justify-content:space-between;gap:12px"><span class="sub">Gift wrap</span><span class="v">{{ Money::format($order->gift_charge) }}</span></div>@endif
                        @if ($order->discount_amount - $order->staff_discount > 0)
                            <div style="display:flex;justify-content:space-between;gap:12px"><span class="sub">{{ $order->coupon_code ? 'Coupon '.$order->coupon_code : 'Discount' }}</span><span class="v" style="color:var(--good-ink)">-{{ Money::format($order->discount_amount - $order->staff_discount) }}</span></div>
                        @endif
                        @if ($order->staff_discount > 0)
                            <div style="display:flex;justify-content:space-between;gap:12px;align-items:center"><span class="sub">Staff discount @if ($order->discountGiver)<span class="ol-tag xs">{{ $order->discountGiver->name }}</span>@endif</span><span class="v" style="color:var(--good-ink)">-{{ Money::format($order->staff_discount) }}</span></div>
                        @endif
                        @if ($order->paid_amount)
                            <div style="display:flex;justify-content:space-between;gap:12px"><span class="sub">Total</span><span class="v">{{ Money::format($order->total) }}</span></div>
                            <div style="display:flex;justify-content:space-between;gap:12px"><span class="sub">Paid ({{ $method }})</span><span class="v">-{{ Money::format($order->paid_amount) }}</span></div>
                        @endif
                        <div class="sep"></div>
                        <div style="display:flex;justify-content:space-between;gap:12px;font-size:18px"><b>Collect from customer</b><b>{{ Money::format($due) }}</b></div>
                        @if ($order->refundDue() > 0)
                            <div data-refund-due role="alert" style="display:flex;justify-content:space-between;gap:12px;color:var(--bad)"><b>Give back to customer</b><b>{{ Money::format($order->refundDue()) }}</b></div>
                            <p class="help" style="color:var(--bad)">{{ in_array($order->status->value, \App\Domain\Orders\Models\Order::NEVER_SENT, true) ? 'This order will not be sent, but it was paid.' : 'More was paid than the order costs.' }} Use Refund on the payment below.</p>
                        @endif
                        <p class="help">Totals are recalculated on the server. Money is stored in poisha.</p>
                        <div style="display:flex;gap:8px;flex-wrap:wrap">@if ($canEdit && auth()->user()->can(\App\Domain\Access\Permission::GiveDiscounts->value))<button type="button" wire:click="startEdit" class="btn btn-ghost btn-sm">{{ $order->discount_amount > 0 ? 'Change discount' : 'Add discount' }}</button>@endif<a href="{{ route('admin.orders.invoices', ['ids' => $order->id]) }}" target="_blank" class="btn btn-ghost btn-sm">Print invoice</a></div>

                        {{-- Extras: online and manual payments --}}
                        @if ($paymentAttempts->isNotEmpty())
                            <p class="v" style="margin-top:8px">Payments</p>
                            @error('payment')<div class="banner-note bad" role="alert"><span>{{ $message }}</span></div>@enderror
                            @foreach ($paymentAttempts as $p)
                                <div class="ocard" style="padding:12px 14px;display:flex;flex-direction:column;gap:6px" wire:key="pay-{{ $p->id }}">
                                    <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:8px">
                                        <span class="v">{{ Money::format($p->amount) }} · {{ $p->gateway }} · {{ $p->purposeLabel() }}</span>
                                        <span @class(['chip', 'c-paid' => $p->status === 'paid', 'c-pending' => in_array($p->status, ['initiated', 'pending', 'needs_review'], true), 'c-draft' => ! in_array($p->status, ['paid', 'initiated', 'pending', 'needs_review'], true)])>{{ str_replace('_', ' ', $p->status) }}</span>
                                    </div>
                                    <p class="k">{{ $p->created_at->format('d M, h:i A') }} · ID {{ $p->attempt_id }}@if ($p->gateway_trx_id) · Trx {{ $p->gateway_trx_id }}@endif @if ($p->payer_account) · from {{ $p->payer_account }}@endif</p>
                                    @if ($p->note)<p class="k" style="color:var(--warn-ink)">{{ $p->note }}</p>@endif
                                    @if ($p->risk_flag)<p class="k bad" style="font-weight:600">Gateway flagged this payment as high risk — check before shipping.</p>@endif
                                    @if ($p->gateway === 'manual' && $p->isOpen() && $canUpdate)
                                        <div style="display:flex;flex-wrap:wrap;gap:8px">
                                            <input type="text" wire:model="approveTrxId" placeholder="TrxID seen in your wallet" class="input" style="width:220px;height:32px;text-transform:uppercase" aria-label="Transaction ID">
                                            <button type="button" wire:click="approvePayment({{ $p->id }})" class="btn btn-primary btn-sm">Approve</button>
                                            <button type="button" wire:click="rejectPayment({{ $p->id }})" wire:confirm="Reject this payment?" class="btn btn-danger btn-sm">Reject</button>
                                        </div>
                                        @error('approveTrxId')<p class="err">{{ $message }}</p>@enderror
                                    @elseif ($p->status === 'needs_review' && $canRefund)
                                        <p class="help">Look up this payment in your {{ $p->gateway }} account, then choose.</p>
                                        <div style="display:flex;flex-wrap:wrap;gap:8px">
                                            <input type="text" inputmode="decimal" wire:model="reviewAmount" placeholder="Amount {{ \App\Domain\Support\Money::symbol() }}" class="input" style="width:110px;height:32px" aria-label="Amount that arrived">
                                            <button type="button" wire:click="acceptReviewedPayment({{ $p->id }})" wire:confirm="Record this amount as received for the order?" class="btn btn-primary btn-sm">Money arrived</button>
                                            <button type="button" wire:click="closeReviewedPayment({{ $p->id }})" wire:confirm="Close this payment as not received?" class="btn btn-danger btn-sm">No money arrived</button>
                                        </div>
                                        @error('reviewAmount')<p class="err">{{ $message }}</p>@enderror
                                    @elseif ($p->isOpen())
                                        <button type="button" wire:click="checkPayment({{ $p->id }})" class="btn btn-ghost btn-sm" style="align-self:flex-start">Check status with gateway</button>
                                    @endif
                                    @foreach ($p->refunds as $r)
                                        <p class="k">Refund {{ Money::format($r->amount) }} — {{ $r->status }} ({{ $r->reason }})</p>
                                        @if ($r->status === 'processing' && $canRefund)
                                            <p class="help" style="color:var(--warn-ink)">Not confirmed yet. Look it up in the {{ $p->gateway }} merchant panel, then choose:</p>
                                            <div style="display:flex;flex-wrap:wrap;gap:8px">
                                                <button type="button" wire:click="settleRefund({{ $r->id }}, true)" wire:confirm="Did the merchant panel show that this refund was sent?" class="btn btn-ghost btn-sm">Money was sent</button>
                                                <button type="button" wire:click="settleRefund({{ $r->id }}, false)" wire:confirm="Are you sure the money was not sent? The refund can then be tried again." class="btn btn-ghost btn-sm">Not sent</button>
                                            </div>
                                        @endif
                                    @endforeach
                                    @if ($p->status === 'paid' && $canRefund && $p->gateway !== \App\Domain\Payments\Models\Payment::COUNTER)
                                        <details>
                                            <summary class="k" style="cursor:pointer;font-weight:500">Refund</summary>
                                            <div style="display:flex;flex-wrap:wrap;gap:8px;margin-top:8px">
                                                <input type="text" inputmode="decimal" wire:model="refundAmount" placeholder="Amount {{ \App\Domain\Support\Money::symbol() }}" class="input" style="width:110px;height:32px" aria-label="Refund amount">
                                                <input type="text" wire:model="refundReason" placeholder="Reason" class="input" style="width:220px;height:32px" aria-label="Refund reason">
                                                <button type="button" wire:click="refundPayment({{ $p->id }})" wire:confirm="Refund this amount to the customer?" class="btn btn-danger btn-sm">Refund</button>
                                            </div>
                                            @error('refundAmount')<p class="err">{{ $message }}</p>@enderror
                                            @error('refundReason')<p class="err">{{ $message }}</p>@enderror
                                        </details>
                                    @endif
                                </div>
                            @endforeach
                        @endif
                    </div>
                </section>

                <section class="card" aria-label="Activity">
                    <div class="card-h">Activity</div>
                    @php
                        // Newest records first. Shown before "See more": 10 on desktop, 7 on tablet, 5 on phone
                        // (classes and widths in admin.css → "Activity log"). To-do rows on top always show.
                        $records = collect($activity)->whereNotNull('at')->count();
                        $r = 0;
                        $cut = fn (int $i) => implode(' ', array_filter([
                            $i >= 10 ? 'tl-xd' : null, $i >= 7 ? 'tl-xt' : null, $i >= 5 ? 'tl-xp' : null,
                            $i === 9 ? 'tl-ld' : null, $i === 6 ? 'tl-lt' : null, $i === 4 ? 'tl-lp' : null,
                        ]));
                    @endphp
                    <div style="padding:20px;display:flex;flex-direction:column;gap:16px" x-data="{ open: false }">
                        <div class="tl" :class="open && 'tl-open'" id="order-activity">
                            @foreach ($activity as $a)
                                <div class="tl-i {{ $a['at'] ? $cut($r++) : '' }}"><span class="{{ $toneDot[$a['tone']] }}"><svg class="i i-sm" width="16" height="16" viewBox="0 0 24 24" aria-hidden="true">{!! $dotIcon($a) !!}</svg></span><div style="min-width:0"><p class="v" style="overflow-wrap:anywhere">{{ $a['title'] }}</p><p class="k" style="overflow-wrap:anywhere">@if ($a['at']){{ $a['at']->format('j M, g:i a') }} · @endif{{ $a['text'] }}</p></div></div>
                            @endforeach
                        </div>
                        @if ($records > 5)
                            <button type="button" @class(['btn btn-ghost btn-sm tl-more', 'tl-sd' => $records > 10, 'tl-st' => $records > 7, 'tl-sp' => true]) style="align-self:flex-start" @click="open = !open" :aria-expanded="open" aria-controls="order-activity">
                                <span x-show="!open">See more ({{ $records }} in all)</span><span x-show="open" style="display:none">See less</span>
                            </button>
                        @endif
                    </div>
                </section>

                {{-- Extras below the design's blocks: courier booking, status tools, order management system --}}
                <section class="card" aria-label="Courier">
                    <div class="card-h">Courier</div>
                    <div style="padding:20px;display:flex;flex-direction:column;gap:12px">
                        @if ($active)
                            <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px">
                                <div>
                                    <p class="v">{{ Str::headline($active->courier) }} · {{ $active->consignment_id }}</p>
                                    <p class="k">@if ($active->tracking_code)Tracking code {{ $active->tracking_code }} · @endif COD {{ Money::format($active->cod_amount) }}</p>
                                    @if ($cashIn = (int) $active->cashLines()->sum('collected'))<p class="k" data-courier-cash>Cash received from the courier: {{ Money::format($cashIn) }}</p>@endif
                                </div>
                                <div style="display:flex;align-items:center;gap:8px">
                                    <span class="chip c-info">{{ $active->status->label() }}</span>
                                    <button type="button" wire:click="refreshShipment({{ $active->id }})" class="btn btn-ghost btn-sm">Refresh</button>
                                    @if ($active->status->value === 'pending' && $canUpdate)
                                        <button type="button" wire:click="cancelShipment({{ $active->id }})" wire:confirm="Cancel this parcel with the courier?" class="btn btn-danger btn-sm">Cancel parcel</button>
                                    @endif
                                </div>
                            </div>
                            <p class="k">Every update from {{ Str::headline($active->courier) }} shows in Activity above.</p>
                        @elseif (! $order->isDelivery())
                            <p class="sub">{{ $order->status === OrderStatus::Delivered ? 'The customer has it.' : ($order->table_name !== null ? 'The customer is at table '.$order->table_name.'. No courier is needed.' : 'The customer collects this order from the shop. No courier is needed.') }}</p>
                            @if ($canUpdate && $order->canMoveTo(OrderStatus::Delivered))
                                <button type="button" wire:click="handOver" wire:loading.attr="disabled" wire:target="handOver" wire:confirm="{{ $due > 0 ? 'Did you take '.Money::format($due).' from the customer?' : 'Give the order to the customer now?' }}" class="btn btn-primary" style="align-self:flex-start">{{ $due > 0 ? 'Take '.Money::format($due).' and hand over' : 'Hand over' }}</button>
                            @endif
                        @elseif ($managed)
                            <p class="sub">The courier is booked in {{ $syncLabel }}. The courier and tracking number show here once it is booked.</p>
                        @elseif ($order->rider_id !== null)
                            <p class="sub">{{ $order->rider->name ?? 'Your own delivery staff' }} {{ $order->status === OrderStatus::Delivered ? 'delivered this order.' : 'brings this order. No courier is needed.' }}</p>
                        @elseif (($bookable || $confirmable) && $canUpdate)
                            @php
                                $picked = $courier !== '' ? $courier : $defaultCourier;
                                $pickedReady = $picked && isset($couriers[$picked]);
                            @endphp
                            <p class="sub">{{ $bookable ? 'Choose a courier and book the parcel.' : 'Customer said yes? Choose a courier: the order is confirmed and sent in one step.' }}</p>
                            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:8px" role="radiogroup" aria-label="Courier">
                                @foreach ($allCouriers as $k => $d)
                                    @php $ready = isset($couriers[$k]); $logo = public_path("images/couriers/{$k}.png"); @endphp
                                    @if ($ready)
                                        <button type="button" wire:click="$set('courier', '{{ $k }}')" role="radio" aria-checked="{{ $picked === $k ? 'true' : 'false' }}" wire:key="pick-{{ $k }}"
                                                class="opt" style="align-items:center;text-align:left;@if ($picked === $k) border-color:var(--brand);box-shadow:inset 0 0 0 1px var(--brand) @endif">
                                            @if (is_file($logo))<img src="{{ asset("images/couriers/{$k}.png") }}" alt="" width="32" height="32" style="border-radius:8px">@else<span class="tile t-soft" style="width:32px;height:32px"><svg class="i i-sm" width="16" height="16" viewBox="0 0 24 24" aria-hidden="true">{!! $svgTruck !!}</svg></span>@endif
                                            <span style="flex:1;min-width:0"><span class="v" style="display:block">{{ $d->label() }}</span><span class="k" style="display:block">{{ $k === $defaultCourier ? 'Default' : 'Ready' }}</span></span>
                                        </button>
                                    @else
                                        <div class="opt" style="align-items:center;border-style:dashed;cursor:default;opacity:.7" wire:key="pick-{{ $k }}">
                                            @if (is_file($logo))<img src="{{ asset("images/couriers/{$k}.png") }}" alt="" width="32" height="32" style="border-radius:8px;opacity:.4;filter:grayscale(1)">@endif
                                            <span style="flex:1;min-width:0"><span class="v" style="display:block">{{ $d->label() }}</span>
                                                @if ($canSetUpCouriers)<a href="{{ route('admin.settings.couriers') }}" wire:navigate class="link k">Set up</a>@else<span class="k" style="display:block">Not set up</span>@endif
                                            </span>
                                        </div>
                                    @endif
                                @endforeach
                            </div>
                            @if ($pickedReady)
                                <div style="display:flex;flex-wrap:wrap;align-items:center;gap:12px">
                                    <button type="button" wire:click="bookCourier" wire:loading.attr="disabled" wire:target="bookCourier"
                                            @if ($demoMode && $picked !== 'mock') wire:confirm="This is a demo shop, but {{ $couriers[$picked]->label() }} is a real courier: a real parcel will be booked. Continue?" @endif
                                            class="btn btn-primary">
                                        <svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true">{!! $svgTruck !!}</svg> {{ $bookable ? 'Book with '.$couriers[$picked]->label() : 'Confirm & send to '.$couriers[$picked]->label() }}
                                        <span wire:loading wire:target="bookCourier">…</span>
                                    </button>
                                    <p class="sub">Cash to collect: <b class="v">{{ Money::format($due) }}</b></p>
                                </div>
                            @elseif (! $couriers)
                                <p class="sub">No courier is connected yet.@if ($canSetUpCouriers) <a href="{{ route('admin.settings.couriers') }}" wire:navigate class="link">Set up a courier</a>.@endif</p>
                            @endif
                        @else
                            <p class="sub">{{ $order->stepLabel() }} orders cannot be sent to a courier.</p>
                        @endif
                        @if ($riders?->isNotEmpty() && ! $active && ! $managed)
                            <label class="field" style="max-width:320px"><span>Own delivery staff</span><select class="input" x-on:change="$wire.giveTo($event.target.value)"><option value="">{{ $order->rider_id === null ? 'Choose who brings it…' : 'Nobody (take it back)' }}</option>@foreach ($riders as $r)<option value="{{ $r->id }}" @selected($order->rider_id === $r->id)>{{ $r->name }}</option>@endforeach</select></label>
                        @endif
                        @error('courier')<p class="err">{{ $message }}</p>@enderror
                    </div>
                </section>

                @if ($canUpdate && $order->isCounterSale())
                    <section class="card" aria-label="Update status">
                        <div class="card-h">Update status</div>
                        <p class="sub" style="padding:20px">{{ \App\Domain\Orders\Models\Order::COUNTER_ONLY }}</p>
                    </section>
                @elseif ($canUpdate)
                    <section class="card" aria-label="Update status">
                        <div class="card-h">Update status</div>
                        <div style="padding:20px;display:flex;flex-direction:column;gap:12px">
                            <p class="sub">{{ $order->status->hint() }}@if ($order->follow_up_at && $order->status === OrderStatus::Scheduled) Follow up {{ $order->follow_up_at->format('d M Y, h:i A') }}.@endif @if ($order->return_condition) Came back {{ $order->return_condition === 'damaged' ? 'damaged (loss)' : 'in good condition (back in stock)' }}.@endif</p>
                            <input id="statusNote" type="text" wire:model="statusNote" placeholder="Optional note (e.g. reason for cancelling)" class="input" aria-label="Note">
                            @if ($transitions)
                                <div style="display:flex;flex-wrap:wrap;gap:8px">
                                    @foreach ($transitions as $t)
                                        @php $asks = in_array($t, [OrderStatus::Scheduled, OrderStatus::Returned], true); @endphp
                                        <button type="button" wire:click="changeStatus('{{ $t->value }}')" title="{{ $t->hint() }}"
                                                @if ($t->releasesStock() && ! $asks) wire:confirm="Mark as {{ $order->stepLabel($t) }}? Stock will be returned to inventory." @endif
                                                @class(['btn btn-sm', 'btn-danger' => $t->isVoid(), 'btn-primary' => ! $t->isVoid() && $loop->first, 'btn-ghost' => ! $t->isVoid() && ! $loop->first])>{{ $order->stepLabel($t) }}</button>
                                    @endforeach
                                </div>
                            @endif
                            <details>
                                <summary class="sub" style="cursor:pointer">Wrong status? Correct it</summary>
                                <div style="display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin-top:8px">
                                    <select id="correctTo" wire:model="correctTo" class="input" style="max-width:280px" aria-label="Correct status to">
                                        <option value="">Choose the right status…</option>
                                        @foreach ($allStatuses as $s)
                                            @if ($s !== $order->status)<option value="{{ $s->value }}">{{ $s->label() }}</option>@endif
                                        @endforeach
                                    </select>
                                    <button type="button" wire:click="correctStatus" class="btn btn-ghost">Save</button>
                                </div>
                                <p class="help" style="margin-top:4px">Any status is allowed. Stock is still added back or taken again as needed, and the change is kept in the history.</p>
                                @error('correctTo')<p class="err">{{ $message }}</p>@enderror
                            </details>
                        </div>
                    </section>
                @endif

                @if ($syncRecord)
                    <section class="card" wire:key="sync-panel" @if ($managed) style="border-color:color-mix(in oklab, var(--brand) 45%, var(--line))" @endif>
                        <div class="card-h">{{ $syncLabel }}
                            <span @class(['chip sp', 'c-delivered' => $syncRecord->status === 'sent', 'c-pending' => $syncRecord->status === 'queued', 'c-failed' => $syncRecord->status === 'failed', 'c-draft' => $syncRecord->status === 'skipped'])>{{ ['sent' => 'Sent', 'queued' => 'Sending…', 'failed' => 'Not sent', 'skipped' => 'Not sent'][$syncRecord->status] ?? $syncRecord->status }}</span>
                        </div>
                        <div style="padding:20px;display:flex;flex-direction:column;gap:12px">
                            @if ($managed)
                                <p class="sub">This order is run in {{ $syncLabel }}: confirm it, change products and book the courier there. Its status here updates by itself.</p>
                            @elseif ($syncRecord->status === 'sent')
                                <p class="sub">This order was run in {{ $syncLabel }}. The connection is off now, so you can change it here again.</p>
                            @endif
                            <dl style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:6px 16px;font-size:13.5px">
                                @if ($syncRecord->approved_invoice || $syncRecord->remote_invoice)<div><dt class="muted" style="display:inline">Invoice:</dt> <dd style="display:inline">{{ $syncRecord->approved_invoice ?? $syncRecord->remote_invoice }}</dd></div>@endif
                                @if ($syncRecord->remote_status_label)<div><dt class="muted" style="display:inline">Status there:</dt> <dd style="display:inline">{{ $syncRecord->remote_status_label }}</dd></div>@endif
                                @if ($syncRecord->courier)<div><dt class="muted" style="display:inline">Courier:</dt> <dd style="display:inline">{{ $syncRecord->courier }}@if ($syncRecord->consignment_id) · {{ $syncRecord->consignment_id }}@endif</dd></div>@endif
                                @if ($syncRecord->tracking_id)<div><dt class="muted" style="display:inline">Tracking:</dt> <dd style="display:inline">{{ $syncRecord->tracking_id }}</dd></div>@endif
                                @if ($syncRecord->cod_amount !== null)<div><dt class="muted" style="display:inline">Cash to collect:</dt> <dd style="display:inline">{{ Money::format($syncRecord->cod_amount) }}</dd></div>@endif
                                @if ($syncRecord->remote_updated_at)<div><dt class="muted" style="display:inline">Last update:</dt> <dd style="display:inline">{{ $syncRecord->remote_updated_at->format('d M, h:i A') }}</dd></div>@endif
                            </dl>
                            @if ($syncRecord->last_error)<p class="err">{{ $syncRecord->last_error }}</p>@endif
                            @if ($syncRecord->canRetry() && $canRetrySync)
                                <button type="button" wire:click="retrySync" class="btn btn-ghost btn-sm" style="align-self:flex-start">Send again</button>
                            @endif
                        </div>
                    </section>
                @endif
            </div>

            <div style="flex:1 1 320px;min-width:0;display:flex;flex-direction:column;gap:20px">
                <section class="card" aria-label="Customer information">
                    <div class="card-h">Customer information
                        @if ($canEdit)<button type="button" wire:click="startEdit" class="btn btn-ghost btn-sm sp">Edit</button>@endif
                    </div>
                    <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
                        <div style="display:flex;gap:12px;align-items:center"><span class="ava">{{ $initials }}</span><div style="flex:1;min-width:0"><p class="k">Name</p><p class="v">{{ $order->shipping_name }}</p></div>
                            @if ($canSeePhone && $order->shipping_phone !== '')<x-admin.contact-buttons :phone="$order->shipping_phone" :name="$order->shipping_name" :order="$order->order_number" :order-id="$order->id" size="lg" />@endif</div>
                        <div style="display:flex;gap:12px"><span class="tile t-soft" style="width:36px;height:36px"><svg class="i i-sm" width="16" height="16" viewBox="0 0 24 24" aria-hidden="true">{!! $svgPhone !!}</svg></span><div><p class="k">Phone</p><p class="v">{{ $phone }}</p></div></div>
                        @if ($order->customer_email)
                            <div style="display:flex;gap:12px"><span class="tile t-soft" style="width:36px;height:36px"><svg class="i i-sm" width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><rect x="2" y="4" width="20" height="16" rx="2"></rect><path d="m22 7-10 6L2 7"></path></svg></span><div style="min-width:0"><p class="k">Email</p><p class="v" style="overflow-wrap:anywhere">{{ $order->customer_email }}</p></div></div>
                        @endif
                        <div style="display:flex;gap:12px"><span class="tile t-soft" style="width:36px;height:36px"><svg class="i i-sm" width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"></path><circle cx="12" cy="10" r="3"></circle></svg></span><div style="min-width:0"><p class="k">{{ $order->isDelivery() ? 'Shipping address' : 'How they get it' }}</p><p class="v">{{ $order->isDelivery() ? $order->shipping_address : $order->handoverText() }}@if ($area = collect([$order->thana_name, $order->district_name])->filter()->implode(', ')), {{ $area }}@endif</p></div></div>
                        <div style="display:flex;gap:12px"><span class="tile t-soft" style="width:36px;height:36px"><svg class="i i-sm" width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path d="M19 7V4a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1"></path><path d="M3 5v14a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-4"></path></svg></span><div><p class="k">Payment</p><p class="v">{{ $method }}</p></div></div>
                        @if ($order->billing_address)<p class="help">Billing: {{ $order->billing_address['name'] ?? '' }}, {{ $order->billing_address['address'] ?? '' }}</p>@endif

                        {{-- Extras: this customer's history and the confirmation call log --}}
                        @if ($order->customer)
                            @php $c = $order->customer; $rate = $c->deliverySuccessRate(); @endphp
                            <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:8px;text-align:center;background:var(--surface-2);border-radius:8px;padding:10px">
                                <div><p class="k">Orders</p><p class="v" style="{{ $big }}">{{ $c->orders_count }}</p></div>
                                <div><p class="k">Delivered</p><p class="v good" style="{{ $big }}">{{ $c->delivered_count }}</p></div>
                                <div><p class="k">Returned</p><p @class(['v', 'bad' => $c->returned_count > 0]) style="{{ $big }}">{{ $c->returned_count }}</p></div>
                            </div>
                            @if ($rate !== null)<p class="help">Delivery success in your shop: <b @class(['bad' => $rate < 70])>{{ $rate }}%</b></p>@endif
                            @if ($c->is_blocked)<p class="v bad">Customer is blocked</p>@endif
                            @if ($canSeeCustomer)<a href="{{ route('admin.customers.show', $c) }}" wire:navigate class="link v">View customer</a>@endif
                        @endif
                        <div style="border-top:1px dashed var(--line);padding-top:12px;display:flex;flex-direction:column;gap:8px">
                            <p class="k">Log a confirmation call @if ($order->confirmation_attempts)({{ $order->confirmation_attempts }} so far)@endif</p>
                            <div style="display:flex;flex-wrap:wrap;gap:8px">
                                <button type="button" wire:click="logCall('answered')" class="btn btn-ghost btn-sm">Answered</button>
                                <button type="button" wire:click="logCall('no_answer')" class="btn btn-ghost btn-sm">No answer</button>
                                <button type="button" wire:click="logCall('switched_off')" class="btn btn-ghost btn-sm">Switched off</button>
                                <button type="button" wire:click="logCall('wrong_number')" class="btn btn-ghost btn-sm">Wrong number</button>
                            </div>
                        </div>
                        {{-- Add-ons: e.g. office phone calls about this order. --}}
                        @addons('order.show.calls', ['order' => $order])
                    </div>
                </section>

                @if ($risk || $courierSummary || $canCheckCourier)
                    @php
                        $decision = $risk ? \App\Domain\Fraud\RiskDecision::tryFrom($risk->decision) : null;
                        $level = $risk === null ? null : ($risk->score >= $riskyFrom ? ['high', 'High risk'] : ($risk->score >= $watchFrom ? ['med', 'Medium risk'] : ['', 'Low risk']));
                    @endphp
                    <section class="card" aria-label="Fraud check">
                        <div class="card-h">Fraud check @if ($level)<span class="risk {{ $level[0] }} sp" style="font-weight:500">{{ $level[1] }}</span>@endif</div>
                        <div style="padding:20px;display:flex;gap:20px;align-items:center">
                            <x-admin.success-ring :percent="$courierSummary['percent'] ?? null" :size="84" :stroke="4.3" title="Parcels received at couriers" />
                            <div style="display:flex;flex-direction:column;gap:4px;min-width:0">
                                @if ($courierSummary && $courierSummary['total'])
                                    <p class="v">Delivered {{ $courierSummary['delivered'] }} of {{ $courierSummary['total'] }} parcels</p>
                                    <p class="sub">At couriers @if ($courierSummary['reports'])· <span class="bad">{{ $courierSummary['reports'] }} fraud {{ $courierSummary['reports'] === 1 ? 'report' : 'reports' }}</span>@endif</p>
                                @else
                                    <p class="v">No saved courier record</p>
                                    <p class="sub">Check the number to see its delivery record.</p>
                                @endif
                                @if ($canCheckCourier && $canSeePhone)
                                    <a href="{{ route('admin.customers.check', ['phone' => $order->shipping_phone]) }}" wire:navigate class="link">See full record</a>
                                @endif
                            </div>
                        </div>
                        @if ($risk)
                            <div style="padding:0 20px 20px;display:flex;flex-direction:column;gap:6px">
                                <p class="sub">Checkout risk score <b class="v">{{ $risk->score }}</b> / 100 @if ($decision)· {{ $decision->label() }}@endif</p>
                                @if ($risk->reasons)
                                    <details><summary class="k" style="cursor:pointer">Why</summary>
                                        <ul class="k" style="margin-top:4px;padding-left:20px;list-style:disc">@foreach ($risk->reasons as $r)<li>{{ $r }}</li>@endforeach</ul>
                                    </details>
                                @endif
                            </div>
                        @endif
                    </section>
                @endif

                <section class="card" aria-label="Notes">
                    <div class="card-h">Notes</div>
                    <form wire:submit="addNote" style="padding:20px;display:flex;flex-direction:column;gap:12px">
                        <x-answers :list="$order->answers" class="sub" />
                        @if ($order->customer_note)<p class="sub" title="From the customer">{{ $order->customer_note }}</p>@endif
                        <label class="field"><span class="k">Add an internal note</span><textarea class="input" rows="3" wire:model="note" placeholder="Only staff can see this"></textarea></label>
                        @error('note')<p class="err">{{ $message }}</p>@enderror
                        <button type="submit" class="btn btn-ghost btn-sm" style="align-self:flex-start" wire:loading.attr="disabled" wire:target="addNote">Save note</button>
                        @foreach ($order->notes->where('type', '!=', 'call')->take(3) as $n)
                            <div class="row" style="padding:8px 0"><div><p>{{ $n->body }}</p><p class="k">{{ $n->user?->name ?? 'System' }} · {{ $n->created_at->diffForHumans() }}</p></div></div>
                        @endforeach
                    </form>
                </section>

                {{-- Extras below the design's blocks --}}
                @if ($labels)
                    <section class="card" aria-label="Labels">
                        <div class="card-h">Labels</div>
                        <div style="padding:20px;display:flex;flex-wrap:wrap;gap:8px">
                            @foreach ($labels as $label)
                                @php $has = in_array($label, $order->labels ?? [], true); @endphp
                                <button type="button" wire:key="label-{{ md5($label) }}" wire:click="toggleLabel(@js($label))" @disabled(! $canLabel) aria-pressed="{{ $has ? 'true' : 'false' }}" class="btn btn-sm {{ $has ? 'btn-primary' : 'btn-ghost' }}">{{ $label }}</button>
                            @endforeach
                        </div>
                    </section>
                @endif
                <section class="card" aria-label="Assigned to">
                    <div class="card-h">Assigned to</div>
                    <form wire:submit="assign" style="padding:20px;display:flex;gap:8px">
                        <select id="assignTo" wire:model="assignTo" class="input" aria-label="Staff">
                            <option value="">Nobody</option>
                            @foreach ($staff as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach
                        </select>
                        <button type="submit" class="btn btn-ghost">Save</button>
                    </form>
                </section>

                @if ($otherOrders->isNotEmpty())
                    <section class="card" aria-label="Other orders from this customer">
                        <div class="card-h">Other orders from this customer</div>
                        <div style="padding:4px 20px">
                            @foreach ($otherOrders as $o)
                                <div class="row">
                                    <a href="{{ route('admin.orders.show', $o) }}" wire:navigate class="v">#{{ $o->order_number }}</a>
                                    <span class="{{ $o->status->chipClass() }}">{{ $o->status->label() }}</span>
                                </div>
                            @endforeach
                        </div>
                    </section>
                @endif
            </div>
        </div>
    @endif
</div>
