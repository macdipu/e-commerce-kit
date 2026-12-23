@php use App\Domain\Warranty\Warranty; @endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head><h1 class="h1">Warranty check</h1></div>
    <label class="field" style="max-width:520px"><span>Serial number, order number, mobile number or name</span><input id="warranty-search" class="input" type="search" wire:model.live.debounce.400ms="search" autocomplete="off" autofocus></label>
    @if ($items === null)
        <p class="help">Type or scan at least 3 characters. Set the warranty of a product on its own page: Products → edit → Warranty.</p>
    @else
        <section class="card" style="overflow:hidden">
            @if ($items->isEmpty())
                <div class="empty"><p>Nothing sold with a warranty or serial number matches this.</p></div>
            @else
                <div class="scroll-x"><table class="tbl" style="min-width:680px">
                    <thead><tr><th scope="col">Product</th><th scope="col">Serial numbers</th><th scope="col">Order</th><th scope="col">Sold</th><th scope="col">Warranty</th></tr></thead>
                    <tbody>
                        @foreach ($items as $item)
                            @php $until = Warranty::until($item->order, $item); @endphp
                            <tr wire:key="w-{{ $item->id }}">
                                <td class="v">{{ $item->quantity }} × {{ $item->name }}@if ($item->variant_title)<span class="help" style="display:block">{{ $item->variant_title }}</span>@endif</td>
                                <td style="font-family:ui-monospace,monospace">@forelse ($item->serials as $s)<span style="display:block">{{ $s->serial }}@if ($s->returned_at) <span class="help">(came back)</span>@endif</span>@empty—@endforelse</td>
                                <td><a class="link v" href="{{ route('admin.orders.show', $item->order) }}" wire:navigate>{{ $item->order->order_number }}</a><span class="help" style="display:block">{{ $item->order->shipping_name }} · {{ $item->order->status->label() }}</span></td>
                                <td style="white-space:nowrap">{{ $item->order->placed_at->format('d M Y') }}</td>
                                <td>@if ($until)<span class="chip {{ $until->isFuture() ? 'c-delivered' : 'c-cancelled' }}">{{ $until->isFuture() ? 'Covered until' : 'Ended' }} {{ $until->format('d M Y') }}</span>@else<span class="help">{{ $item->warranty_months ? 'Starts when delivered' : 'No warranty' }}</span>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table></div>
                @if ($items->hasPages())<div style="padding:14px 20px;border-top:1px solid var(--line)"><x-admin.list-pager :paginator="$items" noun="items" one="item" /></div>@endif
            @endif
        </section>
    @endif
</div>
