<div style="display:flex;flex-direction:column;gap:20px;max-width:960px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end">
        <div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Add payout</h1></div>
        <div style="display:flex;gap:12px;flex-wrap:wrap"><a href="{{ route('admin.courier-cash.index') }}" wire:navigate class="btn btn-ghost">Cancel</a></div>
    </div>

    <form wire:submit="save" style="display:flex;flex-direction:column;gap:20px">
        <section class="card"><div class="card-h">The money that arrived</div>
            <div style="padding:20px;display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:16px">
                <label class="field"><span>Courier</span><select id="p-courier" class="input" wire:model="courier"><option value="">Choose…</option>@foreach ($names as $key => $name)<option value="{{ $key }}">{{ $name }}</option>@endforeach</select>@error('courier')<span class="err">{{ $message }}</span>@enderror</label>
                <label class="field"><span>Amount received ({{ \App\Domain\Support\Money::symbol() }})</span><input id="p-received" class="input" type="text" inputmode="decimal" wire:model="received" maxlength="15" @error('received') aria-invalid="true" @enderror>@error('received')<span class="err">{{ $message }}</span>@enderror</label>
                <label class="field"><span>Date received</span><input id="p-date" class="input" type="date" wire:model="paidOn" max="{{ now()->toDateString() }}">@error('paidOn')<span class="err">{{ $message }}</span>@enderror</label>
                <label class="field"><span>Payout number <span class="help">(optional)</span></span><input id="p-ref" class="input" type="text" wire:model="reference" maxlength="64">@error('reference')<span class="err">{{ $message }}</span>@enderror</label>
            </div>
        </section>

        <section class="card"><div class="card-h">The courier's list of parcels</div>
            <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
                {{-- Read in the browser: the file holds customers' names and phone numbers, so it is not uploaded. --}}
                <label class="field" x-data="{ error: '', async read(input) {
                        const file = input.files[0];
                        this.error = '';
                        if (! file) return;
                        if (! /\.(csv|txt)$/i.test(file.name)) { this.error = 'This must be a CSV file. In Excel choose File, Save as, CSV, or copy the cells and paste them below.'; }
                        else if (file.size > 300000) { this.error = 'This file is too big (up to 300 KB).'; }
                        else {
                            const bytes = new Uint8Array(await file.arrayBuffer());
                            const utf16 = bytes[0] === 0xFF && bytes[1] === 0xFE;
                            $wire.set('text', new TextDecoder(utf16 ? 'utf-16le' : 'utf-8').decode(bytes));
                        }
                        input.value = '';
                    } }"><span>Choose a CSV file</span><input id="p-file" type="file" accept=".csv,.txt" x-on:change="read($el)" class="input" style="padding:7px 12px">
                    <span class="err" role="alert" x-show="error" x-text="error" x-cloak></span></label>
                <label class="field"><span>Or paste the cells from Excel, or type one parcel per line</span>
                    <textarea id="p-text" class="input" style="height:180px;padding:10px 12px;font-family:monospace;white-space:pre;overflow:auto" wire:model.live.debounce.600ms="text" placeholder="Parcel number, cash collected, charge&#10;12345678 1200 70" spellcheck="false" @error('text') aria-invalid="true" @enderror></textarea>
                    @error('text')<span class="err" role="alert">{{ $message }}</span>@enderror
                    <span class="help">Only parcel numbers and amounts are saved, not names or phone numbers.</span></label>

                @if ($list && $columnNames)
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:16px">
                        @foreach (['parcel' => 'Parcel number', 'collected' => 'Cash collected', 'fee' => 'Delivery charge', 'fee2' => 'Other charge'] as $key => $label)
                            <label class="field" wire:key="col-{{ $key }}"><span>{{ $label }}</span>
                                <select id="col-{{ $key }}" class="input" wire:model.live="columns.{{ $key }}"><option value="">{{ in_array($key, ['fee', 'fee2'], true) ? 'None' : 'Choose…' }}</option>@foreach ($columnNames as $i => $name)<option value="{{ $i }}">{{ $name }}</option>@endforeach</select>
                                @error('columns.'.$key)<span class="err">{{ $message }}</span>@enderror
                            </label>
                        @endforeach
                    </div>
                    <div class="scroll-x"><table class="tbl" style="min-width:520px">
                        <thead><tr><th scope="col">Parcel number</th><th scope="col">Cash collected</th><th scope="col">Delivery charge</th><th scope="col">Other charge</th></tr></thead>
                        <tbody>
                            @foreach (array_slice($list->rows, 0, 5) as $row)
                                <tr>@foreach (['parcel', 'collected', 'fee', 'fee2'] as $key)<td>{{ is_numeric($columns[$key] ?? null) ? \Illuminate\Support\Str::limit($row[(int) $columns[$key]] ?? '', 40) : '—' }}</td>@endforeach</tr>
                            @endforeach
                        </tbody>
                    </table></div>
                    <p class="help">{{ count($list->rows) > 5 ? 'The first 5 of '.count($list->rows).' rows.' : count($list->rows).' '.(count($list->rows) === 1 ? 'row' : 'rows').'.' }} Check that each column is right.</p>
                @endif
            </div>
        </section>

        <div style="display:flex;justify-content:flex-end"><button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="save">Compare with my parcels</button></div>
    </form>
</div>
