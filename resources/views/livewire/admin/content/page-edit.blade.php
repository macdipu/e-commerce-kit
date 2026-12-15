@php use App\Domain\Content\Models\Page; @endphp
<form wire:submit="save" style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end">
        <div style="display:flex;flex-direction:column;gap:4px;min-width:0">
            <a href="{{ route('admin.content.pages') }}" wire:navigate class="k" style="display:inline-flex;align-items:center;gap:4px"><x-icon name="chevron-left" class="i-sm" /> Pages</a>
            <h1 class="h1" style="overflow:hidden;text-overflow:ellipsis">{{ $pageId ? ($title ?: 'Untitled page') : 'New page' }}</h1>
        </div>
        <div style="display:flex;gap:12px;flex-wrap:wrap">
            @if ($pageId)
                <a href="{{ route('pages.show', $slug) }}" target="_blank" rel="noopener" class="btn btn-outline"><x-icon name="external" class="i" /> View</a>
            @endif
            <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="save">Save page</button>
        </div>
    </div>

    <div style="display:flex;flex-wrap:wrap;gap:20px;align-items:flex-start">
        {{-- Writing area --}}
        <section class="card" style="flex:1 1 560px;min-width:0">
            <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
                <label class="field">
                    <span>Page title</span>
                    <input id="pg-title" class="input" type="text" wire:model="title" @if (! $pageId) x-init="$el.focus()" @endif @error('title') aria-invalid="true" @enderror>
                    @error('title')<span class="err">{{ $message }}</span>@enderror
                </label>
                <label class="field">
                    <span>Page link</span>
                    <input id="pg-slug" class="input" type="text" wire:model="slug" placeholder="made from the title" @error('slug') aria-invalid="true" @enderror>
                    <span class="help">{{ url('/pages/'.($slug ?: '…')) }}</span>
                    @error('slug')<span class="err">{{ $message }}</span>@enderror
                </label>
                <div class="field">
                    <x-rich-editor wire:model="body" id="pg-body" aria-label="Page content" tall />
                    <p class="help">Use <span class="code">{shop_name}</span> <span class="code">{phone}</span> <span class="code">{email}</span> <span class="code">{address}</span> to show your business details.</p>
                    @error('body')<p class="err">{{ $message }}</p>@enderror
                </div>
            </div>
        </section>

        {{-- Settings --}}
        <div style="flex:0 1 320px;min-width:0;display:flex;flex-direction:column;gap:20px">
            <section class="card">
                <div class="card-h">Publish</div>
                <div style="padding:16px 20px;display:flex;flex-direction:column;gap:16px">
                    <div class="row">
                        <div style="min-width:0"><p class="v">Published</p><p class="help">Off = a draft only staff can see.</p></div>
                        <label class="swl"><input type="checkbox" wire:model="isPublished" aria-label="Published"><span class="sw"></span></label>
                    </div>
                    <label class="field">
                        <span>Show in footer</span>
                        <select id="pg-footer" wire:model="footerGroup" class="input">
                            <option value="">Not in footer</option>
                            @foreach (Page::FOOTER_GROUPS as $key => $label)<option value="{{ $key }}">{{ $label }} column</option>@endforeach
                        </select>
                        @error('footerGroup')<span class="err">{{ $message }}</span>@enderror
                    </label>
                    <label class="field">
                        <span>Order in the footer</span>
                        <input id="pg-pos" type="number" min="0" max="999" wire:model="position" class="input">
                        @error('position')<span class="err">{{ $message }}</span>@enderror
                    </label>
                </div>
            </section>

            <section class="card">
                <div class="card-h">Search engine (SEO)</div>
                <div style="padding:16px 20px;display:flex;flex-direction:column;gap:16px">
                    <label class="field"><span>SEO title</span><input id="pg-seo-t" type="text" wire:model="seoTitle" maxlength="160" class="input" placeholder="Page title is used when empty">@error('seoTitle')<span class="err">{{ $message }}</span>@enderror</label>
                    <label class="field"><span>SEO description</span><textarea id="pg-seo-d" wire:model="seoDescription" maxlength="300" rows="3" class="input"></textarea>@error('seoDescription')<span class="err">{{ $message }}</span>@enderror</label>
                </div>
            </section>

            @if ($pageId)
                <button type="button" wire:click="delete" wire:confirm="Delete this page? Links to it will stop working." class="btn btn-danger"><x-icon name="trash" class="i" /> Delete page</button>
            @endif
        </div>
    </div>
</form>
