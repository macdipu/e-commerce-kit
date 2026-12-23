<form wire:submit="save" style="display:flex;flex-direction:column;gap:20px;max-width:860px">
    <div data-page-head style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Move goods</h1><p class="sub"><a class="link" href="{{ route('admin.branches') }}" wire:navigate>All branches</a></p></div>
    @if ($error)<div class="banner-note bad" role="alert"><span>{{ $error }}</span></div>@endif
    <section class="card" style="padding:20px;display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px">
        <label class="field"><span>From</span><select id="bt-from" class="input" wire:model.live="from">@foreach ($choices as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select>@error('from')<span class="err">{{ $message }}</span>@enderror</label>
        <label class="field"><span>To</span><select id="bt-to" class="input" wire:model="to"><option value="">Choose…</option>@foreach ($all as $b)@if ((string) $b->id !== $from)<option value="{{ $b->id }}">{{ $b->name }}</option>@endif @endforeach</select>@error('to')<span class="err">{{ $message }}</span>@enderror</label>
    </section>
    <section class="card"><div class="card-h">Products</div>
        <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
            <livewire:admin.orders.product-picker :for-purchase="true" :branch-id="$fromBranch?->id" :key="'pick-'.$from" />
            @forelse ($rows as $i => $row)
                <div style="display:grid;grid-template-columns:1fr 96px auto;gap:12px;align-items:center" wire:key="l-{{ $i }}-{{ $lines[$i]['product_id'] }}-{{ $lines[$i]['variant_id'] }}">
                    <div style="min-width:0"><p class="v">{{ $row['name'] }}</p><p class="help" @if ($row['there'] < (int) $lines[$i]['quantity']) style="color:var(--bad)" @endif>{{ number_format($row['there']) }} there</p></div>
                    <input class="input" type="number" min="1" wire:model.live.debounce.500ms="lines.{{ $i }}.quantity" aria-label="How many of {{ $row['name'] }}">
                    <button type="button" class="icon-btn" wire:click="removeLine({{ $i }})" aria-label="Remove {{ $row['name'] }}"><x-admin.lucide name="x" class="i" width="18" height="18" /></button>
                    @error("lines.$i.quantity")<p class="err" style="grid-column:1/-1">{{ $message }}</p>@enderror
                </div>
            @empty
                <p class="help">Scan a barcode, or type a name or SKU and press Enter.</p>
            @endforelse
            <label class="field"><span>Note <span class="help">(optional)</span></span><input class="input" type="text" wire:model="note" maxlength="255"></label>
        </div>
    </section>
    <div><button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="save">Move goods</button> <span class="help">The stock of both branches changes at once.</span></div>
</form>
