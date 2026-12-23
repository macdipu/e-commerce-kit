@php use App\Domain\Support\Money; @endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end">
        <div style="display:flex;flex-direction:column;gap:4px">
            <h1 class="h1">Suppliers</h1>
            <p class="sub">The people you buy stock from. {{ $owedTotal > 0 ? 'You owe them '.Money::format($owedTotal).' in all.' : 'You owe them nothing now.' }}</p>
        </div>
        <div style="display:flex;gap:10px;flex-wrap:wrap">
            <a href="{{ route('admin.purchases') }}" wire:navigate class="btn btn-ghost">Purchases</a>
            <button type="button" class="btn btn-primary" wire:click="startEdit"><x-admin.lucide name="plus" class="i" width="18" height="18" /> Add supplier</button>
        </div>
    </div>
    <div style="display:flex;gap:12px;flex-wrap:wrap;align-items:center">
        <div class="search" style="flex:1;min-width:220px;max-width:360px">
            <input class="input" type="search" placeholder="Search name or phone" aria-label="Search suppliers" wire:model.live.debounce.300ms="search" maxlength="80">
        </div>
        <div class="seg-tabs" role="group" aria-label="Show">
            <button type="button" wire:click="$set('archived', false)" aria-pressed="{{ $archived ? 'false' : 'true' }}">Active</button>
            <button type="button" wire:click="$set('archived', true)" aria-pressed="{{ $archived ? 'true' : 'false' }}">Archived</button>
        </div>
    </div>
    <section class="card">
        @if ($suppliers->isEmpty())
            <p class="help" style="padding:20px">{{ $search !== '' ? 'No supplier matches “'.$search.'”.' : ($archived ? 'No archived suppliers.' : 'No suppliers yet. Add the people you buy stock from, then record what you buy from them.') }}</p>
        @else
            <div class="scroll-x"><table class="tbl" style="min-width:640px">
                <thead><tr><th scope="col">Supplier</th><th scope="col">Phone</th><th scope="col">Open purchases</th><th scope="col">You owe</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>
                    @foreach ($suppliers as $s)
                        @php $owed = $s->owed(); @endphp
                        <tr wire:key="sup-{{ $s->id }}">
                            <td><a class="link v" href="{{ route('admin.suppliers.show', $s) }}" wire:navigate>{{ $s->name }}</a>@if ($s->address)<span class="help" style="display:block">{{ $s->address }}</span>@endif</td>
                            <td>{{ $s->phone ?? '—' }}</td>
                            <td>{{ $s->open_count ?: '—' }}</td>
                            <td>@if ($owed > 0)<span class="v">{{ Money::format($owed) }}</span>@elseif ($owed < 0)<span class="help">{{ Money::format(-$owed) }} paid ahead</span>@else—@endif</td>
                            <td style="white-space:nowrap;text-align:right"><button type="button" class="link" wire:click="startEdit({{ $s->id }})">Edit</button> · <button type="button" class="link" wire:click="toggleArchive({{ $s->id }})" @if ($s->is_active) wire:confirm="Archive {{ $s->name }}? They stay on old purchases; you can bring them back." @endif>{{ $s->is_active ? 'Archive' : 'Bring back' }}</button></td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
            <div style="padding:12px 20px">{{ $suppliers->links() }}</div>
        @endif
    </section>

    @if ($editing)
        <div class="modal-bg" role="dialog" aria-modal="true" aria-labelledby="sup-title" wire:keydown.escape="cancelEdit">
            <form wire:submit="save" class="card modal" style="width:100%;max-width:480px">
                <div class="card-h" style="font-size:18px"><span id="sup-title">{{ $editId ? 'Edit supplier' : 'Add supplier' }}</span><button type="button" class="icon-btn sp" aria-label="Close" wire:click="cancelEdit"><x-admin.lucide name="x" class="i" width="18" height="18" /></button></div>
                <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
                    <label class="field"><span>Name</span>
                        <input id="sup-name" class="input" type="text" wire:model="name" maxlength="120" placeholder="e.g. Rahim Traders" @error('name') aria-invalid="true" @enderror>
                        @error('name')<span class="err">{{ $message }}</span>@enderror
                    </label>
                    <label class="field"><span>Phone <span class="help">(optional)</span></span>
                        <input id="sup-phone" class="input" type="tel" wire:model="phone" maxlength="20" @error('phone') aria-invalid="true" @enderror>
                        @error('phone')<span class="err">{{ $message }}</span>@enderror
                    </label>
                    <label class="field"><span>Address <span class="help">(optional)</span></span>
                        <input id="sup-address" class="input" type="text" wire:model="address" maxlength="255">
                    </label>
                    <label class="field"><span>Note <span class="help">(optional)</span></span>
                        <input id="sup-note" class="input" type="text" wire:model="note" maxlength="255" placeholder="e.g. Delivers on Sundays, bKash 017…">
                    </label>
                </div>
                <div style="display:flex;gap:12px;justify-content:flex-end;padding:16px 20px;border-top:1px solid var(--line)">
                    <button type="button" class="btn btn-ghost" wire:click="cancelEdit">Cancel</button>
                    <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="save">Save</button>
                </div>
            </form>
        </div>
    @endif
</div>
