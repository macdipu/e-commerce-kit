@php
    $svg = 'fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"';
@endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end"><div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Courier records</h1></div><div style="display:flex;gap:12px;flex-wrap:wrap"></div></div>

    @if ($parcels)
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">
            <div class="card" style="padding:16px 20px;display:flex;gap:14px;align-items:center"><span class="tile t-brand"><svg class="i" width="18" height="18" viewBox="0 0 24 24" {!! $svg !!}><path d="M14 18V6a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2v11a1 1 0 0 0 1 1h2"></path><path d="M15 18H9"></path><path d="M19 18h2a1 1 0 0 0 1-1v-3.65a1 1 0 0 0-.22-.62l-3.48-4.35A1 1 0 0 0 17.52 8H14"></path><circle cx="17" cy="18" r="2"></circle><circle cx="7" cy="18" r="2"></circle></svg></span><div><p class="sub">Sent this month</p><p class="num">{{ number_format($stats['sent']) }}</p></div></div>
            <div class="card" style="padding:16px 20px;display:flex;gap:14px;align-items:center" title="Parcels delivered out of those finished in the last 30 days"><span class="tile t-green"><svg class="i" width="18" height="18" viewBox="0 0 24 24" {!! $svg !!}><path d="M20 6 9 17l-5-5"></path></svg></span><div><p class="sub">Delivered</p><p class="num">{{ $stats['delivered'] === null ? '—' : $stats['delivered'].'%' }}</p></div></div>
            <div class="card" style="padding:16px 20px;display:flex;gap:14px;align-items:center"><span class="tile t-orange"><svg class="i" width="18" height="18" viewBox="0 0 24 24" {!! $svg !!}><path d="M19 7V4a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1"></path><path d="M3 5v14a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-4"></path></svg></span><div><p class="sub">COD to collect</p><p class="num">{{ \App\Domain\Support\Money::format($stats['cod']) }}</p></div></div>
        </div>

        <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:center">
            <div class="search" style="flex:1 1 260px;max-width:420px"><input class="input" type="search" wire:model.live.debounce.400ms="parcelSearch" placeholder="Search tracking ID or order" aria-label="Search tracking ID or order"><svg class="i" width="18" height="18" viewBox="0 0 24 24" {!! $svg !!}><circle cx="11" cy="11" r="7"></circle><path d="m20 20-3.5-3.5"></path></svg></div>
            <span style="margin-left:auto;display:flex;gap:12px;flex-wrap:wrap">
                <x-admin.select-menu label="Courier:" model="parcelCourier" :value="$parcelCourier" :options="['' => 'All'] + $parcelCouriers" />
                <x-admin.select-menu label="Status:" model="parcelStatus" :value="$parcelStatus" :options="['' => 'All'] + collect($parcelStatuses)->mapWithKeys(fn ($st) => [$st->value => $st->label()])->all()" />
            </span>
        </div>

        <section class="card" style="overflow:hidden;">
            <div class="card-h">Parcels<span class="sp">
                @can(\App\Domain\Access\Permission::ManageOrders->value)
                    <button type="button" wire:click="syncNow" wire:loading.attr="disabled" wire:target="syncNow" class="btn btn-outline btn-sm"><svg class="i" width="18" height="18" viewBox="0 0 24 24" {!! $svg !!}><path d="M3 7v6h6"></path><path d="M21 17a9 9 0 0 0-9-9 9 9 0 0 0-6 2.3L3 13"></path></svg> <span wire:loading.remove wire:target="syncNow">Sync now</span><span wire:loading wire:target="syncNow">Syncing…</span></button>
                @endcan
            </span></div>
            @if ($syncResult)
                <div @class(['banner-note', 'good' => $syncOk, 'warn' => ! $syncOk]) style="margin:16px 20px 0" role="status">{{ $syncResult }}</div>
            @endif
            @if ($parcels->isEmpty())
                <div class="empty"><p>No parcels {{ $parcelSearch !== '' || $parcelCourier !== '' || $parcelStatus !== '' ? 'match these filters' : 'yet. Book one from an order page' }}.</p></div>
            @else
                <div class="scroll-x">
                    <table class="tbl" style="min-width:640px">
                        <thead><tr><th scope="col" style="width:18%">Tracking ID</th><th scope="col" style="width:12%">Order</th><th scope="col" style="width:16%">Courier</th><th scope="col" style="width:14%">COD</th><th scope="col" style="width:20%">Status</th><th scope="col" style="width:20%">Sent</th></tr></thead>
                        <tbody>
                            @foreach ($parcels as $p)
                                <tr wire:key="parcel-{{ $p->id }}">
                                    <td><span class="code">{{ $p->tracking_code ?: ($p->consignment_id ?: '—') }}</span></td>
                                    <td>@if ($p->order)<a href="{{ route('admin.orders.show', $p->order->order_number) }}" wire:navigate>#{{ $p->order->order_number }}</a>@else — @endif</td>
                                    <td>{{ $parcelCouriers[$p->courier] ?? ucfirst($p->courier) }}</td>
                                    <td>{{ \App\Domain\Support\Money::format($p->cod_amount) }}</td>
                                    <td><span class="chip {{ \App\Livewire\Admin\Settings\CourierRecords::statusChip($p->status) }}">{{ $p->status->label() }}</span></td>
                                    <td title="{{ $p->last_synced_at ? 'Checked '.$p->last_synced_at->diffForHumans() : '' }}">{{ $p->booked_at?->format('j M') ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($parcels->hasPages())<div style="padding:14px 20px;border-top:1px solid var(--line)"><x-admin.list-pager :paginator="$parcels" noun="parcels" one="parcel" /></div>@endif
            @endif
        </section>
    @endif

    {{-- Extras (not in the design): courier accounts used for the customer fraud check. --}}
    <div style="display:flex;flex-wrap:wrap;gap:20px;align-items:flex-start">
        <div style="flex:1 1 480px;min-width:0;display:flex;flex-direction:column;gap:20px">
            <x-admin.settings-card title="Courier accounts for fraud check" :flush="true">
                <p class="help" style="padding:12px 20px 0">Answers are kept {{ $cacheDays }} days, so a number is never searched twice in that time.</p>
                @if ($accounts === [])
                    <div class="empty"><p>No account yet. Add one on the right.</p></div>
                @else
                    <div style="padding:0 20px">
                        @foreach ($accounts as $acc)
                            <div class="row" style="flex-wrap:wrap" wire:key="acc-{{ $acc['row'] }}">
                                <div style="min-width:0;flex:1">
                                    <p class="v">{{ $names[$acc['key']] }} <span class="muted" style="font-weight:400">· {{ $acc['login'] }}</span></p>
                                    <p class="help" @if ($acc['tone'] === 'bad') style="color:var(--bad-ink)" @elseif ($acc['tone'] === 'good') style="color:var(--good-ink, var(--good))" @elseif ($acc['tone'] === 'warn') style="color:var(--accent)" @endif>{{ $acc['status'] }}</p>
                                    @isset($notes[$acc['row']])<p class="help" style="color:{{ $notes[$acc['row']][0] ? 'var(--good-ink, var(--good))' : 'var(--bad-ink)' }}">{{ $notes[$acc['row']][1] }}</p>@endisset
                                </div>
                                <div style="display:flex;flex-wrap:wrap;gap:8px">
                                    <button type="button" wire:click="testAccount('{{ $acc['key'] }}', {{ $acc['id'] ?? 'null' }})" wire:loading.attr="disabled" class="btn btn-ghost btn-xs">Test</button>
                                    <button type="button" wire:click="toggleAccount('{{ $acc['key'] }}', {{ $acc['id'] ?? 'null' }})" class="btn btn-ghost btn-xs">{{ $acc['active'] ? 'Pause' : 'Use again' }}</button>
                                    <button type="button" wire:click="removeAccount('{{ $acc['key'] }}', {{ $acc['id'] ?? 'null' }})" wire:confirm="Remove {{ $names[$acc['key']] }} account {{ $acc['login'] }}?" class="btn btn-danger btn-xs">Remove</button>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </x-admin.settings-card>
        </div>

        <div style="flex:0 1 340px;min-width:0;display:flex;flex-direction:column;gap:20px">
            <form wire:submit="addAccount">
                <x-admin.settings-card title="Add a courier account" sub="Use the merchant account you already have. E-Commerce Kit reads the customer's delivery record from it for Courier check and the checkout fraud score.">
                    <x-admin.settings-field label="Courier" for="cr-courier">
                        <select id="cr-courier" wire:model.live="courier" class="input">
                            @foreach ($couriers as $key => $name)<option value="{{ $key }}">{{ $name }}</option>@endforeach
                        </select>
                    </x-admin.settings-field>

                    @if ($courier === 'steadfast')
                        <div class="banner-note warn"><span class="help" style="color:inherit">Steadfast delivery record search has a daily limit per account, so you can add multiple accounts to get more searches. When one account's limit is used up, the next one is used.{{ $sfCount ? ' You have '.$sfCount.' now.' : '' }}</span></div>
                    @elseif ($hasSaved)
                        <div class="banner-note"><span class="help" style="color:inherit">{{ $couriers[$courier] }} takes one account. Adding a new one replaces the saved one.</span></div>
                    @endif

                    <x-admin.settings-field :label="ucfirst($loginLabel)" for="cr-login" error="login">
                        <input id="cr-login" type="{{ $loginLabel === 'email' ? 'email' : ($loginLabel === 'mobile number' ? 'tel' : 'text') }}" wire:model="login" class="input" autocomplete="off" placeholder="{{ $loginLabel === 'mobile number' ? '01XXXXXXXXX' : '' }}">
                    </x-admin.settings-field>
                    <x-admin.settings-field label="Password" for="cr-password" error="password">
                        <input id="cr-password" type="password" wire:model="password" class="input" autocomplete="new-password">
                    </x-admin.settings-field>

                    @if ($courier !== 'steadfast' && ! $understood)
                        <label style="display:flex;align-items:flex-start;gap:10px;font-size:13.5px"><input type="checkbox" wire:model="understood" class="cb" style="margin-top:2px">
                            <span>I understand: E-Commerce Kit signs in to my account the way my browser does. The courier may change its website or not allow this; I use it at my own risk.</span></label>
                        @error('understood')<p class="err">{{ $message }}</p>@enderror
                    @endif

                    <div>
                        <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="addAccount">
                            <span wire:loading.remove wire:target="addAccount">Add account</span><span wire:loading wire:target="addAccount">Checking sign-in…</span>
                        </button>
                    </div>
                    <p class="help">We sign in once to check it. The password is saved encrypted and only sent to the courier. See results in <a href="{{ route('admin.customers.check') }}" wire:navigate class="link">Courier check</a>.</p>
                </x-admin.settings-card>
            </form>
        </div>
    </div>

    <form wire:submit="saveMore" style="display:flex;flex-direction:column;gap:20px">
        <x-admin.settings-card title="More settings">
            <x-admin.settings-field label="Keep saved answers for (days)" for="cacheDays" error="cacheDays" help="Suggested: {{ \App\Domain\Fraud\CourierHistoryService::DEFAULT_CACHE_DAYS }}. After that the answer is deleted automatically.">
                <input id="cacheDays" type="text" inputmode="numeric" wire:model="cacheDays" class="input" style="max-width:140px">
            </x-admin.settings-field>
            <div>
                <x-admin.settings-switch label="Also use Steadfast's official API when all Steadfast accounts are used up" help="Uses the API keys from Settings → Couriers ({{ $steadfastConfigured ? 'keys are set' : 'no keys yet' }}); about 10 searches a day." wire:model="steadfastEnabled" />
                @if ($demo)<x-admin.settings-switch label="Use demo courier data" help="Demo mode only." wire:model="mockEnabled" />@endif
            </div>
        </x-admin.settings-card>
        <x-admin.settings-save-bar target="saveMore" />
    </form>
</div>
