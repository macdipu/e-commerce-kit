@php
    use App\Domain\Customers\CustomerActivity;
    use App\Domain\Support\Money;
    use App\Domain\Support\Phone;
    $rate = $customer->deliverySuccessRate();
    $risk = $customer->riskLevel();
    $riskLabel = ['none' => 'No delivery history yet', 'low' => 'Low fraud risk', 'med' => 'Medium fraud risk', 'high' => 'High fraud risk'][$risk];
    $phoneShown = $customer->phone === null ? null : ($canSeePhone ? $customer->phone : Phone::mask($customer->phone));
    $chev = '<svg class="i i-sm" width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path d="m9 6 6 6-6 6"></path></svg>';
@endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <nav class="crumb" aria-label="Breadcrumb"><a href="{{ route('admin.dashboard') }}" wire:navigate>Home</a>{!! $chev !!}<a href="{{ route('admin.customers.index') }}" wire:navigate>Customers</a>{!! $chev !!}<b>{{ $customer->name ?: 'Unnamed customer' }}</b></nav>
    <div data-page-head style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Customer details</h1></div>

    <div style="display:flex;flex-wrap:wrap;gap:20px;align-items:flex-start">
        <div style="flex:0 1 340px;min-width:280px;max-width:100%;display:flex;flex-direction:column;gap:20px">
            <section class="card" style="overflow:hidden">
                <div style="height:88px;background:linear-gradient(120deg,color-mix(in oklab,var(--brand) 40%,var(--surface)),color-mix(in oklab,var(--accent) 40%,var(--surface)))" aria-hidden="true"></div>
                <div style="padding:0 20px 20px;margin-top:-36px;display:flex;flex-direction:column;gap:14px">
                    <span class="ava ava-lg" style="border:4px solid var(--surface)">@if ($customer->avatarUrl())<img src="{{ $customer->avatarUrl() }}" alt="">@else{{ $customer->initials() }}@endif</span>
                    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px"><div style="min-width:0"><p class="v" style="font-size:18px;font-weight:600">{{ $customer->name ?: 'Unnamed customer' }}</p>@if ($customer->is_blocked)<span class="chip c-blocked" style="margin-top:6px">Blocked</span>@else<span class="chip c-active" style="margin-top:6px">Active</span>@endif</div>
                        @if ($customer->phone && $canSeePhone)
                            <span style="display:flex;gap:8px"><a href="tel:{{ $customer->phone }}" data-hs-call data-number="{{ $customer->phone }}" data-name="{{ $customer->name }}" class="icon-btn" style="border:1px solid var(--brand);color:var(--link)" aria-label="Call"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.13.96.36 1.9.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.91.34 1.85.57 2.81.7A2 2 0 0 1 22 16.92z"></path></svg></a><a href="https://wa.me/{{ Phone::toE164Digits($customer->phone) }}" target="_blank" rel="noopener" class="icon-btn" style="border:1px solid var(--good);color:var(--good-ink)" aria-label="WhatsApp"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 21l1.65-4.85A8.5 8.5 0 1 1 8 19.4Z"></path><path d="M9 10c0 3 2 5 5 5l1-1.5-2-1-1 .5c-.8-.4-1.4-1-1.8-1.8l.5-1-1-2Z"></path></svg></a></span>
                        @endif
                    </div>
                    <div class="sep"></div>
                    <div><p class="k">Phone</p><p class="v">{{ $phoneShown ?? '—' }}</p></div>
                    @if ($customer->email)<div><p class="k">Email</p><p class="v" style="overflow-wrap:anywhere">{{ $customer->email }}</p></div>@endif
                    <div><p class="k">Default address</p><p class="v">{{ $address ?: '—' }}</p></div>
                    <div><p class="k">Last order</p><p class="v">{{ $customer->last_order_at?->format('d M Y') ?? 'No orders yet' }}</p></div>
                    <div><p class="k">Customer since</p><p class="v">{{ $customer->created_at->format('d M Y') }}</p></div>
                    <div><p class="k">Signs in with</p><p class="v">{{ collect([$customer->password ? 'Password' : null, $customer->google_id ? 'Google' : null, $customer->phone_verified_at ? 'SMS code' : null])->filter()->join(', ') ?: 'No account (orders as a guest)' }}</p></div>
                    @if (\App\Domain\ShopTypes\Modules::on('wholesale'))
                        <div><p class="k">Prices</p><p class="v">{{ $customer->group?->name ?? 'Usual prices' }} @can(\App\Domain\Access\Permission::ManageWholesale->value)<a class="link" href="{{ $customer->customer_group_id ? route('admin.wholesale.show', $customer->customer_group_id) : route('admin.wholesale') }}" wire:navigate>Change</a>@endcan</p></div>
                    @endif
                    @if (\App\Domain\ShopTypes\Modules::on('due'))
                        <div><p class="k">Buys on account</p><p class="v">{{ $customer->credit_limit === null && $owed === 0 ? 'No' : 'Owes '.Money::format($owed) }} @can(\App\Domain\Access\Permission::ManageCredit->value)<a class="link" href="{{ route('admin.credit.show', $customer) }}" wire:navigate>Open</a>@endcan</p></div>
                    @endif
                    @if ($customer->is_blocked)
                        <div class="banner-note bad"><x-icon name="warning" class="i" /><div><p class="v">Blocked from ordering online</p><p class="k">Reason: {{ $customer->blocked_reason }}</p></div></div>
                    @endif
                    <div style="display:flex;gap:12px;flex-wrap:wrap">
                        @if ($customer->phone)
                            <button type="button" wire:click="openSms('customer', {{ $customer->id }})" class="btn btn-ghost btn-sm">Send SMS</button>
                        @endif
                        @if ($customer->is_blocked)
                            <button type="button" wire:click="toggleBlock" wire:confirm="Unblock this customer? They can order online again." class="btn btn-ghost btn-sm">Unblock</button>
                        @else
                            <button type="button" wire:click="$set('blockOpen', true)" class="btn btn-danger btn-sm">Block number</button>
                        @endif
                        @if ($canSeePhone && ! $customer->is_blocked)
                            <button type="button" wire:click="$set('numberOpen', true)" class="btn btn-ghost btn-sm">{{ $customer->phone ? 'Change number' : 'Add number' }}</button>
                        @endif
                        @if ($customer->password || $customer->google_id || $customer->phone_verified_at)
                            <button type="button" wire:click="signOutEverywhere" wire:confirm="Sign this customer out on every device? They can sign in again." class="btn btn-ghost btn-sm">Sign out everywhere</button>
                        @endif
                        @if ($customer->phone && $canSeePhone)
                            @can(\App\Domain\Access\Permission::CheckCourierRecords->value)
                                <a href="{{ route('admin.customers.check', ['phone' => $customer->phone]) }}" wire:navigate class="btn btn-ghost btn-sm">Courier record</a>
                            @endcan
                        @endif
                    </div>
                </div>
            </section>

            <section class="card"><div class="card-h">Recent activity</div>
                @if ($activity->isEmpty())
                    <p class="k" style="padding:20px">Nothing yet.</p>
                @else
                    <div style="padding:20px" class="tl">
                        @foreach ($activity as $a)
                            <div class="tl-i"><span class="tl-dot {{ $a['tone'] }}"><x-icon :name="$a['icon']" class="i i-sm" /></span><div><p class="v">@if ($a['url'])<a href="{{ $a['url'] }}" wire:navigate>{{ $a['text'] }}</a>@else{{ $a['text'] }}@endif</p><p class="k">{{ $a['at']->format('j M, g:i a') }}</p></div></div>
                        @endforeach
                    </div>
                @endif
            </section>

            {{-- Extra: staff notes --}}
            <form wire:submit="saveNotes" class="card">
                <div class="card-h"><label for="notes">Staff notes</label></div>
                <div style="padding:20px;display:flex;flex-direction:column;gap:12px;align-items:flex-start">
                    <textarea id="notes" rows="4" wire:model="notes" class="input" placeholder="Only staff can see this."></textarea>
                    @error('notes')<p class="err">{{ $message }}</p>@enderror
                    <button type="submit" class="btn btn-ghost btn-sm">Save notes</button>
                </div>
            </form>
        </div>

        <div style="flex:1 1 480px;min-width:0;display:flex;flex-direction:column;gap:20px">
            <section style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:16px" aria-label="Totals">
                <div class="card" style="padding:16px 20px" title="Delivered orders only"><p class="sub">Total spent</p><p class="num">{{ Money::format($customer->total_spent) }}</p></div>
                <div class="card" style="padding:16px 20px" title="{{ $customer->cancelled_count }} cancelled"><p class="sub">Total orders</p><p class="num">{{ $customer->orders_count }}</p></div>
                <div class="card" style="padding:16px 20px"><p class="sub">Delivered</p><p class="num">{{ $customer->delivered_count }}</p><span class="risk {{ $risk === 'low' ? '' : $risk }}" style="margin-top:4px" title="{{ $customer->returned_count }} returned or failed{{ $rate !== null ? ' · '.$rate.'% delivery success' : '' }}">{{ $riskLabel }}</span></div>
            </section>

            <section class="card" style="overflow:hidden">
                <div class="card-h">Orders <span class="sub" style="font-weight:400">({{ $customer->orders_count }})</span></div>
                <div class="scroll-x"><table class="tbl" style="min-width:620px">
                    <thead><tr><th scope="col" style="width:14%">Order</th><th scope="col" style="width:20%">Date</th><th scope="col" style="width:26%">Items</th><th scope="col" style="width:14%">Total</th><th scope="col" style="width:16%">Status</th><th scope="col" style="width:10%"><span style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)">Open</span></th></tr></thead>
                    <tbody>
                        @forelse ($orders as $o)
                            <tr wire:key="o-{{ $o->id }}"><td style="white-space:nowrap">#{{ $o->order_number }}</td><td style="white-space:nowrap">{{ $o->placed_at->format('j M Y') }}</td><td>{{ CustomerActivity::itemsSummary($o) ?: '—' }}</td><td style="white-space:nowrap">{{ Money::format($o->total) }}</td><td><span class="{{ $o->status->chipClass() }}">{{ $o->status->label() }}</span></td><td><a href="{{ route('admin.orders.show', $o) }}" wire:navigate class="link">View</a></td></tr>
                        @empty
                            <tr><td colspan="6"><div class="empty"><x-icon name="cart" class="i-lg" /><p>No orders yet.</p></div></td></tr>
                        @endforelse
                    </tbody></table></div>
                @if ($orders->hasPages())<div style="padding:14px 20px;border-top:1px solid var(--line)"><x-admin.list-pager :paginator="$orders" noun="orders" one="order" /></div>@endif
            </section>

            {{-- Extras: cart and wishlist --}}
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:20px">
                <section class="card"><div class="card-h">Cart now</div>
                    <div style="padding:20px">
                        @if ($cart)
                            <ul style="display:flex;flex-direction:column;gap:6px;font-size:14px">
                                @foreach ($cart->items as $item)
                                    <li>{{ $item->quantity }} × {{ $item->product?->name ?? 'Deleted product' }}@if ($item->variant) ({{ $item->variant->title }})@endif · {{ Money::format(($item->variant->price ?? $item->product->price ?? 0) * $item->quantity) }}</li>
                                @endforeach
                            </ul>
                            <p class="k" style="margin-top:8px">Updated {{ $cart->updated_at->diffForHumans() }}</p>
                        @else
                            <p class="k">Empty (or the customer was not signed in).</p>
                        @endif
                    </div></section>
                <section class="card"><div class="card-h">Wishlist</div>
                    <div style="padding:20px">
                        @if ($wishlist->isNotEmpty())
                            <ul style="display:flex;flex-wrap:wrap;gap:8px">
                                @foreach ($wishlist as $item)
                                    <li class="tag">@if ($item->product && ! $item->product->trashed())<a href="{{ $item->product->url() }}" target="_blank">{{ $item->product->name }}</a>@else Deleted product @endif · {{ Money::format((int) $item->product?->price) }}</li>
                                @endforeach
                            </ul>
                        @else
                            <p class="k">Nothing saved (a wishlist is only saved here when the customer is signed in).</p>
                        @endif
                    </div></section>
            </div>
        </div>
    </div>

    {{-- Block number --}}
    @if ($blockOpen && ! $customer->is_blocked)
        <div class="modal-bg" x-data x-on:keydown.escape.window="$wire.set('blockOpen', false)" role="dialog" aria-modal="true" aria-labelledby="block-title">
            <form wire:submit="toggleBlock" class="modal">
                <div class="card-h"><span id="block-title">Block this number</span>
                    <button type="button" wire:click="$set('blockOpen', false)" class="icon-btn icon-btn-sm sp" aria-label="Close"><x-icon name="x" class="i" /></button>
                </div>
                <div class="card-b flex flex-col gap-4">
                    <p class="k">{{ $customer->name ?: 'This customer' }} will not be able to order online and will be asked to call you. You can unblock any time.</p>
                    <div class="field">
                        <label for="blockReason">Reason (staff will see it)</label>
                        <input id="blockReason" type="text" wire:model="blockReason" maxlength="255" placeholder="e.g. refused 3 deliveries" class="input" @error('blockReason') aria-invalid="true" @enderror x-init="$el.focus()">
                        @error('blockReason')<p class="err">{{ $message }}</p>@enderror
                    </div>
                </div>
                <div class="flex justify-end gap-2 border-t px-5 py-4" style="border-color:var(--line)">
                    <button type="button" wire:click="$set('blockOpen', false)" class="btn btn-ghost">Cancel</button>
                    <button type="submit" class="btn btn-danger-solid">Block number</button>
                </div>
            </form>
        </div>
    @endif

    {{-- Change number (lost SIM, new number) --}}
    @if ($numberOpen && $canSeePhone)
        <div class="modal-bg" x-data x-on:keydown.escape.window="$wire.set('numberOpen', false)" role="dialog" aria-modal="true" aria-labelledby="number-title">
            <form wire:submit="changeNumber" class="modal">
                <div class="card-h"><span id="number-title">{{ $customer->phone ? 'Change mobile number' : 'Add mobile number' }}</span>
                    <button type="button" wire:click="$set('numberOpen', false)" class="icon-btn icon-btn-sm sp" aria-label="Close"><x-icon name="x" class="i" /></button>
                </div>
                <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
                    <p class="k">Use this when a customer lost their SIM or got a new number. Make sure you are speaking to the real customer first. Their orders stay with them; if the new number already has guest orders, those join this customer too. They are signed out everywhere.</p>
                    <div class="field">
                        <label for="newPhone">New mobile number</label>
                        <input id="newPhone" type="tel" inputmode="tel" wire:model="newPhone" maxlength="20" placeholder="01XXXXXXXXX" class="input" @error('newPhone') aria-invalid="true" @enderror x-init="$el.focus()">
                        @error('newPhone')<p class="err">{{ $message }}</p>@enderror
                    </div>
                    <div class="field">
                        <label for="numberReason">Reason (staff will see it)</label>
                        <input id="numberReason" type="text" wire:model="numberReason" maxlength="255" placeholder="e.g. lost SIM, called from new number, checked last order" class="input" @error('numberReason') aria-invalid="true" @enderror>
                        @error('numberReason')<p class="err">{{ $message }}</p>@enderror
                    </div>
                </div>
                <div class="flex justify-end gap-2 border-t px-5 py-4" style="border-color:var(--line)">
                    <button type="button" wire:click="$set('numberOpen', false)" class="btn btn-ghost">Cancel</button>
                    <button type="submit" class="btn btn-primary">Change number</button>
                </div>
            </form>
        </div>
    @endif

    @include('livewire.admin.customers.partials.sms-modal')

</div>
