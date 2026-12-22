@php
    use App\Domain\Catalog\Models\SizeChart;
    $sr = 'position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)';
    $xIcon = '<svg class="i i-sm" width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"></path></svg>';
@endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end">
        <div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Size charts</h1></div>
        <div style="display:flex;gap:12px;flex-wrap:wrap"><button type="button" wire:click="create" class="btn btn-primary"><x-icon name="plus" class="i" /> Add size chart</button></div>
    </div>

    @if ($charts->isEmpty())
        <div class="card empty">
            <x-admin.lucide name="layout" />
            <p class="v">No size charts yet.</p>
            <p class="help" style="max-width:460px">A size chart helps customers choose the right size, so fewer orders come back. Make one, then pick it on a category or on a single product.</p>
            <button type="button" wire:click="create" class="btn btn-primary btn-sm" style="margin-top:8px"><x-icon name="plus" class="i i-sm" /> Add your first size chart</button>
        </div>
    @else
        <section class="card" style="overflow:hidden"><div class="scroll-x"><table class="tbl" style="min-width:680px">
            <thead><tr><th scope="col">Size chart</th><th scope="col">Sizes</th><th scope="col">Categories</th><th scope="col">Products</th><th scope="col"><span style="{{ $sr }}">Actions</span></th></tr></thead>
            <tbody>
                @foreach ($charts as $chart)
                    <tr wire:key="chart-{{ $chart->id }}">
                        <td class="v">{{ $chart->name }}@unless ($chart->isFilledIn()) <span class="chip c-pending" title="Customers do not see it until it has measurements">Add measurements</span>@endunless</td>
                        <td>{{ \Illuminate\Support\Str::limit(collect($chart->rows)->pluck(0)->implode(', '), 60) }}</td>
                        <td>{{ \Illuminate\Support\Str::limit(($categories[$chart->id] ?? collect())->pluck('name')->implode(', '), 60) ?: '—' }}</td>
                        <td>{{ $products[$chart->id] ?? 0 }}</td>
                        <td style="text-align:right"><button type="button" class="btn btn-outline btn-sm" wire:click="edit({{ $chart->id }})" aria-label="Edit {{ $chart->name }}">Edit</button></td>
                    </tr>
                @endforeach
            </tbody>
        </table></div></section>
        <p class="help">Pick a chart in Categories (for every product in it) or on the product itself, under “Pricing &amp; stock”.</p>
    @endif

    @if ($editing)
        <div class="modal-bg" role="dialog" aria-modal="true" aria-labelledby="chart-title" wire:keydown.escape="cancel">
            <form wire:submit="save" class="card" style="width:100%;max-width:760px;box-shadow:0 24px 60px rgba(0,0,0,.4)">
                <div class="card-h" style="font-size:18px"><span id="chart-title">{{ $chartId ? 'Edit size chart' : 'Add size chart' }}</span><button type="button" class="icon-btn sp" aria-label="Close" wire:click="cancel">{!! $xIcon !!}</button></div>
                <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
                    <label class="field"><span>Name</span><input id="sc-name" class="input" type="text" wire:model="name" maxlength="80" placeholder="e.g. Men’s T-shirt" autofocus @error('name') aria-invalid="true" @enderror><span class="help">Only you see the name.</span>@error('name')<span class="err">{{ $message }}</span>@enderror</label>
                    <div class="scroll-x" style="border:1px solid var(--line);border-radius:8px"><table class="tbl">
                        <thead><tr>
                            @foreach ($columns as $c => $column)
                                <th wire:key="h-{{ $c }}-{{ count($columns) }}"><span style="display:flex;gap:4px;align-items:center">
                                    <input type="text" class="input input-sm" style="min-width:110px" wire:model="columns.{{ $c }}" maxlength="40" aria-label="Heading {{ $c + 1 }}" @error('columns.'.$c) aria-invalid="true" @enderror>
                                    @if (count($columns) > 1)<button type="button" class="icon-btn icon-btn-sm" wire:click="removeColumn({{ $c }})" aria-label="Remove column {{ $c + 1 }}">{!! $xIcon !!}</button>@endif
                                </span></th>
                            @endforeach
                            <th><span style="{{ $sr }}">Remove</span></th>
                        </tr></thead>
                        <tbody>
                            @foreach ($rows as $r => $row)
                                <tr wire:key="r-{{ $r }}-{{ count($rows) }}">
                                    @foreach ($columns as $c => $column)
                                        <td wire:key="b-{{ $r }}-{{ $c }}-{{ count($columns) }}"><input type="text" class="input input-sm" style="min-width:90px" wire:model="rows.{{ $r }}.{{ $c }}" maxlength="40" aria-label="{{ $column ?: 'Column '.($c + 1) }}, row {{ $r + 1 }}"></td>
                                    @endforeach
                                    <td><button type="button" class="icon-btn icon-btn-sm" wire:click="removeRow({{ $r }})" aria-label="Remove row {{ $r + 1 }}">{!! $xIcon !!}</button></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table></div>
                    @foreach (['columns', 'columns.*', 'rows', 'rows.*.*'] as $f)@error($f)<span class="err">{{ $message }}</span>@enderror @endforeach
                    <div style="display:flex;gap:8px;flex-wrap:wrap">
                        @if (count($rows) < SizeChart::MAX_ROWS)<button type="button" class="btn btn-ghost btn-sm" wire:click="addRow"><x-icon name="plus" class="i i-sm" /> Add size</button>@endif
                        @if (count($columns) < SizeChart::MAX_COLUMNS)<button type="button" class="btn btn-ghost btn-sm" wire:click="addColumn"><x-icon name="plus" class="i i-sm" /> Add column</button>@endif
                    </div>
                    <label class="field"><span>Note <span class="help">(optional)</span></span><textarea id="sc-note" class="input" rows="2" wire:model="note" maxlength="500" placeholder="e.g. Measured flat. It can differ by half an inch."></textarea>@error('note')<span class="err">{{ $message }}</span>@enderror</label>
                </div>
                <div style="display:flex;gap:12px;justify-content:flex-end;flex-wrap:wrap;padding:16px 20px;border-top:1px solid var(--line)">
                    @if ($chartId)<button type="button" wire:click="delete" wire:confirm="Delete “{{ $name }}”? It is taken off its categories and products." class="btn btn-danger" style="margin-right:auto"><x-icon name="trash" class="i i-sm" /> Delete</button>@endif
                    <button type="button" class="btn btn-ghost" wire:click="cancel">Cancel</button>
                    <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="save">Save changes</button>
                </div>
            </form>
        </div>
    @endif
</div>
