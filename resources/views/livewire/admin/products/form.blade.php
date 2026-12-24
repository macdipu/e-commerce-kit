@php
    use App\Domain\Catalog\Models\Product;
    use App\Domain\Support\Money;
    use App\Livewire\Admin\Products\Form as ProductForm;
    $title = $productId ? 'Edit product' : 'Add product';
    $sections = array_filter([
        'info' => 'Product information',
        'details' => $detailFields->isNotEmpty() ? 'Specifications' : null,
        'media' => 'Photos & video',
        'price' => 'Pricing & stock',
        'variants' => $type === 'bundle' ? null : 'Variations',
        'bundle' => $type === 'bundle' ? 'Products in the bundle' : null,
        'ship' => 'Delivery charge',
        'preorder' => 'Pre-order',
        'together' => 'Bought together',
        'seo' => 'Search engine (SEO)',
    ]);
    $byId = $categories->keyBy('id');
    $mains = $categories->whereNull('parent_id');
    $subs = $pick['main'] ? $categories->where('parent_id', $pick['main']) : collect();
    $chosenCategories = collect([$pick['main'], $pick['sub']])->filter()->map(fn ($id) => $byId[$id]->name ?? null)->filter()->implode(' · ');
    $previewImage = $images[0]['url'] ?? null;
    if (! $previewImage && isset($uploads[0]) && $uploads[0]->isPreviewable() && ! $errors->has('uploads.0')) {
        $previewImage = $uploads[0]->temporaryUrl();
    }
    $zoneHint = $zones->take(3)->map(fn ($z) => $z->name.' '.Money::format($z->charge))->implode(', ');
    [$primaryAction, $primaryLabel] = match (true) {
        $status === 'archived' => ['save', 'Save (archived)'],
        $savedStatus === 'active' => ['save', 'Save changes'],
        default => ['publish', 'Publish product'],
    };
    $sr = 'position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)';
    $chev = '<svg class="i i-sm" width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path d="m9 6 6 6-6 6"></path></svg>';
    $xIcon = '<svg class="i i-sm" width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"></path></svg>';
@endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <nav class="crumb" aria-label="Breadcrumb"><a href="{{ route('admin.dashboard') }}" wire:navigate>Home</a>{!! $chev !!}<a href="{{ route('admin.products.index') }}" wire:navigate>Products</a>{!! $chev !!}<b>{{ $title }}</b></nav>
    {{-- Sticky head (owner, 2026-12-15): one slim row — title, completion and the Save buttons stay under the top bar while the cards scroll. --}}
    <div data-page-head class="sticky-head">
        <div style="display:flex;flex-wrap:wrap;gap:8px 16px;align-items:center;justify-content:space-between">
            <h1 class="h1">{{ $title }}</h1>
            <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-left:auto;min-width:0">
                <span style="display:inline-flex;align-items:center;gap:8px;min-width:0" @if ($completion['missing']) title="Still missing: {{ implode(', ', $completion['missing']) }}" @endif>
                    <span class="sub hide-phone">Completion</span><span class="chip {{ $completion['percent'] === 100 ? 'c-delivered' : 'c-confirmed' }}">{{ $completion['percent'] }}%</span>
                    @if ($completion['missing'])<span class="help hide-phone" style="max-width:220px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">Missing: {{ implode(', ', $completion['missing']) }}</span>@endif
                </span>
                <button type="button" wire:click="saveDraft" class="btn btn-ghost" style="color:var(--good-ink)" wire:loading.attr="disabled" wire:target="save,saveDraft,publish,uploads">Save as draft</button>
                <a href="{{ route('admin.products.index') }}" wire:navigate class="btn btn-outline hide-phone">Cancel</a>
                <button type="button" wire:click="{{ $primaryAction }}" class="btn btn-primary" wire:loading.attr="disabled" wire:target="save,saveDraft,publish,uploads">
                    <span wire:loading.remove wire:target="save,saveDraft,publish">{{ $primaryLabel }}</span>
                    <span wire:loading wire:target="save,saveDraft,publish">Saving…</span>
                </button>
            </div>
        </div>
    </div>

    @error('general')<div class="banner-note bad" role="alert">{{ $message }}</div>@enderror
    @if ($errors->any() && ! $errors->has('general'))
        <div class="banner-note bad" role="alert"><x-icon name="warning" class="i" /> Please fix the highlighted fields below.</div>
    @endif

    <form wire:submit="save" style="display:flex;flex-direction:column;gap:20px">
        {{-- Quick navigation (left) and preview (right) stay in place beside the cards when there is room (.sticky-col). --}}
        <div class="sticky-cols" style="display:flex;flex-wrap:wrap;gap:20px;align-items:flex-start">
            <nav class="card sticky-col at-800" style="flex:0 1 240px;min-width:200px" aria-label="Sections" x-data="{ on: 'info' }">
                <div class="card-h">Quick navigation</div>
                <div style="display:flex;flex-direction:column;padding:8px">
                    @foreach ($sections as $id => $label)
                        <a href="#{{ $id }}" class="nav-i" x-bind:class="on === '{{ $id }}' && 'on'" x-on:click="on = '{{ $id }}'">{{ $label }}</a>
                    @endforeach
                </div>
            </nav>

            <div style="flex:1 1 520px;min-width:0;display:flex;flex-direction:column;gap:20px">
                {{-- Product information --}}
                <section id="info" class="card" style="scroll-margin-top:calc(var(--hs-topbar-h, 0px) + var(--hs-head-h, 0px) + 16px)"><div class="card-h">Product information</div>
                    <div style="padding:20px;display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">
                        <label class="field"><span>Product title</span><input id="name" class="input" type="text" wire:model="name" placeholder="e.g. Cotton panjabi, Navy" @error('name') aria-invalid="true" @enderror>@error('name')<span class="err">{{ $message }}</span>@enderror</label>
                        <label class="field"><span>Brand</span><input id="brand" class="input" type="text" wire:model="brand" placeholder="Optional" maxlength="80" @error('brand') aria-invalid="true" @enderror>@error('brand')<span class="err">{{ $message }}</span>@enderror</label>
                        <label class="field"><span>Category</span>
                            <select class="input" wire:change="pickCategory($event.target.value)" @error('categoryIds') aria-invalid="true" @enderror>
                                <option value="">Choose a category</option>
                                @foreach ($mains as $c)<option value="{{ $c->id }}" @selected($pick['main'] === $c->id)>{{ $c->name }}</option>@endforeach
                            </select>
                            @if ($categories->isEmpty())<span class="help">No categories yet. <a href="{{ route('admin.categories.index') }}" class="link">Create one</a>.</span>@endif
                            @error('categoryIds')<span class="err">{{ $message }}</span>@enderror
                        </label>
                        <label class="field"><span>Sub category</span>
                            <select class="input" wire:change="pickSubCategory($event.target.value)" @disabled($subs->isEmpty())>
                                <option value="">{{ $subs->isEmpty() ? 'None' : 'Choose a sub category' }}</option>
                                @foreach ($subs as $c)<option value="{{ $c->id }}" @selected($pick['sub'] === $c->id)>{{ $c->name }}</option>@endforeach
                            </select>
                        </label>
                        @if ($pick['extra'])
                            <div class="field" style="grid-column:1/-1"><span>Also listed in</span>
                                <div style="display:flex;gap:8px;flex-wrap:wrap">
                                    @foreach ($pick['extra'] as $extraId)
                                        <span class="tag">{{ $byId[$extraId]->name ?? '' }} <button type="button" wire:click="removeCategory({{ $extraId }})" aria-label="Stop listing in {{ $byId[$extraId]->name ?? '' }}" class="muted">{!! $xIcon !!}</button></span>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                        <div class="field" style="grid-column:1/-1"><span id="desc-label">Description</span>
                            <x-rich-editor wire:model="description" id="description" aria-labelledby="desc-label" />
                            @error('description')<p class="err">{{ $message }}</p>@enderror
                        </div>
                        <div class="field" style="grid-column:1/-1"
                            x-data="{
                                list: [], typed: '',
                                init() { this.list = String($wire.tags || '').split(',').map(t => t.trim()).filter(Boolean); },
                                sync() { $wire.tags = this.list.join(', '); },
                                add() {
                                    this.typed.split(',').map(t => t.trim()).filter(Boolean).forEach(t => {
                                        if (this.list.length < {{ ProductForm::MAX_TAGS }} && ! this.list.some(x => x.toLowerCase() === t.toLowerCase())) this.list.push(t.slice(0, 60));
                                    });
                                    this.typed = ''; this.sync();
                                },
                                remove(i) { this.list.splice(i, 1); this.sync(); },
                            }">
                            <label for="tag-input">Tags <span class="help">(up to {{ ProductForm::MAX_TAGS }})</span></label>
                            <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center" wire:ignore>
                                <template x-for="(t, i) in list" x-bind:key="t">
                                    <span class="tag"><span x-text="t"></span> <button type="button" x-on:click="remove(i)" x-bind:aria-label="'Remove tag ' + t" class="muted">{!! $xIcon !!}</button></span>
                                </template>
                                <input id="tag-input" type="text" x-model="typed" x-on:keydown.enter.prevent="add()" x-on:keydown.comma.prevent="add()" x-on:blur="add()"
                                    x-bind:disabled="list.length >= {{ ProductForm::MAX_TAGS }}" class="input input-sm" style="width:14rem;max-width:100%" placeholder="Type a tag, press Enter">
                            </div>
                            @error('tags')<p class="err">{{ $message }}</p>@enderror
                        </div>
                        {{-- Extras the design does not draw --}}
                        <label class="field"><span>Product type</span>
                            <select id="type" wire:model.live="type" class="input" @disabled($productId && $type === 'variable' && count($variants) > 0)>
                                @foreach ($types as $t)<option value="{{ $t->value }}">{{ $t->label() }}</option>@endforeach
                            </select>
                        </label>
                        <label class="field" style="grid-column:1/-1"><span>Short description <span class="help">(shown near the price)</span></span>
                            <textarea id="shortDescription" rows="2" wire:model="shortDescription" maxlength="500" class="input"></textarea>
                            @error('shortDescription')<span class="err">{{ $message }}</span>@enderror
                        </label>
                    </div></section>

                {{-- Specifications the owner defined (Admin → Specifications) --}}
                @if ($detailFields->isNotEmpty())
                    <section id="details" class="card" style="scroll-margin-top:calc(var(--hs-topbar-h, 0px) + var(--hs-head-h, 0px) + 16px)"><div class="card-h">Specifications @can(\App\Domain\Access\Permission::ManageCategories->value)<a href="{{ route('admin.details.index') }}" wire:navigate class="link sp" style="font-size:13px;font-weight:500">Change the list</a>@endcan</div>
                        <div style="padding:20px;display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">
                            @foreach ($detailFields as $d)
                                @php
                                    $key = 'details.'.$d->id;
                                    $title = $d->name.($d->unit ? ' ('.$d->unit.')' : '').($d->required ? ' *' : '');
                                    $hint = $d->hint ? '<span class="help">'.e($d->hint).'</span>' : '';
                                @endphp
                                @if ($d->kind->value === 'table')
                                    @php $own = is_array($details[$d->id] ?? null) ? $details[$d->id] : null; $shown = $own ?? $d->standard_table; @endphp
                                    <div class="field" style="grid-column:1/-1" wire:key="detail-{{ $d->id }}">
                                        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap"><span class="v">{{ $title }}</span>
                                            @if ($d->near_sizes)<span class="chip c-info">Size chart button</span>@endif
                                            <span class="sp" style="margin-left:auto">
                                                @if ($own && \App\Domain\Catalog\Models\ProductDetail::tableFilledIn($d->standard_table))
                                                    <button type="button" class="btn btn-ghost btn-xs" wire:click="tableStandard({{ $d->id }})">Use the standard table</button>
                                                @elseif (! $own)
                                                    <button type="button" class="btn btn-outline btn-xs" wire:click="tableOwn({{ $d->id }})">Change for this product</button>
                                                @endif
                                            </span>
                                        </div>
                                        {!! $hint !!}
                                        <p class="help">{{ $own ? 'This product’s own table.' : 'The standard table, the same on every product in its categories.' }}</p>
                                        @if ($shown)
                                            <div class="scroll-x" style="border:1px solid var(--line);border-radius:8px"><table class="tbl">
                                                <thead><tr>@foreach ($shown['columns'] as $column)<th style="padding:8px">{{ $column }}</th>@endforeach @if ($own)<th style="width:40px"><span class="sr-only">Remove</span></th>@endif</tr></thead>
                                                <tbody>
                                                    @foreach ($shown['rows'] as $r => $row)
                                                        <tr wire:key="dt-{{ $d->id }}-{{ $r }}-{{ count($shown['rows']) }}">
                                                            @foreach ($shown['columns'] as $c => $column)
                                                                <td style="padding:6px 8px">@if ($own)<input type="text" class="input input-sm" style="min-width:80px" wire:model="{{ $key }}.rows.{{ $r }}.{{ $c }}" maxlength="40" aria-label="{{ $column }}, row {{ $r + 1 }}">@else{{ $row[$c] ?? '' }}@endif</td>
                                                            @endforeach
                                                            @if ($own)<td style="padding:6px 8px"><button type="button" class="icon-btn icon-btn-sm" wire:click="tableRemoveRow({{ $d->id }}, {{ $r }})" aria-label="Remove row {{ $r + 1 }}"><x-admin.lucide name="x" /></button></td>@endif
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                            </table></div>
                                            @if ($own && count($own['rows'] ?? []) < \App\Domain\Catalog\Models\ProductDetail::MAX_ROWS)<div><button type="button" class="btn btn-ghost btn-sm" wire:click="tableAddRow({{ $d->id }})"><x-admin.lucide name="plus" /> Add row</button></div>@endif
                                        @endif
                                        @foreach ([$key, $key.'.rows', $key.'.rows.*.*'] as $k)@error($k)<span class="err">{{ $message }}</span>@enderror @endforeach
                                    </div>
                                @elseif ($d->kind->value === 'choice')
                                    <fieldset class="field" style="grid-column:1/-1;border:0;padding:0;margin:0" wire:key="detail-{{ $d->id }}"><legend style="margin-bottom:8px">{{ $title }}</legend>
                                        {!! $hint !!}
                                        <div style="display:flex;gap:8px 18px;flex-wrap:wrap">
                                            @if ($d->multiple)
                                                @foreach ($d->choices as $c)
                                                    <label style="display:inline-flex;align-items:center;gap:8px;cursor:pointer" wire:key="choice-{{ $c->id }}"><input type="checkbox" class="cb" value="{{ $c->id }}" wire:model="{{ $key }}"> {{ $c->label }}</label>
                                                @endforeach
                                            @else
                                                @unless ($d->required)<label style="display:inline-flex;align-items:center;gap:8px;cursor:pointer"><input type="radio" class="cb" name="detail-{{ $d->id }}" value="" wire:model="{{ $key }}"> <span class="help">Not filled in</span></label>@endunless
                                                @foreach ($d->choices as $c)
                                                    <label style="display:inline-flex;align-items:center;gap:8px;cursor:pointer" wire:key="choice-{{ $c->id }}"><input type="radio" class="cb" name="detail-{{ $d->id }}" value="{{ $c->id }}" wire:model="{{ $key }}"> {{ $c->label }}</label>
                                                @endforeach
                                            @endif
                                        </div>
                                        @foreach ([$key, $key.'.*'] as $k)@error($k)<span class="err">{{ $message }}</span>@enderror @endforeach
                                    </fieldset>
                                @else
                                    <label class="field" wire:key="detail-{{ $d->id }}"><span>{{ $title }}</span>
                                        @if ($d->kind->value === 'yesno')
                                            <select class="input" wire:model="{{ $key }}"><option value="">Not filled in</option><option value="1">Yes</option><option value="0">No</option></select>
                                        @elseif ($d->kind->value === 'date')
                                            <input class="input" type="date" min="1900-01-01" max="2200-12-31" wire:model="{{ $key }}" @error($key) aria-invalid="true" @enderror>
                                        @else
                                            <input class="input" type="text" @if ($d->kind->value === 'number') inputmode="decimal" @endif maxlength="255" wire:model="{{ $key }}" @error($key) aria-invalid="true" @enderror>
                                        @endif
                                        {!! $hint !!}
                                        @error($key)<span class="err">{{ $message }}</span>@enderror
                                    </label>
                                @endif
                            @endforeach
                        </div></section>
                @endif

                {{-- Photos & video --}}
                <section id="media" class="card" style="scroll-margin-top:calc(var(--hs-topbar-h, 0px) + var(--hs-head-h, 0px) + 16px)"><div class="card-h">Photos &amp; video</div>
                    <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
                        <label class="drop" style="position:relative;cursor:pointer" x-data="{ over: false }" x-bind:class="over && 'over'" x-on:dragover="over = true" x-on:dragleave="over = false" x-on:drop="over = false">
                            <span class="tile t-soft"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2"></rect><circle cx="9" cy="9" r="2"></circle><path d="m21 15-3.1-3.1a2 2 0 0 0-2.8 0L6 21"></path></svg></span>
                            <span>Drop your images here or <span class="link">browse files</span></span>
                            <span class="help">First image is the cover. JPG, PNG or WebP, up to 12 at a time (large photos are made smaller for you).</span>
                            <input type="file" multiple accept="image/png,image/jpeg,image/webp" wire:model="uploads" style="position:absolute;inset:0;opacity:0;cursor:pointer;width:100%;height:100%" aria-label="Add photos">
                        </label>
                        <div wire:loading wire:target="uploads" class="help">Uploading…</div>
                        @error('uploads')<p class="err">{{ $message }}</p>@enderror

                        @if ($images || $uploads)
                            <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(88px,1fr));gap:12px">
                                @foreach ($images as $i => $img)
                                    <div wire:key="img-{{ $img['id'] }}" style="display:flex;flex-direction:column;gap:6px;min-width:0">
                                        <div class="thumb" style="width:100%;height:88px;position:relative"><img src="{{ $img['url'] }}" alt="">
                                            @if ($i === 0)<span class="chip c-info no-dot" style="position:absolute;top:6px;left:6px">Cover</span>@endif</div>
                                        <label style="{{ $sr }}" for="alt-{{ $i }}">Image description</label>
                                        <input id="alt-{{ $i }}" type="text" wire:model="images.{{ $i }}.alt" placeholder="Description" class="input input-sm" style="min-width:0">
                                        <div style="display:flex;justify-content:space-between">
                                            <button type="button" wire:click="moveImage({{ $i }}, -1)" class="icon-btn icon-btn-sm" @disabled($i === 0) aria-label="Move left"><x-icon name="chevron-left" class="i i-sm" /></button>
                                            <button type="button" wire:click="moveImage({{ $i }}, 1)" class="icon-btn icon-btn-sm" @disabled($i === count($images) - 1) aria-label="Move right"><x-icon name="chevron-right" class="i i-sm" /></button>
                                            <button type="button" wire:click="removeImage({{ $i }})" class="icon-btn icon-btn-sm" style="color:var(--bad-ink)" aria-label="Remove image"><x-icon name="trash" class="i i-sm" /></button>
                                        </div>
                                    </div>
                                @endforeach
                                @foreach ($uploads as $i => $upload)
                                    <div wire:key="upload-{{ $i }}" style="display:flex;flex-direction:column;gap:6px;min-width:0">
                                        <div class="thumb" style="width:100%;height:88px;position:relative;border-style:dashed;border-color:var(--brand)">
                                            @if ($upload->isPreviewable() && ! $errors->has('uploads.'.$i))<img src="{{ $upload->temporaryUrl() }}" alt="">@else<span class="err">Not an image</span>@endif
                                            @if (! $images && $i === 0)<span class="chip c-info no-dot" style="position:absolute;top:6px;left:6px">Cover</span>@endif
                                        </div>
                                        <div style="display:flex;justify-content:space-between;align-items:center"><span class="help">New</span>
                                            <button type="button" wire:click="removeUpload({{ $i }})" class="icon-btn icon-btn-sm" style="color:var(--bad-ink)" aria-label="Remove new image"><x-icon name="trash" class="i i-sm" /></button></div>
                                        @error('uploads.'.$i)<p class="err">{{ $message }}</p>@enderror
                                    </div>
                                @endforeach
                            </div>
                        @endif

                        <label class="field"><span>Video link <span class="help">(optional, YouTube)</span></span>
                            <input id="videoUrl" class="input" type="url" wire:model="videoUrl" placeholder="https://" @error('videoUrl') aria-invalid="true" @enderror>
                            <span class="help">The product page gets a "Product Video" tab and a video box under the description.</span>
                            @error('videoUrl')<span class="err">{{ $message }}</span>@enderror
                        </label>
                    </div></section>

                {{-- Pricing & stock --}}
                <section id="price" class="card" style="scroll-margin-top:calc(var(--hs-topbar-h, 0px) + var(--hs-head-h, 0px) + 16px)"><div class="card-h">Pricing &amp; stock</div>
                    <div style="padding:20px;display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:16px">
                        @if ($type !== 'variable')
                            <label class="field"><span>Selling price ({{ \App\Domain\Support\Money::symbol() }})</span><input id="price" class="input" type="text" inputmode="decimal" wire:model="price" placeholder="850" @error('price') aria-invalid="true" @enderror>@error('price')<span class="err">{{ $message }}</span>@enderror</label>
                            <label class="field"><span>Compare-at price ({{ \App\Domain\Support\Money::symbol() }})</span><input id="compareAtPrice" class="input" type="text" inputmode="decimal" wire:model="compareAtPrice" placeholder="Optional" @error('compareAtPrice') aria-invalid="true" @enderror><span class="help">Shown struck through</span>@error('compareAtPrice')<span class="err">{{ $message }}</span>@enderror</label>
                        @else
                            <p class="help" style="grid-column:1/-1">Each variation has its own price and stock (see Variations below).</p>
                        @endif
                        <label class="field"><span>Cost per item ({{ \App\Domain\Support\Money::symbol() }})</span><input id="costPrice" class="input" type="text" inputmode="decimal" wire:model="costPrice" placeholder="Only you see this">@error('costPrice')<span class="err">{{ $message }}</span>@enderror@if ($type === 'variable')<span class="help">For variations without their own cost.</span>@endif</label>
                        <label class="field"><span>SKU</span><input id="sku" class="input" type="text" wire:model="sku" placeholder="Made for you if empty" @error('sku') aria-invalid="true" @enderror>@error('sku')<span class="err">{{ $message }}</span>@enderror</label>
                        @if ($trackStock && ($type === 'simple' || ($type === 'bundle' && $bundleStockMode === 'own')))
                            <label class="field"><span>Stock quantity</span><input id="stock" class="input" type="number" wire:model="stock" @disabled(! $canAdjustStock) @error('stock') aria-invalid="true" @enderror>
                                <span class="help">{{ $canAdjustStock ? 'Below zero means pre-ordered units you still have to send.' : 'You do not have the “Adjust stock” permission, so stock is not changed from here.' }}</span>
                                @error('stock')<span class="err">{{ $message }}</span>@enderror</label>
                        @endif
                        @if ($trackStock)
                            <label class="field"><span>Low-stock alert at</span><input id="lowStockThreshold" class="input" type="number" min="0" wire:model="lowStockThreshold">@error('lowStockThreshold')<span class="err">{{ $message }}</span>@enderror</label>
                        @endif
                        {{-- Extras --}}
                        <label class="field"><span>Unit label</span><input id="unitLabel" class="input" type="text" wire:model="unitLabel" placeholder="e.g. 1 piece, 500 g"></label>
                        <label class="field"><span>Weight (g)</span><input id="weightGrams" class="input" type="number" min="0" wire:model="weightGrams">@error('weightGrams')<span class="err">{{ $message }}</span>@enderror</label>
                        @if (\App\Domain\ShopTypes\Modules::on('vat'))<label class="field"><span>VAT in the price (%)</span><input id="vatRate" class="input" type="text" inputmode="decimal" maxlength="5" wire:model="vatRate" placeholder="Shop rate: {{ \App\Domain\Finance\Vat::text((int) settings('vat.rate', 0)) }}">@error('vatRate')<span class="err">Enter a percentage like 15 or 7.5.</span>@enderror</label>@endif
                        <label class="field"><span>Warranty (months)</span><input id="warrantyMonths" class="input" type="number" min="0" max="240" wire:model="warrantyMonths" placeholder="None">@error('warrantyMonths')<span class="err">{{ $message }}</span>@enderror</label>
                        <label style="display:flex;gap:10px;align-items:center;cursor:pointer"><input type="checkbox" class="cb" wire:model="hasSerials"><span><span class="v" style="display:block">Has serial numbers</span><span class="help">Write them down on each order (IMEI too).</span></span></label>
                        <div style="grid-column:1/-1;display:flex;flex-direction:column;gap:14px;border-top:1px solid var(--line);padding-top:16px">
                            <label style="display:flex;align-items:center;justify-content:space-between;gap:16px;cursor:pointer">
                                <span><span class="v" style="display:block">Track stock</span><span class="help">Count units and stop selling at zero.</span></span>
                                <span class="swl"><input type="checkbox" wire:model.live="trackStock"><span class="sw"></span></span>
                            </label>
                            @if ($trackStock)
                                <label style="display:flex;align-items:center;justify-content:space-between;gap:16px;cursor:pointer">
                                    <span><span class="v" style="display:block">Keep selling when out of stock</span><span class="help">Cash on delivery as usual.</span></span>
                                    <span class="swl"><input type="checkbox" wire:model="allowBackorder"><span class="sw"></span></span>
                                </label>
                            @endif
                            <p class="help">When a product is out of stock, customers can ask for an SMS when it is back. It is sent by itself when you add stock.</p>
                        </div>
                    </div></section>

                {{-- Variations --}}
                @if ($type !== 'bundle')
                    <section id="variants" class="card" style="scroll-margin-top:calc(var(--hs-topbar-h, 0px) + var(--hs-head-h, 0px) + 16px)"><div class="card-h">Variations
                        @if ($type === 'simple')
                            <button type="button" wire:click="startVariations" class="btn btn-outline btn-sm sp"><svg class="i i-sm" width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"></path></svg> Add option</button>
                        @elseif (count($options) < 3)
                            <button type="button" wire:click="addOption" class="btn btn-outline btn-sm sp"><svg class="i i-sm" width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"></path></svg> Add option</button>
                        @endif
                        </div>
                        <div style="padding:20px;display:flex;flex-direction:column;gap:14px">
                            @if ($type === 'simple')
                                <p class="help">This product has one price and one stock. Click “Add option” to sell it in sizes, colours or weights.</p>
                            @else
                                @php
                                    $photoChoices = collect($images)->mapWithKeys(fn ($img, $n) => [(string) $img['id'] => ['Photo '.($n + 1), $img['url']]])
                                        ->union(collect($uploads)->mapWithKeys(fn ($up, $n) => ['n'.$n => ['New photo '.($n + 1), $up->isPreviewable() ? $up->temporaryUrl() : null]]));
                                @endphp
                                @foreach ($options as $i => $option)
                                    @php $vals = \App\Livewire\Admin\Products\Form::valueList((string) $option['values']); $isColour = \App\Domain\Catalog\ColourNames::isColourOption((string) $option['name']); @endphp
                                    <div wire:key="opt-{{ $i }}" style="display:flex;flex-direction:column;gap:8px">
                                        <div style="display:flex;gap:12px;align-items:center;flex-wrap:wrap">
                                            <label style="{{ $sr }}" for="opt-name-{{ $i }}">Option name</label>
                                            <input id="opt-name-{{ $i }}" type="text" wire:model="options.{{ $i }}.name" placeholder="Size" class="input input-sm v" style="width:110px">
                                            <label style="{{ $sr }}" for="opt-values-{{ $i }}">Values</label>
                                            <input id="opt-values-{{ $i }}" type="text" wire:model.blur="options.{{ $i }}.values" placeholder="M, L, XL (comma separated)" class="input input-sm" style="flex:1 1 200px;min-width:0">
                                            <button type="button" wire:click="removeOption({{ $i }})" class="icon-btn icon-btn-sm" aria-label="Remove option"><x-icon name="trash" class="i i-sm" /></button>
                                        </div>
                                        @if ($vals && $isColour)
                                            {{-- Colours: the circle customers see, and one photo for every size of that colour --}}
                                            <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:8px 16px">
                                                @foreach ($vals as $n => $val)
                                                    @php
                                                        $hex = \App\Domain\Catalog\ColourNames::swatch((string) $option['name'], $val, $option['colours'][$val] ?? null);
                                                        $used = collect($variants)->only($this->variantsWith($i, $val))->pluck('photo')->map(fn ($p) => (string) $p)->unique();
                                                    @endphp
                                                    <div wire:key="col-{{ $i }}-{{ $n }}-{{ $val }}" style="display:flex;gap:8px;align-items:center;min-width:0">
                                                        <input type="color" value="{{ $hex ?? '#cccccc' }}" wire:change="setColour({{ $i }}, @js($val), $event.target.value)" style="width:32px;height:32px;padding:2px;border:1px solid var(--line);border-radius:8px;background:none;cursor:pointer;flex:none{{ $hex ? '' : ';opacity:.45' }}" aria-label="Colour of {{ $val }}" title="{{ $hex ? 'Change the colour' : 'No colour yet: choose one' }}">
                                                        <span class="v" style="flex:1 1 60px;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">{{ $val }}</span>
                                                        @if ($photoChoices->isNotEmpty() && $used->isNotEmpty())
                                                            <select class="input input-sm" style="width:116px;flex:none" wire:change="setPhotoFor({{ $i }}, @js($val), $event.target.value)" aria-label="Photo for {{ $val }}">
                                                                @if ($used->count() > 1)<option selected disabled>Different</option>@endif
                                                                <option value="" @selected($used->count() === 1 && $used->first() === '')>Cover photo</option>
                                                                @foreach ($photoChoices as $key => [$photoName])<option value="{{ $key }}" @selected($used->count() === 1 && $used->first() === (string) $key)>{{ $photoName }}</option>@endforeach
                                                            </select>
                                                        @endif
                                                    </div>
                                                @endforeach
                                            </div>
                                        @elseif ($vals)
                                            <div style="display:flex;gap:12px;align-items:center;flex-wrap:wrap"><b class="v" style="width:70px">{{ $option['name'] ?: 'Option' }}</b>@foreach ($vals as $val)<span class="tag">{{ $val }}</span>@endforeach</div>
                                        @endif
                                    </div>
                                @endforeach
                                @error('options')<p class="err">{{ $message }}</p>@enderror
                                <div><button type="button" wire:click="generateVariants" class="btn btn-primary btn-sm">Generate variations</button></div>

                                @error('variants')<p class="err">{{ $message }}</p>@enderror
                                @if ($variants)
                                    <p class="help">{{ count($variants) }} {{ count($variants) === 1 ? 'combination' : 'combinations' }}. Set the price and stock for each one. Open “More” for its photo, cost, weight and low-stock alert.</p>
                                    <div class="scroll-x" style="border:1px solid var(--line);border-radius:8px">
                                        <table class="tbl">
                                            <thead><tr><th>Variation</th><th>Price ({{ \App\Domain\Support\Money::symbol() }})</th><th>Compare-at ({{ \App\Domain\Support\Money::symbol() }})</th><th>Stock</th><th>SKU</th><th>On</th><th><span style="{{ $sr }}">Remove</span></th></tr></thead>
                                                @foreach ($variants as $i => $variant)
                                                    @php $photo = $photoChoices[(string) ($variant['photo'] ?? '')] ?? null; @endphp
                                            <tbody wire:key="var-{{ $i }}-{{ $variant['title'] }}" x-data="{ more: {{ $errors->hasAny(['variants.'.$i.'.costPrice', 'variants.'.$i.'.weight', 'variants.'.$i.'.lowStock', 'variants.'.$i.'.photo']) ? 'true' : 'false' }} }">
                                                    <tr>
                                                        <td class="v" style="white-space:nowrap"><span style="display:flex;gap:10px;align-items:center">@if ($photo && $photo[1])<span class="thumb thumb-sm"><img src="{{ $photo[1] }}" alt=""></span>@endif<span>{{ $variant['title'] }}<br><button type="button" class="link" style="font-size:13px;font-weight:500;background:none;border:0;padding:0;cursor:pointer" x-on:click="more = ! more" x-bind:aria-expanded="more" aria-label="More for {{ $variant['title'] }}">More</button></span></span></td>
                                                        <td><input type="text" inputmode="decimal" wire:model="variants.{{ $i }}.price" class="input input-sm" style="width:96px" aria-label="Price for {{ $variant['title'] }}" @error('variants.'.$i.'.price') aria-invalid="true" @enderror></td>
                                                        <td><input type="text" inputmode="decimal" wire:model="variants.{{ $i }}.compareAtPrice" class="input input-sm" style="width:96px" aria-label="Compare-at price for {{ $variant['title'] }}"></td>
                                                        <td><input type="number" min="0" wire:model="variants.{{ $i }}.stock" class="input input-sm" style="width:80px" aria-label="Stock for {{ $variant['title'] }}" @disabled(! $canAdjustStock)></td>
                                                        <td><input type="text" wire:model="variants.{{ $i }}.sku" class="input input-sm" style="width:128px" aria-label="SKU for {{ $variant['title'] }}"></td>
                                                        <td><input type="checkbox" wire:model="variants.{{ $i }}.isActive" class="cb" aria-label="{{ $variant['title'] }} available"></td>
                                                        <td><span style="display:flex;gap:6px;align-items:center;justify-content:flex-end">
                                                            <button type="button" wire:click="removeVariant({{ $i }})" class="icon-btn icon-btn-sm" aria-label="Remove {{ $variant['title'] }}">{!! $xIcon !!}</button></span></td>
                                                    </tr>
                                                    <tr x-show="more" x-cloak><td colspan="7"><div style="display:flex;flex-wrap:wrap;gap:12px 16px">
                                                        <label class="field" style="width:150px"><span>Photo</span><select class="input input-sm" wire:model.live="variants.{{ $i }}.photo" @disabled($photoChoices->isEmpty())><option value="">Cover photo</option>@foreach ($photoChoices as $key => [$photoName])<option value="{{ $key }}">{{ $photoName }}</option>@endforeach</select></label>
                                                        <label class="field" style="width:130px"><span>Cost ({{ \App\Domain\Support\Money::symbol() }})</span><input type="text" inputmode="decimal" class="input input-sm" wire:model="variants.{{ $i }}.costPrice" placeholder="{{ $costPrice ?: 'Only you see this' }}"></label>
                                                        <label class="field" style="width:120px"><span>Weight (g)</span><input type="number" min="0" class="input input-sm" wire:model="variants.{{ $i }}.weight" placeholder="{{ $weightGrams }}"></label>
                                                        <label class="field" style="width:140px"><span>Low-stock alert at</span><input type="number" min="0" class="input input-sm" wire:model="variants.{{ $i }}.lowStock" placeholder="Not set"></label>
                                                    </div></td></tr>
                                                    @foreach (['price', 'stock', 'sku', 'title', 'costPrice', 'weight', 'lowStock', 'photo'] as $f)
                                                        @error('variants.'.$i.'.'.$f)<tr><td colspan="7" class="err">{{ $variant['title'] }}: {{ $message }}</td></tr>@enderror
                                                    @endforeach
                                            </tbody>
                                                @endforeach
                                        </table>
                                    </div>
                                    @unless ($canAdjustStock)
                                        <p class="help">You do not have the "Adjust stock" permission, so stock is not changed from here. New variations start at 0.</p>
                                    @endunless
                                @else
                                    <p class="help">Write the values, then click “Generate variations” to set the price and stock for each one.</p>
                                @endif
                            @endif
                        </div></section>
                @endif

                {{-- Bundle (extra) --}}
                @if ($type === 'bundle')
                    <section id="bundle" class="card" style="scroll-margin-top:calc(var(--hs-topbar-h, 0px) + var(--hs-head-h, 0px) + 16px)"><div class="card-h">Products in this bundle
                            <button type="button" wire:click="addBundleItem" class="btn btn-outline btn-sm sp"><svg class="i i-sm" width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"></path></svg> Add product</button></div>
                        <div style="padding:20px;display:flex;flex-direction:column;gap:12px">
                            <p class="help">When a customer buys the bundle, these products are packed together.</p>
                            @foreach ($bundleItems as $i => $item)
                                @php $chosen = $components->firstWhere('id', (int) $item['productId']); @endphp
                                <div wire:key="bundle-{{ $i }}" style="display:flex;flex-wrap:wrap;gap:8px">
                                    <select wire:model.live="bundleItems.{{ $i }}.productId" class="input" style="flex:2 1 200px" aria-label="Product">
                                        <option value="">Choose a product…</option>
                                        @foreach ($components as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach
                                    </select>
                                    <select wire:model="bundleItems.{{ $i }}.variantId" class="input" style="flex:1 1 150px" aria-label="Variation" @disabled(! $chosen || $chosen->variants->isEmpty())>
                                        <option value="">{{ $chosen && $chosen->variants->isNotEmpty() ? 'Choose variation…' : '—' }}</option>
                                        @foreach ($chosen?->variants ?? [] as $v)<option value="{{ $v->id }}">{{ $v->title }}</option>@endforeach
                                    </select>
                                    <input type="number" min="1" wire:model="bundleItems.{{ $i }}.quantity" class="input" style="width:90px" aria-label="Quantity">
                                    <button type="button" wire:click="removeBundleItem({{ $i }})" class="btn btn-ghost" aria-label="Remove product"><x-icon name="trash" class="i i-sm" /></button>
                                </div>
                                @error('bundleItems.'.$i.'.productId')<p class="err">{{ $message }}</p>@enderror
                            @endforeach
                            @error('bundleItems')<p class="err">{{ $message }}</p>@enderror
                            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px">
                                <label class="card" style="padding:14px;display:flex;gap:12px;cursor:pointer{{ $bundleStockMode === 'components' ? ';border-color:var(--brand)' : '' }}"><input type="radio" value="components" wire:model.live="bundleStockMode" class="cb" style="border-radius:50%"><span><span class="v" style="display:block">Use stock of the products inside</span><span class="help">Available as long as every product is in stock.</span></span></label>
                                <label class="card" style="padding:14px;display:flex;gap:12px;cursor:pointer{{ $bundleStockMode === 'own' ? ';border-color:var(--brand)' : '' }}"><input type="radio" value="own" wire:model.live="bundleStockMode" class="cb" style="border-radius:50%"><span><span class="v" style="display:block">Bundle has its own stock</span><span class="help">For pre-packed combos.</span></span></label>
                            </div>
                        </div></section>
                @endif

                {{-- Delivery charge --}}
                <section id="ship" class="card" style="scroll-margin-top:calc(var(--hs-topbar-h, 0px) + var(--hs-head-h, 0px) + 16px)"><div class="card-h">Delivery charge</div>
                    <div style="padding:20px;display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px">
                        @foreach (['default' => ['Use shop default', $zoneHint ?: 'Your delivery areas (Settings → Delivery)'], 'free' => ['Free delivery', 'For this product only'], 'fixed' => ['Fixed charge', 'Same fee everywhere']] as $mode => [$modeLabel, $modeHelp])
                            <label class="card" style="padding:14px;display:flex;gap:12px;cursor:pointer{{ $deliveryChargeMode === $mode ? ';border-color:var(--brand)' : '' }}"><input type="radio" name="ship" value="{{ $mode }}" wire:model.live="deliveryChargeMode" class="cb" style="border-radius:50%"><span><span class="v" style="display:block">{{ $modeLabel }}</span><span class="help">{{ $modeHelp }}</span></span></label>
                        @endforeach
                        @error('deliveryChargeMode')<p class="err" style="grid-column:1/-1">{{ $message }}</p>@enderror
                        @if ($deliveryChargeMode === 'fixed')
                            <label class="field" style="max-width:16rem"><span>Delivery charge ({{ \App\Domain\Support\Money::symbol() }})</span><input id="deliveryCharge" class="input" type="text" inputmode="decimal" wire:model="deliveryCharge" placeholder="80" @error('deliveryCharge') aria-invalid="true" @enderror>@error('deliveryCharge')<span class="err">{{ $message }}</span>@enderror</label>
                        @endif
                        <p class="help" style="grid-column:1/-1">An order is one parcel: it pays the highest delivery charge of its products once. A free-delivery coupon or landing page still makes the whole order free.</p>
                    </div></section>

                {{-- Extras below the design's blocks --}}
                <section id="preorder" class="card" style="scroll-margin-top:calc(var(--hs-topbar-h, 0px) + var(--hs-head-h, 0px) + 16px)"><div class="card-h">Pre-order</div>
                    <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
                        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px">
                            <label class="field"><span>Pre-order</span>
                                <select id="preorderMode" wire:model.live="preorderMode" class="input">
                                    <option value="off">Off (normal product)</option>
                                    <option value="waitlist">Coming soon: customers join a waitlist</option>
                                    <option value="preorder">Pre-order: customers order now and pay an advance</option>
                                </select></label>
                            @if ($preorderMode === 'preorder')
                                <label class="field"><span>Advance to pay</span>
                                    <select id="preorderAdvancePercent" wire:model="preorderAdvancePercent" class="input">
                                        @foreach (Product::ADVANCE_CHOICES as $percent)
                                            <option value="{{ $percent }}">{{ $percent }}%{{ $percent === 100 ? ' (full payment)' : ' (rest on delivery)' }}</option>
                                        @endforeach
                                    </select>
                                    @unless ($canTakeAdvance)<span class="help" style="color:var(--warn-ink)">Set up an online payment or Send Money in Settings → Payments first, or customers cannot pay the advance.</span>@endunless
                                </label>
                            @endif
                            @if ($preorderMode !== 'off')
                                <label class="field"><span>Note for customers <span class="help">(optional)</span></span>
                                    <input id="preorderNote" type="text" wire:model="preorderNote" maxlength="190" placeholder="Delivery from 20 January" class="input"></label>
                            @endif
                        </div>
                        <p class="help">When you switch from "Coming soon" to "Pre-order" (or the product is back in stock), everyone on the waitlist gets one SMS.</p>
                        @if ($alertsWaiting)
                            <div style="border:1px solid var(--line);border-radius:8px">
                                <p class="v" style="padding:8px 12px;border-bottom:1px solid var(--line)">{{ $alertsWaiting }} {{ $alertsWaiting === 1 ? 'person is' : 'people are' }} waiting for an SMS</p>
                                <ul style="max-height:14rem;overflow-y:auto;font-size:14px">
                                    @foreach ($alerts as $alert)
                                        <li style="display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap;padding:6px 12px;border-bottom:1px solid var(--line)"><span>{{ $alert->name ?: 'No name' }} · {{ $canSeePhone ? $alert->phone : \App\Domain\Support\Phone::mask($alert->phone) }}</span><span class="muted">{{ $alert->kind === 'preorder_waitlist' ? 'Waitlist' : 'Back in stock' }} · {{ $alert->created_at->diffForHumans() }}</span></li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                    </div></section>

                <section id="together" class="card" style="scroll-margin-top:calc(var(--hs-topbar-h, 0px) + var(--hs-head-h, 0px) + 16px)"><div class="card-h">Frequently bought together</div>
                    <div style="padding:20px;display:flex;flex-direction:column;gap:12px">
                        <p class="help">Products offered next to this one on its page, so customers can add them in one click. Leave empty and the shop suggests products customers really bought together (at least {{ \App\Domain\Recommendations\FrequentlyBoughtTogether::MIN_ORDERS }} orders). Only simple products in stock are shown.</p>
                        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:8px">
                            @foreach ($pairedIds as $i => $id)
                                <div wire:key="paired-{{ $i }}">
                                    <select wire:model="pairedIds.{{ $i }}" class="input" aria-label="Frequently bought together product {{ $i + 1 }}">
                                        <option value="">{{ $i === 0 ? 'Automatic' : '—' }}</option>
                                        @foreach ($pairable as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach
                                    </select>
                                    @error('pairedIds.'.$i)<p class="err">{{ $message }}</p>@enderror
                                </div>
                            @endforeach
                        </div>
                    </div></section>

                <section id="seo" class="card" style="scroll-margin-top:calc(var(--hs-topbar-h, 0px) + var(--hs-head-h, 0px) + 16px)"><div class="card-h">Search engine (SEO)</div>
                    <div style="padding:20px;display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px">
                        <label class="field" style="grid-column:1/-1"><span>URL name</span>
                            <input id="slug" type="text" wire:model="slug" placeholder="auto from product name" class="input" @error('slug') aria-invalid="true" @enderror>
                            <span class="help" style="overflow-wrap:anywhere">{{ url('/products') }}/<strong>{{ $slug ?: 'your-product' }}</strong></span>
                            @error('slug')<span class="err">{{ $message }}</span>@enderror
                            @if ($productId)<span class="help">Changed it? The old link keeps working and opens this product.</span>@endif</label>
                        <label class="field" style="grid-column:1/-1"><span>Short link <span class="help">(optional, for ads and posts)</span></span>
                            <input id="customPath" type="text" wire:model="customPath" placeholder="e.g. eid-panjabi" maxlength="100" class="input" @error('customPath') aria-invalid="true" @enderror>
                            <span class="help" style="overflow-wrap:anywhere">{{ url('/') }}/<strong>{{ $customPath ?: 'eid-panjabi' }}</strong> — opens this product. It becomes the product's main address.</span>
                            @error('customPath')<span class="err">{{ $message }}</span>@enderror</label>
                        <label class="field"><span>SEO title</span><input id="seoTitle" type="text" wire:model="seoTitle" maxlength="160" class="input"></label>
                        <label class="field"><span>SEO description</span><textarea id="seoDescription" rows="2" wire:model="seoDescription" maxlength="320" class="input"></textarea></label>
                    </div></section>
            </div>

            <div class="sticky-col at-1100" style="flex:0 1 280px;min-width:240px;display:flex;flex-direction:column;gap:20px">
                <aside class="card" aria-label="Shop preview"
                    x-data="{ money(v) { const n = Number(String(v || '').replace(/[^0-9.]/g, '')); return n ? @js(\App\Domain\Support\Money::symbol()) + n.toLocaleString('en-US', { maximumFractionDigits: 2 }) : ''; } }">
                    <div class="card-h">Shop preview</div>
                    <div style="padding:16px;display:flex;flex-direction:column;gap:10px">
                        <div class="thumb" style="width:100%;height:200px;font-size:40px;background:var(--active);color:var(--ink)">
                            @if ($previewImage)
                                <img src="{{ $previewImage }}" alt="">
                            @else
                                <span x-text="(($wire.name || '').trim()[0] || '?').toUpperCase()">{{ mb_strtoupper(mb_substr($name, 0, 1)) ?: '?' }}</span>
                            @endif
                        </div>
                        <span class="k">{{ $chosenCategories ?: 'No category yet' }}</span>
                        <span class="v" style="font-size:16px" x-text="$wire.name || 'Product title'">{{ $name ?: 'Product title' }}</span>
                        @if ($type === 'variable')
                            @php $vp = collect($variants)->pluck('price')->filter()->map(fn ($p) => (float) str_replace(',', '', $p)); @endphp
                            <span><b style="font-size:18px">{{ $vp->isNotEmpty() ? Money::format((int) round($vp->min() * 100)) : Money::symbol().'—' }}</b>@if ($vp->count() > 1 && $vp->max() > $vp->min()) <span class="k">to {{ Money::format((int) round($vp->max() * 100)) }}</span>@endif</span>
                        @else
                            <span><b style="font-size:18px" x-text="money($wire.price) || @js(Money::symbol().'—')"></b> <span class="k" style="text-decoration:line-through" x-text="money($wire.compareAtPrice)"></span></span>
                        @endif
                        <span style="display:flex;gap:6px;flex-wrap:wrap">
                            @if ($preorderMode === 'preorder')<span class="chip c-info">Pre-order</span>
                            @elseif ($preorderMode === 'waitlist')<span class="chip c-hold">Coming soon</span>
                            @elseif (! $trackStock || $allowBackorder || $type !== 'simple' || (int) $stock > 0)<span class="chip c-delivered">In stock</span>
                            @else<span class="chip c-cancelled">Out of stock</span>
                            @endif
                            @if ($deliveryChargeMode === 'free')<span class="chip c-info no-dot">Free delivery</span>@endif
                        </span>
                        @if ($productId && $savedStatus === 'active')
                            <a href="{{ $savedUrl }}" target="_blank" rel="noopener" class="btn btn-ghost btn-sm" style="align-self:flex-start"><x-icon name="external" class="i i-sm" /> View in shop</a>
                        @endif
                        @if ($productId && (\App\Domain\ShopTypes\Modules::on('digital') || \App\Domain\ShopTypes\Modules::on('bookings') || \App\Domain\ShopTypes\Modules::on('age')))
                            <a href="{{ route('admin.products.kind', $savedSlug) }}" wire:navigate class="btn btn-outline btn-sm" style="align-self:flex-start">How it is sold</a>
                            <span class="help">Goods, sent online or booked for a time, and an age limit.</span>
                        @endif
                        @if ($productId)
                            @can(\App\Domain\Access\Permission::DesignProductPages->value)
                                <a href="{{ route('admin.products.page', $savedSlug) }}" wire:navigate class="btn btn-outline btn-sm" style="align-self:flex-start">Design this product's page</a>
                                <span class="help">Your own text, pictures, HTML and CSS on this product's page.</span>
                            @endcan
                        @endif
                    </div>
                </aside>

                {{-- Extra: visibility --}}
                <section class="card">
                    <div class="card-h">Visibility</div>
                    <div style="padding:16px;display:flex;flex-direction:column;gap:16px">
                        <label class="field"><span>Status</span>
                            <select id="status" wire:model.live="status" class="input">
                                @foreach ($statuses as $s)<option value="{{ $s->value }}">{{ $s->label() }}</option>@endforeach
                            </select></label>
                        <label style="display:flex;align-items:center;justify-content:space-between;gap:16px;cursor:pointer">
                            <span class="v">Featured on home page</span>
                            <span class="swl"><input type="checkbox" wire:model="isFeatured"><span class="sw"></span></span>
                        </label>
                        <p class="help" style="margin-top:-8px">Shows first in the home page's “All products”. At most {{ \App\Domain\Catalog\FeaturedProducts::limit() }} ({{ \App\Domain\Catalog\FeaturedProducts::count() }} now).</p>
                        @error('isFeatured')<p class="err" style="margin-top:-8px">{{ $message }}</p>@enderror
                    </div>
                </section>
            </div>
        </div>
    </form>
</div>
