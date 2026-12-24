@php
    use App\Domain\Content\Models\Banner;
    $tabs = ['home_hero' => 'Homepage slider', 'home_middle' => 'Wide banners', 'home_side' => 'Offer next to the headline'];
    $short = ['home_hero' => 'Slider', 'home_middle' => 'Wide banner', 'home_side' => 'Offer next to the headline'];
    $sizes = ['home_hero' => 'about 1600 × 600 px', 'home_side' => 'about 800 × 600 px', 'home_middle' => 'about 1600 × 400 px'];
@endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end"><div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Banners</h1></div><div style="display:flex;gap:12px;flex-wrap:wrap"><button type="button" wire:click="create" class="btn btn-primary"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"></path></svg> Add banner</button></div></div>

    <div class="tabs" role="tablist">
        @foreach ($tabs as $key => $label)
            <button type="button" role="tab" wire:click="$set('tab', '{{ $key }}')" @class(['tab', 'on' => $tab === $key]) aria-selected="{{ $tab === $key ? 'true' : 'false' }}">{{ $label }} ({{ $counts[$key] ?? 0 }})</button>
        @endforeach
        <button type="button" role="tab" wire:click="$set('tab', 'announcement')" @class(['tab', 'on' => $tab === 'announcement']) aria-selected="{{ $tab === 'announcement' ? 'true' : 'false' }}">Announcement bar</button>
    </div>

    @if ($tab !== 'announcement')
        @if ($banners->isEmpty())
            <div class="card empty">
                <x-icon name="photo" class="i-lg" />
                <p>No banners here yet. Best size: {{ $sizes[$tab] }}.</p>
                <button type="button" wire:click="create" class="btn btn-primary btn-sm" style="margin-top:8px"><x-icon name="plus" class="i-sm" /> Add banner</button>
            </div>
        @else
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:16px">
                @foreach ($banners as $banner)
                    @php
                        $live = $banner->is_active && (! $banner->starts_at || $banner->starts_at->isPast()) && (! $banner->ends_at || $banner->ends_at->isFuture());
                        $when = match (true) {
                            $banner->starts_at && $banner->ends_at => $banner->starts_at->format('j M').' to '.$banner->ends_at->format('j M'),
                            (bool) $banner->ends_at => 'Until '.$banner->ends_at->format('j M Y'),
                            (bool) $banner->starts_at => 'From '.$banner->starts_at->format('j M Y'),
                            default => 'Always on',
                        };
                    @endphp
                    <div class="card" style="overflow:hidden" wire:key="bn-{{ $banner->id }}"><div style="height:120px;background:var(--surface-2);display:grid;place-items:center;overflow:hidden"><img src="{{ $banner->url('card') }}" alt="" loading="lazy" style="width:100%;height:100%;object-fit:cover;{{ $live ? '' : 'opacity:.5' }}"></div><div style="padding:14px 16px;display:flex;flex-direction:column;gap:10px"><div style="display:flex;justify-content:space-between;align-items:center;gap:8px"><span class="v" style="min-width:0;overflow-wrap:anywhere">{{ $banner->title ?: 'Untitled banner' }}</span><label class="swl"><input type="checkbox" @checked($banner->is_active) wire:click="toggle({{ $banner->id }})" aria-label="Show {{ $banner->title ?: 'this banner' }}"><span class="sw"></span></label></div><span class="k">{{ $short[$banner->placement] ?? 'Banner' }}, position {{ $banner->position }} · {{ $when }}@if ($banner->is_active && ! $live) · <span class="bad">not showing now</span>@endif</span><div style="display:flex;gap:8px"><button type="button" wire:click="edit({{ $banner->id }})" class="btn btn-outline btn-sm"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20h9"></path><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"></path></svg> Edit</button><button type="button" wire:click="delete({{ $banner->id }})" wire:confirm="Delete this banner?" class="btn btn-ghost btn-sm"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6h18"></path><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"></path><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg> Delete</button></div></div></div>
                @endforeach
            </div>
            <x-admin.list-pager :paginator="$banners" noun="banners" one="banner" />
        @endif
    @endif

    <form wire:submit="saveAnnouncement" class="card">
        <div class="card-h">Announcement bar</div>
        <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
            <label class="field">
                <span>Message</span>
                <input id="an-msg" class="input" type="text" wire:model="announcement" maxlength="200" placeholder="e.g. Free delivery on orders over {{ \App\Domain\Support\Money::symbol() }}2,500" @error('announcement') aria-invalid="true" @enderror>
                @error('announcement')<span class="err">{{ $message }}</span>@enderror
            </label>
            <label class="field">
                <span>Link</span>
                <input id="an-link" class="input" type="text" wire:model="announcementLink" maxlength="500" placeholder="/shop or https://… (optional)" @error('announcementLink') aria-invalid="true" @enderror>
                @error('announcementLink')<span class="err">{{ $message }}</span>@enderror
            </label>
            <div class="row">
                <div style="min-width:0"><p class="v">Show the bar</p><p class="help">Appears above the header</p></div>
                <label class="swl"><input type="checkbox" wire:model="announcementOn" aria-label="Show the bar"><span class="sw"></span></label>
            </div>
            <div style="display:flex;justify-content:flex-end"><button type="submit" class="btn btn-primary btn-sm" wire:loading.attr="disabled" wire:target="saveAnnouncement">Save announcement</button></div>
        </div>
    </form>

    @if ($tab !== 'announcement' && $banners->isNotEmpty())
    <p class="help">Best size: {{ $sizes[$tab] }}. @if ($tab === 'home_hero')When no slider banner is on, the homepage shows your headline instead.@endif</p>
    @endif

    @if ($editing)
        <div class="modal-bg" x-data x-on:keydown.escape.window="$wire.cancel()" wire:key="bn-modal">
            <form wire:submit="save" class="modal modal-lg" role="dialog" aria-modal="true" aria-labelledby="bn-modal-title">
                <div class="card-h"><span id="bn-modal-title">{{ $bannerId ? 'Edit banner' : 'Add banner' }}</span>
                    <button type="button" wire:click="cancel" class="icon-btn icon-btn-sm sp" aria-label="Close"><x-icon name="x" class="i" /></button>
                </div>
                <div class="card-b grid gap-4 sm:grid-cols-2">
                    <div class="field">
                        <label for="bn-place">Where</label>
                        <select id="bn-place" wire:model="placement" class="input">
                            @foreach (Banner::PLACEMENTS as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
                        </select>
                        @error('placement')<p class="err">{{ $message }}</p>@enderror
                    </div>
                    <div class="field">
                        <label for="bn-image">Image {{ $bannerId ? '(leave empty to keep)' : '' }}</label>
                        <input id="bn-image" type="file" wire:model="image" accept="image/jpeg,image/png,image/webp" class="text-sm">
                        <p wire:loading wire:target="image" class="help">Uploading…</p>
                        @error('image')<p class="err">{{ $message }}</p>@enderror
                    </div>
                    <div class="field"><label for="bn-title">Headline <span class="muted font-normal">(optional)</span></label><input id="bn-title" type="text" wire:model="title" class="input">@error('title')<p class="err">{{ $message }}</p>@enderror</div>
                    <div class="field"><label for="bn-sub">Sub-text <span class="muted font-normal">(optional)</span></label><input id="bn-sub" type="text" wire:model="subtitle" class="input">@error('subtitle')<p class="err">{{ $message }}</p>@enderror</div>
                    <div class="field"><label for="bn-btn">Button text <span class="muted font-normal">(optional)</span></label><input id="bn-btn" type="text" wire:model="buttonText" class="input" placeholder="Shop now">@error('buttonText')<p class="err">{{ $message }}</p>@enderror</div>
                    <div class="field">
                        <label for="bn-link">Link</label>
                        <input id="bn-link" type="text" wire:model="link" class="input" placeholder="/category/new-arrivals or https://…" @error('link') aria-invalid="true" @enderror>
                        @error('link')<p class="err">{{ $message }}</p>@enderror
                    </div>
                    <div class="field"><label for="bn-start">Show from <span class="muted font-normal">(optional)</span></label><input id="bn-start" type="datetime-local" wire:model="startsAt" class="input">@error('startsAt')<p class="err">{{ $message }}</p>@enderror</div>
                    <div class="field"><label for="bn-end">Show until <span class="muted font-normal">(optional)</span></label><input id="bn-end" type="datetime-local" wire:model="endsAt" class="input">@error('endsAt')<p class="err">{{ $message }}</p>@enderror</div>
                    <div class="field"><label for="bn-pos">Position</label><input id="bn-pos" type="number" min="0" max="999" wire:model="position" class="input">@error('position')<p class="err">{{ $message }}</p>@enderror</div>
                    <div class="row self-end" style="border: 0">
                        <span class="v">Show this banner</span>
                        <label class="swl"><input type="checkbox" wire:model="isActive" aria-label="Show this banner"><span class="sw"></span></label>
                    </div>
                </div>
                <div class="flex justify-end gap-2 px-5 py-4" style="border-top: 1px solid var(--line)">
                    <button type="button" wire:click="cancel" class="btn btn-ghost">Cancel</button>
                    <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="save,image">Save banner</button>
                </div>
            </form>
        </div>
    @endif
</div>
