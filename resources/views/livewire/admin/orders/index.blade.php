@php
    use App\Livewire\Admin\Orders\Index;

    // Tab order. Main tabs are always shown; the others appear beside their group once they have orders (or are picked).
    // "Incomplete" (unfinished checkouts) sits right after Pending; Returned is always last.
    $tabOrder = ['pending', 'incomplete', 'no_answer', 'payment_pending', 'pre_order', 'on_hold', 'scheduled', 'confirmed', 'processing', 'ready_to_ship', 'shipped', 'delivered', 'cancelled', 'duplicate', 'fraud', 'failed_delivery', 'partial_delivered', 'returning', 'returned'];
    $mainTabs = ['pending', 'on_hold', 'confirmed', 'ready_to_ship', 'shipped', 'delivered', 'cancelled', 'failed_delivery', 'returned'];
    $statusByValue = collect($statuses)->keyBy(fn ($s) => $s->value);
    $layoutView = isset(Index::LAYOUTS[$layout]) ? $layout : 'table';
    $pageIds = $orders->getCollection()->pluck('id')->map(fn ($id) => (string) $id)->values()->all();
    $filtered = $search !== '' || $status !== '' || $queue !== '' || $risk !== '' || $range !== '' || $from !== '' || $to !== '' || $assigned !== '' || $label !== '';
    $clearAll = "\$set('search', ''); \$set('status', ''); \$set('queue', ''); \$set('risk', ''); \$set('range', ''); \$set('assigned', ''); \$set('label', ''); \$set('from', ''); \$set('to', '')";
    // Pager: up to five page numbers around the current page.
    $last = $orders->lastPage();
    $current = $orders->currentPage();
    $startPage = max(1, min($current - 2, $last - 4));
    $pages = range($startPage, min($last, $startPage + 4));
@endphp

<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end">
        <div style="display:flex;flex-direction:column;gap:4px">
            <h1 class="h1">Orders</h1>
        </div>
        <div style="display:flex;gap:12px;flex-wrap:wrap">
            @if ($incomplete)
                @if ($canExportLeads)<button type="button" wire:click="exportIncomplete" wire:loading.attr="disabled" wire:target="exportIncomplete" class="btn btn-outline" title="Download the incomplete checkouts that match the filters as a CSV file"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><path d="m7 10 5 5 5-5"></path><path d="M12 15V3"></path></svg> Export</button>@endif
            @elseif ($canExport)
                <button type="button" wire:click="export" wire:loading.attr="disabled" wire:target="export" class="btn btn-outline" title="Download the orders that match the filters as a CSV file"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><path d="m7 10 5 5 5-5"></path><path d="M12 15V3"></path></svg> <span wire:loading.remove wire:target="export">Export orders</span><span wire:loading wire:target="export">Preparing…</span></button>
            @endif
            @if ($canCreate)
                <a href="{{ route('admin.orders.create') }}" wire:navigate class="btn btn-primary"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"></path></svg> New order</a>
            @endif
        </div>
    </div>

    <div class="tabs" role="tablist" aria-label="Order status" style="margin:0">
        <button type="button" role="tab" wire:click="$set('status', ''); $set('queue', ''); $set('risk', '')" @class(['tab', 'on' => $status === '' && $queue === '' && $risk === '']) aria-selected="{{ $status === '' && $queue === '' && $risk === '' ? 'true' : 'false' }}">All orders <span class="muted">({{ number_format($counts->sum()) }})</span></button>
        @foreach ($tabOrder as $key)
            @if ($key === 'incomplete')
                @if ($incompleteCount !== null)
                    <button type="button" role="tab" wire:click="$set('status', 'incomplete')" title="Customers who typed their phone number at checkout but did not place the order. Call them; if they want it, confirm the order." @class(['tab', 'on' => $incomplete]) aria-selected="{{ $incomplete ? 'true' : 'false' }}" wire:key="tab-incomplete">Incomplete <span class="muted">({{ number_format($incompleteCount) }})</span></button>
                @endif
            @elseif (($s = $statusByValue[$key] ?? null) && (in_array($key, $mainTabs, true) || ($counts[$key] ?? 0) > 0 || $status === $key))
                <button type="button" role="tab" wire:click="$set('status', '{{ $s->value }}')" title="{{ $s->hint() }}" @class(['tab', 'on' => $status === $s->value]) aria-selected="{{ $status === $s->value ? 'true' : 'false' }}" wire:key="tab-{{ $s->value }}">{{ $s->label() }} <span class="muted">({{ number_format($counts[$s->value] ?? 0) }})</span></button>
            @endif
        @endforeach
    </div>

    @if (isset(Index::QUEUES[$queue]))
        <div class="banner-note" role="status" style="align-items:center">
            <span style="flex:1">Showing <b>{{ Index::QUEUES[$queue] }}</b> from the dashboard.</span>
            <button type="button" wire:click="$set('queue', '')" class="btn btn-ghost btn-sm">Show all orders</button>
        </div>
    @endif
    @if ($risk === 'high')
        <div class="banner-note bad" role="status" style="align-items:center">
            <span style="flex:1">Showing open orders with <b>high fraud risk</b> (score {{ $riskyFrom }}+). Call before you ship them.</span>
            <button type="button" wire:click="$set('risk', '')" class="btn btn-ghost btn-sm">Show all orders</button>
        </div>
    @endif

    <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:center">
        <div class="search" style="flex:1 1 280px;max-width:420px">
            <label for="o-s" style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)">Search orders</label>
            <input id="o-s" class="input" type="search" placeholder="{{ $incomplete ? 'Search by name or phone' : 'Search by order no., name or phone' }}" wire:model.live.debounce.400ms="search">
            <svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><path d="m20 20-3.5-3.5"></path></svg>
        </div>
        <span style="margin-left:auto;display:flex;gap:12px;flex-wrap:wrap">
            <x-admin.select-menu label="" lead="calendar" aria="Date range" model="range" :value="$range" :options="Index::RANGES" />
            @if ($range === 'custom')
                <input type="date" wire:model.live="from" class="input" style="width:auto" aria-label="From date">
                <input type="date" wire:model.live="to" class="input" style="width:auto" aria-label="To date">
            @endif
            @if ($incomplete)
                <x-admin.select-menu label="Step:" model="step" :value="$step" :options="['' => 'All'] + \App\Domain\Checkout\Models\CheckoutSession::STEPS" />
                @if ($step !== 'recovered')
                    <x-admin.select-menu label="Show:" model="lead" :value="$lead" :options="\App\Domain\Checkout\CheckoutRecovery::STATUSES" />
                @endif
            @else
            <x-admin.select-menu label="Sort by:" model="sort" :value="$sort" :options="Index::SORTS" />
            <x-admin.select-menu label="Layout:" model="layout" :value="$layoutView" :options="Index::LAYOUTS" />
            <span style="position:relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false">
                <button type="button" class="select" @click="open = ! open" :aria-expanded="open" aria-haspopup="true"><b>Filter</b>@if ($assigned !== '' || $risk !== '' || $label !== '') <span class="count" style="background:var(--brand)">{{ ($assigned !== '' ? 1 : 0) + ($risk !== '' ? 1 : 0) + ($label !== '' ? 1 : 0) }}</span>@endif <svg class="i i-sm" width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6h18M7 12h10M10 18h4"></path></svg></button>
                <div x-cloak x-show="open" x-transition.opacity class="pop" style="right:0;top:46px;width:260px;padding:14px;display:flex;flex-direction:column;gap:12px">
                    <div class="field">
                        <label for="o-assigned">Assigned to</label>
                        <select id="o-assigned" wire:model.live="assigned" class="input">
                            <option value="">Anyone</option>
                            <option value="me">Assigned to me</option>
                            <option value="none">Unassigned</option>
                        </select>
                    </div>
                    @if ($labels || $label !== '')
                        <div class="field">
                            <label for="o-label">Label</label>
                            <select id="o-label" wire:model.live="label" class="input">
                                <option value="">Any label</option>
                                @foreach (array_unique([...$labels, ...($label !== '' ? [$label] : [])]) as $text)<option value="{{ $text }}">{{ $text }}</option>@endforeach
                            </select>
                        </div>
                    @endif
                    <div class="field">
                        <label for="o-risk">Fraud risk</label>
                        <select id="o-risk" wire:model.live="risk" class="input">
                            <option value="">Any risk</option>
                            <option value="high">High risk ({{ $riskCount }} open)</option>
                        </select>
                    </div>
                    @if ($filtered)
                        <button type="button" class="btn btn-ghost btn-sm" wire:click="{{ $clearAll }}" @click="open = false">Clear all filters</button>
                    @endif
                </div>
            </span>
            @endif
        </span>
    </div>

    @if ($selected && $canUpdate && ! $incomplete)
        <div class="bar-sel" role="status">
            <b>{{ count($selected) }} selected</b>
            <button type="button" wire:click="bulkConfirm" wire:confirm="Confirm the selected orders?" class="btn btn-primary btn-sm">Confirm</button>
            @if ($sendCouriers)
                <button type="button" wire:click="bulkBook" wire:confirm="Send the selected confirmed orders to {{ $sendTo }}?" class="btn btn-ghost btn-sm" title="Send to {{ $sendTo }}"><svg class="i i-sm" width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path d="M14 18V6a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2v11a1 1 0 0 0 1 1h2"></path><path d="M15 18H9"></path><path d="M19 18h2a1 1 0 0 0 1-1v-3.65a1 1 0 0 0-.22-.62l-3.48-4.35A1 1 0 0 0 17.52 8H14"></path><circle cx="17" cy="18" r="2"></circle><circle cx="7" cy="18" r="2"></circle></svg> Book courier</button>
            @endif
            {{-- Print menu: designs come from Settings → Printing (per courier when set). Opens the print page in a new tab. --}}
            <div style="position:relative" x-data="{ open: false }" x-on:click.outside="open = false" x-on:keydown.escape="open = false">
                <button type="button" class="btn btn-ghost btn-sm" x-on:click="open = ! open" aria-haspopup="menu" x-bind:aria-expanded="open"><svg class="i i-sm" width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9V2h12v7"></path><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path><rect x="6" y="14" width="12" height="8"></rect></svg> Print <svg class="i i-sm" width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path d="m6 9 6 6 6-6"></path></svg></button>
                <div class="pop sel-menu" role="menu" x-show="open" x-cloak x-transition.opacity.duration.100ms style="min-width:180px">
                    @foreach (['invoice' => 'Invoices', 'sticker' => 'Stickers', 'picking' => 'Picking list', 'sheet' => 'Delivery sheet', 'gift' => 'Gift slips (no prices)'] as $printType => $printLabel)
                        <a role="menuitem" class="pop-i" href="{{ route('admin.orders.invoices', ['ids' => implode(',', $selected), 'type' => $printType]) }}" target="_blank" x-on:click="open = false">{{ $printLabel }}</a>
                    @endforeach
                </div>
            </div>
            <button type="button" class="btn btn-ghost btn-sm" disabled title="Coming soon: send one SMS to the selected customers">Send SMS</button>
            {{-- Extras: courier choice, any status --}}
            @if (count($sendCouriers) > 1)
                <select wire:model.live="sendCourier" class="input" style="width:auto;height:32px" aria-label="Courier for Book courier">
                    <option value="">Default courier</option>
                    @foreach ($sendCouriers as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach
                </select>
            @endif
            <select wire:model="bulkStatus" class="input" style="width:auto;height:32px" aria-label="Change status to">
                <option value="">Change status to…</option>
                @foreach ($bulkStatuses as $s)<option value="{{ $s->value }}">{{ $s->label() }}</option>@endforeach
            </select>
            <button type="button" wire:click="applyBulkStatus" wire:confirm="Change the status of the selected orders?" class="btn btn-ghost btn-sm">Apply</button>
            <button type="button" wire:click="$set('selected', [])" class="btn btn-sm" style="margin-left:auto">Clear</button>
        </div>
    @endif

    {{-- The order list in the layout this staff member picked (Layout menu above). Every layout shows the same facts and buttons (OrderRows). --}}
    @if ($incomplete)
        @include('livewire.admin.orders.incomplete')
    @else
    <div class="ol">
        @include('livewire.admin.orders.layouts.'.$layoutView)
    </div>

    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px"><span class="sub">Showing {{ number_format($orders->count()) }} of {{ number_format($orders->total()) }} {{ $orders->total() === 1 ? 'order' : 'orders' }}</span>
        @if ($last > 1)
            <span style="display:flex;gap:8px;flex-wrap:wrap">
                <button type="button" class="btn btn-ghost btn-sm" wire:click="previousPage" @disabled($orders->onFirstPage())>Previous</button>
                @foreach ($pages as $p)
                    <button type="button" wire:key="pg-{{ $p }}" class="btn {{ $p === $current ? 'btn-primary' : 'btn-ghost' }} btn-sm" wire:click="gotoPage({{ $p }})" @if ($p === $current) aria-current="page" @endif>{{ $p }}</button>
                @endforeach
                <button type="button" class="btn btn-ghost btn-sm" wire:click="nextPage" @disabled(! $orders->hasMorePages())>Next</button>
            </span>
        @endif
    </div>
    @endif

    @include('livewire.admin.customers.partials.sms-modal')
</div>
