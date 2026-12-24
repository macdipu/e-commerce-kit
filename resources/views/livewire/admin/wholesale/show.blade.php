@php use App\Domain\Support\Money; use App\Domain\Support\Phone; @endphp
<div style="display:flex;flex-direction:column;gap:20px;max-width:960px">
    <div data-page-head style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">{{ $group->name }}</h1><p class="sub"><a class="link" href="{{ route('admin.wholesale') }}" wire:navigate>All groups</a></p></div>
    <form wire:submit="save" class="card" style="padding:20px;display:flex;flex-wrap:wrap;gap:16px;align-items:flex-start">
        <label class="field" style="flex:1 1 220px"><span>Name</span><input class="input" type="text" wire:model="name" maxlength="80">@error('name')<span class="err">{{ $message }}</span>@enderror</label>
        <label class="field" style="flex:0 1 200px"><span>Off all prices (%)</span><input class="input" type="text" inputmode="decimal" wire:model="percent" maxlength="5">@error('percent')<span class="err">{{ $message }}</span>@enderror</label>
        <button type="submit" class="btn btn-primary" style="margin-top:26px">Save</button>
    </form>
    <section class="card"><div class="card-h">Own prices</div>
        <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
            <p class="help">For these products this price counts instead of the percentage. Add a second price “from 10” for larger amounts.</p>
            <livewire:admin.orders.product-picker :for-purchase="true" />
            @if ($product)
                <form wire:submit="savePrice" style="display:flex;flex-wrap:wrap;gap:12px;align-items:flex-start" class="banner-note">
                    <p class="v" style="flex:1 1 100%">{{ $product->name }}@if ($variant) — {{ $variant->title }}@endif <span class="help">usual price {{ Money::format($variant->price ?? $product->price) }}</span></p>
                    <label class="field"><span>Price of one ({{ \App\Domain\Support\Money::symbol() }})</span><input id="wg-price" class="input" type="text" inputmode="decimal" wire:model="price" maxlength="10">@error('price')<span class="err">{{ $message }}</span>@enderror</label>
                    <label class="field"><span>From how many</span><input id="wg-from" class="input" type="number" min="1" max="5000" wire:model="from">@error('from')<span class="err">{{ $message }}</span>@enderror</label>
                    <span style="margin-top:26px;display:flex;gap:8px"><button type="submit" class="btn btn-primary">Save price</button><button type="button" class="btn btn-ghost" wire:click="cancel">Cancel</button></span>
                </form>
            @endif
        </div>
        @if ($prices->isNotEmpty())
            <div class="scroll-x"><table class="tbl" style="min-width:520px">
                <thead><tr><th scope="col">Product</th><th scope="col">From</th><th scope="col">Usual price</th><th scope="col">Their price</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>@foreach ($prices as $p)<tr wire:key="p-{{ $p->id }}"><td class="v">{{ $p->product?->name ?? 'Removed product' }}@if ($p->variant)<span class="sub" style="display:block">{{ $p->variant->title }}</span>@endif</td><td>{{ $p->min_quantity }}</td><td>{{ Money::format($p->variant->price ?? $p->product->price ?? 0) }}</td><td>{{ Money::format($p->price) }}</td><td style="text-align:right"><button type="button" class="link" wire:click="removePrice({{ $p->id }})" wire:confirm="Remove this price?">Remove</button></td></tr>@endforeach</tbody>
            </table></div>
            @if ($prices->hasPages())<div style="padding:14px 20px;border-top:1px solid var(--line)"><x-admin.list-pager :paginator="$prices" noun="prices" one="price" /></div>@endif
        @endif
    </section>
    <section class="card"><div class="card-h">Customers</div>
        <form wire:submit="addCustomer" style="padding:20px;display:flex;flex-wrap:wrap;gap:12px;align-items:flex-start">
            <label class="field" style="flex:0 1 260px"><span>Mobile number</span><input id="wg-phone" class="input" type="text" inputmode="tel" wire:model="phone" maxlength="20" placeholder="01XXXXXXXXX">@error('phone')<span class="err">{{ $message }}</span>@enderror</label>
            <button type="submit" class="btn btn-outline" style="margin-top:26px">Add customer</button>
        </form>
        @if ($customers->isNotEmpty())
            <div class="scroll-x"><table class="tbl" style="min-width:420px">
                <thead><tr><th scope="col">Name</th><th scope="col">Phone</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>@foreach ($customers as $c)<tr wire:key="c-{{ $c->id }}"><td class="v">{{ $c->name ?: 'Unnamed customer' }}</td><td>{{ $c->phone ? ($canSeePhone ? $c->phone : Phone::mask($c->phone)) : '—' }}</td><td style="text-align:right"><button type="button" class="link" wire:click="removeCustomer({{ $c->id }})">Remove</button></td></tr>@endforeach</tbody>
            </table></div>
            @if ($customers->hasPages())<div style="padding:14px 20px;border-top:1px solid var(--line)"><x-admin.list-pager :paginator="$customers" noun="customers" one="customer" /></div>@endif
        @endif
    </section>
    <div><button type="button" class="btn btn-danger btn-sm" wire:click="delete" wire:confirm="Delete this group? Its customers pay the usual prices again.">Delete group</button></div>
</div>
