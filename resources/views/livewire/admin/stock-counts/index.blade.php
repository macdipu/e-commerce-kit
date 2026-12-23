@php use App\Livewire\Admin\StockCounts\Index; @endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end">
        <div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Stock counts</h1></div>
        <button type="button" class="btn btn-primary" wire:click="startNew"><x-admin.lucide name="plus" class="i" width="18" height="18" /> New count</button>
    </div>

    <section class="card">
        @if ($counts->isEmpty())
            <div class="empty"><p>No stock counts yet. Start one to compare what is on the shelf with what the shop thinks it has.</p></div>
        @else
            <div class="scroll-x"><table class="tbl" style="min-width:680px">
                <thead><tr><th scope="col">Count</th><th scope="col">What</th><th scope="col">Started</th><th scope="col">Counted</th><th scope="col">Differences</th><th scope="col">Status</th></tr></thead>
                <tbody>
                    @foreach ($counts as $c)
                        <tr wire:key="count-{{ $c->id }}">
                            <td><a class="link v" href="{{ route('admin.stock-counts.show', $c) }}" wire:navigate>{{ $c->number }}</a></td>
                            <td>{{ $c->scope }}@if ($c->branch) · {{ $c->branch->name }}@endif @if ($c->note)<span class="help" style="display:block">{{ $c->note }}</span>@endif</td>
                            <td>{{ $c->created_at->format('d M Y') }}<span class="help" style="display:block">{{ $c->user?->name }}</span></td>
                            <td>{{ number_format($c->counted_count) }} of {{ number_format($c->items_count) }}</td>
                            <td>{{ number_format($c->different_count) }}</td>
                            <td><span class="chip">{{ $c->statusLabel() }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
            @if ($counts->hasPages())<div style="padding:14px 20px;border-top:1px solid var(--line)"><x-admin.list-pager :paginator="$counts" noun="counts" one="count" /></div>@endif
        @endif
    </section>

    @if ($starting)
        <div class="modal-bg" role="dialog" aria-modal="true" aria-labelledby="sc-title" wire:keydown.escape="cancelNew">
            <form wire:submit="start" class="card modal">
                <div class="card-h" style="font-size:18px"><span id="sc-title">New stock count</span><button type="button" class="icon-btn sp" aria-label="Close" wire:click="cancelNew"><x-admin.lucide name="x" class="i" width="18" height="18" /></button></div>
                <div style="padding:20px;display:flex;flex-direction:column;gap:14px">
                    @if ($branches->count() > 1)
                        <label class="field"><span>Branch</span><select class="input" wire:model="branchId" @error('branchId') aria-invalid="true" @enderror><option value="">Choose…</option>@foreach ($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select>@error('branchId')<span class="err" role="alert">{{ $message }}</span>@enderror</label>
                    @endif
                    <label class="field"><span>What do you count?</span>
                        <select id="sc-scope" class="input" wire:model.live="scope">
                            @foreach (Index::SCOPES as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
                        </select>
                        @error('scope')<span class="err" role="alert">{{ $message }}</span>@enderror
                    </label>
                    @if ($scope === 'category')
                        <label class="field"><span>Category</span>
                            <select id="sc-category" class="input" wire:model="categoryId" @error('categoryId') aria-invalid="true" @enderror>
                                <option value="">Choose…</option>
                                @foreach ($categories as $c)<option value="{{ $c->id }}">{{ $c->parent_id ? '— ' : '' }}{{ $c->name }}</option>@endforeach
                            </select>
                            <span class="help">Its sub-categories are counted too.</span>
                            @error('categoryId')<span class="err" role="alert">{{ $message }}</span>@enderror
                        </label>
                    @elseif ($scope === 'scan')
                        <p class="help">The sheet starts empty. Each barcode you scan adds one unit.</p>
                    @endif
                    <label class="field"><span>Note <span class="help">(optional)</span></span>
                        <input id="sc-note" class="input" type="text" wire:model="note" maxlength="255" placeholder="e.g. Year-end count">
                    </label>
                    <p class="help">The shop can stay open: sales during the count are taken into account.</p>
                </div>
                <div style="display:flex;gap:12px;justify-content:flex-end;padding:16px 20px;border-top:1px solid var(--line)">
                    <button type="button" class="btn btn-ghost" wire:click="cancelNew">Cancel</button>
                    <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="start">Start counting</button>
                </div>
            </form>
        </div>
    @endif
</div>
