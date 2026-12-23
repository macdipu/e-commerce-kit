<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Wholesale prices</h1><p class="sub">Customers in a group get its prices after they sign in. You also get them on phone orders and at the counter.</p></div>
    <form wire:submit="add" class="card" style="padding:20px;display:flex;flex-wrap:wrap;gap:16px;align-items:flex-start">
        <label class="field" style="flex:1 1 220px"><span>New group</span><input id="wg-name" class="input" type="text" wire:model="name" maxlength="80" placeholder="e.g. Resellers">@error('name')<span class="err">{{ $message }}</span>@enderror</label>
        <label class="field" style="flex:0 1 200px"><span>Off all prices (%)</span><input id="wg-percent" class="input" type="text" inputmode="decimal" wire:model="percent" maxlength="5" placeholder="0">@error('percent')<span class="err">{{ $message }}</span>@enderror</label>
        <button type="submit" class="btn btn-primary" style="margin-top:26px">Add group</button>
    </form>
    <section class="card">
        @if ($groups->isEmpty())
            <div class="empty"><p>No groups yet.</p></div>
        @else
            <div class="scroll-x"><table class="tbl" style="min-width:480px">
                <thead><tr><th scope="col">Group</th><th scope="col">Off all prices</th><th scope="col">Own prices</th><th scope="col">Customers</th></tr></thead>
                <tbody>@foreach ($groups as $g)<tr wire:key="g-{{ $g->id }}"><td><a class="link v" href="{{ route('admin.wholesale.show', $g) }}" wire:navigate>{{ $g->name }}</a></td><td>{{ $g->discount_bp / 100 }}%</td><td>{{ $g->prices_count }}</td><td>{{ $g->customers_count }}</td></tr>@endforeach</tbody>
            </table></div>
        @endif
    </section>
    <p class="help">Offers and coupons do not come off wholesale prices.</p>
</div>
