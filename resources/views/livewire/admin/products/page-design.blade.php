@php
    use App\Domain\Catalog\ProductPageDesign;
    $chev = '<svg class="i i-sm" width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path d="m9 6 6 6-6 6"></path></svg>';
    $mono = 'font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:13px;line-height:1.5';
    $pageUrl = $product->url();
@endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <nav class="crumb" aria-label="Breadcrumb"><a href="{{ route('admin.dashboard') }}" wire:navigate>Home</a>{!! $chev !!}<a href="{{ route('admin.products.index') }}" wire:navigate>Products</a>{!! $chev !!}@can(\App\Domain\Access\Permission::EditProducts->value)<a href="{{ route('admin.products.edit', $product) }}" wire:navigate>{{ Str::limit($product->name, 40) }}</a>@else<span>{{ Str::limit($product->name, 40) }}</span>@endcan{!! $chev !!}<b>Design page</b></nav>
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end">
        <div style="display:flex;flex-direction:column;gap:4px;min-width:0"><h1 class="h1" style="overflow-wrap:anywhere">Design page: {{ $product->name }}</h1></div>
        <div style="display:flex;gap:12px;flex-wrap:wrap">
            <a href="{{ $pageUrl }}" target="_blank" rel="noopener" class="btn btn-outline"><x-icon name="external" class="i i-sm" /> View page</a>
            <button type="submit" form="design-form" class="btn btn-primary" wire:loading.attr="disabled" wire:target="save">Save design</button>
        </div>
    </div>

    @if (session('status'))<div class="banner-note good" role="status">{{ session('status') }}</div>@endif
    @if ($errors->any())<div class="banner-note bad" role="alert"><x-icon name="warning" class="i" /> Please fix the highlighted fields below.</div>@endif

    <form id="design-form" wire:submit="save" style="display:flex;flex-direction:column;gap:20px">
        <div style="display:flex;flex-wrap:wrap;gap:20px;align-items:flex-start">
            {{-- Main: blocks and CSS --}}
            <div style="flex:999 1 560px;min-width:0;display:flex;flex-direction:column;gap:20px">
                <section class="card">
                    <div class="card-h">Your blocks <span class="muted" style="font-weight:400">({{ count($blocks) }}/{{ ProductPageDesign::MAX_BLOCKS }})</span></div>
                    <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
                        @forelse ($blocks as $i => $block)
                            <div class="card" style="padding:0;overflow:hidden" wire:key="block-{{ $block['key'] ?? $i }}-{{ $i }}">
                                <div style="display:flex;flex-wrap:wrap;align-items:center;gap:8px;padding:10px 14px;border-bottom:1px solid var(--line)">
                                    <span class="chip c-info">{{ $i + 1 }}</span>
                                    <strong class="v">{{ ProductPageDesign::BLOCKS[$block['type']] ?? $block['type'] }}</strong>
                                    <span style="margin-left:auto;display:flex;gap:4px;flex-wrap:wrap">
                                        <button type="button" class="btn btn-ghost btn-xs" wire:click="moveBlock({{ $i }}, -1)" @disabled($i === 0) aria-label="Move block {{ $i + 1 }} up">↑ Up</button>
                                        <button type="button" class="btn btn-ghost btn-xs" wire:click="moveBlock({{ $i }}, 1)" @disabled($i === count($blocks) - 1) aria-label="Move block {{ $i + 1 }} down">↓ Down</button>
                                        <button type="button" class="btn btn-ghost btn-xs" wire:click="duplicateBlock({{ $i }})" aria-label="Copy block {{ $i + 1 }}">Copy</button>
                                        <button type="button" class="btn btn-danger btn-xs" wire:click="removeBlock({{ $i }})" wire:confirm="Remove this block?" aria-label="Remove block {{ $i + 1 }}">Remove</button>
                                    </span>
                                </div>
                                <div style="padding:14px;display:flex;flex-direction:column;gap:12px">
                                    @switch($block['type'])
                                        @case('text')
                                            <x-rich-editor wire:model="blocks.{{ $i }}.html" id="block-text-{{ $i }}" />
                                            @error('blocks.'.$i.'.html')<span class="err">{{ $message }}</span>@enderror
                                            @break
                                        @case('html')
                                            <label class="field"><span>HTML code</span>
                                                <textarea class="input" rows="10" wire:model="blocks.{{ $i }}.html" spellcheck="false" style="{{ $mono }}" placeholder="<h2 style=&quot;color:#c2410c&quot;>Eid offer</h2>&#10;<p>Pure cotton, hand stitched…</p>&#10;<iframe src=&quot;https://www.youtube.com/embed/…&quot;></iframe>" @error('blocks.'.$i.'.html') aria-invalid="true" @enderror></textarea>
                                                <span class="help">Any HTML with style, class and id. YouTube, Facebook, Vimeo, TikTok and Google Maps embeds work. Scripts, forms and &lt;style&gt; tags are removed for safety (put CSS in the CSS box below).</span>
                                                @error('blocks.'.$i.'.html')<span class="err">{{ $message }}</span>@enderror
                                            </label>
                                            @break
                                        @case('image')
                                            <div style="display:flex;flex-wrap:wrap;gap:14px;align-items:flex-start">
                                                <div style="flex:0 0 160px;position:relative;aspect-ratio:4/3;border:1px dashed var(--line);border-radius:8px;overflow:hidden;display:grid;place-items:center;background:var(--surface-2)">
                                                    @if ($block['path'] !== '')
                                                        <img src="{{ $disk->url($block['path']) }}" alt="" style="width:100%;height:100%;object-fit:cover">
                                                    @else
                                                        <span class="help" style="text-align:center;padding:8px">Click to add a picture</span>
                                                    @endif
                                                    <input type="file" accept="image/png,image/jpeg,image/webp" wire:model="upload" x-on:click="$wire.uploadIndex = {{ $i }}"
                                                           style="position:absolute;inset:0;opacity:0;cursor:pointer;width:100%;height:100%" aria-label="Choose a picture for block {{ $i + 1 }}">
                                                    <div wire:loading wire:target="upload" style="position:absolute;inset:0;background:rgba(255,255,255,.8);display:grid;place-items:center" class="help">Uploading…</div>
                                                </div>
                                                <div style="flex:1 1 240px;min-width:0;display:flex;flex-direction:column;gap:10px">
                                                    <label class="field"><span>Picture description <span class="help">(for Google and screen readers)</span></span><input class="input" type="text" maxlength="200" wire:model="blocks.{{ $i }}.alt" placeholder="{{ $product->name }}"></label>
                                                    <label class="field"><span>Link when tapped <span class="help">(optional)</span></span><input class="input" type="text" wire:model="blocks.{{ $i }}.link" placeholder="#buy or https://…" @error('blocks.'.$i.'.link') aria-invalid="true" @enderror>@error('blocks.'.$i.'.link')<span class="err">{{ $message }}</span>@enderror</label>
                                                    <label class="field"><span>Size</span><select class="input" wire:model="blocks.{{ $i }}.width">@foreach (ProductPageDesign::IMAGE_WIDTHS as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select></label>
                                                </div>
                                            </div>
                                            @if ($uploadIndex === $i)@error('upload')<span class="err">{{ $message }}</span>@enderror @endif
                                            @if ($block['path'] !== '')<p class="help" style="overflow-wrap:anywhere">Picture address (to use in HTML code): {{ $disk->url($block['path']) }}</p>@endif
                                            @break
                                        @case('button')
                                            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px">
                                                <label class="field"><span>Button text</span><input class="input" type="text" maxlength="60" wire:model="blocks.{{ $i }}.text" placeholder="Order now" @error('blocks.'.$i.'.text') aria-invalid="true" @enderror>@error('blocks.'.$i.'.text')<span class="err">{{ $message }}</span>@enderror</label>
                                                <label class="field"><span>Goes to</span><input class="input" type="text" wire:model="blocks.{{ $i }}.link" placeholder="#buy" @error('blocks.'.$i.'.link') aria-invalid="true" @enderror>
                                                    <span class="help">#buy scrolls to the price and order buttons.</span>@error('blocks.'.$i.'.link')<span class="err">{{ $message }}</span>@enderror</label>
                                            </div>
                                            @break
                                    @endswitch
                                </div>
                            </div>
                        @empty
                            <div class="empty">No blocks yet. Add text, pictures, your own HTML code or an order button below.</div>
                        @endforelse

                        <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center">
                            <span class="sub">Add:</span>
                            @foreach (ProductPageDesign::BLOCKS as $type => $label)
                                <button type="button" class="btn btn-outline btn-sm" wire:click="addBlock('{{ $type }}')" @disabled(count($blocks) >= ProductPageDesign::MAX_BLOCKS)>+ {{ $label }}</button>
                            @endforeach
                        </div>
                    </div>
                </section>

                <section class="card">
                    <div class="card-h">CSS for your blocks</div>
                    <div style="padding:20px;display:flex;flex-direction:column;gap:10px">
                        <textarea class="input" rows="8" wire:model="css" spellcheck="false" style="{{ $mono }}" aria-label="CSS for your blocks" placeholder=".hs-page { background: #fff7ed; }&#10;h2 { color: #c2410c; text-align: center; }&#10;.my-offer { border: 2px dashed #f97316; padding: 16px; }" @error('css') aria-invalid="true" @enderror></textarea>
                        <p class="help">Changes only your blocks: it cannot reach the header, price, order buttons or checkout. The whole box is <code>.hs-page</code>; style your own classes from the HTML code too.</p>
                        @error('css')<span class="err">{{ $message }}</span>@enderror
                    </div>
                </section>

                <section class="card">
                    <div class="card-h">CSS for this whole product page <span class="chip c-hold" style="margin-left:6px">Advanced</span></div>
                    <div style="padding:20px;display:flex;flex-direction:column;gap:10px">
                        <textarea class="input" rows="6" wire:model="pageCss" spellcheck="false" style="{{ $mono }}" aria-label="CSS for this whole product page" placeholder="/* Only on this product's page */&#10;#buy button { border-radius: 999px; }" @error('pageCss') aria-invalid="true" @enderror></textarea>
                        <p class="help">Applies to everything on this product's page (only this product). If the page ever looks broken, open it with <a href="{{ $pageUrl }}?safe-mode=1" target="_blank" rel="noopener" class="link">safe mode</a> to see it without your design, then fix or empty this box.</p>
                        @error('pageCss')<span class="err">{{ $message }}</span>@enderror
                    </div>
                </section>
            </div>

            {{-- Side: on/off, placement, hidden parts --}}
            <div style="flex:1 1 340px;min-width:0;display:flex;flex-direction:column;gap:20px">
                <section class="card">
                    <div class="card-h">Show my design</div>
                    <div style="padding:16px 20px;display:flex;flex-direction:column;gap:14px">
                        <x-admin.settings-switch label="Use my design on this product's page" help="Off: the page looks like every other product (nothing is deleted)." wire:model="enabled" />
                        <div style="display:flex;flex-direction:column;gap:10px" role="radiogroup" aria-label="Where your blocks go">
                            <p class="v">Where your blocks go</p>
                            @foreach (ProductPageDesign::PLACEMENTS as $value => [$label, $help])
                                <label class="card" style="padding:12px;display:flex;gap:12px;cursor:pointer{{ $placement === $value ? ';border-color:var(--brand)' : '' }}"><input type="radio" value="{{ $value }}" wire:model.live="placement" class="cb" style="border-radius:50%"><span><span class="v" style="display:block">{{ $label }}</span><span class="help">{{ $help }}</span></span></label>
                            @endforeach
                        </div>
                    </div>
                </section>

                <section class="card">
                    <div class="card-h">Hide on this product's page</div>
                    <div style="padding:16px 20px;display:flex;flex-direction:column;gap:12px">
                        @foreach ($parts as $key => [$label, $help])
                            @if (in_array($key, $shopHidden, true))
                                <x-admin.settings-switch :label="'Hide '.lcfirst($label)" help="Already off for the whole shop (Settings → Storefront)." checked disabled />
                            @else
                                <x-admin.settings-switch :label="'Hide '.lcfirst($label)" :help="$help" wire:model="hide" value="{{ $key }}" />
                            @endif
                        @endforeach
                    </div>
                </section>

                <section class="card">
                    <div class="card-h">Safe by design</div>
                    <ul style="padding:16px 20px 16px 36px;margin:0;display:flex;flex-direction:column;gap:8px;list-style:disc" class="help">
                        <li>The photos, price and order buttons always stay, so orders keep working.</li>
                        <li>Your blocks sit in their own box: their CSS cannot break the rest of the shop.</li>
                        <li>Scripts and forms are removed. Pixels go in Settings → Tracking.</li>
                        <li>Short link for ads (e.g. {{ url('/eid-offer') }}): set it in the product's <b>Search engine (SEO)</b> card.</li>
                    </ul>
                </section>
            </div>
        </div>

        <x-admin.settings-save-bar target="save" label="Save design" message="Changes show on the product page right away." />
    </form>
</div>
