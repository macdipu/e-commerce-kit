@php use App\Domain\Support\Money; @endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end">
        <div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Branches</h1><p class="sub">The website sells the stock of the main branch.</p></div>
        <div style="display:flex;gap:12px;flex-wrap:wrap">
            @if ($canSetUp)<button type="button" class="btn btn-outline" wire:click="edit"><x-admin.lucide name="plus" class="i" width="18" height="18" /> Add branch</button>@endif
            @if ($branches->where('is_active', true)->count() > 1 || ! $canSetUp)<a class="btn btn-primary" href="{{ route('admin.branches.transfer') }}" wire:navigate>Move goods</a>@endif
        </div>
    </div>
    <section class="card">
        @if ($seesProfit)
            <div style="padding:16px 20px"><label style="display:inline-flex;gap:8px;align-items:center"><span class="sub">Sales in</span><input type="month" class="input input-sm" style="width:180px" wire:model.live="month"></label></div>
        @endif
        <div class="scroll-x"><table class="tbl" style="min-width:680px">
            <thead><tr><th scope="col">Branch</th><th scope="col">Stock</th><th scope="col">Staff</th>@if ($seesProfit)<th scope="col">Orders</th><th scope="col">Sales</th><th scope="col">Profit before expenses</th>@endif @if ($canSetUp)<th scope="col">In use</th><th scope="col"><span class="sr-only">Actions</span></th>@endif</tr></thead>
            <tbody>
                @foreach ($branches as $b)
                    @php $r = $results[$b->key() ?? 0] ?? null; @endphp
                    <tr wire:key="b-{{ $b->id }}">
                        <td><a class="link v" href="{{ route('admin.branches.show', $b) }}" wire:navigate>{{ $b->name }}</a>@if ($b->is_main) <span class="chip c-info no-dot">Main</span>@endif @if ($b->address)<span class="help" style="display:block">{{ $b->address }}</span>@endif</td>
                        <td>{{ $b->is_main ? 'See Products' : number_format((int) $b->units).((int) $b->units === 1 ? ' unit' : ' units') }}</td>
                        <td>{{ $b->staff_count ?: '—' }}</td>
                        @if ($seesProfit)<td>{{ number_format($r['orders'] ?? 0) }}</td><td>{{ Money::format($r['sales'] ?? 0) }}</td><td>{{ ($r['no_cost'] ?? false) ? 'At most ' : '' }}{{ Money::format($r['profit'] ?? 0) }}</td>@endif
                        @if ($canSetUp)
                            <td>@if ($b->is_main)Always @else<button type="button" class="sw {{ $b->is_active ? 'on' : '' }}" role="switch" aria-checked="{{ $b->is_active ? 'true' : 'false' }}" aria-label="{{ $b->name }} in use" wire:click="toggle({{ $b->id }})"></button>@endif</td>
                            <td style="text-align:right"><button type="button" class="link" wire:click="edit({{ $b->id }})">Edit</button></td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </table></div>
        @if ($seesProfit)<p class="help" style="padding:12px 20px">Orders count in the month they were delivered or returned, as on the Profit page.</p>@endif
    </section>
    @if ($transfers->isNotEmpty())
        <section class="card"><div class="card-h">Goods moved, latest first</div>
            <div class="scroll-x"><table class="tbl" style="min-width:680px">
                <thead><tr><th scope="col">Number</th><th scope="col">When</th><th scope="col">From</th><th scope="col">To</th><th scope="col">What</th><th scope="col">By</th></tr></thead>
                <tbody>@foreach ($transfers as $t)<tr wire:key="t-{{ $t->id }}"><td class="v">{{ $t->number }}</td><td>{{ $t->created_at->format('j M Y, g:i a') }}</td><td>{{ $t->from->name }}</td><td>{{ $t->to->name }}</td><td>{{ $t->items->take(4)->map(fn ($i) => $i->quantity.' × '.$i->name)->implode(', ') }}@if ($t->items->count() > 4) and {{ $t->items->count() - 4 }} more @endif @if ($t->note)<span class="help" style="display:block">{{ $t->note }}</span>@endif</td><td>{{ $t->user?->name ?? '—' }}</td></tr>@endforeach</tbody>
            </table></div>
        </section>
    @endif
    @if ($editing !== null)
        <div class="modal-bg" role="dialog" aria-modal="true" aria-labelledby="br-title" wire:keydown.escape="cancel">
            <form wire:submit="save" class="card modal">
                <div class="card-h" style="font-size:18px"><span id="br-title">{{ $editing ? 'Edit branch' : 'New branch' }}</span><button type="button" class="icon-btn sp" aria-label="Close" wire:click="cancel"><x-admin.lucide name="x" class="i" width="18" height="18" /></button></div>
                <div style="padding:20px;display:flex;flex-direction:column;gap:14px">
                    <label class="field"><span>Name</span><input class="input" type="text" wire:model="name" maxlength="80" placeholder="e.g. Mirpur shop or Warehouse">@error('name')<span class="err">{{ $message }}</span>@enderror</label>
                    <label class="field"><span>Address <span class="help">(printed on its receipts)</span></span><input class="input" type="text" wire:model="address" maxlength="255">@error('address')<span class="err">{{ $message }}</span>@enderror</label>
                    <label class="field"><span>Phone <span class="help">(printed on its receipts)</span></span><input class="input" type="text" wire:model="phone" maxlength="20">@error('phone')<span class="err">{{ $message }}</span>@enderror</label>
                </div>
                <div style="display:flex;gap:12px;justify-content:flex-end;padding:16px 20px;border-top:1px solid var(--line)"><button type="button" class="btn btn-ghost" wire:click="cancel">Cancel</button><button type="submit" class="btn btn-primary">Save branch</button></div>
            </form>
        </div>
    @endif
</div>
