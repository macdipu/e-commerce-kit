<div style="display:flex;flex-direction:column;gap:20px;max-width:1100px">
    <style>
        .hs .tpl-grid { display: grid; gap: 14px; grid-template-columns: repeat(auto-fill, minmax(230px, 1fr)); }
        .hs .tpl-card { display: flex; flex-direction: column; gap: 8px; padding: 12px; border: 1px solid var(--line); border-radius: 10px; background: var(--surface); }
        .hs .tpl-card.on { border-color: var(--brand); box-shadow: 0 0 0 1px var(--brand); }
        .hs .tpl-thumb { position: relative; display: flex; flex-direction: column; align-items: flex-start; gap: 5px; height: 132px; padding: 16px 14px; border-radius: 8px; overflow: hidden; }
        .hs .tpl-l { display: block; height: 6px; border-radius: 3px; background: rgb(255 255 255 / .85); }
        .hs .tpl-l.w60 { width: 60%; height: 9px; } .hs .tpl-l.w40 { width: 40%; } .hs .tpl-l.w80 { width: 80%; background: #d4d7de; } .hs .tpl-l.w50 { width: 50%; background: #e3e6ee; }
        .hs .tpl-btn { width: 34%; height: 13px; border-radius: 4px; background: rgb(0 0 0 / .35); margin-top: 2px; }
        .hs .tpl-sheet { position: absolute; left: 14px; right: 14px; bottom: -6px; height: 40px; padding: 8px 10px; display: flex; flex-direction: column; gap: 4px; background: #fff; border-radius: 6px 6px 0 0; box-shadow: 0 -2px 8px rgb(0 0 0 / .12); }
        .hs .lp-step { display: inline-grid; place-items: center; width: 24px; height: 24px; margin-right: 8px; border-radius: 999px; background: var(--brand); color: #fff; font-size: 13px; font-weight: 600; }
    </style>

    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end">
        <div style="display:flex;flex-direction:column;gap:4px">
            <a href="{{ route('admin.landing.index') }}" wire:navigate class="link k">← Landing pages</a>
            <h1 class="h1">New landing page</h1>
        </div>
    </div>

    <form wire:submit="create" style="display:flex;flex-direction:column;gap:20px">
        <div class="card">
            <div class="card-h"><span><span class="lp-step">1</span>Name and product</span></div>
            <div class="card-b" style="display:grid;gap:16px;grid-template-columns:repeat(auto-fit,minmax(280px,1fr))">
                <div class="field">
                    <label for="lp-title">Page title</label>
                    <input id="lp-title" type="text" wire:model="title" class="input" placeholder="e.g. Eid offer: buy 2, free delivery" autofocus @error('title') aria-invalid="true" @enderror>
                    <p class="help">Customers see this in the browser tab. The link is made from it; you can change it later.</p>
                    @error('title')<p class="err">{{ $message }}</p>@enderror
                </div>
                @if ($template !== 'copy')
                    <div class="field">
                        <label for="lp-product">Product this page sells</label>
                        <select id="lp-product" wire:model="productId" class="input" @error('productId') aria-invalid="true" @enderror>
                            <option value="">Choose later in the builder</option>
                            @foreach ($products as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach
                        </select>
                        <p class="help">Its photos, price and reviews fill the page. A product with sizes or colours gets one line per choice on the order form. More products can be added later.</p>
                        @error('productId')<p class="err">{{ $message }}</p>@enderror
                    </div>
                @endif
            </div>
        </div>

        <div class="card">
            <div class="card-h"><span><span class="lp-step">2</span>Choose a design</span></div>
            <div class="card-b" style="display:flex;flex-direction:column;gap:16px">
                <div class="tpl-card {{ $template === 'ai' ? 'on' : '' }}" data-start-ai>
                    <label style="display:flex;align-items:flex-start;gap:8px;cursor:pointer">
                        <input type="radio" class="cb mt-0.5" wire:model.live="template" value="ai">
                        <span><span class="v block">Design it with your own AI (ChatGPT, Claude, Gemini…)</span><span class="help block">We give you a short prompt. Your AI writes the page, you bring the file here, we check it and you put your photos in. The order form and prices stay the shop’s own.</span></span>
                    </label>
                </div>
                <div class="tpl-grid" role="radiogroup" aria-label="Design">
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
                    <div class="tpl-card {{ $template === 'copy' ? 'on' : '' }}">
                        <label style="display:flex;align-items:flex-start;gap:8px;cursor:pointer">
                            <input type="radio" class="cb mt-0.5" wire:model.live="template" value="copy">
                            <span><span class="v block">Copy one of my pages</span><span class="help block">Same sections, products and prices, as a new draft.</span></span>
                        </label>
                        @if ($template === 'copy')
                            <div class="field">
                                <label for="lp-copy">Page to copy</label>
                                <select id="lp-copy" wire:model="copyFrom" class="input">
                                    <option value="">Choose a page…</option>
                                    @foreach ($allPages as $p)<option value="{{ $p->id }}">{{ $p->title }}</option>@endforeach
                                </select>
                                @error('copyFrom')<p class="err">{{ $message }}</p>@enderror
                            </div>
                        @endif
                    </div>
                </div>
                @error('template')<p class="err">{{ $message }}</p>@enderror
            </div>
        </div>

        <div style="display:flex;justify-content:flex-end;gap:8px;flex-wrap:wrap">
            <a href="{{ route('admin.landing.index') }}" wire:navigate class="btn btn-ghost">Cancel</a>
            <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="create">{{ $template === 'ai' ? 'Create page and get the prompt' : 'Create page and open the builder' }}</button>
        </div>
    </form>
</div>
