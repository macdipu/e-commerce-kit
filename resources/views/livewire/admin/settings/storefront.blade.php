@php
    // The design's homepage list also names these; not built yet (shown switched off and disabled).
    $comingSoon = ['New arrivals', 'Newsletter signup'];
    $last = count($orderList) - 1;
@endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end"><div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Storefront</h1></div><div style="display:flex;gap:12px;flex-wrap:wrap"></div></div>

    <form wire:submit="save" style="display:flex;flex-direction:column;gap:20px">
        <div style="display:flex;flex-wrap:wrap;gap:20px;align-items:flex-start">
            <div style="flex:1 1 480px;min-width:0;display:flex;flex-direction:column;gap:20px">
                {{-- Home page builder: drag (or ↑ ↓) to reorder, switch sections on/off, edit headings and counts.
                     Nothing changes on the shop until Save. Order rules live in App\Domain\Content\HomeLayout. --}}
                <x-admin.settings-card title="Homepage sections" sub="Drag the handle (or use the arrows) to change the order. Changes show on your shop after you save.">
                    <x-slot:actions>
                        <button type="button" class="btn btn-ghost btn-sm" wire:click="resetOrder" wire:confirm="Put the sections back in their original order? (Saved when you press Save.)">Reset order</button>
                        <a href="{{ route('home') }}" target="_blank" rel="noopener" class="btn btn-ghost btn-sm"><x-admin.lucide name="external" class="i i-sm" /> View home page</a>
                    </x-slot:actions>
                    <div x-data="hsSortable('moveSection')" data-home-sections>
                        @foreach ($orderList as $i => $key)
                            @php($own = $blocks[$key] ?? null)
                            @php($def = $own ? ['label' => \App\Domain\Content\HomeBlocks::label($own), 'help' => 'Your own section: '.mb_strtolower(\App\Domain\Content\HomeBlocks::KINDS[$own['kind']]).'.'] : $homeSections[$key])
                            <div @class(['row sort-row', 'is-off' => $own && ! $own['on']]) data-sort-row data-key="{{ $key }}" wire:key="home-sec-{{ $key }}" @unless ($own) :class="{ 'is-off': ! $wire.sections['{{ $def['toggle'] }}'] }" @endunless>
                                <button type="button" class="icon-btn icon-btn-sm sort-handle" aria-label="Drag to move {{ $def['label'] }}" title="Drag to move"
                                        @pointerdown="start($event, {{ $i }})" @pointermove="move($event)" @pointerup="drop()" @pointercancel="cancel()"><x-admin.lucide name="grip" /></button>
                                <div style="flex:1;min-width:0;display:flex;flex-direction:column;gap:8px">
                                    <div><p class="v">{{ $def['label'] }}</p><p class="help">{{ $def['help'] }}@if ($own) <button type="button" class="link" wire:click="editBlock('{{ $key }}')" aria-label="Edit {{ $def['label'] }}">Edit</button>@endif</p></div>
                                    @if (isset($def['title']) || isset($def['counts']))
                                        <div style="display:flex;flex-wrap:wrap;gap:8px">
                                            @isset($def['title'])
                                                <label style="flex:1 1 200px;min-width:0"><span class="sr-only">{{ $def['label'] }} heading</span>
                                                    <input type="text" class="input" wire:model="titles.{{ $key }}" maxlength="{{ \App\Domain\Content\HomeLayout::TITLE_MAX }}" placeholder="Heading: {{ $def['title'] }}" aria-label="{{ $def['label'] }} heading"></label>
                                            @endisset
                                            @isset($def['counts'])
                                                <label style="flex:0 0 auto"><span class="sr-only">{{ $def['label'] }}: how many products</span>
                                                    <select class="input" wire:model="counts.{{ $key }}" aria-label="{{ $def['label'] }}: how many products">
                                                        @foreach ($def['counts'] as $n)<option value="{{ $n }}">{{ $n }} products</option>@endforeach
                                                    </select></label>
                                            @endisset
                                        </div>
                                        @error('titles.'.$key)<p class="err">{{ $message }}</p>@enderror
                                        @error('counts.'.$key)<p class="err">{{ $message }}</p>@enderror
                                    @endif
                                </div>
                                <div style="display:flex;flex-direction:column;gap:2px">
                                    <button type="button" class="icon-btn icon-btn-sm" wire:click="moveSection({{ $i }}, {{ $i - 1 }})" @disabled($i === 0) aria-label="Move {{ $def['label'] }} up" title="Move up"><x-admin.lucide name="arrow-up" class="i i-sm" /></button>
                                    <button type="button" class="icon-btn icon-btn-sm" wire:click="moveSection({{ $i }}, {{ $i + 1 }})" @disabled($i === $last) aria-label="Move {{ $def['label'] }} down" title="Move down"><x-admin.lucide name="arrow-down" class="i i-sm" /></button>
                                </div>
                                @if ($own)
                                    <label class="swl"><input type="checkbox" aria-label="Show {{ $def['label'] }}" wire:click="toggleBlock('{{ $key }}')" @checked($own['on'])><span class="sw"></span></label>
                                @else
                                    <label class="swl"><input type="checkbox" aria-label="Show {{ $def['label'] }}" wire:model="sections.{{ $def['toggle'] }}"><span class="sw"></span></label>
                                @endif
                            </div>
                        @endforeach
                    </div>
                    <div><button type="button" class="btn btn-outline btn-sm" wire:click="newBlock"><x-admin.lucide name="plus" class="i i-sm" /> Add your own section</button></div>
                    @foreach ($comingSoon as $label)
                        <div class="row" title="Coming soon" wire:key="sec-soon-{{ $loop->index }}"><div style="min-width:0"><p class="v">{{ $label }}</p><p class="help">Coming soon</p></div><label class="swl"><input type="checkbox" disabled aria-label="{{ $label }} (coming soon)"><span class="sw"></span></label></div>
                    @endforeach
                </x-admin.settings-card>

                <x-admin.settings-card title="Product cards">
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">
                        <x-admin.settings-field label="Cards per row (desktop)" for="sf-cols" error="cardsPerRow">
                            <select id="sf-cols" class="input" wire:model="cardsPerRow">
                                @foreach ([4, 3, 5] as $n)<option value="{{ $n }}">{{ $n }}</option>@endforeach
                            </select>
                        </x-admin.settings-field>
                        <x-admin.settings-field label="Image shape" for="sf-shape" error="imageShape">
                            <select id="sf-shape" class="input" wire:model="imageShape">
                                <option value="square">Square</option>
                                <option value="portrait">Portrait</option>
                            </select>
                        </x-admin.settings-field>
                        <x-admin.settings-field label="Quick add button" for="sf-quick" error="quickAdd">
                            <select id="sf-quick" class="input" wire:model="quickAdd">
                                <option value="hover" disabled>Show on hover (coming soon)</option>
                                <option value="always">Always show</option>
                                <option value="hide">Hide</option>
                            </select>
                        </x-admin.settings-field>
                    </div>
                    <x-admin.settings-switch label="Show discount badge" wire:model="showDiscountBadge" />
                    <x-admin.settings-switch label="Show stock left when low" wire:model="showStockLeft" />
                </x-admin.settings-card>

                {{-- Extra: what the product page shows (App\Domain\Content\ProductPageOptions). --}}
                <x-admin.settings-card title="Product page">
                    <x-admin.settings-field label="Buy buttons" for="sf-buttons" error="buyButtons">
                        <select id="sf-buttons" class="input" wire:model="buyButtons">
                            @foreach ($buttonChoices as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                        </select>
                    </x-admin.settings-field>
                    @foreach ($productPartLabels as $part => [$label, $help])
                        <x-admin.settings-switch :label="$label" :help="$help" wire:model="productParts.{{ $part }}" wire:key="pp-{{ $part }}" />
                    @endforeach
                </x-admin.settings-card>

                {{-- The products on the shelf of the home page (ShopWindow). --}}
                <x-admin.settings-card title="Shop window" sub="Products on a shelf on your home page. Move it or switch it off under Homepage sections. Hidden and sold-out products are left out by themselves.">
                    <x-admin.settings-field label="Products" for="sw-search" error="windowSearch" :help="'Up to '.\App\Domain\Content\ShopWindow::MAX_PRODUCTS.'. The first '.\App\Domain\Content\ShopWindow::SHOWN.' that can be bought are “Our picks”. Cheaper products and bundles you choose also come first in their own tab. Empty: filled in by itself, new every day.'">
                        <input id="sw-search" class="input" type="search" wire:model.live.debounce.300ms="windowSearch" placeholder="Type a product name" autocomplete="off">
                        @foreach ($windowFound as $id => $name)<button type="button" class="pop-i" wire:key="swf-{{ $id }}" wire:click="addWindowProduct({{ $id }})">{{ $name }}</button>@endforeach
                        @if ($windowChosen->isNotEmpty())<div style="display:flex;flex-wrap:wrap;gap:6px;margin-top:4px">@foreach ($windowChosen as $id => $name)<span class="tag" wire:key="swp-{{ $id }}">{{ $name }} <button type="button" wire:click="removeWindowProduct({{ $id }})" aria-label="Remove {{ $name }}" style="margin-left:4px">×</button></span>@endforeach</div>@endif
                    </x-admin.settings-field>
                    <x-admin.settings-field label="“Under” tab: price ({{ \App\Domain\Support\Money::symbol() }})" for="sw-under" error="windowUnder" help="Shows products cheaper than this. Empty: no such tab.">
                        <input id="sw-under" class="input" type="text" inputmode="decimal" wire:model="windowUnder" maxlength="12">
                    </x-admin.settings-field>
                </x-admin.settings-card>

                {{-- Headline: beside the shop window, or in the banner's place. --}}
                <x-admin.settings-card title="Home page headline" sub="Shown beside the shop window. The picture is used only when no top-slider banner is active.">
                    <x-admin.settings-field label="Headline" for="sf-title" error="heroTitle">
                        <input id="sf-title" class="input" type="text" wire:model="heroTitle" maxlength="120">
                    </x-admin.settings-field>
                    <x-admin.settings-field label="Sub-text" for="sf-sub" error="heroSubtitle">
                        <textarea id="sf-sub" class="input" rows="2" wire:model="heroSubtitle" maxlength="300"></textarea>
                    </x-admin.settings-field>
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">
                        <x-admin.settings-field label="Button text" for="sf-cta" error="heroCta">
                            <input id="sf-cta" class="input" type="text" wire:model="heroCta" maxlength="40" placeholder="Shop now">
                        </x-admin.settings-field>
                        <x-admin.settings-field as="div" label="Picture (optional)" for="sf-img" error="heroImage">
                            @if ($heroUrl)
                                <div style="display:flex;align-items:center;gap:12px">
                                    <img src="{{ $heroUrl }}" alt="" style="height:64px;border-radius:8px;object-fit:cover">
                                    <button type="button" wire:click="removeHeroImage" wire:confirm="Remove the picture?" class="btn btn-danger btn-xs">Remove</button>
                                </div>
                            @endif
                            <input id="sf-img" type="file" wire:model="heroImage" accept="image/jpeg,image/png,image/webp" style="font-size:13px">
                        </x-admin.settings-field>
                    </div>
                </x-admin.settings-card>
            </div>

            <div style="flex:0 1 340px;min-width:0;display:flex;flex-direction:column;gap:20px">
                <x-admin.settings-card title="Header & footer">
                    <x-admin.settings-switch label="Announcement bar" wire:model.live="announcementOn" />
                    @if ($announcementOn)
                        {{-- Extra: the bar's text (also in Marketing → Banners). --}}
                        <x-admin.settings-field label="Announcement text" for="sf-ann" error="announcement" help="Leave empty to hide the bar.">
                            <input id="sf-ann" class="input" type="text" wire:model="announcement" maxlength="200" placeholder="e.g. Free delivery over {{ \App\Domain\Support\Money::symbol() }}2,500">
                        </x-admin.settings-field>
                    @endif
                    <x-admin.settings-switch label="Search bar" wire:model="showSearch" />
                    <x-admin.settings-switch label="WhatsApp chat button" :help="$whatsappSet ? null : 'Add a WhatsApp number in Business settings first.'" wire:model="showWhatsappButton" />
                    <x-admin.settings-field label="Facebook page" for="sf-fb" error="facebookUrl">
                        <input id="sf-fb" class="input" type="text" wire:model="facebookUrl" placeholder="facebook.com/yourshop">
                    </x-admin.settings-field>
                    <x-admin.settings-field label="Instagram" for="sf-ig" error="instagramUrl">
                        <input id="sf-ig" class="input" type="text" wire:model="instagramUrl" placeholder="instagram.com/yourshop">
                    </x-admin.settings-field>
                </x-admin.settings-card>

                {{-- Extra: footer columns and floating buttons (App\Domain\Content\ShopLayoutOptions). --}}
                <x-admin.settings-card title="Footer & buttons">
                    <x-admin.settings-switch label="Full footer" help="Off: only the bottom line (copyright and payment marks)." wire:model.live="footerFull" />
                    @if ($footerFull)
                        @foreach ($footerColumnLabels as $key => $label)
                            <x-admin.settings-switch :label="$label" wire:model="footerColumns.{{ $key }}" wire:key="fc-{{ $key }}" />
                        @endforeach
                    @endif
                    @foreach ($shopButtonLabels as $key => [$label, $help])
                        <x-admin.settings-switch :label="$label" :help="$help" wire:model="shopButtons.{{ $key }}" wire:key="sb-{{ $key }}" />
                    @endforeach
                </x-admin.settings-card>

                {{-- Extra: the owner's own CSS (App\Domain\Content\CustomCss). Own Save button; needs the settings permission. --}}
                @if ($canEditCss)
                    <x-admin.settings-card title="Custom CSS" sub="For small style changes, e.g. .bg-accent { background: #0a7c3e; }. HTML and scripts are not allowed here.">
                        <x-admin.settings-field label="CSS" for="sf-css" error="customCss" help="If the shop looks broken after a change, open it in safe mode (without this CSS) and fix or switch it off.">
                            <textarea id="sf-css" class="input" rows="8" wire:model="customCss" maxlength="{{ \App\Domain\Content\CustomCss::MAX }}" spellcheck="false" style="font-family:ui-monospace,Consolas,monospace;font-size:13px;height:auto"></textarea>
                        </x-admin.settings-field>
                        <x-admin.settings-switch label="Use this CSS on the shop" wire:model="customCssOn" />
                        <div style="display:flex;flex-wrap:wrap;gap:8px;justify-content:space-between;align-items:center">
                            <a href="{{ route('home', [\App\Domain\Content\CustomCss::SAFE_MODE_PARAM => 1]) }}" target="_blank" rel="noopener" class="link" style="font-size:13px">Open shop in safe mode</a>
                            <button type="button" class="btn btn-primary btn-sm" wire:click="saveCss" wire:loading.attr="disabled" wire:target="saveCss">Save CSS</button>
                        </div>
                    </x-admin.settings-card>
                @endif

                {{-- Extra: order tracking page privacy. --}}
                <x-admin.settings-card title="Order tracking page">
                    <x-admin.settings-switch label="Ask for an SMS code first" help="Extra privacy. Each check costs one SMS and needs SMS set up." wire:model="trackRequiresOtp" />
                    <p class="help">Customers track orders at <a href="{{ route('orders.track') }}" target="_blank" class="link">{{ route('orders.track') }}</a>.</p>
                </x-admin.settings-card>
            </div>
        </div>

        <x-admin.settings-save-bar target="save,heroImage">
            <button type="button" class="btn btn-ghost" x-data x-on:click="$dispatch('hs-preview')" wire:loading.attr="disabled" wire:target="preview"><x-admin.lucide name="eye" class="i i-sm" /> Preview</button>
        </x-admin.settings-save-bar>
    </form>

    @if ($blockKey !== null)
        @include('livewire.admin.settings.home-block-window')
    @endif

    {{-- Preview before saving: the real shop in a frame, with this page's unsaved choices (App\Domain\Content\StorefrontPreview).
         Only this staff member sees them; closing the window ends the preview. --}}
    <div wire:ignore x-data="{
            open: false, src: '', width: '100%',
            async show() {
                const ok = await $wire.preview();
                if (! ok) { $dispatch('hs-toast', { message: 'Fix the marked fields first.' }); return; }
                this.src = @js(route('home')) + '?preview=' + Date.now();
                this.open = true;
            },
            close() { this.open = false; this.src = ''; $wire.endPreview(); },
        }" x-on:hs-preview.window="show()" x-on:keydown.escape.window="open && close()">
        <template x-if="open">
            <div class="modal-bg" style="padding:12px" role="dialog" aria-modal="true" aria-labelledby="pv-title">
                <div class="modal" style="max-width:1400px;height:calc(100dvh - 24px);display:flex;flex-direction:column;overflow:hidden">
                    <div class="card-h" style="flex-wrap:wrap;gap:8px">
                        <span id="pv-title">Preview <span class="help" style="font-weight:400">· not saved yet, only you see it</span></span>
                        <span class="sp" style="display:flex;flex-wrap:wrap;gap:6px;align-items:center">
                            <span role="group" aria-label="Screen size" style="display:flex;gap:4px">
                                <button type="button" class="btn btn-sm" :class="width === '390px' ? 'btn-primary' : 'btn-ghost'" x-on:click="width = '390px'" :aria-pressed="width === '390px'">Phone</button>
                                <button type="button" class="btn btn-sm" :class="width === '820px' ? 'btn-primary' : 'btn-ghost'" x-on:click="width = '820px'" :aria-pressed="width === '820px'">Tablet</button>
                                <button type="button" class="btn btn-sm" :class="width === '100%' ? 'btn-primary' : 'btn-ghost'" x-on:click="width = '100%'" :aria-pressed="width === '100%'">Desktop</button>
                            </span>
                            <button type="button" class="icon-btn icon-btn-sm" x-on:click="close()" aria-label="Close preview" title="Close"><x-admin.lucide name="x" /></button>
                        </span>
                    </div>
                    <div style="flex:1;min-height:0;background:var(--surface-2);display:flex;justify-content:center;overflow:auto">
                        <iframe :src="src" title="Shop preview" data-preview-frame :style="`width:${width};max-width:100%;height:100%;border:0;background:#fff`"></iframe>
                    </div>
                </div>
            </div>
        </template>
    </div>
</div>
