@php use App\Livewire\Admin\Categories\Index as CategoriesIndex; @endphp
<div style="display:flex;flex-direction:column;gap:20px">
    {{-- The design's six soft card tints, light and dark. --}}
    <style>
        .hs .cat-t0 { background: #E7ECFE; } .hs .cat-t1 { background: #FFE9D6; } .hs .cat-t2 { background: #D9F5E8; }
        .hs .cat-t3 { background: #EDE7FF; } .hs .cat-t4 { background: #FDE3E4; } .hs .cat-t5 { background: #E0F2F7; }
        .hs.dark .cat-t0 { background: #26305F; } .hs.dark .cat-t1 { background: #4A3320; } .hs.dark .cat-t2 { background: #1E4A3A; }
        .hs.dark .cat-t3 { background: #35305F; } .hs.dark .cat-t4 { background: #4F2A2C; } .hs.dark .cat-t5 { background: #1F3F4A; }
    </style>
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end">
        <div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Categories</h1></div>
        <div style="display:flex;gap:12px;flex-wrap:wrap">
            @if ($canExport)
                <button type="button" wire:click="export" class="btn btn-outline"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><path d="m7 10 5 5 5-5"></path><path d="M12 15V3"></path></svg> Export list</button>
            @endif
            <button type="button" wire:click="create" class="btn btn-primary"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"></path></svg> Add category</button>
        </div>
    </div>

    @if (! $editing)
        @error('general')<div class="banner-note bad" role="alert">{{ $message }}</div>@enderror
    @endif

    <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:center">
        <div class="search" style="flex:1 1 280px;max-width:420px"><label for="k-s" style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)">Search categories</label><input id="k-s" class="input" type="search" placeholder="Search categories" wire:model.live.debounce.300ms="search"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><path d="m20 20-3.5-3.5"></path></svg></div>
        <span style="margin-left:auto;display:flex;gap:12px"><x-admin.select-menu label="Sort by:" model="sort" :value="$sort" :options="CategoriesIndex::SORTS" /></span>
    </div>

    @if ($cards->isEmpty())
        <div class="card empty">
            <x-icon name="folder" class="i-lg" />
            <p class="v">{{ $search !== '' ? 'No category matches your search.' : 'No categories yet.' }}</p>
            @if ($search === '')<button type="button" wire:click="create" class="btn btn-primary btn-sm" style="margin-top:8px"><x-icon name="plus" class="i i-sm" /> Add your first category</button>@endif
        </div>
    @else
        <section style="display:grid;grid-template-columns:repeat(auto-fill,minmax(230px,1fr));gap:16px">
            @foreach ($cards as $i => $c)
                <button type="button" wire:key="cat-{{ $c->id }}" wire:click="edit({{ $c->id }})" class="card" style="text-align:left;overflow:hidden;padding:0" aria-label="Edit {{ $c->name }}">
                    <div class="cat-t{{ $i % 6 }}" style="height:130px;display:grid;place-items:center;font-size:44px;font-weight:600;color:var(--ink);position:relative;overflow:hidden">
                        @if ($c->image_path)
                            <img src="{{ $c->imageUrl() }}" alt="" loading="lazy" style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover">
                        @else
                            {{ mb_strtoupper(mb_substr($c->name, 0, 1)) }}
                        @endif
                        @unless ($c->is_active)<span class="chip c-draft" style="position:absolute;top:10px;left:10px">Hidden</span>@endunless
                    </div>
                    <div style="padding:14px 16px"><div class="v" style="font-size:15px">{{ $c->name }}</div><div class="k">@if ($c->parent_id && ($parent = $parents->get($c->parent_id)))In {{ $parent->name }} · @endif{{ $c->children_count }} {{ $c->children_count === 1 ? 'sub-category' : 'sub-categories' }} · {{ $c->products_count }} {{ $c->products_count === 1 ? 'product' : 'products' }}</div></div>
                </button>
            @endforeach
        </section>
        <x-admin.list-pager :paginator="$cards" noun="categories" one="category" />
    @endif

    @if ($editing)
        <div class="modal-bg" role="dialog" aria-modal="true" aria-labelledby="cat-modal-title" wire:keydown.escape="cancel">
            <form wire:submit="save" class="card" style="width:100%;max-width:480px;box-shadow:0 24px 60px rgba(0,0,0,.4)">
                <div class="card-h" style="font-size:18px"><span id="cat-modal-title">{{ $categoryId ? 'Edit category' : 'Add category' }}</span><button type="button" class="icon-btn sp" aria-label="Close" wire:click="cancel"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"></path></svg></button></div>
                <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
                    @error('general')<div class="banner-note bad" role="alert">{{ $message }}</div>@enderror
                    <label class="drop" style="position:relative;cursor:pointer">
                        @if ($image && ! $errors->has('image') && method_exists($image, 'isPreviewable') && $image->isPreviewable())
                            <img src="{{ $image->temporaryUrl() }}" alt="" style="width:64px;height:64px;border-radius:8px;object-fit:cover">
                        @elseif ($editingCategory?->image_path)
                            <img src="{{ $editingCategory->imageUrl() }}" alt="" style="width:64px;height:64px;border-radius:8px;object-fit:cover">
                        @else
                            <span class="tile t-soft"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2"></rect><circle cx="9" cy="9" r="2"></circle><path d="m21 15-3.1-3.1a2 2 0 0 0-2.8 0L6 21"></path></svg></span>
                        @endif
                        <span>Drop an image here or <span class="link">browse</span></span>
                        <span class="help">Square, at least 600 px. Shown on the shop's category list. JPG, PNG or WebP, up to 4 MB.</span>
                        <input id="c-image" type="file" wire:model="image" accept="image/png,image/jpeg,image/webp" style="position:absolute;inset:0;opacity:0;cursor:pointer;width:100%;height:100%" aria-label="Category image">
                    </label>
                    <div wire:loading wire:target="image" class="help">Uploading…</div>
                    @error('image')<p class="err">{{ $message }}</p>@enderror
                    <label class="field"><span>Category name</span><input id="c-name" class="input" type="text" wire:model="name" @error('name') aria-invalid="true" @enderror autofocus>@error('name')<span class="err">{{ $message }}</span>@enderror</label>
                    <label class="field"><span>Parent category</span>
                        <select id="c-parent" wire:model="parentId" class="input">
                            <option value="">None (top level)</option>
                            @foreach ($all as $c)
                                @if ($c->id !== $categoryId)<option value="{{ $c->id }}">{{ $c->name }}</option>@endif
                            @endforeach
                        </select>
                        @error('parentId')<span class="err">{{ $message }}</span>@enderror
                    </label>
                    <label style="display:flex;align-items:center;justify-content:space-between;gap:16px;cursor:pointer"><div><p class="v">Show in shop menu</p><p class="help">Customers can see this category</p></div><span class="swl"><input type="checkbox" wire:model="isActive" aria-label="Show in shop menu"><span class="sw"></span></span></label>

                    {{-- Extras the design does not draw --}}
                    @if ($sizeCharts->isNotEmpty())
                        <label class="field"><span>Size chart</span><select id="c-chart" wire:model="sizeChartId" class="input"><option value="">None</option>@foreach ($sizeCharts as $id => $chartName)<option value="{{ $id }}">{{ $chartName }}</option>@endforeach</select><span class="help">Shown on every product here that has no size chart of its own, also in its sub-categories.</span>@error('sizeChartId')<span class="err">{{ $message }}</span>@enderror</label>
                    @endif
                    <label style="display:flex;align-items:center;justify-content:space-between;gap:16px;cursor:pointer"><div><p class="v">Show on home page</p><p class="help">Listed in the home page category row</p></div><span class="swl"><input type="checkbox" wire:model="showOnHome" aria-label="Show on home page"><span class="sw"></span></span></label>
                    <details style="border-top:1px solid var(--line);padding-top:14px" @if ($errors->hasAny(['slug', 'position', 'description'])) open @endif>
                        <summary class="v" style="cursor:pointer">More settings (link, order, description, SEO)</summary>
                        <div style="display:flex;flex-direction:column;gap:16px;margin-top:14px">
                            <label class="field"><span>URL name <span class="help">(optional)</span></span>
                                <input id="c-slug" type="text" wire:model="slug" class="input" placeholder="auto from name" @error('slug') aria-invalid="true" @enderror>
                                <span class="help">Appears in the link: /category/<strong>{{ $slug ?: 'your-category' }}</strong></span>
                                @error('slug')<span class="err">{{ $message }}</span>@enderror</label>
                            <label class="field"><span>Sort order</span>
                                <input id="c-position" type="number" min="0" wire:model="position" class="input">
                                <span class="help">Smaller numbers appear first.</span>
                                @error('position')<span class="err">{{ $message }}</span>@enderror</label>
                            <label class="field"><span>Short description</span>
                                <textarea id="c-desc" rows="2" wire:model="description" class="input"></textarea>
                                @error('description')<span class="err">{{ $message }}</span>@enderror</label>
                            <label class="field"><span>SEO title</span><input id="c-seo-title" type="text" wire:model="seoTitle" maxlength="160" class="input"></label>
                            <label class="field"><span>SEO description</span><input id="c-seo-desc" type="text" wire:model="seoDescription" maxlength="320" class="input"></label>
                        </div>
                    </details>
                </div>
                <div style="display:flex;gap:12px;justify-content:flex-end;flex-wrap:wrap;padding:16px 20px;border-top:1px solid var(--line)">
                    @if ($categoryId)
                        <button type="button" wire:click="delete({{ $categoryId }})" wire:confirm="Delete “{{ $name }}”? Its sub-categories move up one level." class="btn btn-danger" style="margin-right:auto"><x-icon name="trash" class="i i-sm" /> Delete</button>
                    @endif
                    <button type="button" class="btn btn-ghost" wire:click="cancel">Cancel</button>
                    <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="save,image">Save changes</button>
                </div>
            </form>
        </div>
    @endif
</div>
