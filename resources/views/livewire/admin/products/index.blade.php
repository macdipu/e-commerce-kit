@php use App\Domain\Support\Money; use App\Livewire\Admin\Products\Index as ProductsIndex; @endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end">
        <div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Products</h1></div>
        <div style="display:flex;gap:12px;flex-wrap:wrap">
            @if ($canExport)
                <button type="button" wire:click="export" class="btn btn-outline" wire:loading.attr="disabled" wire:target="export"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><path d="m7 10 5 5 5-5"></path><path d="M12 15V3"></path></svg> Export</button>
            @endif
            @if ($canCreate && $canEdit)
                <a href="{{ route('admin.products.import') }}" wire:navigate class="btn btn-outline">Import</a>
            @endif
            @if ($canCreate)
                <a href="{{ route('admin.products.create') }}" wire:navigate class="btn btn-primary"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"></path></svg> Add product</a>
            @endif
        </div>
    </div>

    <div class="tabs" role="tablist" aria-label="Product filter" style="margin-bottom:0">
        @foreach (['all' => 'All products', 'active' => 'Active', 'featured' => 'Featured', 'low' => 'Low stock', 'out' => 'Out of stock', 'draft' => 'Drafts', 'archived' => 'Archived', 'trashed' => 'Trash'] as $key => $label)
            @if (in_array($key, ['archived', 'trashed'], true) && ! $counts[$key] && $tab !== $key)
                @continue
            @endif
            <button type="button" role="tab" wire:click="setTab('{{ $key }}')" @class(['tab', 'on' => $tab === $key]) aria-selected="{{ $tab === $key ? 'true' : 'false' }}">{{ $label }} <span class="muted">({{ number_format($counts[$key]) }})</span></button>
        @endforeach
    </div>

    <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:center">
        <div class="search" style="flex:1 1 280px;max-width:420px"><label for="p-s" style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)">Search products</label><input id="p-s" class="input" type="search" placeholder="Search by name or SKU" wire:model.live.debounce.300ms="search"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><path d="m20 20-3.5-3.5"></path></svg></div>
        <span style="margin-left:auto;display:flex;gap:12px;flex-wrap:wrap">
            <x-admin.select-menu label="Category:" model="category" :value="$category"
                :options="['' => 'All'] + $categories->mapWithKeys(fn ($c) => [(string) $c->id => ($c->parent_id ? '— ' : '').$c->name])->all()" />
            <x-admin.select-menu label="Sort by:" model="sort" :value="$sort" :options="ProductsIndex::SORTS" />
        </span>
    </div>

    @if ($selected && $canEdit)
        <div class="bar-sel">
            <span class="v">{{ count($selected) }} selected</span>
            <button type="button" wire:click="bulkStatus('active')" class="btn btn-ghost btn-sm">Show in shop</button>
            <button type="button" wire:click="bulkStatus('draft')" class="btn btn-ghost btn-sm">Make draft</button>
            <button type="button" wire:click="bulkStatus('archived')" class="btn btn-ghost btn-sm">Archive</button>
            <a href="{{ route('admin.products.labels', ['ids' => implode(',', array_map('intval', $selected))]) }}" target="_blank" rel="noopener" class="btn btn-ghost btn-sm">Print barcode labels</a>
            <button type="button" wire:click="$set('selected', [])" class="btn btn-ghost btn-sm" style="margin-left:auto">Clear</button>
        </div>
    @endif

    <section class="card" style="overflow:hidden">
        <div class="scroll-x">
            <table class="tbl" style="min-width:1000px">
                <thead>
                    <tr>
                        @if ($canEdit)
                            <th scope="col" style="width:4%"><input type="checkbox" class="cb" aria-label="Select all products"
                                @checked($products->count() && count($selected) === $products->count())
                                x-on:change="$wire.set('selected', $event.target.checked ? @js($products->pluck('id')->all()) : [])"></th>
                        @endif
                        <th scope="col" style="width:28%">Product</th>
                        <th scope="col" style="width:12%">Category</th>
                        <th scope="col" style="width:12%">Price</th>
                        <th scope="col" style="width:12%">Stock</th>
                        <th scope="col" style="width:8%">Sold</th>
                        <th scope="col" style="width:8%">Visible</th>
                        <th scope="col" style="width:12%" title="Featured products show first on the home page. At most {{ $featuredLimit }} (as many as the home page shows).">Featured <span class="muted" style="font-weight:400">{{ $featuredCount }}/{{ $featuredLimit }}</span></th>
                        <th scope="col" style="width:4%"><span style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($products as $product)
                        @php
                            [$min, $max] = $product->priceRange();
                            $available = $product->availableStock();
                            $editUrl = $canEdit && ! $product->trashed() ? route('admin.products.edit', $product) : null;
                        @endphp
                        <tr wire:key="product-{{ $product->id }}">
                            @if ($canEdit)
                                <td><input type="checkbox" value="{{ $product->id }}" wire:model.live="selected" class="cb" aria-label="Select {{ $product->name }}"></td>
                            @endif
                            <td>
                                <{{ $editUrl ? 'a' : 'div' }} @if ($editUrl) href="{{ $editUrl }}" wire:navigate @endif style="display:flex;gap:12px;align-items:center">
                                    <span class="thumb">
                                        @if ($product->primaryImage)
                                            <img src="{{ $product->primaryImage->url('thumb') }}" alt="" loading="lazy">
                                        @else
                                            {{ mb_strtoupper(mb_substr($product->name, 0, 1)) }}
                                        @endif
                                    </span>
                                    <div style="min-width:0">
                                        <div class="v">{{ $product->name }}</div>
                                        <div class="k">SKU {{ $product->sku ?: '—' }}@if ($product->isVariable()) · {{ $product->variants->count() }} variations @endif @if ($product->isBundle()) · Bundle @endif</div>
                                    </div>
                                </{{ $editUrl ? 'a' : 'div' }}>
                            </td>
                            <td>{{ $product->categories->pluck('name')->implode(', ') ?: '—' }}</td>
                            <td style="white-space:nowrap">
                                <div class="v">{{ Money::format($min) }}@if ($max > $min) – {{ Money::format($max) }}@endif</div>
                                @if ($product->compare_at_price > $product->price)
                                    <div class="k" style="text-decoration:line-through">{{ Money::format($product->compare_at_price) }}</div>
                                @endif
                            </td>
                            <td style="white-space:nowrap">
                                @if ($product->isSoldOutToday())
                                    <span class="risk high">Sold out today</span>
                                @elseif ($available === null)
                                    <span class="risk none">
                                        @if ($product->isPreorder()) Pre-order
                                        @elseif ($product->isWaitlist()) Coming soon
                                        @elseif ($product->allow_backorder && $product->track_stock) {{ max(0, $product->stock) }} · keeps selling
                                        @else Not tracked
                                        @endif
                                    </span>
                                @elseif ($available <= 0)
                                    <span class="risk high">Out of stock</span>
                                @elseif ($product->isLowStock())
                                    <span class="risk med">{{ number_format($available) }} in stock</span>
                                @elseif (($lows = $product->lowVariations())->isNotEmpty())
                                    <span class="risk med" title="{{ $lows->map(fn ($v) => $v->title.': '.$v->stock)->implode(', ') }}">{{ number_format($available) }} in stock · {{ $lows->count() }} low</span>
                                @else
                                    <span class="risk">{{ number_format($available) }} in stock</span>
                                @endif
                            </td>
                            <td>{{ number_format((int) $product->sold_units) }}</td>
                            <td>
                                @if ($product->trashed())
                                    <span class="chip c-cancelled">In trash</span>
                                @elseif ($product->status->value === 'archived')
                                    <span class="chip c-draft no-dot">Archived</span>
                                @else
                                    @php $on = $product->status->value === 'active'; @endphp
                                    <button type="button" class="sw {{ $on ? 'on' : '' }}" role="switch" aria-checked="{{ $on ? 'true' : 'false' }}"
                                        aria-label="Show {{ $product->name }} in the shop"
                                        @if ($canEdit) wire:click="toggleVisible({{ $product->id }})" @else disabled @endif></button>
                                @endif
                            </td>
                            <td>
                                {{-- Featured on home page: first in the home page's "All products" grid (limit = how many it shows). --}}
                                @if ($product->trashed())
                                    <span class="muted">—</span>
                                @else
                                    @php $featured = (bool) $product->is_featured; $full = ! $featured && $featuredCount >= $featuredLimit; @endphp
                                    <button type="button" class="sw {{ $featured ? 'on' : '' }}" role="switch" aria-checked="{{ $featured ? 'true' : 'false' }}"
                                        aria-label="Feature {{ $product->name }} on the home page"
                                        title="{{ $full ? 'Already '.$featuredLimit.' featured (the most the home page shows). Turn one off first.' : ($featured ? 'Shows first on the home page' : 'Show first on the home page') }}"
                                        @if ($canEdit) wire:click="toggleFeatured({{ $product->id }})" @else disabled @endif
                                        @if ($full) style="opacity:.45" @endif></button>
                                    @if ($featured && $product->status->value !== 'active')<span class="help" style="display:block;margin-top:4px">Not visible yet</span>@endif
                                @endif
                            </td>
                            <td>
                                <div style="position:relative;display:inline-block" x-data="{ open: false }" x-on:click.outside="open = false" x-on:keydown.escape="open = false">
                                    <button type="button" class="icon-btn" x-on:click="open = ! open" aria-label="Actions for {{ $product->name }}" x-bind:aria-expanded="open"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="5" r="1"></circle><circle cx="12" cy="12" r="1"></circle><circle cx="12" cy="19" r="1"></circle></svg></button>
                                    <div class="pop" style="right:0;top:40px" x-show="open" x-cloak x-transition.opacity>
                                        @if ($product->trashed())
                                            @if ($canDelete)
                                                <button type="button" wire:click="restore({{ $product->id }})" class="pop-i"><x-icon name="arrow-path" class="i" /> Restore</button>
                                            @else
                                                <span class="pop-i muted">No actions</span>
                                            @endif
                                        @else
                                            @if ($editUrl)
                                                <a href="{{ $editUrl }}" wire:navigate class="pop-i"><x-icon name="pencil" class="i" /> Edit</a>
                                            @endif
                                            @if ($product->isVisible())
                                                <a href="{{ $product->url() }}" target="_blank" rel="noopener" class="pop-i"><x-icon name="external" class="i" /> View in shop</a>
                                            @endif
                                            @if ($canStock && \App\Domain\ShopTypes\Modules::on('restaurant'))
                                                <button type="button" wire:click="toggleSoldOut({{ $product->id }})" x-on:click="open = false" class="pop-i"><x-icon name="clock" class="i" /> {{ $product->isSoldOutToday() ? 'Back on sale' : 'Sold out today' }}</button>
                                            @endif
                                            @if ($canStock && $product->track_stock && ! ($product->isBundle() && $product->bundle_stock_mode === 'components'))
                                                <button type="button" wire:click="openStock({{ $product->id }})" x-on:click="open = false" class="pop-i"><x-icon name="cube" class="i" /> Adjust stock</button>
                                                <a href="{{ route('admin.stock-history', ['product' => $product->id]) }}" wire:navigate class="pop-i"><x-icon name="clock" class="i" /> Stock history</a>
                                            @endif
                                            @if ($canDelete)
                                                <button type="button" wire:click="delete({{ $product->id }})" wire:confirm="Move “{{ $product->name }}” to trash? Past orders are not affected." class="pop-i danger"><x-icon name="trash" class="i" /> Move to trash</button>
                                            @endif
                                        @endif
                                    </div>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10">
                                <div class="empty">
                                    <x-icon name="cube" class="i-lg" />
                                    <p class="v">No products here</p>
                                    <p class="help">{{ $search !== '' || $category !== '' ? 'Try another search or category.' : 'Products you add show up here.' }}</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <x-admin.list-pager :paginator="$products" noun="products" one="product" />

    @if ($stockProduct)
        <div class="modal-bg" role="dialog" aria-modal="true" aria-labelledby="stock-title" wire:keydown.escape="closeStock">
            <form wire:submit="saveStock" class="modal">
                <div class="card-h">
                    <span id="stock-title">Adjust stock: {{ $stockProduct->name }}</span>
                    <button type="button" wire:click="closeStock" class="icon-btn icon-btn-sm sp" aria-label="Close"><x-icon name="x" class="i" /></button>
                </div>
                <div class="card-b" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:16px">
                    <p class="help" style="grid-column:1/-1">Every change is recorded in the stock history.</p>
                    @if ($stockProduct->isVariable())
                        <div class="field">
                            <label for="s-variant">Variation</label>
                            <select id="s-variant" wire:model="stockVariantId" class="input">
                                <option value="">Choose…</option>
                                @foreach ($stockProduct->variants as $v)<option value="{{ $v->id }}">{{ $v->title }} ({{ $v->stock }} in stock)</option>@endforeach
                            </select>
                            @error('stockVariantId')<p class="err">{{ $message }}</p>@enderror
                        </div>
                    @else
                        <div class="field"><span class="label">Current stock</span><p class="num" style="font-size:22px">{{ $stockProduct->stock }}</p></div>
                    @endif
                    <div class="field">
                        <label for="s-change">Add / remove</label>
                        <input id="s-change" type="number" wire:model="stockChange" class="input" placeholder="e.g. 10 or -2" @error('stockChange') aria-invalid="true" @enderror>
                        @error('stockChange')<p class="err">{{ $message }}</p>@enderror
                    </div>
                    <div class="field">
                        <label for="s-reason">Reason</label>
                        <select id="s-reason" wire:model="stockReason" class="input">
                            <option value="restock">New stock arrived</option>
                            <option value="return">Customer return</option>
                            <option value="damaged">Damaged / lost (enter a minus number)</option>
                            <option value="correction">Stock count correction</option>
                            <option value="manual">Other</option>
                        </select>
                    </div>
                    <div class="field">
                        <label for="s-note">Note</label>
                        <input id="s-note" type="text" wire:model="stockNote" class="input" maxlength="255">
                    </div>
                </div>
                <div style="display:flex;justify-content:flex-end;gap:12px;border-top:1px solid var(--line);padding:16px 20px">
                    <button type="button" wire:click="closeStock" class="btn btn-ghost">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save stock change</button>
                </div>
            </form>
        </div>
    @endif
</div>
