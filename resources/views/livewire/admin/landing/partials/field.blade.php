{{-- One editable field of a landing block. $field (definition), $path (wire:model path), $value --}}
@php
    $id = 'f-'.str_replace('.', '-', $path);
    $wide = in_array($field['type'], ['textarea', 'html', 'image', 'video', 'toggle'], true);
    $live = 'wire:model.live.debounce.600ms';
@endphp
<div class="field" @if ($wide) style="grid-column:1/-1" @endif>
    @unless (in_array($field['type'], ['image', 'toggle'], true))
        <label for="{{ $id }}">{{ $field['label'] }} @if ($field['required'] ?? false)<span class="bad" aria-hidden="true">*</span>@endif</label>
    @endunless
    @switch($field['type'])
        @case('textarea')
            <textarea id="{{ $id }}" rows="3" {{ $live }}="{{ $path }}" class="input" @error($path) aria-invalid="true" @enderror></textarea>
            @break
        @case('html')
            <x-rich-editor wire:model="{{ $path }}" :id="$id" />
            @break
        @case('select')
            <select id="{{ $id }}" wire:model.live="{{ $path }}" class="input">
                @foreach ($field['options'] as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach
            </select>
            @break
        @case('toggle')
            <div class="row" style="padding:4px 0;border:0">
                <label for="{{ $id }}" class="v" style="min-width:0">{{ $field['label'] }}</label>
                <label class="swl"><input id="{{ $id }}" type="checkbox" wire:model.live="{{ $path }}"><span class="sw"></span></label>
            </div>
            @break
        @case('color')
            <div style="display:flex;gap:8px;align-items:center">
                <input id="{{ $id }}" type="color" wire:model.live.debounce.300ms="{{ $path }}" style="width:44px;height:38px;padding:2px;border:1px solid var(--line);border-radius:8px;background:var(--surface);cursor:pointer">
                <input type="text" wire:model.live.debounce.600ms="{{ $path }}" class="input" style="font-family:var(--mono,monospace);max-width:120px" maxlength="7" aria-label="{{ $field['label'] }} code" @error($path) aria-invalid="true" @enderror>
                @if (($field['clearable'] ?? false) && filled($value))<button type="button" class="btn btn-ghost btn-sm" wire:click="$set('{{ $path }}', '')">Clear</button>@endif
            </div>
            @break
        @case('datetime')
            <input id="{{ $id }}" type="datetime-local" wire:model.live="{{ $path }}" class="input" @error($path) aria-invalid="true" @enderror>
            @break
        @case('image')
            {{-- Drop zone like the design: drop a file or browse. --}}
            <span class="label" style="font-size:13px;font-weight:500">{{ $field['label'] }}</span>
            <div class="drop" x-data="{ over: false }" :class="{ 'over': over }"
                 x-on:dragover.prevent="over = true" x-on:dragleave.prevent="over = false"
                 x-on:drop.prevent="over = false; if (! $event.dataTransfer.files.length) return; $wire.uploadTarget = '{{ $path }}'; $refs.file.files = $event.dataTransfer.files; $refs.file.dispatchEvent(new Event('change', { bubbles: true }))">
                @if ($value)
                    <img src="{{ Storage::disk(config('hellosquare.media_disk'))->url($value) }}" alt="" style="height:96px;max-width:100%;border-radius:8px;object-fit:cover;border:1px solid var(--line)">
                    <button type="button" wire:click="$set('{{ $path }}', '')" class="btn btn-ghost btn-sm" style="color:var(--bad)"><x-icon name="trash" class="i-sm" /> Remove photo</button>
                @else
                    <span class="tile t-soft"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2"></rect><circle cx="9" cy="9" r="2"></circle><path d="m21 15-3.1-3.1a2 2 0 0 0-2.8 0L6 21"></path></svg></span>
                @endif
                <span>{{ $value ? 'Drop a new photo' : 'Drop a photo' }} or <label class="link" style="cursor:pointer" for="{{ $id }}">browse</label></span>
                <input id="{{ $id }}" x-ref="file" type="file" accept="image/png,image/jpeg,image/webp" wire:model="upload"
                       x-on:click="$wire.uploadTarget = '{{ $path }}'" class="sr-only">
                <span class="help">JPG, PNG or WebP. Large photos are made smaller for you.</span>
                <span wire:loading wire:target="upload" class="help">Uploading…</span>
            </div>
            @break
        @case('video')
            <div class="drop" x-data="hsVideoUpload(@js($path), @js(route('admin.landing.video')), @js(csrf_token()), {{ \App\Http\Controllers\Admin\LandingVideoController::chunkBytes() }}, {{ \App\Http\Controllers\Admin\LandingVideoController::maxBytes() }})"
                 x-on:dragover.prevent x-on:drop.prevent="send($event.dataTransfer.files[0])">
                @if ($value)
                    <video src="{{ Storage::disk(config('hellosquare.media_disk'))->url($value) }}" preload="metadata" muted style="height:110px;max-width:100%;border-radius:8px;background:#000"></video>
                    <button type="button" wire:click="$set('{{ $path }}', '')" class="btn btn-ghost btn-sm" style="color:var(--bad)"><x-icon name="trash" class="i-sm" /> Remove video</button>
                @else
                    <span class="tile t-soft"><x-icon name="video" class="i" /></span>
                @endif
                <span>{{ $value ? 'Drop a new video' : 'Drop a video' }} or <label class="link" style="cursor:pointer" for="{{ $id }}">browse</label></span>
                <input id="{{ $id }}" type="file" accept="video/mp4,video/webm" class="sr-only" x-on:change="send($event.target.files[0]); $event.target.value = ''">
                <span class="help">MP4 or WebM, up to {{ (int) config('hellosquare.landing_video_max_mb', 50) }} MB. A short clip (under 1 minute) loads fastest.</span>
                <span x-show="pct !== null" style="display:none" class="help" x-text="'Uploading… ' + pct + '%'"></span>
                <span x-show="err" style="display:none" class="err" x-text="err"></span>
            </div>
            @break
        @default
            <input id="{{ $id }}" type="{{ $field['type'] === 'url' ? 'url' : 'text' }}" {{ $live }}="{{ $path }}" class="input" @error($path) aria-invalid="true" @enderror>
    @endswitch
    @if (! empty($field['help']))<p class="help">{{ $field['help'] }}</p>@endif
    @error($path)<p class="err">{{ $message }}</p>@enderror
</div>
