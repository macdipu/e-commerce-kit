@php use App\Domain\Support\Money; @endphp
{{-- Counter (module "counter"): one sale at a time. Prices and totals here are for the cashier only;
     the server prices the sale again when "Complete sale" is pressed. --}}
<div class="cs" style="display:flex;flex-direction:column;gap:20px"
    x-data
    @counter-sold.window="if ($refs.autoprint?.checked) window.open($event.detail.receipt, 'receipt', 'width=420,height=640')">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end">
        <div style="display:flex;flex-direction:column;gap:4px">
            <h1 class="h1">Counter</h1>
            <p class="sub">Scan a barcode or search, take the money, print the receipt. {{ $branch ? 'You sell the stock of '.$branch->name.'.' : 'Stock is shared with the website.' }}</p>
        </div>
        <div style="display:flex;gap:12px;flex-wrap:wrap;align-items:center">
            @can(\App\Domain\Access\Permission::ViewReports->value)<a href="{{ route('admin.counter.drawers') }}" wire:navigate class="btn btn-ghost">All drawers</a>@endcan
            @if ($drawer)
                <span class="chip" title="Opened {{ $drawer->opened_at->format('d M, h:i A') }}">Drawer open since {{ $drawer->opened_at->isToday() ? $drawer->opened_at->format('h:i A') : $drawer->opened_at->format('d M, h:i A') }} · {{ $drawerTotals['sales'] }} {{ $drawerTotals['sales'] === 1 ? 'sale' : 'sales' }} · cash {{ Money::format($drawerTotals['expected']) }}</span>
                <button type="button" class="btn btn-outline" wire:click="startReturn">Return</button>
                <button type="button" class="btn btn-outline" wire:click="startClose">Close drawer</button>
            @endif
            @if ($lastOrder)
                <a href="{{ route('admin.counter.receipt', ['order' => $lastOrder]) }}" target="_blank" rel="noopener" class="btn btn-outline"><x-admin.lucide name="printer" class="i" width="18" height="18" /> Receipt {{ $lastOrder }}</a>
            @endif
        </div>
    </div>

    @if (session('status'))<p class="chip" role="status" style="align-self:flex-start">{{ session('status') }}</p>@endif

    @if (! $drawer)
        <section class="card" style="max-width:520px" aria-label="Open your cash drawer">
            <div class="card-h">Open your cash drawer</div>
            <form wire:submit="openDrawer" style="padding:20px;display:flex;flex-direction:column;gap:16px">
                <p class="help">Count the cash in the drawer before the first sale. When you close it, the page tells you how much should be there.</p>
                <label class="field"><span>Cash in the drawer now ({{ \App\Domain\Support\Money::symbol() }})</span>
                    <input id="cs-opening" class="input" type="text" inputmode="decimal" wire:model="openingCash" maxlength="10" placeholder="0" @error('openingCash') aria-invalid="true" @enderror>
                    @error('openingCash')<span class="err">{{ $message }}</span>@enderror
                </label>
                @if ($branches->count() > 1)
                    <label class="field"><span>Branch</span><select id="cs-branch" class="input" wire:model="branchId" @error('branchId') aria-invalid="true" @enderror><option value="">Choose…</option>@foreach ($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select>@error('branchId')<span class="err">{{ $message }}</span>@enderror</label>
                @endif
                <button type="submit" class="btn btn-primary" style="align-self:flex-start">Open drawer</button>
                @if ($lastDrawer)
                    @php $diff = $lastDrawer->difference(); @endphp
                    <p class="help">Last drawer closed {{ $lastDrawer->closed_at->format('d M, h:i A') }}: {{ $diff === 0 ? 'the cash was right' : Money::format(abs((int) $diff)).($diff < 0 ? ' missing' : ' too much') }}. <a class="link" href="{{ route('admin.counter.drawer', ['drawer' => $lastDrawer->id]) }}" target="_blank" rel="noopener">Drawer report</a></p>
                @endif
            </form>
        </section>
    @else
    <form wire:submit="sell" class="cs-grid">
        <section class="card" aria-label="Products in this sale">
            <div class="card-h">Products @if ($lines->isNotEmpty())<button type="button" class="btn btn-ghost btn-sm sp" wire:click="clear" wire:confirm="Remove everything from this sale?">Clear</button>@endif</div>
            <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
                <livewire:admin.orders.product-picker :branch-id="$branch?->id" :key="'pp-'.$drawer->id" />
                @error('items')<p class="err" role="alert">{{ $message }}</p>@enderror
                @if ($lines->isEmpty())
                    <p class="help">Scan a barcode, or type a name or SKU and press Enter. Press the same product again to add one more.</p>
                @else
                    <ul class="cs-lines">
                        @foreach ($lines as $row)
                            @php $line = $row['line']; $i = $row['index']; $img = $line->photo(); $sku = $line->variant?->sku ?: $line->product->sku; @endphp
                            <li wire:key="line-{{ $i }}-{{ $line->product->id }}-{{ $line->variant?->id }}" class="cs-line">
                                <span class="thumb">@if ($img)<img src="{{ $img->url('thumb') }}" alt="">@else{{ mb_strtoupper(mb_substr($line->name(), 0, 1)) }}@endif</span>
                                <span class="cs-name"><span class="v">{{ $line->name() }}</span><span class="k">@if ($line->variantTitle()){{ $line->variantTitle() }} · @endif{{ $sku ? $sku.' · ' : '' }}{{ Money::format($line->unitPrice) }} each @if (! $line->hasEnoughStock())<span class="bad"> · only {{ max(0, (int) $line->available) }} left</span>@endif</span></span>
                                <span class="cs-qty">
                                    <button type="button" class="icon-btn icon-btn-sm" wire:click="changeQuantity({{ $i }}, -1)" aria-label="One less {{ $line->name() }}">−</button>
                                    <input class="input input-sm" type="number" min="1" inputmode="numeric" wire:model.live.debounce.400ms="items.{{ $i }}.quantity" aria-label="Quantity of {{ $line->name() }}">
                                    <button type="button" class="icon-btn icon-btn-sm" wire:click="changeQuantity({{ $i }}, 1)" aria-label="One more {{ $line->name() }}">+</button>
                                </span>
                                <span class="v cs-total">{{ Money::format($line->total()) }}</span>
                                <button type="button" class="icon-btn icon-btn-sm" wire:click="removeItem({{ $i }})" aria-label="Remove {{ $line->name() }}"><x-admin.lucide name="x" class="i i-sm" width="16" height="16" /></button>
                                @if (($asks = $questions->forProduct($line->product))->isNotEmpty())
                                    <div style="flex-basis:100%;display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px"><x-question-fields admin :questions="$asks" :model="'items.'.$i.'.answers'" :id="'cq-'.$i" /></div>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                    @error('items.*.quantity')<p class="err">{{ $message }}</p>@enderror
                @endif
            </div>
        </section>

        <div style="display:flex;flex-direction:column;gap:20px">
            <section class="card" aria-label="Payment">
                <div class="card-h">Payment</div>
                <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
                    <dl class="cs-sum">
                        <div><dt>Subtotal</dt><dd>{{ Money::format($subtotal) }}</dd></div>
                        @if ($offers > 0)<div><dt>Offers</dt><dd>− {{ Money::format($offers) }}</dd></div>@endif
                        @if ($staff > 0)<div><dt>Your discount</dt><dd>− {{ Money::format($staff) }}</dd></div>@endif
                        <div class="cs-big"><dt>To pay</dt><dd>{{ Money::format($total) }}</dd></div>
                    </dl>

                    <fieldset style="border:0;padding:0;margin:0">
                        <legend class="v" style="margin-bottom:8px">Paid by</legend>
                        <div class="seg-tabs" role="group" aria-label="Paid by">
                            @foreach ($methods as $key => $label)
                                <button type="button" wire:click="$set('method', '{{ $key }}')" aria-pressed="{{ $method === $key ? 'true' : 'false' }}">{{ $label }}</button>
                            @endforeach
                            @if ($accountLeft !== null)<button type="button" wire:click="$set('method', 'account')" aria-pressed="{{ $method === 'account' ? 'true' : 'false' }}">On account</button>@endif
                        </div>
                        @error('method')<p class="err">{{ $message }}</p>@enderror
                    </fieldset>

                    @if ($method === 'cash')
                        <label class="field"><span>Cash given ({{ \App\Domain\Support\Money::symbol() }}) <span class="help">(optional)</span></span>
                            <input id="cs-given" class="input" type="text" inputmode="decimal" wire:model.live.debounce.300ms="cashGiven" maxlength="10" placeholder="{{ $total > 0 ? number_format($total / 100, $total % 100 ? 2 : 0, '.', '') : '' }}" @error('cashGiven') aria-invalid="true" @enderror>
                            @error('cashGiven')<span class="err">{{ $message }}</span>@enderror
                        </label>
                        @if ($change !== null && $lines->isNotEmpty())
                            <p class="cs-change {{ $change < 0 ? 'bad' : '' }}" role="status">{{ $change < 0 ? Money::format(-$change).' short' : 'Change to give back: '.Money::format($change) }}</p>
                        @endif
                    @elseif ($method === 'account')
                        <p class="help">The buyer pays later. {{ Money::format((int) $accountLeft) }} left on the account.</p>
                    @else
                        <label class="field"><span>Transaction ID or card slip number <span class="help">(optional)</span></span>
                            <input id="cs-ref" class="input" type="text" wire:model="reference" maxlength="100">
                            @error('reference')<span class="err">{{ $message }}</span>@enderror
                        </label>
                    @endif

                    @if ($canDiscount)
                        <label class="field"><span>Discount ({{ \App\Domain\Support\Money::symbol() }}) <span class="help">(optional)</span></span>
                            <input id="cs-discount" class="input" type="text" inputmode="decimal" wire:model.live.debounce.400ms="staffDiscount" maxlength="10" @error('staffDiscount') aria-invalid="true" @enderror>
                            @error('staffDiscount')<span class="err">{{ $message }}</span>@enderror
                        </label>
                    @endif

                    <details @if ($errors->hasAny(['phone', 'name'])) open @endif>
                        <summary class="v" style="cursor:pointer">Buyer (optional)</summary>
                        <div style="display:flex;flex-direction:column;gap:12px;margin-top:12px">
                            <label class="field"><span>Mobile number</span><input id="cs-phone" class="input" type="text" inputmode="tel" wire:model.live.debounce.500ms="phone" maxlength="20" placeholder="01XXXXXXXXX" @error('phone') aria-invalid="true" @enderror>
                                <span class="help">Saves the sale in the buyer's history. No SMS is sent.@if ($group) {{ $group->name }}: their wholesale prices are used.@endif</span>
                                @error('phone')<span class="err">{{ $message }}</span>@enderror</label>
                            <label class="field"><span>Name</span><input id="cs-name" class="input" type="text" wire:model="name" maxlength="120">@error('name')<span class="err">{{ $message }}</span>@enderror</label>
                        </div>
                    </details>

                    @if ($error)<p class="err" role="alert">{{ $error }}</p>@endif
                    <button type="submit" class="btn btn-primary btn-lg" style="width:100%;justify-content:center" @disabled($lines->isEmpty()) wire:loading.attr="disabled" wire:target="sell">Complete sale · {{ Money::format($total) }}</button>
                    <label style="display:flex;gap:8px;align-items:center;cursor:pointer" class="help"><input type="checkbox" class="cb" x-ref="autoprint" checked> Open the receipt after each sale</label>
                </div>
            </section>
        </div>
    </form>
    @endif

    @if ($returning && $drawer)
        <div class="modal-bg" role="dialog" aria-modal="true" aria-labelledby="return-title" wire:keydown.escape="cancelReturn">
            <div class="card modal" style="width:100%;max-width:560px">
                <div class="card-h" style="font-size:18px"><span id="return-title">Goods brought back</span><button type="button" class="icon-btn sp" aria-label="Close" wire:click="cancelReturn"><x-admin.lucide name="x" class="i" width="18" height="18" /></button></div>
                <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
                    <form wire:submit="findSale" style="display:flex;gap:8px;align-items:flex-end">
                        <label class="field" style="flex:1"><span>Receipt number</span>
                            <input id="cs-return-number" class="input" type="text" wire:model="returnNumber" maxlength="20" placeholder="BZ-XXXXXXXX" autocomplete="off" @error('returnNumber') aria-invalid="true" @enderror>
                        </label>
                        <button type="submit" class="btn btn-outline">Find</button>
                    </form>
                    @error('returnNumber')<p class="err" role="alert">{{ $message }}</p>@enderror
                    @if ($returnOrder)
                        <p class="help">Sold {{ $returnOrder->placed_at->format('d M Y, h:i A') }} · paid {{ Money::format($returnOrder->total) }}@if ($returnOrder->paid_amount !== $returnOrder->total) · {{ Money::format($returnOrder->total - $returnOrder->paid_amount) }} already given back @endif</p>
                        @if (array_sum($returnable) === 0)
                            <p class="help">Everything of this sale has already come back.</p>
                        @else
                            <ul class="cs-lines">
                                @foreach ($returnOrder->items as $item)
                                    <li class="cs-line" style="grid-template-columns:minmax(0,1fr) auto" wire:key="ret-{{ $item->id }}">
                                        <span class="cs-name"><span class="v">{{ $item->name }}@if ($item->variant_title) ({{ $item->variant_title }})@endif</span><span class="k">{{ $item->quantity }} sold · {{ $returnable[$item->id] ?? 0 }} can come back</span></span>
                                        <span class="cs-qty"><input class="input input-sm" type="number" min="0" max="{{ $returnable[$item->id] ?? 0 }}" inputmode="numeric" wire:model.live.debounce.300ms="returnUnits.{{ $item->id }}" aria-label="Units of {{ $item->name }} coming back" @disabled(($returnable[$item->id] ?? 0) === 0)></span>
                                    </li>
                                @endforeach
                            </ul>
                            <fieldset style="border:0;padding:0;margin:0"><legend class="v" style="margin-bottom:8px">Give the money back by</legend>
                                <div class="seg-tabs" role="group" aria-label="Give the money back by">@foreach ($methods as $key => $label)<button type="button" wire:click="$set('returnMethod', '{{ $key }}')" aria-pressed="{{ $returnMethod === $key ? 'true' : 'false' }}">{{ $label }}</button>@endforeach</div>
                            </fieldset>
                            <label class="field"><span>Why did it come back?</span><input id="cs-return-reason" class="input" type="text" wire:model="returnReason" maxlength="255" placeholder="e.g. Wrong size" @error('returnReason') aria-invalid="true" @enderror>@error('returnReason')<span class="err">{{ $message }}</span>@enderror</label>
                            <p class="cs-change" role="status">Give back: {{ Money::format($returnAmount) }}</p>
                            @error('returnUnits')<p class="err" role="alert">{{ $message }}</p>@enderror
                        @endif
                    @endif
                </div>
                <div style="display:flex;gap:12px;justify-content:flex-end;padding:16px 20px;border-top:1px solid var(--line)">
                    <button type="button" class="btn btn-ghost" wire:click="cancelReturn">Cancel</button>
                    @if ($returnOrder && array_sum($returnable) > 0)<button type="button" class="btn btn-primary" wire:click="makeReturn" wire:loading.attr="disabled" wire:target="makeReturn" @disabled($returnAmount === 0 && array_sum(array_map('intval', $returnUnits)) === 0)>Take back and give {{ Money::format($returnAmount) }}</button>@endif
                </div>
            </div>
        </div>
    @endif

    @if ($closing && $drawer)
        @php $counted = preg_match('/^\d{1,7}(\.\d{1,2})?$/', $countedCash) ? Money::toPoisha($countedCash) : null; @endphp
        <div class="modal-bg" role="dialog" aria-modal="true" aria-labelledby="close-title" wire:keydown.escape="cancelClose">
            <form wire:submit="closeDrawer" class="card modal" style="width:100%;max-width:480px">
                <div class="card-h" style="font-size:18px"><span id="close-title">Close drawer</span><button type="button" class="icon-btn sp" aria-label="Close" wire:click="cancelClose"><x-admin.lucide name="x" class="i" width="18" height="18" /></button></div>
                <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
                    <dl class="cs-sum">
                        <div><dt>Cash at opening</dt><dd>{{ Money::format($drawer->opening_cash) }}</dd></div>
                        @foreach ($methods as $key => $label)
                            @if ($drawerTotals['methods'][$key] > 0 || $key === 'cash')<div><dt>{{ $label }} taken</dt><dd>{{ Money::format($drawerTotals['methods'][$key]) }}</dd></div>@endif
                        @endforeach
                        @if ($drawerTotals['returned']['cash'] > 0)<div><dt>Cash given back</dt><dd>− {{ Money::format($drawerTotals['returned']['cash']) }}</dd></div>@endif
                        <div class="cs-big"><dt>Cash that should be in the drawer</dt><dd>{{ Money::format($drawerTotals['expected']) }}</dd></div>
                    </dl>
                    <label class="field"><span>Cash you counted ({{ \App\Domain\Support\Money::symbol() }})</span>
                        <input id="cs-counted" class="input" type="text" inputmode="decimal" wire:model.live.debounce.300ms="countedCash" maxlength="10" @error('countedCash') aria-invalid="true" @enderror>
                        @error('countedCash')<span class="err">{{ $message }}</span>@enderror
                    </label>
                    @if ($counted !== null)
                        @php $diff = $counted - $drawerTotals['expected']; @endphp
                        <p class="cs-change {{ $diff !== 0 ? 'bad' : '' }}" role="status">{{ $diff === 0 ? 'The cash is right.' : Money::format(abs($diff)).($diff < 0 ? ' missing' : ' too much') }}</p>
                    @endif
                    <label class="field"><span>Note <span class="help">(needed when the cash is not right)</span></span>
                        <input id="cs-close-note" class="input" type="text" wire:model="closeNote" maxlength="255">
                        @error('closeNote')<span class="err">{{ $message }}</span>@enderror
                    </label>
                </div>
                <div style="display:flex;gap:12px;justify-content:flex-end;padding:16px 20px;border-top:1px solid var(--line)">
                    <button type="button" class="btn btn-ghost" wire:click="cancelClose">Cancel</button>
                    <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="closeDrawer">Close drawer</button>
                </div>
            </form>
        </div>
    @endif

    <style>
        .hs .cs-grid { display: grid; grid-template-columns: minmax(0, 1fr) 360px; gap: 20px; align-items: start; }
        @media (max-width: 960px) { .hs .cs-grid { grid-template-columns: minmax(0, 1fr); } }
        .hs .cs-lines { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; }
        .hs .cs-line { display: grid; grid-template-columns: 40px minmax(0, 1fr) auto auto auto; gap: 12px; align-items: center; padding: 10px 0; border-top: 1px solid var(--line); }
        .hs .cs-line:first-child { border-top: 0; }
        .hs .cs-name { display: flex; flex-direction: column; min-width: 0; }
        .hs .cs-name .v { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .hs .cs-qty { display: inline-flex; align-items: center; gap: 4px; }
        .hs .cs-qty input { width: 56px; text-align: center; }
        .hs .cs-total { min-width: 72px; text-align: right; }
        @media (max-width: 560px) {
            .hs .cs-line { grid-template-columns: 40px minmax(0, 1fr) auto; }
            .hs .cs-line > .thumb { grid-row: 1 / span 2; align-self: start; }
            .hs .cs-line > .icon-btn:last-child { grid-column: 3; grid-row: 1; }
            .hs .cs-qty { grid-column: 2; grid-row: 2; }
            .hs .cs-total { grid-column: 3; grid-row: 2; }
        }
        .hs .cs-sum { margin: 0; display: flex; flex-direction: column; gap: 6px; }
        .hs .cs-sum div { display: flex; justify-content: space-between; gap: 12px; }
        .hs .cs-sum dt { color: var(--muted); }
        .hs .cs-sum dd { margin: 0; }
        .hs .cs-sum .cs-big { border-top: 1px solid var(--line); padding-top: 8px; font-size: 22px; font-weight: 700; }
        .hs .cs-sum .cs-big dt { color: var(--ink); }
        .hs .cs-change { font-size: 18px; font-weight: 600; color: var(--ok-ink, var(--ink)); }
        .hs .cs-change.bad { color: var(--bad, #c0262d); }
    </style>
</div>
