@php
    use App\Domain\Support\Money;
    use App\Livewire\Admin\Landing\Index;
    use Illuminate\Support\Facades\Storage;
    $disk = Storage::disk(config('hellosquare.media_disk'));
@endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end"><div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Landing pages</h1></div><div style="display:flex;gap:12px;flex-wrap:wrap"><a href="{{ route('admin.landing.create', ['start' => 'copy']) }}" wire:navigate class="btn btn-outline"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><path d="m7 10 5 5 5-5"></path><path d="M12 15V3"></path></svg> Copy a page</a><a href="{{ route('admin.landing.create') }}" wire:navigate class="btn btn-primary"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"></path></svg> New landing page</a></div></div>

    @if (session('status'))<div class="banner-note good" role="status">{{ session('status') }}</div>@endif

    @if ($pages->isEmpty())
        <div class="card empty">
            <x-icon name="document" class="i-lg" />
            <p class="v" style="color: var(--ink)">No landing pages yet</p>
            <p>Make one page per ad campaign. Pick a ready-made layout to start.</p>
            <a href="{{ route('admin.landing.create') }}" wire:navigate class="btn btn-primary btn-sm mt-2"><x-icon name="plus" class="i-sm" /> New landing page</a>
        </div>
    @else
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:16px">
            @foreach ($pages as $page)
                @php
                    $o = $orders[$page->id] ?? null;
                    $count = (int) ($o->c ?? 0);
                    $first = $page->products->first()?->product;
                    $hero = $page->sections->first()?->get('image');
                    $cover = $hero ? $disk->url($hero) : $first?->primaryImage?->url('card');
                    [$label, $chip] = match (true) {
                        $page->isLive() => ['Live', 'c-active'],
                        $page->status === 'active' && $page->starts_at?->isFuture() => ['Scheduled', 'c-info'],
                        $page->status === 'active' => ['Ended', 'c-cancelled'],
                        $page->status === 'archived' => ['Archived', 'c-draft'],
                        default => ['Draft', 'c-draft'],
                    };
                @endphp
                <div class="card" style="overflow:hidden" wire:key="lp-{{ $page->id }}"><div aria-hidden="true" style="height:110px;background:linear-gradient(120deg,color-mix(in oklab,var(--brand) 45%,var(--surface)),color-mix(in oklab,var(--accent) 45%,var(--surface)));display:grid;place-items:center;font-size:30px;font-weight:600;overflow:hidden">@if ($cover)<img src="{{ $cover }}" alt="" loading="lazy" style="width:100%;height:100%;object-fit:cover">@else{{ mb_strtoupper(mb_substr($page->title, 0, 1)) }}@endif</div><div style="padding:16px;display:flex;flex-direction:column;gap:10px"><div style="display:flex;justify-content:space-between;gap:8px;align-items:center"><span class="v" style="font-size:15px;min-width:0;overflow-wrap:anywhere">{{ $page->title }}</span><span class="chip {{ $chip }}">{{ $label }}</span></div><span class="k">@if ($first)for {{ $first->name }}@if ($page->products_count > 1) + {{ $page->products_count - 1 }} more @endif @else No product chosen yet @endif</span><span class="code" style="align-self:flex-start;max-width:100%;overflow-wrap:anywhere">/landing/{{ $page->slug }}</span><div style="display:flex;flex-wrap:wrap;gap:4px 18px;font-size:13px"><span><b>{{ number_format($page->views) }}</b> <span class="k">visits</span></span><span><b>{{ number_format($count) }}</b> <span class="k">orders</span></span><span><b>{{ Index::conversion($count, $page->views) }}%</b> <span class="k">convert</span></span>@if ($count)<span><b>{{ Money::format((int) $o->revenue) }}</b> <span class="k">sales</span></span>@endif</div><div style="display:flex;gap:8px;align-items:center"><a href="{{ $page->design?->signature ? route('admin.landing.design', $page->id) : route('admin.landing.edit', $page->id) }}" wire:navigate class="btn btn-outline btn-sm"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20h9"></path><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"></path></svg> Edit</a><button type="button" class="btn btn-ghost btn-sm"
                                    x-data x-on:click="(navigator.clipboard ? navigator.clipboard.writeText(@js($page->url())) : Promise.reject()).then(() => $dispatch('hs-toast', { message: 'Link copied' })).catch(() => window.prompt('Copy this link', @js($page->url())))">Copy link</button>
                            <div class="relative" style="margin-left:auto" x-data="{ open: false }" x-on:click.outside="open = false" x-on:keydown.escape="open = false">
                                <button type="button" class="icon-btn icon-btn-sm" x-on:click="open = !open" :aria-expanded="open" aria-label="More actions for {{ $page->title }}"><x-icon name="dots" class="i" /></button>
                                <div x-cloak x-show="open" x-transition.opacity class="pop" style="right: 0; bottom: 36px">
                                    <a href="{{ route('landing.show', ['landingPage' => $page->slug, 'preview' => 1]) }}" target="_blank" rel="noopener" class="pop-i"><x-icon name="eye" class="i-sm" /> View page</a>
                                    <button type="button" wire:click="duplicate({{ $page->id }})" x-on:click="open = false" class="pop-i"><x-icon name="copy" class="i-sm" /> Duplicate</button>
                                    <button type="button" wire:click="delete({{ $page->id }})" wire:confirm="Delete “{{ $page->title }}”? Orders from it are kept." class="pop-i danger"><x-icon name="trash" class="i-sm" /> Delete</button>
                                </div>
                            </div>
                        </div></div></div>
            @endforeach
        </div>
        @if ($pages->hasPages())<div><x-admin.list-pager :paginator="$pages" noun="landing pages" one="landing page" /></div>@endif
    @endif

    {{-- Extras below the design: how visits are counted, and the results export. --}}
    <div style="display:flex;flex-wrap:wrap;gap:12px;justify-content:space-between;align-items:center">
        <p class="help">Visits count each shopper once per browser session. Search engines, link previews and signed-in staff are not counted.</p>
        @can(\App\Domain\Access\Permission::ExportMarketing->value)
            <button type="button" wire:click="export" class="btn btn-ghost btn-sm"><x-icon name="download" class="i-sm" /> Export results (CSV)</button>
        @endcan
    </div>
</div>
