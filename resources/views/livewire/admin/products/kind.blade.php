@php use App\Domain\Media\ChunkedUpload; use App\Domain\ShopTypes\Modules; use App\Http\Controllers\Admin\ProductFileController as Files; use App\Livewire\Admin\Products\Kind; @endphp
<div style="display:flex;flex-direction:column;gap:20px;max-width:860px">
    <div data-page-head style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">How “{{ $product->name }}” is sold</h1><p class="sub"><a class="link" href="{{ route('admin.products.edit', $product) }}" wire:navigate>Back to the product</a></p></div>
    <form wire:submit="save" class="card" style="padding:20px;display:flex;flex-direction:column;gap:16px">
        @if (count($kinds) > 1)
            <label class="field" style="max-width:320px"><span>What is it?</span><select id="pk-kind" class="input" wire:model.live="kind">@foreach ($kinds as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select>@error('kind')<span class="err">{{ $message }}</span>@enderror</label>
        @endif
        @if ($kind === 'online')
            <p class="help">Customers pay online, need no address, and get the files and text below on their order page as soon as the order is paid. Switch “Track stock” off for this product, so it never sells out.</p>
            <label class="field"><span>Text they get <span class="help">(optional)</span></span><textarea id="pk-text" class="input" rows="4" wire:model="onlineText" maxlength="5000" placeholder="e.g. a link to the course, or how to use the file"></textarea><span class="help">Everyone who buys it gets the same text. Do not put single-use codes here.</span>@error('onlineText')<span class="err">{{ $message }}</span>@enderror</label>
        @elseif ($kind === 'booking')
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:16px">
                <label class="field"><span>Where?</span><select id="pk-at" class="input" wire:model="bookingAt"><option value="shop">The customer comes to us</option><option value="customer">We go to the customer (asks for the address)</option></select></label>
                <label class="field"><span>How many days ahead</span><input class="input" type="number" min="0" max="180" wire:model="bookingDays">@error('bookingDays')<span class="err">{{ $message }}</span>@enderror</label>
                <label class="field"><span>Book at least (hours before)</span><input class="input" type="number" min="0" max="720" wire:model="bookingNotice">@error('bookingNotice')<span class="err">{{ $message }}</span>@enderror</label>
            </div>
            <p class="help">Switch “Track stock” off for this product: the places below are the limit.</p>
        @endif
        @if (Modules::on('age'))
            <label class="field" style="max-width:320px"><span>Only from this age <span class="help">(optional)</span></span><input id="pk-age" class="input" type="number" min="1" max="99" wire:model="minAge" placeholder="e.g. 18"><span class="help">Customers confirm it when they order, and it prints on the invoice so the age is checked at the door.</span>@error('minAge')<span class="err">{{ $message }}</span>@enderror</label>
        @endif
        <button type="submit" class="btn btn-primary" style="align-self:flex-start">Save</button>
    </form>

    @if ($kind === 'online')
        <section class="card"><div class="card-h">Files</div>
            <div style="padding:20px;display:flex;flex-direction:column;gap:14px">
                @forelse ($files as $file)
                    <div style="display:flex;justify-content:space-between;gap:12px;align-items:center" wire:key="f-{{ $file->id }}"><span style="min-width:0;overflow-wrap:anywhere"><span class="v">{{ $file->name }}</span> <span class="help">{{ \Illuminate\Support\Number::fileSize($file->size, 1) }}</span></span><button type="button" class="link" wire:click="removeFile({{ $file->id }})" wire:confirm="Remove this file? People who bought it can no longer download it.">Remove</button></div>
                @empty
                    <p class="help">No files yet.</p>
                @endforelse
                <div class="drop" x-data="hsFileUpload(@js(route('admin.products.files', $product)), @js(csrf_token()), {{ ChunkedUpload::chunkBytes() }}, {{ Files::maxBytes() }})">
                    <label class="btn btn-outline" style="cursor:pointer" x-show="pct === null">Add a file<input id="pk-file" type="file" class="sr-only" x-on:change="send($event.target.files[0]); $event.target.value = ''"></label>
                    <span x-show="pct !== null" x-cloak role="status">Uploading… <span x-text="pct"></span>%</span>
                    <span class="err" x-show="err" x-text="err" x-cloak role="alert"></span>
                    <span class="help">PDF, ZIP, music, video, pictures or documents, up to {{ Files::maxBytes() / 1024 / 1024 }} MB.</span>
                </div>
            </div>
        </section>
    @elseif ($kind === 'booking')
        <section class="card"><div class="card-h">Times<span class="sp"></span>@if ($times->count() > 1)<button type="button" class="link" wire:click="removeAllTimes" wire:confirm="Remove all times? Bookings that were made stay.">Remove all</button>@endif</div>
            @if ($times->isNotEmpty())
                <div class="scroll-x"><table class="tbl" style="min-width:460px"><thead><tr><th scope="col">Time</th><th scope="col">Days</th><th scope="col">Places</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody>@foreach ($times as $t)<tr wire:key="t-{{ $t->id }}"><td class="v">{{ $t->label() }}</td><td>{{ count($t->days) === 7 ? 'Every day' : implode(', ', array_values(array_intersect_key(Kind::DAYS, array_flip($t->days)))) }}</td><td>{{ $t->places }}</td><td style="text-align:right"><button type="button" class="link" wire:click="removeTime({{ $t->id }})">Remove</button></td></tr>@endforeach</tbody></table></div>
            @endif
            <form wire:submit="addTimes" style="padding:20px;display:flex;flex-direction:column;gap:14px;border-top:1px solid var(--line)">
                <div style="display:flex;flex-wrap:wrap;gap:14px" role="group" aria-label="Days">@foreach (Kind::DAYS as $n => $day)<label style="display:flex;gap:6px;align-items:center;min-height:32px"><input type="checkbox" class="cb" wire:model="days" value="{{ $n }}">{{ $day }}</label>@endforeach</div>
                @error('days')<p class="err">{{ $message }}</p>@enderror
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:14px">
                    <label class="field"><span>From</span><input id="pk-from" class="input" type="time" wire:model="starts">@error('starts')<span class="err">{{ $message }}</span>@enderror</label>
                    <label class="field"><span>Until</span><input id="pk-until" class="input" type="time" wire:model="ends">@error('ends')<span class="err">{{ $message }}</span>@enderror</label>
                    <label class="field"><span>One booking takes (min)</span><input id="pk-length" class="input" type="number" min="5" wire:model="length" placeholder="All of it">@error('length')<span class="err">{{ $message }}</span>@enderror</label>
                    <label class="field"><span>Places each time</span><input id="pk-places" class="input" type="number" min="1" wire:model="places">@error('places')<span class="err">{{ $message }}</span>@enderror</label>
                </div>
                <button type="submit" class="btn btn-outline" style="align-self:flex-start">Add times</button>
            </form>
        </section>
    @endif
</div>
