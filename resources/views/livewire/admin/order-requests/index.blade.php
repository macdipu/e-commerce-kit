@php use App\Domain\Support\Money; use App\Livewire\Admin\OrderRequests\Index; @endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head><h1 class="h1">Customer requests</h1></div>
    <div class="seg-tabs" role="group" aria-label="Show">
        @foreach (Index::TABS as $key => $label)<button type="button" wire:click="setTab('{{ $key }}')" aria-pressed="{{ $shown === $key ? 'true' : 'false' }}">{{ $label }}@if ($key !== 'closed') ({{ number_format($counts[$key] ?? 0) }})@endif</button>@endforeach
    </div>
    <section class="card" style="overflow:hidden">
        @if ($requests->isEmpty())
            <div class="empty"><p>{{ ['waiting' => 'Nobody is waiting for an answer.', 'approved' => 'No goods are on the way back.', 'closed' => 'No closed requests yet.'][$shown] }}</p></div>
        @else
            <div class="scroll-x"><table class="tbl" style="min-width:680px">
                <thead><tr><th scope="col">Order</th><th scope="col">Asks for</th><th scope="col">Items</th><th scope="col">Why</th><th scope="col">Asked</th><th scope="col">Status</th></tr></thead>
                <tbody>
                    @foreach ($requests as $r)
                        <tr wire:key="request-{{ $r->id }}">
                            <td><a class="link v" href="{{ route('admin.orders.show', $r->order) }}#requests" wire:navigate>{{ $r->order->order_number }}</a><span class="help" style="display:block">{{ $r->order->shipping_name }} · {{ Money::format($r->order->total) }}</span></td>
                            <td class="v">{{ $r->typeLabel() }}</td>
                            <td>{{ $r->items->map(fn ($i) => $i->quantity.' × '.$i->orderItem?->name)->implode(', ') ?: 'Whole order' }}</td>
                            <td>{{ $r->reason }}@if ($r->details)<span class="help" style="display:block">{{ \Illuminate\Support\Str::limit($r->details, 80) }}</span>@endif @if ($r->photos)<span class="help" style="display:block">{{ count($r->photos) }} {{ count($r->photos) === 1 ? 'photo' : 'photos' }}</span>@endif</td>
                            <td style="white-space:nowrap">{{ $r->created_at->format('d M, g:i a') }}</td>
                            <td><span class="{{ $r->chipClass() }}">{{ $r->statusLabel() }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
            @if ($requests->hasPages())<div style="padding:14px 20px;border-top:1px solid var(--line)"><x-admin.list-pager :paginator="$requests" noun="requests" one="request" /></div>@endif
        @endif
    </section>
</div>
