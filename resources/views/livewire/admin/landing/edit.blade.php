@php
    // Block icons (lucide paths, 24×24).
    $img = '<rect x="3" y="3" width="18" height="18" rx="2"></rect><circle cx="9" cy="9" r="2"></circle><path d="m21 15-3.1-3.1a2 2 0 0 0-2.8 0L6 21"></path>';
    $doc = '<path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z"></path><path d="M14 2v4a2 2 0 0 0 2 2h4"></path><path d="M10 9H8M16 13H8M16 17H8"></path>';
    $icons = [
        'hero' => '<rect x="3" y="4" width="18" height="16" rx="2"></rect><path d="M7 9h6M7 13h4"></path><rect x="7" y="15.5" width="5" height="1.5" rx=".5"></rect>',
        'notice' => '<path d="m3 11 18-5v12L3 14v-3z"></path><path d="M11.6 16.8a3 3 0 1 1-5.8-1.6"></path>',
        'gallery' => $img,
        'before_after' => '<rect x="3" y="4" width="18" height="16" rx="2"></rect><path d="M12 4v16"></path>',
        'features' => '<path d="M20 6 9 17l-5-5"></path>',
        'video' => '<path d="m16 13 5.2 3.1a.5.5 0 0 0 .8-.4V8.3a.5.5 0 0 0-.8-.4L16 11"></path><rect x="2" y="6" width="14" height="12" rx="2"></rect>',
        'pricing' => '<path d="M12.59 2.59A2 2 0 0 0 11.17 2H4a2 2 0 0 0-2 2v7.17a2 2 0 0 0 .59 1.42l8.7 8.7a2.43 2.43 0 0 0 3.42 0l6.58-6.58a2.43 2.43 0 0 0 0-3.42Z"></path><circle cx="7.5" cy="7.5" r=".5"></circle>',
        'faq' => '<path d="M7.9 20A9 9 0 1 0 4 16.1L2 22Z"></path><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"></path><path d="M12 17h.01"></path>',
        'countdown' => '<circle cx="12" cy="12" r="9"></circle><path d="M12 7v5l3 2"></path>',
        'order_form' => '<circle cx="8" cy="21" r="1"></circle><circle cx="19" cy="21" r="1"></circle><path d="M2.05 2.05h2l2.66 12.42a2 2 0 0 0 2 1.58h9.78a2 2 0 0 0 1.95-1.57l1.65-7.43H5.12"></path>',
        'cta' => '<rect x="3" y="8" width="18" height="8" rx="4"></rect><path d="M9 12h6"></path>',
        'contact' => '<path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1 1 .4 1.9.7 2.8a2 2 0 0 1-.5 2.1L8.1 9.9a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.8.7a2 2 0 0 1 1.7 2Z"></path>',
        'reviews' => '<path d="M11.5 2.3a.5.5 0 0 1 .9 0l2.3 4.7a2 2 0 0 0 1.6 1.1l5.2.8a.5.5 0 0 1 .3.9l-3.8 3.7a2 2 0 0 0-.6 1.9l.9 5.2a.5.5 0 0 1-.8.6l-4.6-2.5a2 2 0 0 0-2 0l-4.6 2.5a.5.5 0 0 1-.8-.6l.9-5.2a2 2 0 0 0-.6-1.9L2.2 9.7a.5.5 0 0 1 .3-.9l5.2-.8a2 2 0 0 0 1.6-1.1z"></path>',
        'trust' => '<path d="M20 13c0 5-3.5 7.5-7.7 9a1 1 0 0 1-.7 0C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.2-2.7a1.2 1.2 0 0 1 1.6 0C14.5 3.8 17 5 19 5a1 1 0 0 1 1 1z"></path><path d="m9 12 2 2 4-4"></path>',
        'products' => '<path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"></path><path d="m3.3 7 8.7 5 8.7-5"></path><path d="M12 22V12"></path>',
        'rich_text' => $doc,
        'spacer' => '<path d="M5 12h14"></path><path d="m8 6 4-3 4 3M8 18l4 3 4-3"></path>',
    ];
    $eye = '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"></path><circle cx="12" cy="12" r="3"></circle>';
    $current = $openSection !== null ? ($sections[$openSection] ?? null) : null;
    $currentDef = $current ? ($types[$current['type']] ?? null) : null;
    $previewUrl = route('landing.show', ['landingPage' => $page->slug, 'preview' => 1]);
    $bg = $current['data']['design']['bg'] ?? 'none';
    $presets = [['#064e3b', '#10b981'], ['#b91c1c', '#f97316'], ['#0f172a', '#1f3c8c'], ['#9d174d', '#f472b6'], ['#fef3c7', '#fde68a'], ['#4c1d95', '#8b5cf6'], ['#111827', '#b45309'], ['#ecfdf5', '#d1fae5']];
    $productErrors = collect($errors->keys())->contains(fn ($k) => str_starts_with($k, 'products.'));
    $pageErrors = collect($errors->keys())->contains(fn ($k) => in_array($k, ['title', 'slug', 'seoTitle', 'seoDescription', 'couponCode', 'buttonText', 'startsAt', 'endsAt', 'pageBg', 'buttonColor'], true));
@endphp
<div style="display:flex;flex-direction:column;gap:20px" x-data="hsLandingBuilder(@js(route('admin.landing.live-preview', $page->id)))" x-on:dragend.window="endDrag()">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end"><div style="display:flex;flex-direction:column;gap:4px;min-width:0"><h1 class="h1" style="overflow-wrap:anywhere">Edit landing page: {{ $title ?: 'Untitled page' }}</h1></div><div style="display:flex;gap:12px;flex-wrap:wrap"><a href="{{ route('admin.landing.index') }}" wire:navigate class="btn btn-ghost">Cancel</a><a href="{{ $previewUrl }}" target="_blank" rel="noopener" class="btn btn-outline"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true">{!! $eye !!}</svg> Preview</a>@if ($status === 'active')<button type="submit" form="lp-form" class="btn btn-primary" wire:loading.attr="disabled" wire:target="save,publish,upload">Save changes</button>@else<button type="submit" form="lp-form" class="btn btn-ghost" wire:loading.attr="disabled" wire:target="save,publish,upload">Save draft</button><button type="button" wire:click="publish" class="btn btn-primary" wire:loading.attr="disabled" wire:target="save,publish,upload">Save and publish</button>@endif</div></div>
    <nav class="crumb" aria-label="Breadcrumb"><a href="{{ route('admin.landing.index') }}" wire:navigate>Landing pages</a><svg class="i i-sm" width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path d="m9 6 6 6-6 6"></path></svg><b>{{ $page->title }}</b></nav>

    @if ($page->usesOwnDesign())
        <div class="banner-note" role="note" data-own-design style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px"><span><b>This page uses your own design.</b> Visitors see that design, not the blocks here. Products, offer prices and page settings on this screen still apply.</span><a href="{{ route('admin.landing.design', $page->id) }}" wire:navigate class="btn btn-outline btn-sm">Open the design</a></div>
    @endif
    @error('upload')<div class="banner-note bad" role="alert">{{ $message }}</div>@enderror
    @if ($errors->any())<div class="banner-note bad" role="alert">Please fix the highlighted fields. Blocks with a problem are marked in red.</div>@endif
    @if ($products === [])
        <div class="banner-note" role="note" style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px"><span><b>Connect a product</b> and the page is ready: its photos and prices fill the page.</span><button type="button" class="btn btn-primary btn-sm" wire:click="$set('tab', 'products')">Connect a product</button></div>
    @endif

    <form id="lp-form" wire:submit="save" class="lpb">
        {{-- Left: the page's blocks (drag to reorder) and the blocks to add (drag in or tap) --}}
        <div class="lpb-side">
            <section class="card">
                <div class="card-h">Page blocks<span class="sp help">{{ count($sections) }} / 30</span></div>
                <div style="padding:12px 16px 16px;display:flex;flex-direction:column;gap:8px"
                     x-data="hsSortable('sortSection')"
                     x-on:dragover="over($event)" x-on:drop="dropBlock($event)" :class="dragType && 'lpb-dropping'">
                    @forelse ($sections as $i => $section)
                        @php $def = $types[$section['type']] ?? null; $label = $def['label'] ?? $section['type']; $hasError = collect($errors->keys())->contains(fn ($k) => str_starts_with($k, "sections.$i.")); @endphp
                        <div class="lpb-row sort-row {{ $openSection === $i ? 'on' : '' }} {{ $hasError ? 'bad' : '' }} {{ $section['is_visible'] ? '' : 'is-off' }}" data-sort-row wire:key="sec-{{ $i }}-{{ $section['id'] ?? 'new' }}-{{ $section['type'] }}"
                             :class="{ 'drop-before': dragType && dropAt === {{ $i }}, 'drop-after': dragType && dropAt === {{ count($sections) }} && {{ $i }} === {{ count($sections) - 1 }} }">
                            <button type="button" class="icon-btn icon-btn-sm sort-handle" aria-label="Drag to move {{ $label }}" title="Drag to move"
                                    @pointerdown="start($event, {{ $i }})" @pointermove="move($event)" @pointerup="drop()" @pointercancel="cancel()"><x-admin.lucide name="grip" /></button>
                            <button type="button" wire:click="selectSection({{ $i }})" aria-current="{{ $openSection === $i ? 'true' : 'false' }}" class="lpb-pick">
                                <svg class="i i-sm" width="16" height="16" viewBox="0 0 24 24" aria-hidden="true">{!! $icons[$section['type']] ?? $doc !!}</svg>
                                <span class="v">{{ $label }}</span>
                                @if ($hasError)<span class="bad" aria-label="has errors">•</span>@endif
                            </button>
                            <span class="lpb-row-tools">
                                <button type="button" class="icon-btn icon-btn-sm" wire:click="moveSection({{ $i }}, -1)" @disabled($i === 0) aria-label="Move {{ $label }} up"><x-icon name="chevron-up" class="i-sm" /></button>
                                <button type="button" class="icon-btn icon-btn-sm" wire:click="moveSection({{ $i }}, 1)" @disabled($i === count($sections) - 1) aria-label="Move {{ $label }} down"><x-icon name="chevron-down" class="i-sm" /></button>
                            </span>
                            <label class="swl" title="Show on the page"><input type="checkbox" wire:model.live="sections.{{ $i }}.is_visible" aria-label="Show {{ $label }}"><span class="sw"></span></label>
                        </div>
                    @empty
                        <p class="help" style="padding:16px;border:1px dashed var(--line);border-radius:8px;text-align:center">No blocks yet. Drag one here from “Add blocks”, or tap it.</p>
                    @endforelse
                    <p class="help" x-show="dragType" style="display:none;text-align:center">Drop it where it should go.</p>
                </div>
            </section>

            <section class="card">
                <div class="card-h">Add blocks</div>
                <div style="padding:12px 16px 16px;display:flex;flex-direction:column;gap:14px">
                    <p class="help"><span class="lpb-desk">Drag a block into “Page blocks” or onto the preview. </span>Tap a block to add it after the chosen one.</p>
                    @foreach ($groups as $group => $keys)
                        <div>
                            <p class="k" style="margin-bottom:8px">{{ \App\Domain\Landing\SectionTypes::GROUPS[$group] }}</p>
                            <div class="lpb-palette">
                                @foreach ($keys as $key)
                                    <button type="button" class="lpb-tile" draggable="true" x-on:dragstart="pick($event, '{{ $key }}')" wire:click="insertSection('{{ $key }}')" title="{{ $types[$key]['description'] }}" @disabled(count($sections) >= 30)>
                                        <svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true">{!! $icons[$key] ?? $doc !!}</svg>
                                        <span>{{ $types[$key]['label'] }}</span>
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>
        </div>

        {{-- Middle: the chosen block, the products, the page settings --}}
        <div class="lpb-main">
            <div class="tabs" role="tablist" aria-label="Edit">
                <button type="button" role="tab" class="tab" aria-selected="{{ $tab === 'block' ? 'true' : 'false' }}" wire:click="$set('tab', 'block')">Block{{ $currentDef ? ': '.$currentDef['label'] : '' }}</button>
                <button type="button" role="tab" class="tab" aria-selected="{{ $tab === 'products' ? 'true' : 'false' }}" wire:click="$set('tab', 'products')">Products ({{ count($products) }}) @if ($productErrors)<span class="bad">•</span>@endif</button>
                <button type="button" role="tab" class="tab" aria-selected="{{ $tab === 'page' ? 'true' : 'false' }}" wire:click="$set('tab', 'page')">Page settings @if ($pageErrors)<span class="bad">•</span>@endif</button>
            </div>

            @if ($tab === 'block')
            <section class="card">
                @if ($current && $currentDef)
                    <div class="card-h">{{ $currentDef['label'] }}<span class="sp" style="display:flex;align-items:center;gap:6px">@unless ($current['is_visible'])<span class="chip c-draft">Hidden</span>@endunless<button type="button" wire:click="duplicateSection({{ $openSection }})" class="btn btn-ghost btn-sm"><x-icon name="copy" class="i-sm" /> Copy</button><button type="button" wire:click="removeSection({{ $openSection }})" wire:confirm="Remove this block?" class="btn btn-ghost btn-sm" style="color:var(--bad)"><x-icon name="trash" class="i-sm" /> Remove</button></span></div>
                    <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
                        <div class="seg-tabs" role="tablist" aria-label="Block">
                            <button type="button" role="tab" aria-selected="{{ $panel === 'content' ? 'true' : 'false' }}" wire:click="$set('panel', 'content')">Content</button>
                            <button type="button" role="tab" aria-selected="{{ $panel === 'design' ? 'true' : 'false' }}" wire:click="$set('panel', 'design')">Design @if (collect($errors->keys())->contains(fn ($k) => str_starts_with($k, "sections.$openSection.data.design.")))<span class="bad">•</span>@endif</button>
                        </div>
                        @if ($panel === 'content')
                            <p class="help">{{ $currentDef['description'] }}</p>
                            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px" wire:key="sec-form-{{ $openSection }}-{{ $current['type'] }}">
                                @foreach ($currentDef['fields'] as $name => $field)
                                    @continue($current['type'] === 'video' && (($name === 'youtube_url' && ($current['data']['source'] ?? 'link') === 'upload') || ($name === 'video_file' && ($current['data']['source'] ?? 'link') !== 'upload')))
                                    @if ($field['type'] === 'list')
                                        <fieldset style="grid-column:1/-1;display:flex;flex-direction:column;gap:12px">
                                            <legend class="label" style="margin-bottom:8px">{{ $field['label'] }}</legend>
                                            @foreach ($current['data'][$name] ?? [] as $j => $item)
                                                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px;padding:12px;border:1px solid var(--line);border-radius:8px;background:var(--surface-2)" wire:key="sec-{{ $openSection }}-{{ $name }}-{{ $j }}">
                                                    @foreach ($field['fields'] as $sub => $subField)
                                                        @include('livewire.admin.landing.partials.field', ['field' => $subField, 'path' => "sections.$openSection.data.$name.$j.$sub", 'value' => $item[$sub] ?? null])
                                                    @endforeach
                                                    <div style="grid-column:1/-1"><button type="button" wire:click="removeListItem({{ $openSection }}, '{{ $name }}', {{ $j }})" class="btn btn-ghost btn-sm" style="color:var(--bad)"><x-icon name="trash" class="i-sm" /> Remove</button></div>
                                                </div>
                                            @endforeach
                                            @if (count($current['data'][$name] ?? []) < ($field['max_items'] ?? 20))
                                                <div><button type="button" wire:click="addListItem({{ $openSection }}, '{{ $name }}')" class="btn btn-outline btn-sm"><x-icon name="plus" class="i-sm" /> Add</button></div>
                                            @endif
                                        </fieldset>
                                    @else
                                        @include('livewire.admin.landing.partials.field', ['field' => $field, 'path' => "sections.$openSection.data.$name", 'value' => $current['data'][$name] ?? null])
                                    @endif
                                @endforeach
                            </div>
                        @else
                            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:16px" wire:key="sec-design-{{ $openSection }}">
                                @php $base = "sections.$openSection.data.design"; $d = $current['data']['design'] ?? []; @endphp
                                @include('livewire.admin.landing.partials.field', ['field' => $design['bg'], 'path' => "$base.bg", 'value' => $bg])
                                @if (in_array($bg, ['color', 'gradient'], true))
                                    @include('livewire.admin.landing.partials.field', ['field' => $design['bg_color'], 'path' => "$base.bg_color", 'value' => $d['bg_color'] ?? ''])
                                @endif
                                @if ($bg === 'gradient')
                                    @include('livewire.admin.landing.partials.field', ['field' => $design['bg_color2'], 'path' => "$base.bg_color2", 'value' => $d['bg_color2'] ?? ''])
                                    @include('livewire.admin.landing.partials.field', ['field' => $design['bg_angle'], 'path' => "$base.bg_angle", 'value' => $d['bg_angle'] ?? ''])
                                    <div class="field" style="grid-column:1/-1">
                                        <span class="label" style="font-size:13px;font-weight:500">Ready gradients</span>
                                        <div style="display:flex;flex-wrap:wrap;gap:8px">
                                            @foreach ($presets as [$c1, $c2])
                                                <button type="button" class="lpb-swatch" style="background:linear-gradient(135deg,{{ $c1 }},{{ $c2 }})" aria-label="Gradient {{ $c1 }} to {{ $c2 }}"
                                                        x-on:click="$wire.$set('{{ $base }}.bg_color', '{{ $c1 }}', false); $wire.$set('{{ $base }}.bg_color2', '{{ $c2 }}')"></button>
                                            @endforeach
                                        </div>
                                    </div>
                                @endif
                                @if ($bg === 'image')
                                    @include('livewire.admin.landing.partials.field', ['field' => $design['bg_image'], 'path' => "$base.bg_image", 'value' => $d['bg_image'] ?? ''])
                                    @include('livewire.admin.landing.partials.field', ['field' => $design['overlay'], 'path' => "$base.overlay", 'value' => $d['overlay'] ?? ''])
                                @endif
                                @foreach (['text', 'text_color', 'heading_color', 'font', 'heading_size', 'text_size', 'align', 'animate', 'spacing', 'show_on'] as $name)
                                    @continue($name === 'text_color' && ($d['text'] ?? 'auto') !== 'custom')
                                    @include('livewire.admin.landing.partials.field', ['field' => $design[$name], 'path' => "$base.$name", 'value' => $d[$name] ?? ''])
                                @endforeach
                            </div>
                        @endif
                    </div>
                @else
                    <div class="card-h">Block</div>
                    <div class="empty"><x-icon name="document" class="i-lg" /><p>Choose a block on the left, or click it in the preview.</p></div>
                @endif
            </section>
            @endif

            @if ($tab === 'products')
            <section class="card">
                <div class="card-h">Products sold here</div>
                <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
                    <p class="help">Customers pick quantities of these products in the order form. Their photos and prices fill the page. An offer price applies only to orders from this page, while it is live.</p>
                    @foreach ($products as $i => $row)
                        @php $vs = $variants[(int) $row['product_id']] ?? collect(); @endphp
                        <div wire:key="lpp-{{ $i }}" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px;padding:14px;border:1px solid var(--line);border-radius:8px;background:var(--surface-2)">
                            <label class="field">
                                <span>Product</span>
                                <select id="lpp-p-{{ $i }}" wire:model.live="products.{{ $i }}.product_id" class="input" @error('products.'.$i.'.product_id') aria-invalid="true" @enderror>
                                    <option value="">Choose product…</option>
                                    @foreach ($catalog as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach
                                </select>
                                @error('products.'.$i.'.product_id')<span class="err">{{ $message }}</span>@enderror
                            </label>
                            <label class="field">
                                <span>Variation</span>
                                <select id="lpp-v-{{ $i }}" wire:model.live="products.{{ $i }}.variant_id" class="input" @disabled($vs->isEmpty())>
                                    <option value="">{{ $vs->isEmpty() ? '—' : 'Choose variation…' }}</option>
                                    @foreach ($vs as $v)<option value="{{ $v->id }}">{{ $v->title }}</option>@endforeach
                                </select>
                                @error('products.'.$i.'.variant_id')<span class="err">{{ $message }}</span>@enderror
                            </label>
                            <label class="field">
                                <span>Offer price ({{ \App\Domain\Support\Money::symbol() }})</span>
                                <input id="lpp-o-{{ $i }}" type="text" inputmode="decimal" wire:model.live.debounce.600ms="products.{{ $i }}.offer_price" placeholder="Normal price" class="input">
                                @error('products.'.$i.'.offer_price')<span class="err">{{ $message }}</span>@enderror
                            </label>
                            <label class="field">
                                <span>Qty</span>
                                <input id="lpp-q-{{ $i }}" type="number" min="0" max="50" wire:model.live.debounce.600ms="products.{{ $i }}.default_quantity" title="Starting quantity in the form" class="input">
                            </label>
                            <div style="grid-column:1/-1">
                                <label for="lpp-l-{{ $i }}" class="sr-only">Label</label>
                                <input id="lpp-l-{{ $i }}" type="text" wire:model.live.debounce.600ms="products.{{ $i }}.label" placeholder="Optional label, e.g. “Best value — family pack”" class="input input-sm">
                            </div>
                            <div style="grid-column:1/-1;display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:8px">
                                <label style="display:flex;align-items:center;gap:8px;font-size:13px"><input type="checkbox" wire:model.live="products.{{ $i }}.is_preselected" class="cb"> Selected when the page opens</label>
                                <button type="button" wire:click="removeProduct({{ $i }})" class="btn btn-ghost btn-sm" style="color:var(--bad)"><x-icon name="trash" class="i-sm" /> Remove</button>
                            </div>
                        </div>
                    @endforeach
                    @if (count($products) < 20)
                        <div><button type="button" wire:click="addProduct" class="btn btn-outline btn-sm"><x-icon name="plus" class="i-sm" /> Add product</button></div>
                    @endif
                </div>
            </section>
            @endif

            @if ($tab === 'page')
            <section class="card">
                <div class="card-h">Page settings</div>
                <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
                    <label class="field">
                        <span>Page link (slug)</span>
                        <input id="slug" class="input" type="text" wire:model="slug" @error('slug') aria-invalid="true" @enderror>
                        <span class="help" style="overflow-wrap:anywhere">{{ url('/landing/'.($slug ?: '…')) }}</span>
                        @error('slug')<span class="err">{{ $message }}</span>@enderror
                    </label>
                    <div class="row">
                        <div style="min-width:0"><p class="v">Published</p><p class="help">{{ $status === 'archived' ? 'Archived: hidden from visitors' : 'Visitors can open the page' }}</p></div>
                        <label class="swl"><input type="checkbox" @checked($status === 'active') x-on:change="$wire.set('status', $event.target.checked ? 'active' : 'draft')" aria-label="Published"><span class="sw"></span></label>
                    </div>
                    <label class="field">
                        <span>Tracking</span>
                        <select id="tracking" class="input" wire:model="tracking">
                            <option value="shop">Use shop pixels</option>
                            <option value="off">No tracking on this page</option>
                        </select>
                        <span class="help">“No tracking” loads no pixels here and sends no Purchase event for orders from this page.</span>
                        @error('tracking')<span class="err">{{ $message }}</span>@enderror
                    </label>

                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px;padding-top:16px;border-top:1px solid var(--line)">
                        <label class="field">
                            <span>Page title</span>
                            <input id="title" type="text" wire:model.live.debounce.600ms="title" class="input" @error('title') aria-invalid="true" @enderror>
                            @error('title')<span class="err">{{ $message }}</span>@enderror
                        </label>
                        <label class="field">
                            <span>Order button text</span>
                            <input id="buttonText" type="text" wire:model.live.debounce.600ms="buttonText" placeholder="অর্ডার করুন" class="input">
                            @error('buttonText')<span class="err">{{ $message }}</span>@enderror
                        </label>
                        @include('livewire.admin.landing.partials.field', ['field' => ['type' => 'color', 'label' => 'Button colour'], 'path' => 'buttonColor', 'value' => $buttonColor])
                        @include('livewire.admin.landing.partials.field', ['field' => ['type' => 'color', 'label' => 'Page background colour'], 'path' => 'pageBg', 'value' => $pageBg])
                        @include('livewire.admin.landing.partials.field', ['field' => ['type' => 'color', 'label' => 'Top bar colour (logo and phone)', 'help' => 'Leave empty to use your shop colour.'], 'path' => 'headerBg', 'value' => $headerBg])
                        <label class="opt" style="align-self:end">
                            <input type="checkbox" class="cb" wire:model.live="showHeader">
                            <span><span class="v block">Show the top bar</span><span class="help block">The strip with your logo and phone number. Switch off for a page that starts with your own banner.</span></span>
                        </label>
                        <div style="grid-column:1/-1;display:flex;gap:8px;flex-wrap:wrap">
                            @if ($buttonColor !== '')<button type="button" class="btn btn-ghost btn-sm" wire:click="$set('buttonColor', '')">Use the shop’s button colour</button>@endif
                            @if ($pageBg !== '')<button type="button" class="btn btn-ghost btn-sm" wire:click="$set('pageBg', '')">White page background</button>@endif
                            @if ($headerBg !== '')<button type="button" class="btn btn-ghost btn-sm" wire:click="$set('headerBg', '')">Shop colour for the top bar</button>@endif
                        </div>
                        <label class="field">
                            <span>Status</span>
                            <select id="status" wire:model.live="status" class="input">
                                <option value="draft">Draft (only staff can preview)</option>
                                <option value="active">Published (visitors can open it)</option>
                                <option value="archived">Archived</option>
                            </select>
                        </label>
                        <label class="field">
                            <span>Auto-apply coupon <span class="muted">(optional)</span></span>
                            <input id="couponCode" type="text" wire:model="couponCode" class="input" style="font-family:var(--mono, monospace);text-transform:uppercase" placeholder="e.g. FB50" @error('couponCode') aria-invalid="true" @enderror>
                            @error('couponCode')<span class="err">{{ $message }}</span>@enderror
                        </label>
                        <label class="field">
                            <span>Starts <span class="muted">(optional)</span></span>
                            <input id="startsAt" type="datetime-local" wire:model="startsAt" class="input">
                            @error('startsAt')<span class="err">{{ $message }}</span>@enderror
                        </label>
                        <label class="field">
                            <span>Ends <span class="muted">(optional)</span></span>
                            <input id="endsAt" type="datetime-local" wire:model="endsAt" class="input" @error('endsAt') aria-invalid="true" @enderror>
                            <span class="help">After this, offer prices stop and the page closes.</span>
                            @error('endsAt')<span class="err">{{ $message }}</span>@enderror
                        </label>
                    </div>
                    <div class="row">
                        <div style="min-width:0"><p class="v">Free delivery</p><p class="help">Orders from this page pay no delivery charge.</p></div>
                        <label class="swl"><input type="checkbox" wire:model.live="freeDelivery" aria-label="Free delivery for orders from this page"><span class="sw"></span></label>
                    </div>
                    <div class="field">
                        <label for="lpPreorder">Pre-order page</label>
                        <select id="lpPreorder" wire:model.live="preorderMode" class="input">
                            <option value="off">Off (normal order form)</option>
                            <option value="waitlist">Coming soon: visitors join the waitlist</option>
                            <option value="preorder">Pre-order: visitors order now and pay an advance</option>
                        </select>
                        @if ($preorderMode === 'preorder')
                            <select wire:model="preorderAdvancePercent" class="input" style="margin-top:8px" aria-label="Advance to pay">
                                @foreach (\App\Domain\Catalog\Models\Product::ADVANCE_CHOICES as $percent)
                                    <option value="{{ $percent }}">Advance {{ $percent }}%{{ $percent === 100 ? ' (full payment)' : ' (rest on delivery)' }}</option>
                                @endforeach
                            </select>
                            <p class="help">Orders from this page can be taken even with no stock. The waitlist of this page gets an SMS when you save.</p>
                        @elseif ($preorderMode === 'waitlist')
                            <p class="help">The order form becomes a waitlist form. Switch to “Pre-order” later and everyone on the list gets an SMS.</p>
                        @endif
                    </div>
                    <details style="border:1px solid var(--line);border-radius:8px;padding:14px">
                        <summary class="v" style="cursor:pointer">Search and sharing (SEO)</summary>
                        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px;margin-top:12px">
                            <label class="field">
                                <span>Share title</span>
                                <input id="seoTitle" type="text" wire:model="seoTitle" class="input" maxlength="160">
                                @error('seoTitle')<span class="err">{{ $message }}</span>@enderror
                            </label>
                            <label class="field">
                                <span>Share description</span>
                                <input id="seoDescription" type="text" wire:model="seoDescription" class="input" maxlength="320">
                                @error('seoDescription')<span class="err">{{ $message }}</span>@enderror
                            </label>
                        </div>
                    </details>
                </div>
            </section>
            @endif
        </div>

        {{-- Right: the live preview of the real page, unsaved edits included --}}
        <div class="lpb-preview" id="lp-preview">
            <section class="card" style="position:relative">
                <div class="card-h">Live preview
                    <span class="sp" style="display:flex;align-items:center;gap:6px">
                        <span class="seg-tabs seg-sm" role="group" aria-label="Preview size">
                            <button type="button" :aria-pressed="device === 'phone'" x-on:click="setDevice('phone')" title="Phone"><x-icon name="mobile" class="i-sm" /></button>
                            <button type="button" :aria-pressed="device === 'computer'" x-on:click="setDevice('computer')" title="Computer"><x-icon name="desktop" class="i-sm" /></button>
                        </span>
                        <a href="{{ $previewUrl }}" target="_blank" rel="noopener" class="icon-btn icon-btn-sm" aria-label="Open the saved page in a new tab" title="Open the saved page"><x-icon name="external" class="i-sm" /></a>
                    </span>
                </div>
                <div class="lpb-frame-box" x-ref="frameBox" wire:ignore>
                    <iframe x-ref="frame" src="{{ route('admin.landing.live-preview', $page->id) }}" title="Live preview of the landing page" x-on:load="loaded()"
                            :style="`width:${frameWidth()}px;height:${frameH}px;transform:scale(${scale})`"></iframe>
                    <div class="lpb-drop-overlay" x-show="dragType" style="display:none" x-on:dragover.prevent x-on:drop="dropBlock($event, null)">Drop to add it after the chosen block</div>
                </div>
                <p class="help" style="padding:10px 16px">Shows your changes before you save. Click a block to edit it.</p>
            </section>
        </div>
    </form>
    <a href="#lp-preview" class="btn btn-primary lpb-jump"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true">{!! $eye !!}</svg> Preview</a>
</div>
