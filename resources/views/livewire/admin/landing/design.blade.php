@php
    $steps = ['prompt' => 'Tell your AI', 'file' => 'Bring the file', 'photos' => 'Add photos', 'preview' => 'Preview and publish'];
    $shapes = ['square' => 'Square', 'portrait' => 'Tall (4:5)', 'wide' => 'Wide (16:9)', 'natural' => 'As it is, not cut'];
    $live = $page->isLive();
@endphp
<div style="display:flex;flex-direction:column;gap:20px;max-width:1100px">
    <style>
        .hs .ai-steps { display: flex; flex-wrap: wrap; gap: 8px; }
        .hs .ai-step { display: inline-flex; align-items: center; gap: 8px; padding: 8px 14px; border: 1px solid var(--line); border-radius: 999px; background: var(--surface); font-size: 13px; color: var(--muted); }
        .hs .ai-step[aria-current="step"] { border-color: var(--brand); color: var(--ink); font-weight: 600; box-shadow: 0 0 0 1px var(--brand); }
        .hs .ai-step:disabled { opacity: .5; cursor: not-allowed; }
        .hs .ai-n { display: inline-grid; place-items: center; width: 22px; height: 22px; border-radius: 999px; background: var(--brand); color: #fff; font-size: 12px; font-weight: 600; }
        .hs .ai-prompt { width: 100%; min-height: 300px; font-family: ui-monospace, Menlo, Consolas, monospace; font-size: 12.5px; line-height: 1.55; white-space: pre-wrap; }
        .hs .ai-slot { display: flex; flex-direction: column; gap: 10px; padding: 14px; border: 1px solid var(--line); border-radius: 10px; background: var(--surface-2); }
        .hs .ai-thumbs { display: flex; flex-wrap: wrap; gap: 8px; }
        .hs .ai-thumb { position: relative; width: 76px; height: 76px; border-radius: 8px; overflow: hidden; border: 1px solid var(--line); background: var(--surface); }
        .hs .ai-thumb img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .hs .ai-thumb button.x { position: absolute; top: 2px; right: 2px; width: 22px; height: 22px; border-radius: 999px; background: rgb(0 0 0 / .65); color: #fff; font-size: 14px; line-height: 1; }
        .hs .ai-pick { width: 52px; height: 52px; border-radius: 6px; overflow: hidden; border: 1px solid var(--line); padding: 0; }
        .hs .ai-pick img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .hs .ai-pick:hover { border-color: var(--brand); box-shadow: 0 0 0 1px var(--brand); }
        .hs .ai-frame { width: 100%; height: 720px; border: 1px solid var(--line); border-radius: 12px; background: #fff; }
        .hs .ai-frame.phone { width: 390px; max-width: 100%; }
        .hs ol.ai-list { margin: 0; padding-left: 20px; display: flex; flex-direction: column; gap: 6px; }
    </style>

    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end">
        <div style="display:flex;flex-direction:column;gap:4px;min-width:0">
            <a href="{{ route('admin.landing.index') }}" wire:navigate class="link k">← Landing pages</a>
            <h1 class="h1" style="overflow-wrap:anywhere">{{ $page->title }}</h1>
            <span class="k">Designed with your own AI · <span class="chip {{ $live ? 'c-active' : 'c-draft' }}">{{ $live ? 'Live' : 'Not live' }}</span></span>
        </div>
        <a href="{{ route('admin.landing.edit', $page->id) }}" wire:navigate class="btn btn-outline btn-sm">Products and page settings</a>
    </div>

    <nav class="ai-steps" aria-label="Steps">
        @foreach ($steps as $key => $label)
            <button type="button" class="ai-step" wire:click="go('{{ $key }}')" @if ($step === $key) aria-current="step" @endif @disabled(! $ready && in_array($key, ['photos', 'preview'], true))>
                <span class="ai-n">{{ $loop->iteration }}</span>{{ $label }}
            </button>
        @endforeach
    </nav>

    @if ($page->products->isEmpty())
        <div class="banner-note warn"><div><b>No product is chosen for this page yet.</b> The order form and the price need one. <a class="link" href="{{ route('admin.landing.edit', $page->id) }}" wire:navigate>Choose the product</a>, then come back here.</div></div>
    @endif

    {{-- 1. Questions and the prompt --}}
    @if ($step === 'prompt')
        <div class="card">
            <div class="card-h">What photos do you have?</div>
            <div class="card-b" style="display:flex;flex-direction:column;gap:16px">
                <p class="help">Rough numbers are enough. Your AI will leave exactly this many empty photo places in the design, and you put the real photos in afterwards. You do not give any photo to the AI.</p>
                <div style="display:grid;gap:16px;grid-template-columns:repeat(auto-fit,minmax(200px,1fr))">
                    <div class="field">
                        <label for="ai-pp">Product photos</label>
                        <input id="ai-pp" type="number" min="0" max="30" class="input" wire:model.live.debounce.400ms="productPhotos">
                        @error('productPhotos')<p class="err">{{ $message }}</p>@enderror
                    </div>
                    <div class="field">
                        <label for="ai-cp">Photos of other colours or sizes</label>
                        <input id="ai-cp" type="number" min="0" max="30" class="input" wire:model.live.debounce.400ms="colourPhotos">
                        @error('colourPhotos')<p class="err">{{ $message }}</p>@enderror
                    </div>
                    <div class="field">
                        <label for="ai-rp">Screenshots of customer reviews</label>
                        <input id="ai-rp" type="number" min="0" max="30" class="input" wire:model.live.debounce.400ms="reviewPhotos">
                        @error('reviewPhotos')<p class="err">{{ $message }}</p>@enderror
                    </div>
                </div>
                <label class="opt"><input type="checkbox" class="cb" wire:model.live="hasVideo"><span><span class="v block">I have a YouTube video for this page</span><span class="help block">You paste the link later, in step 3.</span></span></label>
            </div>
        </div>

        <div class="card">
            <div class="card-h">Copy this to your AI</div>
            <div class="card-b" style="display:flex;flex-direction:column;gap:14px">
                <ol class="ai-list">
                    <li>Press <b>Copy</b> and paste it into ChatGPT, Claude, Gemini or any other AI you use.</li>
                    <li>Under it, write in your own words how the page should look and what it should say. Bangla is fine.</li>
                    <li>Ask for changes until you like it, then save the answer as an <b>.html file</b> (or copy the code) and bring it to step 2.</li>
                </ol>
                <textarea class="input ai-prompt" readonly aria-label="Prompt for your AI" x-ref="prompt">{{ $prompt }}</textarea>
                <div style="display:flex;flex-wrap:wrap;gap:8px;justify-content:space-between">
                    <button type="button" class="btn btn-outline" x-data
                            x-on:click="(navigator.clipboard ? navigator.clipboard.writeText(@js($prompt)) : Promise.reject()).then(() => $dispatch('hs-toast', { message: 'Copied. Paste it into your AI.' })).catch(() => { const t = $root.closest('.card').querySelector('textarea'); t.select(); document.execCommand('copy'); $dispatch('hs-toast', { message: 'Copied.' }); })"><x-icon name="copy" class="i-sm" /> Copy</button>
                    <button type="button" class="btn btn-primary" wire:click="saveAnswers">I have the file →</button>
                </div>
            </div>
        </div>
    @endif

    {{-- 2. Upload or paste, and the check --}}
    @if ($step === 'file')
        <div class="card">
            <div class="card-h">Bring the file your AI wrote</div>
            <div class="card-b" style="display:flex;flex-direction:column;gap:16px">
                @if ($changed)
                    <div class="banner-note" data-design-changed><div><b>The saved design no longer matches the one that was checked,</b> so shoppers are not shown it: the page shows only the order form. Bring the file from your AI again to check and save it.</div></div>
                @endif
                @if ($ready)
                    <div class="banner-note"><div>This page already has a design. A new file replaces it; photos stay in photo places that keep the same name.</div></div>
                @endif
                <div class="field" x-data="{ reading: false, tooBig: false }">
                    <label for="ai-file">Choose the .html file</label>
                    {{-- The browser reads the file as text; it is checked like pasted code. --}}
                    <input id="ai-file" type="file" accept=".html,.htm,.txt,text/html,text/plain" class="input"
                           x-on:change="const f = $event.target.files[0]; if (!f) return; tooBig = f.size > 500000; if (tooBig) return; reading = true; f.text().then((t) => $wire.set('code', t, false)).then(() => $wire.check()).finally(() => { reading = false; $event.target.value = ''; })">
                    <span x-show="reading" x-cloak class="help">Checking…</span>
                    <p x-show="tooBig" x-cloak class="err">The file is too big. A page file is normally under 400 KB.</p>
                </div>
                <div class="field">
                    <label for="ai-code">Or paste the code</label>
                    <textarea id="ai-code" rows="8" class="input" style="font-family:ui-monospace,Menlo,Consolas,monospace;font-size:12.5px" wire:model="code" placeholder="<!DOCTYPE html>…"></textarea>
                    @error('code')<p class="err">{{ $message }}</p>@enderror
                </div>
                <div><button type="button" class="btn btn-primary" wire:click="check" wire:loading.attr="disabled" wire:target="check">Check the page</button></div>
            </div>
        </div>

        @if ($checked && $problems !== [])
            <div class="card" data-design-problems>
                <div class="card-h">{{ count($problems) }} {{ count($problems) === 1 ? 'thing' : 'things' }} to fix before this page can be used</div>
                <div class="card-b" style="display:flex;flex-direction:column;gap:14px">
                    <ol class="ai-list">@foreach ($problems as $problem)<li>{{ $problem }}</li>@endforeach</ol>
                    <div class="banner-note warn" style="flex-direction:column">
                        <b>You do not need to fix this yourself.</b>
                        <span>Copy this message, send it to your AI in the same chat, and bring the new file here.</span>
                        <textarea class="input" rows="6" readonly style="font-family:ui-monospace,Menlo,Consolas,monospace;font-size:12.5px" aria-label="Message for your AI">{{ $fixMessage }}</textarea>
                        <div><button type="button" class="btn btn-outline btn-sm" x-data
                                     x-on:click="(navigator.clipboard ? navigator.clipboard.writeText(@js($fixMessage)) : Promise.reject()).then(() => $dispatch('hs-toast', { message: 'Copied. Send it to your AI.' })).catch(() => { const t = $root.closest('.banner-note').querySelector('textarea'); t.select(); document.execCommand('copy'); })"><x-icon name="copy" class="i-sm" /> Copy the message</button></div>
                    </div>
                </div>
            </div>
        @elseif ($checked)
            <div class="banner-note good" data-design-ok style="flex-direction:column">
                <b>No problems. This page can be used.</b>
                <span>{{ count($places) }} photo {{ count($places) === 1 ? 'place' : 'places' }} found. Next: put your photos in.</span>
                <div><button type="button" class="btn btn-primary btn-sm" wire:click="go('photos')">Add photos →</button></div>
            </div>
        @endif
        @if ($checked && $notes !== [])
            <div class="card">
                <div class="card-h">Good to know</div>
                <div class="card-b"><ul class="ai-list" style="list-style:disc">@foreach ($notes as $note)<li>{{ $note }}</li>@endforeach</ul></div>
            </div>
        @endif
    @endif

    {{-- 3. Photos into the photo places --}}
    @if ($step === 'photos' && $ready)
        <div class="card">
            <div class="card-h">Put your photos in<span class="sp k">{{ count($places) - $emptyCount }} of {{ count($places) }} filled</span></div>
            <div class="card-b" style="display:flex;flex-direction:column;gap:14px">
                <p class="help">Each box below is a place your design left open for a photo. Photos are cut to the shape of the place by themselves, from the middle; “As it is” places are never cut. A place left empty is simply hidden from visitors.</p>
                @error('photoUploads')<p class="err">{{ $message }}</p>@enderror
                @error('photoUploads.*')<p class="err">{{ $message }}</p>@enderror
                @forelse ($places as $slot)
                    @php $many = $slot['kind'] === 'photos'; @endphp
                    <div class="ai-slot" wire:key="slot-{{ $slot['name'] }}" data-slot="{{ $slot['name'] }}">
                        <div style="display:flex;flex-wrap:wrap;gap:6px 12px;align-items:center">
                            <span class="v">{{ $slot['note'] !== '' ? $slot['note'] : $slot['name'] }}</span>
                            <span class="chip c-info">{{ $many ? ($slot['show'] === 'grid' ? 'Several photos, grid' : 'Several photos, slideshow') : 'One photo' }}</span>
                            <span class="chip c-draft">{{ $shapes[$slot['shape']] ?? $slot['shape'] }}</span>
                            @if ($slot['urls'] === [])<span class="chip c-cancelled">Empty</span>@endif
                        </div>
                        @if ($slot['urls'] !== [])
                            <div class="ai-thumbs">
                                @foreach ($slot['urls'] as $i => $url)
                                    <div class="ai-thumb"><img src="{{ $url }}" alt=""><button type="button" class="x" wire:click="removePhoto('{{ $slot['name'] }}', {{ $i }})" aria-label="Remove photo">×</button></div>
                                @endforeach
                            </div>
                        @endif
                        <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center">
                            <label class="btn btn-outline btn-sm" style="cursor:pointer">
                                <x-icon name="plus" class="i-sm" /> {{ $many ? 'Upload photos' : ($slot['urls'] === [] ? 'Upload a photo' : 'Change the photo') }}
                                <input type="file" class="sr-only" accept="image/jpeg,image/png,image/webp" @if ($many) multiple @endif
                                       x-on:click="$wire.startPhotos('{{ $slot['name'] }}')" wire:model="photoUploads">
                            </label>
                            <span wire:loading wire:target="photoUploads" class="help">Uploading…</span>
                            @if ($productPhotoChoices->isNotEmpty())
                                <span class="k">or a product photo:</span>
                                @foreach ($productPhotoChoices->take(8) as $image)
                                    <button type="button" class="ai-pick" wire:click="useProductPhoto('{{ $slot['name'] }}', {{ $image->id }})" aria-label="Use this product photo"><img src="{{ $image->url('card') }}" alt="" loading="lazy"></button>
                                @endforeach
                            @endif
                        </div>
                    </div>
                @empty
                    <div class="empty"><p>This design has no photo places. Ask your AI to add some, or continue to the preview.</p></div>
                @endforelse

                @if ($needsVideo)
                    <div class="ai-slot">
                        <div class="field">
                            <label for="ai-video">YouTube video link</label>
                            <div style="display:flex;flex-wrap:wrap;gap:8px">
                                <input id="ai-video" type="url" class="input" style="flex:1;min-width:220px" wire:model="videoUrl" placeholder="https://www.youtube.com/watch?v=…">
                                <button type="button" class="btn btn-outline" wire:click="saveVideo">Save video</button>
                            </div>
                            <span class="help">Empty: the video place is hidden from visitors.</span>
                            @error('videoUrl')<p class="err">{{ $message }}</p>@enderror
                        </div>
                    </div>
                @endif
                <div style="display:flex;justify-content:flex-end"><button type="button" class="btn btn-primary" wire:click="go('preview')">Preview the page →</button></div>
            </div>
        </div>
    @endif

    {{-- 4. Preview and publish --}}
    @if ($step === 'preview' && $ready)
        <div class="card" x-data="{ phone: true, wide: null }" x-on:message.window="if ($event.origin === location.origin && $event.data && $event.data.lp === 'fit') wide = $event.data.wide">
            <div class="card-h">Preview
                <span class="sp" style="display:flex;gap:8px;align-items:center">
                    <span class="seg-tabs seg-sm" role="group" aria-label="Screen size">
                        <button type="button" :aria-pressed="phone ? 'true' : 'false'" x-on:click="phone = true">Phone</button>
                        <button type="button" :aria-pressed="phone ? 'false' : 'true'" x-on:click="phone = false">Computer</button>
                    </span>
                    <a href="{{ $previewUrl }}" target="_blank" rel="noopener" class="btn btn-ghost btn-sm"><x-icon name="eye" class="i-sm" /> Open in a new tab</a>
                </span>
            </div>
            <div class="card-b" style="display:flex;flex-direction:column;gap:14px">
                @if ($emptyCount > 0)
                    <div class="banner-note warn"><div><b>{{ $emptyCount }} photo {{ $emptyCount === 1 ? 'place is' : 'places are' }} still empty.</b> You see them here as dashed boxes. Visitors will not see them at all. <button type="button" class="link" wire:click="go('photos')">Add photos</button></div></div>
                @endif
                <template x-if="wide > 0"><div class="banner-note warn" data-design-wide><div><b>Part of the design is wider than the screen and gets cut off.</b> Send this to your AI: “Some parts are wider than a 360px phone screen. Make every section fit the screen width.”</div></div></template>
                <div style="display:flex;justify-content:center;background:var(--surface-2);border-radius:12px;padding:12px">
                    <iframe class="ai-frame" :class="phone ? 'phone' : ''" src="{{ $previewUrl }}" title="Page preview" wire:key="frame-{{ $design->updated_at?->timestamp }}"></iframe>
                </div>
                @error('publish')<p class="err">{{ $message }}</p>@enderror
                <div style="display:flex;flex-wrap:wrap;gap:8px;justify-content:space-between;align-items:center">
                    <button type="button" class="btn btn-ghost btn-sm" style="color:var(--bad)" wire:click="removeDesign" wire:confirm="Remove this design and go back to a page made of blocks? The file and its photo choices are deleted.">Remove this design</button>
                    <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center">
                        <span class="code" style="overflow-wrap:anywhere">/landing/{{ $page->slug }}</span>
                        @if ($page->status === 'active')
                            <button type="button" class="btn btn-outline" wire:click="unpublish">Hide from visitors</button>
                        @else
                            <button type="button" class="btn btn-primary" wire:click="publish">Publish the page</button>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
