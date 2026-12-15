@php
    use App\Domain\Support\Money;
    use App\Livewire\Admin\Landing\Index;
    use Illuminate\Support\Facades\Storage;
    $disk = Storage::disk(config('hellosquare.media_disk'));
@endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <style>
        .hs .tpl-grid { display: grid; gap: 12px; grid-template-columns: repeat(auto-fill, minmax(210px, 1fr)); }
        .hs .tpl-card { display: flex; flex-direction: column; gap: 6px; padding: 10px; border: 1px solid var(--line); border-radius: 10px; background: var(--surface); }
        .hs .tpl-card.on { border-color: var(--brand); box-shadow: 0 0 0 1px var(--brand); }
        .hs .tpl-thumb { position: relative; display: flex; flex-direction: column; align-items: flex-start; gap: 5px; height: 112px; padding: 14px 12px; border-radius: 8px; overflow: hidden; }
        .hs .tpl-l { display: block; height: 6px; border-radius: 3px; background: rgb(255 255 255 / .85); }
        .hs .tpl-l.w60 { width: 60%; height: 9px; } .hs .tpl-l.w40 { width: 40%; } .hs .tpl-l.w80 { width: 80%; background: #d4d7de; } .hs .tpl-l.w50 { width: 50%; background: #e3e6ee; }
        .hs .tpl-btn { width: 34%; height: 13px; border-radius: 4px; background: rgb(0 0 0 / .35); margin-top: 2px; }
        .hs .tpl-sheet { position: absolute; left: 12px; right: 12px; bottom: -6px; height: 34px; padding: 8px 10px; display: flex; flex-direction: column; gap: 4px; background: #fff; border-radius: 6px 6px 0 0; box-shadow: 0 -2px 8px rgb(0 0 0 / .12); }
    </style>

    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end"><div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Landing pages</h1></div><div style="display:flex;gap:12px;flex-wrap:wrap"><button type="button" wire:click="startCreate('copy')" class="btn btn-outline"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><path d="m7 10 5 5 5-5"></path><path d="M12 15V3"></path></svg> Import template</button><button type="button" wire:click="startCreate" class="btn btn-primary"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"></path></svg> New landing page</button></div></div>

    @if (session('status'))<div class="banner-note good" role="status">{{ session('status') }}</div>@endif

    @if ($pages->isEmpty())
        <div class="card empty">
            <x-icon name="document" class="i-lg" />
            <p class="v" style="color: var(--ink)">No landing pages yet</p>
            <p>Make one page per ad campaign. Pick a ready-made layout to start.</p>
            <button type="button" wire:click="startCreate" class="btn btn-primary btn-sm mt-2"><x-icon name="plus" class="i-sm" /> New landing page</button>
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
                <div class="card" style="overflow:hidden" wire:key="lp-{{ $page->id }}"><div aria-hidden="true" style="height:110px;background:linear-gradient(120deg,color-mix(in oklab,var(--brand) 45%,var(--surface)),color-mix(in oklab,var(--accent) 45%,var(--surface)));display:grid;place-items:center;font-size:30px;font-weight:600;overflow:hidden">@if ($cover)<img src="{{ $cover }}" alt="" loading="lazy" style="width:100%;height:100%;object-fit:cover">@else{{ mb_strtoupper(mb_substr($page->title, 0, 1)) }}@endif</div><div style="padding:16px;display:flex;flex-direction:column;gap:10px"><div style="display:flex;justify-content:space-between;gap:8px;align-items:center"><span class="v" style="font-size:15px;min-width:0;overflow-wrap:anywhere">{{ $page->title }}</span><span class="chip {{ $chip }}">{{ $label }}</span></div><span class="k">@if ($first)for {{ $first->name }}@if ($page->products_count > 1) + {{ $page->products_count - 1 }} more @endif @else No product chosen yet @endif</span><span class="code" style="align-self:flex-start;max-width:100%;overflow-wrap:anywhere">/landing/{{ $page->slug }}</span><div style="display:flex;flex-wrap:wrap;gap:4px 18px;font-size:13px"><span><b>{{ number_format($page->views) }}</b> <span class="k">visits</span></span><span><b>{{ number_format($count) }}</b> <span class="k">orders</span></span><span><b>{{ Index::conversion($count, $page->views) }}%</b> <span class="k">convert</span></span>@if ($count)<span><b>{{ Money::format((int) $o->revenue) }}</b> <span class="k">sales</span></span>@endif</div><div style="display:flex;gap:8px;align-items:center"><a href="{{ route('admin.landing.edit', $page->id) }}" wire:navigate class="btn btn-outline btn-sm"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20h9"></path><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"></path></svg> Edit</a><button type="button" class="btn btn-ghost btn-sm"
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

    @if ($creating)
        <div class="modal-bg" x-data x-on:keydown.escape.window="$wire.cancelCreate()" wire:key="lp-create">
            <form wire:submit="create" class="modal modal-lg" role="dialog" aria-modal="true" aria-labelledby="lp-create-title">
                <div class="card-h"><span id="lp-create-title">New landing page</span>
                    <button type="button" wire:click="cancelCreate" class="icon-btn icon-btn-sm sp" aria-label="Close"><x-icon name="x" class="i" /></button>
                </div>
                <div class="card-b space-y-5">
                    <div class="field">
                        <label for="newTitle">Page title</label>
                        <input id="newTitle" type="text" wire:model="newTitle" class="input" placeholder="e.g. Mustard oil 5 litre offer" autofocus @error('newTitle') aria-invalid="true" @enderror>
                        <p class="help">Customers see this in the browser tab. The link is made from it; you can change it later.</p>
                        @error('newTitle')<p class="err">{{ $message }}</p>@enderror
                    </div>
                    <fieldset class="field">
                        <legend class="label mb-2" style="font-size: 13px; font-weight: 500">Start from</legend>
                        <div class="tpl-grid">
                            @foreach ($templates as $key => $tpl)
                                <div class="tpl-card {{ $template === $key ? 'on' : '' }}" wire:key="tpl-{{ $key }}">
                                    <label style="display:flex;flex-direction:column;gap:8px;cursor:pointer">
                                        <span class="tpl-thumb" style="background:linear-gradient(135deg,{{ $tpl['colors'][0] }},{{ $tpl['colors'][1] }})" aria-hidden="true">
                                            <span class="tpl-l w60"></span><span class="tpl-l w40"></span><span class="tpl-btn"></span>
                                            <span class="tpl-sheet">@foreach (array_slice($tpl['sections'], 0, 5) as $s)<span class="tpl-l {{ $loop->odd ? 'w80' : 'w50' }}"></span>@endforeach</span>
                                        </span>
                                        <span style="display:flex;align-items:flex-start;gap:8px">
                                            <input type="radio" class="cb mt-0.5" wire:model.live="template" value="{{ $key }}">
                                            <span style="min-width:0"><span class="v block">{{ $tpl['label'] }} <span class="chip" style="margin-left:4px">{{ $tpl['tag'] }}</span></span><span class="help block">{{ $tpl['description'] }}</span></span>
                                        </span>
                                    </label>
                                    <a href="{{ route('admin.landing.template-preview', $key) }}" target="_blank" rel="noopener" class="btn btn-ghost btn-sm" style="align-self:flex-start"><x-icon name="eye" class="i-sm" /> Preview</a>
                                </div>
                            @endforeach
                            <label class="opt">
                                <input type="radio" class="cb mt-0.5" wire:model.live="template" value="copy">
                                <span><span class="v block">Copy one of my pages</span><span class="help block">Same sections, products and prices, as a new draft.</span></span>
                            </label>
                        </div>
                        @error('template')<p class="err">{{ $message }}</p>@enderror
                    </fieldset>
                    @if ($template === 'copy')
                        <div class="field">
                            <label for="copyFrom">Page to copy</label>
                            <select id="copyFrom" wire:model="copyFrom" class="input">
                                <option value="">Choose a page…</option>
                                @foreach ($allPages as $p)<option value="{{ $p->id }}">{{ $p->title }}</option>@endforeach
                            </select>
                            @error('copyFrom')<p class="err">{{ $message }}</p>@enderror
                        </div>
                    @endif
                </div>
                <div class="flex justify-end gap-2 border-t px-5 py-4" style="border-color: var(--line)">
                    <button type="button" wire:click="cancelCreate" class="btn btn-ghost">Cancel</button>
                    <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="create">Create page</button>
                </div>
            </form>
        </div>
    @endif
</div>
