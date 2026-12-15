{{--
    Lightweight rich-text editor (no external library). Produces simple HTML
    (headings, bold, italic, lists, links). The server sanitises the HTML
    before saving (App\Domain\Support\HtmlSanitizer).
    Usage: <x-rich-editor wire:model="description" id="description" />
--}}
@props(['id' => 'editor-'.uniqid(), 'tall' => false])
<div
    x-data="{
        html: @entangle($attributes->wire('model')),
        init() { this.$refs.area.innerHTML = this.html || ''; },
        sync() { this.html = this.$refs.area.innerHTML; },
        cmd(c, v = null) { this.$refs.area.focus(); document.execCommand(c, false, v); this.sync(); },
        link() { const url = prompt('Link address (https://…)'); if (url && /^https?:\/\//i.test(url)) this.cmd('createLink', url); },
    }"
    wire:ignore
    class="overflow-hidden rounded-lg border border-stone-300 bg-white focus-within:border-brand focus-within:ring-3 focus-within:ring-brand-100"
>
    <div class="flex flex-wrap gap-0.5 border-b border-stone-200 bg-stone-50 p-1" role="toolbar" aria-label="Formatting">
        @foreach ([['bold', 'B', 'font-bold'], ['italic', 'I', 'italic'], ['underline', 'U', 'underline']] as [$c, $label, $cls])
            <button type="button" x-on:click="cmd('{{ $c }}')" class="rounded px-2.5 py-1 text-sm {{ $cls }} hover:bg-stone-200" title="{{ ucfirst($c) }}">{{ $label }}</button>
        @endforeach
        <button type="button" x-on:click="cmd('formatBlock', 'h3')" class="rounded px-2.5 py-1 text-sm font-semibold hover:bg-stone-200" title="Heading">H</button>
        <button type="button" x-on:click="cmd('formatBlock', 'p')" class="rounded px-2.5 py-1 text-sm hover:bg-stone-200" title="Paragraph">¶</button>
        <button type="button" x-on:click="cmd('insertUnorderedList')" class="rounded px-2.5 py-1 text-sm hover:bg-stone-200" title="Bullet list">• List</button>
        <button type="button" x-on:click="cmd('insertOrderedList')" class="rounded px-2.5 py-1 text-sm hover:bg-stone-200" title="Numbered list">1. List</button>
        <button type="button" x-on:click="link()" class="rounded px-2.5 py-1 text-sm hover:bg-stone-200" title="Link">Link</button>
        <button type="button" x-on:click="cmd('removeFormat')" class="rounded px-2.5 py-1 text-sm text-stone-500 hover:bg-stone-200" title="Clear formatting">Clear</button>
    </div>
    <div
        id="{{ $id }}"
        x-ref="area"
        contenteditable="true"
        x-on:input.debounce.400ms="sync()"
        x-on:blur="sync()"
        role="textbox"
        @if ($tall) style="min-height:min(60vh,520px)" @endif
        aria-multiline="true"
        class="prose-editor min-h-40 px-3.5 py-3 text-[15px] leading-relaxed focus:outline-none [&_h3]:mt-3 [&_h3]:text-lg [&_h3]:font-semibold [&_ol]:list-decimal [&_ol]:pl-6 [&_ul]:list-disc [&_ul]:pl-6 [&_a]:text-brand [&_a]:underline"
    ></div>
</div>
