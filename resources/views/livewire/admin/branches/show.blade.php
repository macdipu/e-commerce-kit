<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end">
        <div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">{{ $branch->name }}</h1><p class="sub"><a class="link" href="{{ route('admin.branches') }}" wire:navigate>All branches</a>@if ($branch->is_main) · the website sells this stock @endif</p></div>
        <a class="btn btn-primary" href="{{ route('admin.branches.transfer', ['from' => $branch->id]) }}" wire:navigate>Move goods</a>
    </div>
    <div style="display:flex;flex-wrap:wrap;gap:16px;align-items:center">
        <div class="search" style="flex:1 1 240px;max-width:380px"><label for="bs-s" class="sr-only">Search products</label><x-admin.lucide name="search" /><input id="bs-s" class="input" type="search" wire:model.live.debounce.400ms="search" placeholder="Search product or SKU"></div>
        <label style="display:inline-flex;gap:8px;align-items:center"><input type="checkbox" class="cb" wire:model.live="all"> Show products it does not have too</label>
    </div>
    <section class="card">
        @if ($rows->isEmpty())
            <div class="empty"><p>{{ trim($search) !== '' ? 'No product matches.' : 'Nothing here yet. Move goods from another branch, or receive a purchase here.' }}</p></div>
        @else
            <div class="scroll-x"><table class="tbl" style="min-width:480px">
                <thead><tr><th scope="col">Product</th><th scope="col">SKU</th><th scope="col">Stock</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>@foreach ($rows as $r)<tr wire:key="s-{{ $r->product_id }}-{{ $r->variant_id }}"><td class="v">{{ $r->name }}@if ($r->title)<span class="sub" style="display:block">{{ $r->title }}</span>@endif</td><td>{{ $r->sku ?: '—' }}</td><td @if ($r->stock < 0) style="color:var(--bad)" @endif>{{ number_format($r->stock) }}</td><td style="text-align:right"><button type="button" class="link" wire:click="open('{{ $r->product_id }}-{{ $r->variant_id }}')">Change<span class="sr-only"> stock of {{ $r->name }} {{ $r->title }}</span></button></td></tr>@endforeach</tbody>
            </table></div>
            @if ($rows->hasPages())<div style="padding:14px 20px;border-top:1px solid var(--line)"><x-admin.list-pager :paginator="$rows" noun="products" one="product" /></div>@endif
        @endif
    </section>
    @if ($line !== null)
        <div class="modal-bg" role="dialog" aria-modal="true" aria-labelledby="bs-title" wire:keydown.escape="open">
            <form wire:submit="save" class="card modal">
                <div class="card-h" style="font-size:18px"><span id="bs-title">Change stock in {{ $branch->name }}</span><button type="button" class="icon-btn sp" aria-label="Close" wire:click="open"><x-admin.lucide name="x" class="i" width="18" height="18" /></button></div>
                <div style="padding:20px;display:flex;flex-direction:column;gap:14px">
                    <label class="field"><span>Units to add or remove</span><input class="input" type="text" inputmode="numeric" wire:model="change" placeholder="10 or -2">@error('change')<span class="err">{{ $message }}</span>@enderror</label>
                    <label class="field"><span>Why</span><select class="input" wire:model="reason">@foreach (\App\Livewire\Admin\Branches\Show::REASONS as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></label>
                    <label class="field"><span>Note <span class="help">(optional)</span></span><input class="input" type="text" wire:model="note" maxlength="255"></label>
                </div>
                <div style="display:flex;gap:12px;justify-content:flex-end;padding:16px 20px;border-top:1px solid var(--line)"><button type="button" class="btn btn-ghost" wire:click="open">Cancel</button><button type="submit" class="btn btn-primary">Save stock</button></div>
            </form>
        </div>
    @endif
</div>
