@php use App\Domain\Support\Money; use App\Livewire\Admin\Purchases\Index; @endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end">
        <div style="display:flex;flex-direction:column;gap:4px">
            <h1 class="h1">Purchases</h1>
            <p class="sub">Stock you buy from suppliers. When goods come in, receive them: stock goes up and the cost price is updated.</p>
        </div>
        <div style="display:flex;gap:10px;flex-wrap:wrap">
            <a href="{{ route('admin.suppliers') }}" wire:navigate class="btn btn-ghost">Suppliers</a>
            <a href="{{ route('admin.purchases.create') }}" wire:navigate class="btn btn-primary"><x-admin.lucide name="plus" class="i" width="18" height="18" /> New purchase</a>
        </div>
    </div>
    <div style="display:flex;gap:12px;flex-wrap:wrap;align-items:center">
        <div class="seg-tabs" role="group" aria-label="Show">
            @foreach (Index::TABS as $key => $label)
                <button type="button" wire:click="setTab('{{ $key }}')" aria-pressed="{{ $tab === $key ? 'true' : 'false' }}">{{ $label }}@if ($key === 'open' && $openCount) ({{ $openCount }})@endif</button>
            @endforeach
        </div>
        <div class="search" style="flex:1;min-width:220px;max-width:360px">
            <input class="input" type="search" placeholder="Search number or supplier" aria-label="Search purchases" wire:model.live.debounce.300ms="search" maxlength="80">
        </div>
    </div>
    <section class="card">
        @if ($purchases->isEmpty())
            <p class="help" style="padding:20px">{{ $search !== '' ? 'No purchase matches “'.$search.'”.' : ($tab === 'open' ? 'Nothing waiting to come in.' : 'No purchases yet.') }}</p>
        @else
            <div class="scroll-x"><table class="tbl" style="min-width:720px">
                <thead><tr><th scope="col">Purchase</th><th scope="col">Supplier</th><th scope="col">Ordered</th><th scope="col">Items</th><th scope="col">Value</th><th scope="col">Status</th></tr></thead>
                <tbody>
                    @foreach ($purchases as $p)
                        <tr wire:key="pur-{{ $p->id }}">
                            <td><a class="link v" href="{{ route('admin.purchases.show', $p) }}" wire:navigate>{{ $p->number }}</a></td>
                            <td>{{ $p->supplier?->name }}</td>
                            <td>{{ $p->ordered_on->format('d M Y') }}@if ($p->expected_on && $p->isOpen())<span class="help" style="display:block">Expected {{ $p->expected_on->format('d M') }}</span>@endif</td>
                            <td>{{ $p->items_count }}</td>
                            <td>{{ Money::format($p->total) }}@if ($p->received_value !== $p->total && $p->received_value > 0)<span class="help" style="display:block">{{ Money::format($p->received_value) }} received</span>@endif</td>
                            <td><span class="chip">{{ $p->statusLabel() }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
            <div style="padding:12px 20px">{{ $purchases->links() }}</div>
        @endif
    </section>
</div>
