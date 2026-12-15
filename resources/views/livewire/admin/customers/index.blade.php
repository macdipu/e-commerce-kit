@php use App\Domain\Customers\CustomerDirectory; use App\Domain\Support\Money; use App\Domain\Support\Phone; $sr = 'position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)'; @endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end">
        <div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Customers</h1></div>
        @if ($canExport)
            <button type="button" wire:click="export" class="btn btn-outline"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><path d="m7 10 5 5 5-5"></path><path d="M12 15V3"></path></svg> Export list</button>
        @endif
    </div>

    <section style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:16px" aria-label="Customer numbers">
        <div class="card" style="padding:16px 20px"><p class="sub">Total customers</p><p class="num">{{ Money::groupBangladeshi($stats['total']) }}</p></div>
        <div class="card" style="padding:16px 20px"><p class="sub">New this month</p><p class="num">{{ Money::groupBangladeshi($stats['new']) }}</p></div>
        <div class="card" style="padding:16px 20px" title="Of customers with at least one delivered order, how many have two or more"><p class="sub">Repeat buyers</p><p class="num">{{ $stats['repeat_percent'] === null ? '—' : $stats['repeat_percent'].'%' }}</p></div>
        <div class="card" style="padding:16px 20px"><p class="sub">Blocked numbers</p><p class="num">{{ Money::groupBangladeshi($stats['blocked']) }}</p></div>
    </section>

    <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:center">
        <div class="search" style="flex:1 1 280px;max-width:420px"><label for="c-s" style="{{ $sr }}">Search customers</label><input id="c-s" class="input" type="search" placeholder="Search by name, phone or email" wire:model.live.debounce.400ms="search"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><path d="m20 20-3.5-3.5"></path></svg></div>
        <span style="margin-left:auto;display:flex;gap:12px;flex-wrap:wrap">
            <x-admin.select-menu label="Sort by:" model="sort" :value="$sort" :options="CustomerDirectory::SORTS" />
            <x-admin.select-menu label="" model="filter" :value="$filter" :options="CustomerDirectory::FILTERS" placeholder="Filter" icon="filter" />
        </span>
    </div>

    @if ($canExport && count($selected) > 0)
        <div class="bar-sel">
            <strong>{{ count($selected) }} selected</strong>
            <button type="button" wire:click="export" class="btn btn-outline btn-sm"><x-icon name="download" class="i" /> Export selected</button>
            <button type="button" wire:click="$set('selected', [])" class="btn btn-ghost btn-sm">Clear</button>
        </div>
    @endif

    <section class="card" style="overflow:hidden">
        <div class="scroll-x">
            <table class="tbl" style="min-width:900px">
                <thead>
                    <tr>
                        @if ($canExport)<th scope="col" style="width:5%"><input type="checkbox" class="cb" aria-label="Select all customers"
                            @checked($customers->count() && count($selected) === $customers->count())
                            x-on:change="$wire.set('selected', $event.target.checked ? @js($customers->pluck('id')->all()) : [])"></th>@endif
                        <th scope="col" style="width:30%">Customer</th>
                        <th scope="col" style="width:14%">Joined</th>
                        <th scope="col" style="width:9%">Orders</th>
                        <th scope="col" style="width:13%">Spent</th>
                        <th scope="col" style="width:13%">Return rate</th>
                        <th scope="col" style="width:10%">Status</th>
                        <th scope="col" style="width:6%"><span style="{{ $sr }}">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($customers as $c)
                        @php $rate = $c->returnRate(); @endphp
                        <tr wire:key="c-{{ $c->id }}">
                            @if ($canExport)
                                <td><input type="checkbox" class="cb" value="{{ $c->id }}" wire:model.live="selected" aria-label="Select {{ $c->name ?: 'customer' }}"></td>
                            @endif
                            <td>
                                <a href="{{ route('admin.customers.show', $c) }}" wire:navigate style="display:flex;gap:12px;align-items:center">
                                    <span class="ava">@if ($c->avatarUrl())<img src="{{ $c->avatarUrl() }}" alt="">@else{{ $c->initials() }}@endif</span>
                                    <div style="min-width:0"><div class="v">{{ $c->name ?: 'Unnamed customer' }}</div><div class="k">{{ $c->phone === null ? ($c->email ?: '—') : ($canSeePhone ? $c->phone : Phone::mask($c->phone)) }}</div></div>
                                </a>
                            </td>
                            <td style="white-space:nowrap">{{ $c->created_at->format('d M Y') }}</td>
                            <td>{{ $c->orders_count }}</td>
                            <td style="white-space:nowrap">{{ Money::format($c->total_spent) }}</td>
                            <td><span class="risk {{ $c->riskLevel() === 'low' ? '' : $c->riskLevel() }}" title="{{ $c->returned_count }} returned or failed of {{ $c->delivered_count + $c->returned_count }} finished orders">{{ $rate === null ? '—' : $rate.'%' }}</span></td>
                            <td>@if ($c->is_blocked)<span class="chip c-blocked" title="{{ $c->blocked_reason }}">Blocked</span>@else<span class="chip c-active">Active</span>@endif</td>
                            <td>
                                <div style="position:relative;display:inline-block" x-data="{ open: false }" x-on:click.outside="open = false" x-on:keydown.escape="open = false">
                                    <button type="button" class="icon-btn" x-on:click="open = ! open" x-bind:aria-expanded="open" aria-label="Actions for {{ $c->name ?: 'customer' }}"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="5" r="1"></circle><circle cx="12" cy="12" r="1"></circle><circle cx="12" cy="19" r="1"></circle></svg></button>
                                    <div class="pop" style="right:0;top:40px" x-show="open" x-cloak x-transition.opacity>
                                        <a href="{{ route('admin.customers.show', $c) }}" wire:navigate class="pop-i"><x-icon name="user" class="i" /> Open customer</a>
                                        @if ($c->phone && $canSeePhone)
                                            <a href="tel:{{ $c->phone }}" data-hs-call data-number="{{ $c->phone }}" data-name="{{ $c->name }}" class="pop-i"><x-icon name="phone" class="i" /> Call</a>
                                            @can(\App\Domain\Access\Permission::CheckCourierRecords->value)
                                                <a href="{{ route('admin.customers.check', ['phone' => $c->phone]) }}" wire:navigate class="pop-i"><x-icon name="shield-check" class="i" /> Courier record</a>
                                            @endcan
                                        @endif
                                    </div>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ $canExport ? 8 : 7 }}"><div class="empty"><x-icon name="users" class="i-lg" /><p>{{ $search !== '' || $filter !== '' ? 'No customers match. Try another search or filter.' : 'No customers yet. They appear here after their first order or sign-in.' }}</p></div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <x-admin.list-pager :paginator="$customers" noun="customers" one="customer" />
</div>
