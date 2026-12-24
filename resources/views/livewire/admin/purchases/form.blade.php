@php use App\Domain\Support\Money; @endphp
<form wire:submit="save" style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end">
        <div style="display:flex;flex-direction:column;gap:4px">
            <a href="{{ route('admin.purchases') }}" wire:navigate class="link help">← Purchases</a>
            <h1 class="h1">{{ $purchaseId ? 'Edit purchase' : 'New purchase' }}</h1>
            <p class="sub">What you ordered from the supplier. Stock goes up only when you receive the goods.</p>
        </div>
    </div>

    <section class="card" style="padding:20px;display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:16px">
        <label class="field"><span>Supplier</span>
            <select id="po-supplier" class="input" wire:model="supplierId" @error('supplierId') aria-invalid="true" @enderror>
                <option value="">Choose…</option>
                @foreach ($suppliers as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach
            </select>
            @error('supplierId')<span class="err">{{ $message }}</span>@enderror
            @if ($suppliers->isEmpty())<span class="help">No suppliers yet. <a class="link" href="{{ route('admin.suppliers') }}" wire:navigate>Add one first</a>.</span>@endif
        </label>
        <label class="field"><span>Ordered on</span>
            <input id="po-ordered" class="input" type="date" wire:model="orderedOn" @error('orderedOn') aria-invalid="true" @enderror>
            @error('orderedOn')<span class="err">{{ $message }}</span>@enderror
        </label>
        <label class="field"><span>Expected on <span class="help">(optional)</span></span>
            <input id="po-expected" class="input" type="date" wire:model="expectedOn" @error('expectedOn') aria-invalid="true" @enderror>
            @error('expectedOn')<span class="err">{{ $message }}</span>@enderror
        </label>
        <label class="field" style="grid-column:1/-1"><span>Note <span class="help">(optional)</span></span>
            <input id="po-note" class="input" type="text" wire:model="note" maxlength="255" placeholder="e.g. Invoice no. 4521, delivery by their van">
        </label>
    </section>

    <section class="card">
        <div class="card-h">Items</div>
        <div style="padding:16px 20px;display:flex;flex-direction:column;gap:12px">
            <livewire:admin.orders.product-picker :for-purchase="true" />
            @if ($rows === [])
                <p class="help">Search or scan the products you bought, then enter how many and what one unit costs.</p>
            @else
                <div class="scroll-x"><table class="tbl" style="min-width:640px">
                    <thead><tr><th scope="col">Product</th><th scope="col">In stock</th><th scope="col" style="width:110px">Quantity</th><th scope="col" style="width:150px">Cost per unit ({{ \App\Domain\Support\Money::symbol() }})</th><th scope="col">Line</th><th scope="col"><span class="sr-only">Remove</span></th></tr></thead>
                    <tbody>
                        @foreach ($rows as $i => $r)
                            <tr wire:key="line-{{ $lines[$i]['product_id'] }}-{{ $lines[$i]['variant_id'] ?? 0 }}">
                                <td class="v">{{ $r['name'] }}@if ($r['sku'])<span class="help" style="display:block">{{ $r['sku'] }}</span>@endif</td>
                                <td>{{ $r['stock'] ?? '—' }}</td>
                                <td><input class="input" type="number" min="1" max="100000" wire:model.live.debounce.400ms="lines.{{ $i }}.quantity" aria-label="Quantity of {{ $r['name'] }}" @error('lines.'.$i.'.quantity') aria-invalid="true" @enderror>
                                    @error('lines.'.$i.'.quantity')<span class="err">{{ $message }}</span>@enderror</td>
                                <td><input class="input" type="text" inputmode="decimal" maxlength="11" wire:model.live.debounce.400ms="lines.{{ $i }}.unit_cost" aria-label="Cost per unit of {{ $r['name'] }}" @error('lines.'.$i.'.unit_cost') aria-invalid="true" @enderror>
                                    @error('lines.'.$i.'.unit_cost')<span class="err">{{ $message }}</span>@enderror</td>
                                <td>{{ Money::format($r['line']) }}</td>
                                <td><button type="button" class="icon-btn" wire:click="removeLine({{ $i }})" aria-label="Remove {{ $r['name'] }}"><x-admin.lucide name="x" class="i" width="16" height="16" /></button></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table></div>
            @endif
        </div>
        <div style="display:flex;gap:12px;flex-wrap:wrap;justify-content:space-between;align-items:center;padding:16px 20px;border-top:1px solid var(--line)">
            <p class="v" style="font-size:18px">Total: {{ Money::format($total) }}</p>
            <div style="display:flex;gap:12px">
                <a href="{{ $purchaseId ? route('admin.purchases.show', $purchaseId) : route('admin.purchases') }}" wire:navigate class="btn btn-ghost">Cancel</a>
                <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="save" @disabled($rows === [])>Save purchase</button>
            </div>
        </div>
        @if ($error)<p class="err" role="alert" style="padding:0 20px 16px">{{ $error }}</p>@endif
    </section>
</form>
