@php use App\Domain\Support\Money; use App\Domain\Support\Phone; use Illuminate\Support\Carbon; @endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Money owed</h1><p class="sub">Customers who buy on account owe you {{ Money::format($total) }} in all.</p></div>
    <form wire:submit="find" class="card" style="padding:20px;display:flex;flex-wrap:wrap;gap:12px;align-items:flex-start">
        <label class="field" style="flex:0 1 280px"><span>Let a customer buy on account</span><input id="cr-phone" class="input" type="text" inputmode="tel" wire:model="phone" maxlength="20" placeholder="01XXXXXXXXX">@error('phone')<span class="err">{{ $message }}</span>@enderror</label>
        <button type="submit" class="btn btn-outline" style="margin-top:26px">Find customer</button>
    </form>
    <div class="search" style="max-width:380px"><label for="cr-s" class="sr-only">Search customers</label><x-admin.lucide name="search" /><input id="cr-s" class="input" type="search" wire:model.live.debounce.400ms="search" placeholder="Search name or phone"></div>
    <section class="card">
        @if ($customers->isEmpty())
            <div class="empty"><p>{{ trim($search) !== '' ? 'No customer matches.' : 'Nobody can buy on account yet. Find a customer above and set a limit.' }}</p></div>
        @else
            <div class="scroll-x"><table class="tbl" style="min-width:640px">
                <thead><tr><th scope="col">Customer</th><th scope="col">Owes</th><th scope="col">Limit</th><th scope="col">Orders</th><th scope="col">Oldest</th></tr></thead>
                <tbody>@foreach ($customers as $c)<tr wire:key="c-{{ $c->id }}"><td><a class="link v" href="{{ route('admin.credit.show', $c) }}" wire:navigate>{{ $c->name ?: 'Unnamed customer' }}</a><span class="help" style="display:block">{{ $c->phone ? ($canSeePhone ? $c->phone : Phone::mask($c->phone)) : '' }}</span></td><td class="v">{{ Money::format((int) $c->owed) }}</td><td>{{ $c->credit_limit === null ? 'Stopped' : Money::format($c->credit_limit) }}</td><td>{{ $c->open_orders ?: '—' }}</td><td>{{ $c->oldest ? Carbon::parse($c->oldest)->diffForHumans() : '—' }}</td></tr>@endforeach</tbody>
            </table></div>
            @if ($customers->hasPages())<div style="padding:14px 20px;border-top:1px solid var(--line)"><x-admin.list-pager :paginator="$customers" noun="customers" one="customer" /></div>@endif
        @endif
    </section>
</div>
