<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Expiry dates</h1><p class="sub">What is left is worked out from your stock, as if the goods that expire first are sold first. So put those at the front of the shelf.</p></div>
    <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end">
        <label class="field" style="flex:0 1 200px"><span>Show</span><select id="ex-show" class="input" wire:model.live="show">@foreach (\App\Livewire\Admin\Expiry\Index::SHOW as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></label>
        @if ($branches->count() > 1)
            <label class="field" style="flex:0 1 220px"><span>Branch</span><select id="ex-branch" class="input" wire:model.live="branchId"><option value="">All branches</option>@foreach ($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></label>
        @endif
    </div>
    <section class="card">
        @if ($batches->isEmpty())
            <div class="empty"><p>{{ $show === 'all' ? 'No expiry dates yet. Enter them when you receive a purchase, or below.' : 'Nothing expires in this time.' }}</p></div>
        @else
            <div class="scroll-x"><table class="tbl" style="min-width:660px">
                <thead><tr><th scope="col">Product</th><th scope="col">Expires</th><th scope="col">Batch</th><th scope="col">Left</th>@if ($branches->count() > 1)<th scope="col">Branch</th>@endif<th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>@foreach ($batches as $b)
                    <tr wire:key="b-{{ $b->id }}">
                        <td class="v">{{ $b->product->name }}@if ($b->variant)<span class="help" style="display:block">{{ $b->variant->title }}</span>@endif</td>
                        <td>{{ $b->expires_on->format('j M Y') }} @if ($b->expires_on->isBefore(today()))<span class="chip c-cancelled">Expired</span>@elseif ($b->expires_on->lte(today()->addDays(\App\Domain\Expiry\ExpiryDates::SOON)))<span class="chip c-pending">{{ $b->expires_on->isToday() ? 'Today' : 'In '.(int) today()->diffInDays($b->expires_on).' '.str('day')->plural((int) today()->diffInDays($b->expires_on)) }}</span>@endif</td>
                        <td>{{ $b->batch_number ?: '—' }}</td><td class="v">{{ number_format($b->units) }}</td>
                        @if ($branches->count() > 1)<td>{{ $b->branch->name ?? $branches->firstWhere('is_main', true)?->name }}</td>@endif
                        <td style="text-align:right;white-space:nowrap"><button type="button" class="link" wire:click="startThrow({{ $b->id }})">Throw away</button> · <button type="button" class="link" wire:click="forget({{ $b->id }})" wire:confirm="Remove this date? The goods stay in stock, without a date.">Remove date</button></td>
                    </tr>
                @endforeach</tbody>
            </table></div>
            @if ($batches->hasPages())<div style="padding:14px 20px;border-top:1px solid var(--line)"><x-admin.list-pager :paginator="$batches" noun="batches" one="batch" /></div>@endif
        @endif
    </section>
    <section class="card"><div class="card-h">Give goods in stock a date</div>
        <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
            <livewire:admin.orders.product-picker :for-purchase="true" />
            @if ($product)
                <form wire:submit="save" style="display:flex;flex-wrap:wrap;gap:12px;align-items:flex-start">
                    <p class="v" style="flex:1 1 100%">{{ $product->name }}@if ($variant) — {{ $variant->title }}@endif</p>
                    <label class="field"><span>Expires on</span><input id="ex-date" class="input" type="date" wire:model="expiresOn">@error('expiresOn')<span class="err">{{ $message }}</span>@enderror</label>
                    <label class="field"><span>How many</span><input id="ex-units" class="input" type="number" min="1" wire:model="units">@error('units')<span class="err">{{ $message }}</span>@enderror</label>
                    <label class="field"><span>Batch number <span class="help">(optional)</span></span><input class="input" type="text" wire:model="batchNumber" maxlength="60"></label>
                    <span style="margin-top:26px;display:flex;gap:8px"><button type="submit" class="btn btn-primary">Save date</button><button type="button" class="btn btn-ghost" wire:click="cancel">Cancel</button></span>
                </form>
            @else
                <p class="help">Find the product. This does not change the stock.@if ($branches->count() > 1) The goods are taken to be in the branch chosen above, or in the main branch.@endif</p>
            @endif
        </div>
    </section>
    @if ($thrown)
        <div class="modal-bg" role="dialog" aria-modal="true" aria-labelledby="th-title" wire:keydown.escape="cancel">
            <form wire:submit="throwAway" class="card modal" style="width:100%;max-width:440px">
                <div class="card-h" style="font-size:18px"><span id="th-title">Throw away</span><button type="button" class="icon-btn sp" aria-label="Close" wire:click="cancel"><x-admin.lucide name="x" class="i" width="18" height="18" /></button></div>
                <div style="padding:20px;display:flex;flex-direction:column;gap:14px">
                    <p class="v">{{ $thrown->product->name }}@if ($thrown->variant) — {{ $thrown->variant->title }}@endif · {{ $thrown->expires_on->format('j M Y') }}</p>
                    <label class="field"><span>How many</span><input id="ex-throw" class="input" type="number" min="1" wire:model="throwUnits">@error('throwUnits')<span class="err" role="alert">{{ $message }}</span>@enderror</label>
                    <p class="help">They leave your stock and count as a loss in Profit.</p>
                </div>
                <div style="display:flex;gap:12px;justify-content:flex-end;padding:16px 20px;border-top:1px solid var(--line)"><button type="button" class="btn btn-ghost" wire:click="cancel">Cancel</button><button type="submit" class="btn btn-danger" wire:loading.attr="disabled" wire:target="throwAway">Take out of stock</button></div>
            </form>
        </div>
    @endif
</div>
