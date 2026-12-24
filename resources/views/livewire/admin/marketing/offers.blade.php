@php use App\Domain\Support\Money; @endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end"><div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Bundle offers</h1></div><div style="display:flex;gap:12px;flex-wrap:wrap"><button type="button" wire:click="create" class="btn btn-primary" ><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"></path></svg> New bundle</button></div></div>

        <section class="card" style="overflow:hidden;">
            <div class="card-h">Bundles</div>
            @if ($offers->isEmpty())
                <div class="empty"><x-icon name="bag" class="i-lg" /><p>No offers yet. Make a combo like “Shirt + Belt for {{ \App\Domain\Support\Money::symbol() }}1,600” or “Buy 3, save 10%”.</p></div>
            @else
                <div class="scroll-x">
                    <table class="tbl" style="min-width:720px">
                        <thead><tr><th scope="col" style="width:22%">Offer</th><th scope="col" style="width:26%">Products</th><th scope="col" style="width:18%">Price</th><th scope="col" style="width:12%">Status</th><th scope="col" style="width:12%">Ends</th><th scope="col" style="width:10%"><span class="sr-only">Actions</span></th></tr></thead>
                        <tbody>
                            @foreach ($offers as $o)
                                @php
                                    $state = $o->state();
                                    [$label, $chip] = ['active' => ['Active', 'c-active'], 'scheduled' => ['Scheduled', 'c-draft'], 'ended' => ['Ended', 'c-cancelled'], 'off' => ['Off', 'c-draft']][$state];
                                    $isCombo = $o->type === 'combo_price';
                                    $itemNames = $isCombo
                                        ? collect($o->rule['items'] ?? [])->map(fn ($i) => ($names[$i['product_id']] ?? 'Deleted product').(($i['quantity'] ?? 1) > 1 ? ' x'.$i['quantity'] : ''))->implode(', ')
                                        : (empty($o->rule['product_ids']) ? 'All products' : collect($o->rule['product_ids'])->map(fn ($id) => $names[$id] ?? '?')->implode(', '));
                                @endphp
                                <tr wire:key="offer-{{ $o->id }}" @if ($promotionId === $o->id) style="background: var(--active)" @endif>
                                    <td><span class="v">{{ $o->name }}</span>@if (! $isCombo || $o->landing_page_id)<div class="k">{{ $isCombo ? '' : 'Buy more, save more' }}{{ $o->landing_page_id ? ($isCombo ? '' : ' · ').'Landing page only' : '' }}</div>@endif</td>
                                    <td>{{ \Illuminate\Support\Str::limit($itemNames, 90) }}</td>
                                    <td>
                                        @if ($isCombo)
                                            <b>{{ Money::format((int) ($o->rule['price'] ?? 0)) }}</b>@if (($normal[$o->id] ?? 0) > (int) ($o->rule['price'] ?? 0)) <span class="k" style="text-decoration:line-through">{{ Money::format($normal[$o->id]) }}</span>@endif
                                        @else
                                            {{ collect($o->rule['tiers'] ?? [])->map(fn ($t) => $t['min_qty'].'+ → '.($t['percent_bp'] / 100).'%')->implode(', ') }}
                                        @endif
                                    </td>
                                    <td><span class="chip {{ $chip }}">{{ $label }}</span></td>
                                    <td>@if ($state === 'scheduled')Starts {{ $o->starts_at->format('j M') }}@elseif ($o->ends_at){{ $o->ends_at->format('j M') }}@else No end date @endif</td>
                                    <td style="white-space:nowrap"><div style="display:flex;align-items:center;justify-content:flex-end;gap:8px"><button type="button" wire:click="edit({{ $o->id }})" class="btn btn-ghost btn-sm"><x-icon name="pencil" class="i-sm" /> Edit</button><button type="button" wire:click="toggle({{ $o->id }})" class="btn btn-ghost btn-sm"><x-icon :name="$o->is_active ? 'eye-slash' : 'eye'" class="i-sm" /> {{ $o->is_active ? 'Turn off' : 'Turn on' }}</button></div></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($offers->hasPages())<div style="padding:12px 16px;border-top:1px solid var(--line)"><x-admin.list-pager :paginator="$offers" noun="offers" one="offer" /></div>@endif
            @endif
        </section>

    @if ($formOpen)
    <div class="modal-bg" wire:key="offer-modal" x-data x-on:keydown.escape.window="$wire.cancel()" role="dialog" aria-modal="true" aria-labelledby="offer-title">
        <form wire:submit="save" class="modal modal-lg">
            <div class="card-h"><span id="offer-title">{{ $promotionId ? 'Edit bundle' : 'New bundle' }}</span>
                <button type="button" wire:click="cancel" class="icon-btn icon-btn-sm sp" aria-label="Close"><x-icon name="x" class="i" /></button>
            </div>
            <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
                <label class="field">
                    <span>Offer name</span>
                    <input id="name" class="input" type="text" wire:model="name" x-init="$el.focus()" placeholder="e.g. Panjabi + wallet combo" @error('name') aria-invalid="true" @enderror>
                    @error('name')<span class="err">{{ $message }}</span>@enderror
                </label>

                @if ($type === 'combo_price')
                    <fieldset class="field">
                        <legend class="label" style="margin-bottom:6px">Products in the bundle</legend>
                        <div style="display:flex;flex-direction:column;gap:8px">
                        @foreach ($items as $i => $item)
                            @php $vs = $variants[(int) $item['product_id']] ?? collect(); @endphp
                            <div style="display:flex;flex-direction:column;gap:8px" wire:key="ci-{{ $i }}">
                                <select wire:model.live="items.{{ $i }}.product_id" class="input" aria-label="Product {{ $i + 1 }}" @error('items.'.$i.'.product_id') aria-invalid="true" @enderror>
                                    <option value="">Choose product…</option>
                                    @foreach ($products as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach
                                </select>
                                <div style="display:flex;gap:8px;align-items:center">
                                    @if ($vs->isNotEmpty())
                                        <select wire:model="items.{{ $i }}.variant_id" class="input input-sm" style="flex:1;min-width:0" aria-label="Variation {{ $i + 1 }}">
                                            <option value="">Choose variation…</option>
                                            @foreach ($vs as $v)<option value="{{ $v->id }}">{{ $v->title }}</option>@endforeach
                                        </select>
                                    @endif
                                    <label class="k" style="display:flex;align-items:center;gap:6px">Qty <input type="number" min="1" max="20" wire:model="items.{{ $i }}.quantity" class="input input-sm" style="width:64px" aria-label="Quantity {{ $i + 1 }}"></label>
                                    <button type="button" wire:click="removeItem({{ $i }})" class="icon-btn icon-btn-sm" style="margin-left:auto" aria-label="Remove product {{ $i + 1 }}"><x-icon name="trash" class="i-sm" /></button>
                                </div>
                                @error('items.'.$i.'.product_id')<span class="err">{{ $message }}</span>@enderror
                                @error('items.'.$i.'.variant_id')<span class="err">{{ $message }}</span>@enderror
                            </div>
                        @endforeach
                        @error('items')<span class="err">{{ $message }}</span>@enderror
                        <div><button type="button" wire:click="addItem" class="btn btn-ghost btn-sm"><x-icon name="plus" class="i-sm" /> Add product</button></div>
                        </div>
                    </fieldset>
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">
                        <label class="field">
                            <span>Bundle price ({{ \App\Domain\Support\Money::symbol() }})</span>
                            <input id="comboPrice" class="input" type="text" inputmode="numeric" wire:model="comboPrice" placeholder="e.g. 2100" @error('comboPrice') aria-invalid="true" @enderror>
                            @error('comboPrice')<span class="err">{{ $message }}</span>@enderror
                        </label>
                        <label class="field">
                            <span>Compare-at ({{ \App\Domain\Support\Money::symbol() }})</span>
                            <input class="input" type="text" inputmode="numeric" value="{{ $promotionId && ($normal[$promotionId] ?? 0) ? number_format($normal[$promotionId] / 100) : '' }}" placeholder="Worked out automatically" disabled title="The normal price is worked out from today’s product prices">
                        </label>
                    </div>
                @else
                    <fieldset class="field">
                        <legend class="label" style="margin-bottom:6px">Products <span class="muted" style="font-weight:400">(none ticked = all products)</span></legend>
                        <div style="max-height:192px;overflow-y:auto;display:flex;flex-direction:column;gap:6px;border:1px solid var(--line);border-radius:8px;padding:10px">
                            @foreach ($products as $p)<label style="display:flex;align-items:center;gap:8px;font-size:13.5px"><input type="checkbox" value="{{ $p->id }}" wire:model="productIds" class="cb"> {{ $p->name }}</label>@endforeach
                        </div>
                    </fieldset>
                    <fieldset class="field">
                        <legend class="label" style="margin-bottom:6px">Tiers</legend>
                        <div style="display:flex;flex-direction:column;gap:8px">
                        @foreach ($tiers as $i => $tier)
                            <div style="display:flex;align-items:center;gap:8px;font-size:13.5px;flex-wrap:wrap" wire:key="tier-{{ $i }}">
                                Buy <input type="number" min="2" wire:model="tiers.{{ $i }}.min_qty" class="input input-sm" style="width:64px" aria-label="Minimum quantity"> or more,
                                <input type="text" inputmode="decimal" wire:model="tiers.{{ $i }}.percent" class="input input-sm" style="width:64px" aria-label="Percent off"> % off
                                <button type="button" wire:click="removeTier({{ $i }})" class="icon-btn icon-btn-sm" style="margin-left:auto" aria-label="Remove tier"><x-icon name="trash" class="i-sm" /></button>
                            </div>
                            @error('tiers.'.$i.'.min_qty')<span class="err">{{ $message }}</span>@enderror
                            @error('tiers.'.$i.'.percent')<span class="err">{{ $message }}</span>@enderror
                        @endforeach
                        @error('tiers')<span class="err">{{ $message }}</span>@enderror
                        <div><button type="button" wire:click="addTier" class="btn btn-ghost btn-sm"><x-icon name="plus" class="i-sm" /> Add tier</button></div>
                        </div>
                    </fieldset>
                @endif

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

                @if ($type === 'combo_price' && ! $landingPageId)
                    <div class="row">
                        <div style="min-width:0"><p class="v">Show on product pages</p><p class="help">As "Bought together"</p></div>
                        <label class="swl"><input type="checkbox" wire:model="showOnProductPages" aria-label="Show on product pages"><span class="sw"></span></label>
                    </div>
                @endif

                {{-- Extras: offer type, where it applies, priority, on/off --}}
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:16px">
                    <label class="field">
                        <span>Type</span>
                        <select id="type" wire:model.live="type" class="input">
                            <option value="combo_price">Combo price</option>
                            <option value="quantity_tier">Buy more, save more</option>
                        </select>
                    </label>
                    <label class="field">
                        <span>Where</span>
                        <select id="landingPageId" wire:model.live="landingPageId" class="input"><option value="">Everywhere</option>@foreach ($pages as $p)<option value="{{ $p->id }}">Only: {{ $p->title }}</option>@endforeach</select>
                    </label>
                    <label class="field">
                        <span>Priority</span>
                        <input id="priority" type="number" min="0" max="100" wire:model="priority" class="input">
                        @error('priority')<span class="err">{{ $message }}</span>@enderror
                    </label>
                </div>
                <p class="help">Leave the dates empty to start now and never end. Offers apply by themselves in the cart, checkout and landing pages.</p>
                <div class="row">
                    <div style="min-width:0"><p class="v">Active</p><p class="help">Turn off to pause the offer without deleting it.</p></div>
                    <label class="swl"><input type="checkbox" wire:model="isActive" aria-label="Offer active"><span class="sw"></span></label>
                </div>

                <div style="display:flex;gap:8px;justify-content:flex-end">
                    <button type="button" wire:click="cancel" class="btn btn-ghost">Cancel</button>
                    <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="save">{{ $promotionId ? 'Save changes' : 'Save bundle' }}</button>
                </div>
            </div>
        </form>
    </div>
    @endif
</div>
