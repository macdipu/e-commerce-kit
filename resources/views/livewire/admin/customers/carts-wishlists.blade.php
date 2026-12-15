@php
    use App\Domain\Support\Money;
    use App\Domain\Support\Phone;
    $who = function ($c) use ($canSeePhone) {
        return [
            'name' => $c?->name ?: 'Customer',
            'phone' => $c?->phone ? ($canSeePhone ? $c->phone : Phone::mask($c->phone)) : null,
            'ini' => $c ? $c->initials() : '?',
        ];
    };
    $sr = 'position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)';
@endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end"><div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Carts &amp; wishlists</h1></div><div style="display:flex;gap:12px;flex-wrap:wrap"></div></div>

    <div class="tabs" role="tablist" style="margin-bottom:0">
        @foreach (['carts' => 'Active carts ('.$cartCount.')', 'wishlists' => 'Wishlists ('.$wishlistCount.')'] as $key => $label)
            <button type="button" role="tab" wire:click="$set('tab', '{{ $key }}')" @class(['tab', 'on' => $tab === $key]) aria-selected="{{ $tab === $key ? 'true' : 'false' }}">{{ $label }}</button>
        @endforeach
    </div>

    @if ($tab === 'carts')
        <section class="card" style="overflow:hidden;"><div class="card-h">Active carts</div><div class="scroll-x"><table class="tbl" style="min-width:700px">
            <thead><tr><th scope="col" style="width:24%">Customer</th><th scope="col" style="width:34%">Items</th><th scope="col" style="width:12%">Value</th><th scope="col" style="width:14%">Updated</th><th scope="col" style="width:16%"><span style="{{ $sr }}">Message</span></th></tr></thead>
            <tbody>
                @forelse ($carts as $cart)
                    @php $total = $cart->items->sum(fn ($i) => ($i->variant->price ?? $i->product->price ?? 0) * $i->quantity); $p = $who($cart->customer); @endphp
                    <tr wire:key="cart-{{ $cart->id }}">
                        <td><a href="{{ route('admin.customers.show', $cart->customer_id) }}" wire:navigate style="display:flex;align-items:center;gap:10px"><span class="ava">{{ $p['ini'] }}</span><span style="display:flex;flex-direction:column;line-height:1.3;min-width:0"><span class="v">{{ $p['name'] }}</span>@if ($p['phone'])<span class="k">{{ $p['phone'] }}</span>@endif</span></a></td>
                        <td>{{ $cart->items->map(fn ($item) => ($item->product?->name ?? 'Deleted product').($item->variant ? ' ('.$item->variant->title.')' : '').' x'.$item->quantity)->implode(', ') }}</td>
                        <td style="white-space:nowrap">{{ Money::format($total) }}</td>
                        <td style="white-space:nowrap" title="{{ $cart->updated_at->format('d M Y, g:i a') }}">{{ $cart->updated_at->isToday() ? 'Today' : ($cart->updated_at->isYesterday() ? 'Yesterday' : $cart->updated_at->format('j M')) }}</td>
                        <td>@if ($cart->customer?->phone)@include('livewire.admin.customers.partials.reach', ['sms' => "openSms('cart', {$cart->customer_id})", 'phone' => $cart->customer->phone, 'name' => $cart->customer->name])@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="5"><div class="empty"><x-icon name="cart" class="i-lg" /><p>No signed-in shopper has items in the cart right now.</p></div></td></tr>
                @endforelse
            </tbody></table></div></section>
        <x-admin.list-pager :paginator="$carts" noun="carts" one="cart" />
    @else
        <section class="card" style="overflow:hidden;"><div class="card-h">Wishlists</div><div class="scroll-x"><table class="tbl" style="min-width:700px">
            <thead><tr><th scope="col" style="width:24%">Customer</th><th scope="col" style="width:46%">Saved products</th><th scope="col" style="width:14%">Last saved</th><th scope="col" style="width:16%"><span style="{{ $sr }}">Message</span></th></tr></thead>
            <tbody>
                @forelse ($wishlists as $customer)
                    @php $p = $who($customer); @endphp
                    <tr wire:key="wl-{{ $customer->id }}">
                        <td><a href="{{ route('admin.customers.show', $customer) }}" wire:navigate style="display:flex;align-items:center;gap:10px"><span class="ava">{{ $p['ini'] }}</span><span style="display:flex;flex-direction:column;line-height:1.3;min-width:0"><span class="v">{{ $p['name'] }}</span>@if ($p['phone'])<span class="k">{{ $p['phone'] }}</span>@endif</span></a></td>
                        <td><span style="display:flex;flex-wrap:wrap;gap:6px">@foreach ($customer->wishlistItems as $item)<span class="tag">{{ $item->product?->name ?? 'Deleted product' }} · {{ Money::format((int) $item->product?->price) }}</span>@endforeach</span></td>
                        <td style="white-space:nowrap">{{ $customer->wishlist_updated ? \Illuminate\Support\Carbon::parse($customer->wishlist_updated)->format('j M Y') : '—' }}</td>
                        <td>@if ($customer->phone)@include('livewire.admin.customers.partials.reach', ['sms' => "openSms('customer', {$customer->id})", 'phone' => $customer->phone, 'name' => $customer->name])@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="4"><div class="empty"><x-icon name="heart" class="i-lg" /><p>No signed-in shopper has saved a wishlist yet.</p></div></td></tr>
                @endforelse
            </tbody></table></div></section>
        <x-admin.list-pager :paginator="$wishlists" noun="wishlists" one="wishlist" />
    @endif

    <section class="card" style="overflow:hidden;"><div class="card-h">Most wished products</div><div class="scroll-x"><table class="tbl" style="min-width:700px">
        <thead><tr><th scope="col" style="width:24%">Saved by</th><th scope="col" style="width:30%">Product</th><th scope="col" style="width:12%">Price</th><th scope="col" style="width:14%">Stock</th><th scope="col" style="width:20%">Status</th></tr></thead>
        <tbody>
            @forelse ($mostWished as $row)
                @php
                    $product = $row['product'];
                    $left = $product->availableStock();
                    [$stockText, $chip, $chipText] = match (true) {
                        $left === null => ['Not counted', 'c-delivered', 'Available'],
                        $left === 0 => ['Out of stock', 'c-cancelled', 'Sold out'],
                        $product->isLowStock() => ['Low stock', 'c-hold', 'Only '.$left.' left'],
                        default => ['In stock', 'c-delivered', 'Available'],
                    };
                    $p = $who($row['latest']);
                @endphp
                <tr wire:key="mw-{{ $product->id }}">
                    <td><span style="display:flex;align-items:center;gap:10px"><span class="ava">{{ $p['ini'] }}</span><span style="display:flex;flex-direction:column;line-height:1.3;min-width:0"><span class="v">{{ $p['name'] }}</span><span class="k">{{ $row['savers'] > 1 ? '+'.($row['savers'] - 1).' more '.str('shopper')->plural($row['savers'] - 1) : ($p['phone'] ?? '') }}</span></span></span></td>
                    <td><a href="{{ $product->url() }}" target="_blank">{{ $product->name }}</a></td>
                    <td style="white-space:nowrap">{{ Money::format($product->price) }}</td>
                    <td style="white-space:nowrap" @if ($left !== null) title="{{ $left }} left" @endif>{{ $stockText }}</td>
                    <td><span class="chip {{ $chip }}">{{ $chipText }}</span></td>
                </tr>
            @empty
                <tr><td colspan="5"><div class="empty"><x-icon name="heart" class="i-lg" /><p>No saved products yet.</p></div></td></tr>
            @endforelse
        </tbody></table></div></section>

    <p class="help">Only signed-in shoppers are listed (a guest has no name or number); prices are today's prices.</p>

    @include('livewire.admin.customers.partials.sms-modal')
</div>
