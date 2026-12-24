@php use App\Domain\Support\Money; @endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end"><div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Coupons</h1></div><div style="display:flex;gap:12px;flex-wrap:wrap">@can(\App\Domain\Access\Permission::ExportMarketing->value)<button type="button" wire:click="export" class="btn btn-outline"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><path d="m7 10 5 5 5-5"></path><path d="M12 15V3"></path></svg> Export</button>@endcan<button type="button" wire:click="create" class="btn btn-primary"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"></path></svg> New coupon</button></div></div>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">
        <div class="card" style="padding:16px 20px;display:flex;gap:14px;align-items:center"><span class="tile t-green"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M12.59 2.59A2 2 0 0 0 11.17 2H4a2 2 0 0 0-2 2v7.17a2 2 0 0 0 .59 1.42l8.7 8.7a2.43 2.43 0 0 0 3.42 0l6.58-6.58a2.43 2.43 0 0 0 0-3.42Z"></path><circle cx="7.5" cy="7.5" r=".5"></circle></svg></span><div><p class="sub">Active codes</p><p class="num">{{ number_format($stats['active']) }}</p></div></div>
        <div class="card" style="padding:16px 20px;display:flex;gap:14px;align-items:center"><span class="tile t-brand"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><circle cx="8" cy="21" r="1"></circle><circle cx="19" cy="21" r="1"></circle><path d="M2.05 2.05h2l2.66 12.42a2 2 0 0 0 2 1.58h9.78a2 2 0 0 0 1.95-1.57l1.65-7.43H5.12"></path></svg></span><div><p class="sub">Used this month</p><p class="num">{{ number_format($stats['used_month']) }}</p></div></div>
        <div class="card" style="padding:16px 20px;display:flex;gap:14px;align-items:center" title="Discount given on orders this month"><span class="tile t-orange"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M19 7V4a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1"></path><path d="M3 5v14a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-4"></path></svg></span><div><p class="sub">Discount given</p><p class="num">{{ Money::format($stats['given_month']) }}</p></div></div>
    </div>

            <section class="card" style="overflow:hidden;">
                <div class="card-h">All coupons</div>
                @if ($coupons->isEmpty())
                    <div class="empty"><x-icon name="tag" class="i-lg" /><p>No coupons yet. Press <b>New coupon</b> to make your first code.</p></div>
                @else
                    <div class="scroll-x">
                        <table class="tbl" style="min-width:760px">
                            <thead><tr><th scope="col" style="width:16%">Code</th><th scope="col" style="width:14%">Discount</th><th scope="col" style="width:12%">Min order</th><th scope="col" style="width:14%">Used</th><th scope="col" style="width:12%">Status</th><th scope="col" style="width:14%">Ends</th><th scope="col" style="width:8%"><span class="sr-only">Actions</span></th></tr></thead>
                            <tbody>
                                @foreach ($coupons as $c)
                                    @php
                                        $state = $c->state();
                                        [$label, $chip] = ['active' => ['Active', 'c-active'], 'scheduled' => ['Scheduled', 'c-draft'], 'ended' => ['Ended', 'c-draft'], 'used_up' => ['Used up', 'c-cancelled'], 'off' => ['Off', 'c-draft']][$state];
                                    @endphp
                                    <tr wire:key="coupon-{{ $c->id }}" @if ($couponId === $c->id) style="background: var(--active)" @endif>
                                        <td><span class="code">{{ $c->code }}</span>@if ($c->description)<div class="k" style="margin-top:4px">{{ \Illuminate\Support\Str::limit($c->description, 40) }}</div>@endif</td>
                                        <td>{{ $c->describe() }}@if ($c->per_phone_limit === 1)<div class="k">One per customer</div>@endif</td>
                                        <td>{{ $c->min_subtotal ? Money::format($c->min_subtotal) : '—' }}</td>
                                        <td>{{ number_format($c->used_count) }} / {{ $c->usage_limit ? number_format($c->usage_limit) : 'no limit' }}</td>
                                        <td><span class="chip {{ $chip }}">{{ $label }}</span></td>
                                        <td>@if ($state === 'scheduled')Starts {{ $c->starts_at->format('j M') }}@elseif ($state === 'ended')Ended @elseif ($c->ends_at){{ $c->ends_at->format('j M') }}@else No end date @endif</td>
                                        <td>
                                            <div class="relative" style="display:inline-block" x-data="{ open: false }" x-on:click.outside="open = false" x-on:keydown.escape="open = false">
                                                <button type="button" class="btn btn-ghost btn-sm" x-on:click="open = !open" :aria-expanded="open" aria-label="More actions for {{ $c->code }}"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="5" r="1"></circle><circle cx="12" cy="12" r="1"></circle><circle cx="12" cy="19" r="1"></circle></svg> </button>
                                                <div x-cloak x-show="open" x-transition.opacity class="pop" style="right: 0; top: 36px; text-align:left">
                                                    <button type="button" wire:click="edit({{ $c->id }})" x-on:click="open = false" class="pop-i"><x-icon name="pencil" class="i-sm" /> Edit</button>
                                                    <button type="button" wire:click="toggle({{ $c->id }})" x-on:click="open = false" class="pop-i"><x-icon :name="$c->is_active ? 'eye-slash' : 'eye'" class="i-sm" /> {{ $c->is_active ? 'Turn off' : 'Turn on' }}</button>
                                                    <button type="button" class="pop-i" x-on:click="(navigator.clipboard ? navigator.clipboard.writeText(@js($c->code)) : Promise.reject()).then(() => $dispatch('hs-toast', { message: 'Code copied' })).catch(() => {}); open = false"><x-icon name="copy" class="i-sm" /> Copy code</button>
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if ($coupons->hasPages())<div style="padding:12px 16px;border-top:1px solid var(--line)"><x-admin.list-pager :paginator="$coupons" noun="coupons" one="coupon" /></div>@endif
                @endif
            </section>

    @if ($formOpen)
    <div class="modal-bg" wire:key="coupon-modal" x-data x-on:keydown.escape.window="$wire.cancel()" role="dialog" aria-modal="true" aria-labelledby="coupon-title">
            <form wire:submit="save" class="modal modal-lg">
                <div class="card-h"><span id="coupon-title">{{ $couponId ? 'Edit coupon' : 'New coupon' }}</span>
                    <button type="button" wire:click="cancel" class="icon-btn icon-btn-sm sp" aria-label="Close"><x-icon name="x" class="i" /></button>
                </div>
                <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
                    <label class="field">
                        <span>Coupon code</span>
                        <input id="code" class="input" type="text" wire:model="code" x-init="$el.focus()" placeholder="EID10" autocomplete="off" style="text-transform:uppercase" @error('code') aria-invalid="true" @enderror>
                        <span class="help">Customers type this at checkout</span>
                        @error('code')<span class="err">{{ $message }}</span>@enderror
                    </label>
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">
                        <label class="field">
                            <span>Type</span>
                            <select id="type" class="input" wire:model.live="type">
                                <option value="percent">Percentage</option>
                                <option value="fixed">Fixed amount</option>
                                <option value="free_delivery">Free delivery</option>
                            </select>
                        </label>
                        <label class="field">
                            <span>Value</span>
                            @if ($type === 'free_delivery')
                                <input class="input" type="text" value="" placeholder="Not needed" disabled>
                            @else
                                <input id="value" class="input" type="text" inputmode="decimal" wire:model="value" placeholder="{{ $type === 'percent' ? '% off' : \App\Domain\Support\Money::symbol().' off' }}" @error('value') aria-invalid="true" @enderror>
                            @endif
                            @error('value')<span class="err">{{ $message }}</span>@enderror
                        </label>
                    </div>
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">
                        <label class="field">
                            <span>Minimum order ({{ \App\Domain\Support\Money::symbol() }})</span>
                            <input id="minSubtotal" class="input" type="text" inputmode="numeric" wire:model="minSubtotal" placeholder="No minimum">
                            @error('minSubtotal')<span class="err">{{ $message }}</span>@enderror
                        </label>
                        <label class="field">
                            <span>Usage limit</span>
                            <input id="usageLimit" class="input" type="text" inputmode="numeric" wire:model="usageLimit" placeholder="No limit">
                            @error('usageLimit')<span class="err">{{ $message }}</span>@enderror
                        </label>
                    </div>
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">
                        <label class="field">
                            <span>Starts</span>
                            <input id="startsAt" class="input" type="datetime-local" wire:model="startsAt">
                            @error('startsAt')<span class="err">{{ $message }}</span>@enderror
                        </label>
                        <label class="field">
                            <span>Ends</span>
                            <input id="endsAt" class="input" type="datetime-local" wire:model="endsAt" @error('endsAt') aria-invalid="true" @enderror>
                            @error('endsAt')<span class="err">{{ $message }}</span>@enderror
                        </label>
                    </div>
                    <label style="display:flex;gap:10px;align-items:center">
                        <input type="checkbox" class="cb" wire:model.live="onePerCustomer">
                        <span>One use per customer</span>
                    </label>

                    {{-- Extras --}}
                    @unless ($onePerCustomer)
                        <label class="field">
                            <span>Uses per customer</span>
                            <input id="perPhoneLimit" type="number" min="1" wire:model="perPhoneLimit" class="input" placeholder="No limit">
                            <span class="help">Checked by mobile number when the order is placed.</span>
                            @error('perPhoneLimit')<span class="err">{{ $message }}</span>@enderror
                        </label>
                    @endunless
                    @if ($type === 'percent')
                        <label class="field">
                            <span>Largest discount ({{ \App\Domain\Support\Money::symbol() }}) <span class="muted">(optional)</span></span>
                            <input id="maxDiscount" type="text" inputmode="decimal" wire:model="maxDiscount" class="input" placeholder="No cap">
                            @error('maxDiscount')<span class="err">{{ $message }}</span>@enderror
                        </label>
                    @endif
                    <details style="border:1px solid var(--line);border-radius:8px;padding:12px">
                        <summary class="v" style="cursor:pointer;font-size:13px">More options</summary>
                        <div style="margin-top:12px;display:flex;flex-direction:column;gap:12px">
                            <label class="field">
                                <span>Internal note</span>
                                <input id="description" type="text" wire:model="description" class="input" placeholder="e.g. Eid Facebook campaign">
                                @error('description')<span class="err">{{ $message }}</span>@enderror
                            </label>
                            <label class="field">
                                <span>Only on landing page</span>
                                <select id="landingPageId" wire:model="landingPageId" class="input">
                                    <option value="">Anywhere</option>
                                    @foreach ($pages as $p)<option value="{{ $p->id }}">{{ $p->title }}</option>@endforeach
                                </select>
                            </label>
                            <fieldset class="field">
                                <legend class="label" style="margin-bottom:6px">Only these products <span class="muted" style="font-weight:400">(optional)</span></legend>
                                <div style="max-height:160px;overflow-y:auto;display:flex;flex-direction:column;gap:6px;border:1px solid var(--line);border-radius:8px;padding:10px">
                                    @foreach ($products as $p)<label style="display:flex;align-items:center;gap:8px;font-size:13.5px"><input type="checkbox" value="{{ $p->id }}" wire:model="productIds" class="cb"> {{ $p->name }}</label>@endforeach
                                </div>
                            </fieldset>
                            <fieldset class="field">
                                <legend class="label" style="margin-bottom:6px">Or these categories <span class="muted" style="font-weight:400">(optional)</span></legend>
                                <div style="max-height:160px;overflow-y:auto;display:flex;flex-direction:column;gap:6px;border:1px solid var(--line);border-radius:8px;padding:10px">
                                    @foreach ($categories as $cat)<label style="display:flex;align-items:center;gap:8px;font-size:13.5px"><input type="checkbox" value="{{ $cat->id }}" wire:model="categoryIds" class="cb"> {{ $cat->name }}</label>@endforeach
                                </div>
                            </fieldset>
                        </div>
                    </details>
                    <div class="row" style="padding:0;border:0">
                        <div style="min-width:0"><p class="v">Active</p><p class="help">Turn off to stop the code at once.</p></div>
                        <label class="swl"><input type="checkbox" wire:model="isActive" aria-label="Coupon active"><span class="sw"></span></label>
                    </div>

                    <div style="display:flex;gap:8px;justify-content:flex-end">
                        <button type="button" wire:click="cancel" class="btn btn-ghost">Cancel</button>
                        <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="save">{{ $couponId ? 'Save changes' : 'Create coupon' }}</button>
                    </div>
                </div>
            </form>
    </div>
    @endif
</div>
