@php
    use App\Domain\Catalog\Models\InventoryMovement;
    $sr = 'position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)';
@endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end">
        <div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Stock history</h1></div>
    </div>

    <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:center">
        <div class="search" style="flex:1 1 240px;max-width:380px"><label for="sh-s" style="{{ $sr }}">Search products</label><x-admin.lucide name="search" /><input id="sh-s" class="input" type="search" wire:model.live.debounce.400ms="search" placeholder="Search product, variation or SKU"></div>
        <x-admin.select-menu label="Reason:" model="reason" :value="$reason" :options="['' => 'All'] + InventoryMovement::REASONS" />
        <label style="display:inline-flex;gap:8px;align-items:center"><span class="sub">From</span><input type="date" class="input input-sm" style="width:160px" wire:model.live="from"></label>
        <label style="display:inline-flex;gap:8px;align-items:center"><span class="sub">To</span><input type="date" class="input input-sm" style="width:160px" wire:model.live="to"></label>
        @if ($chosen)<button type="button" wire:click="clearProduct" class="btn btn-outline btn-sm">Only {{ \Illuminate\Support\Str::limit($chosen->name, 40) }} <x-admin.lucide name="x" class="i i-sm" width="16" height="16" /><span style="{{ $sr }}">Show all products</span></button>@endif
    </div>

    <section class="card" style="overflow:hidden">
        @if ($rows->isEmpty())
            <div class="empty"><p>{{ $filtered || $chosen ? 'No stock changes match these filters.' : 'No stock changes yet.' }}</p></div>
        @else
            <div class="scroll-x"><table class="tbl" style="min-width:820px">
                <thead><tr><th scope="col">When</th><th scope="col">Product</th><th scope="col">Change</th><th scope="col">Stock after</th><th scope="col">Reason</th><th scope="col">By</th><th scope="col">Note</th></tr></thead>
                <tbody>
                    @foreach ($rows as $m)
                        @php $order = $orderOf($m); @endphp
                        <tr wire:key="move-{{ $m->id }}">
                            <td style="white-space:nowrap">{{ $m->created_at->format('j M Y, g:i a') }}</td>
                            <td>@if ($m->product && ! $m->product->trashed() && $canEdit)<a class="v" href="{{ route('admin.products.edit', ['product' => $m->product->slug]) }}" wire:navigate>{{ $m->product->name }}</a>@else<span class="v">{{ $m->product?->name ?? '—' }}</span>@endif
                                @if ($m->variant_title)<span class="sub" style="display:block">{{ $m->variant_title }}</span>@endif</td>
                            <td class="v" style="color:var({{ $m->change < 0 ? '--bad-ink' : '--good-ink' }})">{{ $m->change > 0 ? '+' : '−' }}{{ number_format(abs($m->change)) }}</td>
                            <td>{{ number_format($m->balance_after) }}@if ($m->branch)<span class="sub" style="display:block">{{ $m->branch->name }}</span>@endif</td>
                            <td>{{ InventoryMovement::REASONS[$m->reason] ?? ucfirst($m->reason) }}@if ($order) · @if ($canOrders)<a href="{{ route('admin.orders.show', $order->order_number) }}" wire:navigate>#{{ $order->order_number }}</a>@else#{{ $order->order_number }}@endif @endif</td>
                            <td>{{ $m->user?->name ?? ($order ? 'Website' : 'System') }}</td>
                            <td>{{ $m->note ?: '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
            @if ($rows->hasPages())<div style="padding:14px 20px;border-top:1px solid var(--line)"><x-admin.list-pager :paginator="$rows" noun="changes" one="change" /></div>@endif
        @endif
    </section>
</div>
