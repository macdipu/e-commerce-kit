<div style="display:flex;flex-direction:column;gap:20px;max-width:820px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end">
        <div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Import products</h1></div>
        <div style="display:flex;gap:12px;flex-wrap:wrap"><a href="{{ route('admin.products.index') }}" wire:navigate class="btn btn-ghost">Back to products</a></div>
    </div>

    <x-admin.settings-card title="1. Get a file to fill in">
        <p>Open the sample in Excel or Google Sheets, write one product on each row, and delete the example rows. You need only the columns you use.</p>
        <div><button type="button" class="btn btn-outline" wire:click="sample" wire:loading.attr="disabled" wire:target="sample">Download sample file</button></div>
        <details>
            <summary class="link" style="cursor:pointer">How the columns work</summary>
            <ul class="help" style="margin:12px 0 0;padding-left:18px;list-style:disc;display:flex;flex-direction:column;gap:6px">
                <li><b>SKU</b> is your product code. If you already have that SKU, the product is changed. If not, it is added.</li>
                <li><b>An empty cell</b> changes nothing.</li>
                <li><b>Stock</b> is set to the number you write. Leave the column out if you do not want to touch stock.</li>
                <li><b>Categories:</b> write Toys &gt; Cars for a sub-category, and ; between two categories. New ones are made for you.</li>
                <li><b>Variations:</b> one row for each, under each other, with the same name. Write Size in Option 1 and M in Value 1.</li>
                <li><b>Photos:</b> web addresses of pictures, with a space between them. They are added only to products without photos.</li>
            </ul>
        </details>
    </x-admin.settings-card>

    <x-admin.settings-card title="2. Choose your file">
        <div class="field" x-data="{ error: '', busy: false, async read(input) {
                const file = input.files[0];
                this.error = '';
                if (! file) return;
                if (! /\.(csv|txt)$/i.test(file.name)) { this.error = 'This must be a CSV file. In Excel choose File, Save as, CSV UTF-8 (Comma delimited).'; }
                else if (file.size > {{ \App\Domain\Catalog\Import\ImportFile::MAX_BYTES }}) { this.error = 'This file is too big (up to 700 KB). Split it into two files.'; }
                else {
                    const bytes = new Uint8Array(await file.arrayBuffer());
                    const utf16 = bytes[0] === 0xFF && bytes[1] === 0xFE;
                    this.busy = true;
                    try { await $wire.read(new TextDecoder(utf16 ? 'utf-16le' : 'utf-8', { fatal: true }).decode(bytes), file.name); }
                    catch (e) { this.error = 'The letters in this file cannot be read. In Excel choose File, Save as, CSV UTF-8 (Comma delimited).'; }
                    this.busy = false;
                }
                input.value = '';
            } }">
            <label for="pi-file">CSV file</label>
            <input id="pi-file" type="file" accept=".csv,.txt" x-on:change="read($el)" :disabled="busy" class="input" style="padding:7px 12px">
            <span class="help" x-show="busy" x-cloak role="status">Reading the file…</span>
            <span class="err" role="alert" x-show="error" x-text="error" x-cloak></span>
            @error('file')<span class="err" role="alert" x-show="! error">{{ $message }}</span>@enderror
            <span class="help">Up to {{ number_format(\App\Domain\Catalog\Import\ImportFile::MAX_ROWS) }} rows. Nothing changes yet: you see what will happen first.</span>
        </div>
    </x-admin.settings-card>

    @if ($recent->isNotEmpty())
        <x-admin.settings-card title="Latest imports">
            @foreach ($recent as $r)
                <div class="row" wire:key="import-{{ $r->id }}">
                    <div style="min-width:0"><p class="v" style="overflow-wrap:anywhere">{{ $r->file_name }}</p>
                        <p class="help">{{ $r->created_at?->diffForHumans() }}{{ $r->user ? ' · '.$r->user->name : '' }} · {{ match ($r->status) { 'preview' => 'not started', 'running' => 'working', 'stopped' => 'stopped', default => $r->created_count.' added, '.$r->updated_count.' changed, '.$r->failed_count.' not used' } }}</p></div>
                    <a href="{{ route('admin.products.import.show', $r) }}" wire:navigate class="btn btn-ghost btn-sm" aria-label="Open {{ $r->file_name }}">Open</a>
                </div>
            @endforeach
        </x-admin.settings-card>
    @endif
</div>
