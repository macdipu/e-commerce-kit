<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end">
        <div style="display:flex;flex-direction:column;gap:4px">
            <h1 class="h1">Tables</h1>
            <p class="sub">Customers scan the code on their table, choose from the menu and order. The table shows on the order.</p>
        </div>
        @if ($tables->contains('is_active', true))<a href="{{ route('admin.tables.print') }}" target="_blank" class="btn btn-primary"><x-admin.lucide name="printer" class="i" width="18" height="18" /> Print QR codes</a>@endif
    </div>
    <section class="card">
        <form wire:submit="add" style="padding:20px;display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end">
            <label class="field" style="flex:1 1 200px;max-width:320px"><span>Table number or name</span>
                <input class="input" type="text" wire:model="name" maxlength="40" placeholder="e.g. 4 or Roof 2" @error('name') aria-invalid="true" @enderror>
                @error('name')<span class="err">{{ $message }}</span>@enderror
            </label>
            <button type="submit" class="btn btn-outline">Add table</button>
        </form>
        @if ($tables->isEmpty())
            <p class="help" style="padding:0 20px 20px">No tables yet. Add the first one, then print its code.</p>
        @else
            <div class="scroll-x"><table class="tbl" style="min-width:460px">
                <thead><tr><th scope="col">Table</th><th scope="col">In use</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>
                    @foreach ($tables as $t)
                        <tr wire:key="table-{{ $t->id }}">
                            <td class="v">{{ $t->name }}</td>
                            <td><button type="button" class="sw {{ $t->is_active ? 'on' : '' }}" role="switch" aria-checked="{{ $t->is_active ? 'true' : 'false' }}" aria-label="Table {{ $t->name }} in use" wire:click="toggle({{ $t->id }})"></button></td>
                            <td style="text-align:right;white-space:nowrap">@if ($t->is_active)<a class="link" href="{{ $t->url() }}" target="_blank" rel="noopener">Try it</a> · @endif<button type="button" class="link" wire:click="newCode({{ $t->id }})" wire:confirm="Make a new code for table {{ $t->name }}? The printed one stops working.">New code</button></td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
        @endif
    </section>
</div>
