@php
    use App\Domain\Catalog\Enums\DetailKind;
    $sr = 'position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)';
    $xIcon = '<svg class="i i-sm" width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"></path></svg>';
    $plus = '<path d="M12 5v14M5 12h14"></path>';
@endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end">
        <div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Specifications</h1></div>
        <div style="display:flex;gap:12px;flex-wrap:wrap">
            <button type="button" wire:click="create" class="btn btn-primary"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true">{!! $plus !!}</svg> Add specification</button>
        </div>
    </div>

<section class="card"><div class="card-h"><h2 class="h2">What is a specification?</h2></div>
        <div style="padding:20px;display:flex;flex-direction:column;gap:6px">
            <p class="help">A fact about a product that helps customers decide, such as where it comes from or what it is made of. You fill it in on each product. Customers see it in a table on the product page and can filter products by it.</p>
            <p class="help">Examples: Organic: Yes · Origin: Sundarbans · Fabric: Cotton · Age: 3–5 years · Warranty: 1 year</p>
        </div>
    </section>

    @if ($rows->isEmpty())
        <div class="card empty">
            <x-icon name="tag" class="i-lg" />
            <p class="v">No specifications yet.</p>
            <p class="help" style="max-width:460px">Add the facts you want on every product page, such as Organic, Origin or Fabric. You fill them in on each product.</p>
            <button type="button" wire:click="create" class="btn btn-primary btn-sm" style="margin-top:8px"><x-icon name="plus" class="i i-sm" /> Add your first specification</button>
        </div>
    @else
        <section class="card" style="overflow:hidden"><div class="scroll-x"><table class="tbl" style="min-width:820px">
            <thead><tr><th style="width:20%">Specification</th><th style="width:32%">Answers</th><th>Categories</th><th>Filter</th><th>Products</th><th style="width:130px"><span style="{{ $sr }}">Actions</span></th></tr></thead>
            <tbody>
                @foreach ($rows as $d)
                    <tr wire:key="detail-{{ $d->id }}">
                        <td><span class="v">{{ $d->name }}</span>@if ($d->required) <span class="chip c-draft">Required</span>@endif @if ($d->group)<span class="help" style="display:block">{{ $d->group }}</span>@endif</td>
                        <td>@if ($d->kind === DetailKind::Choice){{ \Illuminate\Support\Str::limit($d->choices->pluck('label')->implode(', '), 90) }}<span class="help" style="display:block">{{ $d->multiple ? 'Several answers' : 'One answer' }}</span>@elseif ($d->kind === DetailKind::Table){{ 'Table · '.count($d->standard_table['rows'] ?? []).' rows' }} @if ($d->near_sizes)<span class="help" style="display:block">Size chart button</span>@endif
                            @else{{ $d->kind->label().($d->unit ? ' ('.$d->unit.')' : '') }}@endif</td>
                        <td>{{ $d->categories->isEmpty() ? 'All' : \Illuminate\Support\Str::limit($d->categories->pluck('name')->implode(', '), 60) }}</td>
                        <td><span class="chip {{ $d->is_filter ? 'c-active' : 'c-draft' }}">{{ $d->is_filter ? 'On' : 'Off' }}</span></td>
                        <td>{{ $used[$d->id] ?? 0 }}</td>
                        <td><div style="display:flex;gap:6px;justify-content:flex-end">
                            <button type="button" class="icon-btn icon-btn-sm" wire:click="move({{ $d->id }}, -1)" @disabled($loop->first) aria-label="Move {{ $d->name }} up"><x-admin.lucide name="arrow-up" /></button>
                            <button type="button" class="icon-btn icon-btn-sm" wire:click="move({{ $d->id }}, 1)" @disabled($loop->last) aria-label="Move {{ $d->name }} down"><x-admin.lucide name="arrow-down" /></button>
                            <button type="button" class="btn btn-outline btn-sm" wire:click="edit({{ $d->id }})" aria-label="Edit {{ $d->name }}">Edit</button>
                        </div></td>
                    </tr>
                @endforeach
            </tbody>
        </table></div></section>
    @endif

    @if ($editing)
        @php
            $inUse = $detailId ? (int) ($used[$detailId] ?? 0) : 0;
            $kindCase = DetailKind::tryFrom($kind) ?? DetailKind::Choice;
            $icons = ['choice' => 'menu', 'number' => 'chart', 'yesno' => 'check-circle', 'date' => 'calendar', 'text' => 'file', 'table' => 'dashboard'];
            $labels = collect($choices)->pluck('label')->map(fn ($l) => trim((string) $l))->filter()->values();
            // A made-up answer, so the owner sees what customers will see.
            $sample = match ($kindCase) {
                DetailKind::Choice => $multiple ? ($labels->take(2)->implode(', ') ?: 'Oily, Dry') : ($labels->first() ?: 'New'),
                DetailKind::Number => trim('500 '.trim($unit)),
                DetailKind::YesNo => 'Yes',
                DetailKind::Date => '12 Mar 2027',
                DetailKind::Text => 'Written on each product',
                DetailKind::Table => '',
            };
            $step = fn (int $n, string $title) => '<p style="display:flex;align-items:center;gap:8px;font-weight:600;font-size:14px"><span style="display:grid;place-items:center;width:22px;height:22px;border-radius:50%;background:var(--brand);color:#fff;font-size:12px">'.$n.'</span>'.e($title).'</p>';
        @endphp
        <div class="modal-bg" role="dialog" aria-modal="true" aria-labelledby="detail-title" wire:keydown.escape="cancel">
            <form wire:submit="save" class="modal modal-lg">
                <div class="card-h" style="align-items:flex-start;flex-wrap:nowrap">
                    <div style="display:flex;flex-direction:column;gap:2px;flex:1;min-width:0">
                        <span id="detail-title" style="font-size:18px">{{ $detailId ? 'Edit specification' : 'Add specification' }}</span>
                        <span class="help" style="font-weight:400">A fact customers read on the product page, such as Origin or Fabric.</span>
                    </div>
                    <button type="button" class="icon-btn" style="flex:none" aria-label="Close" wire:click="cancel">{!! $xIcon !!}</button>
                </div>

                <div style="padding:20px;display:flex;flex-wrap:wrap;gap:24px;align-items:flex-start">
                    {{-- Left: the three steps --}}
                    <div style="flex:999 1 380px;min-width:0;display:flex;flex-direction:column;gap:22px">
                        @error('general')<div class="banner-note bad" role="alert">{{ $message }}</div>@enderror

                        <div style="display:flex;flex-direction:column;gap:10px">
                            {!! $step(1, 'Name it') !!}
                            <label class="field"><span style="{{ $sr }}">Name</span><input id="d-name" class="input" type="text" wire:model.live.debounce.400ms="name" maxlength="60" placeholder="e.g. Origin, Fabric, Screen size" autofocus @error('name') aria-invalid="true" @enderror>@error('name')<span class="err">{{ $message }}</span>@enderror</label>
                        </div>

                        <fieldset style="border:0;padding:0;margin:0;display:flex;flex-direction:column;gap:10px">
                            <legend style="margin-bottom:10px">{!! $step(2, 'How is it answered?') !!}</legend>
                            <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(132px,1fr));gap:8px">
                                @foreach (DetailKind::cases() as $k)
                                    <label class="opt" style="padding:12px;flex-direction:column;gap:6px{{ $inUse > 0 && $k !== $kindCase ? ';opacity:.45;cursor:not-allowed' : '' }}">
                                        <input type="radio" name="d-kind" value="{{ $k->value }}" wire:model.live="kind" @disabled($inUse > 0) style="{{ $sr }}">
                                        <span style="display:flex;align-items:center;gap:8px"><span class="tile t-soft" style="width:28px;height:28px;border-radius:7px"><x-admin.lucide :name="$icons[$k->value]" /></span><span class="v">{{ $k->label() }}</span></span>
                                        <span class="help">{{ $k->example() }}</span>
                                    </label>
                                @endforeach
                            </div>
                            @if ($inUse > 0)<span class="help">{{ $inUse }} {{ $inUse === 1 ? 'product uses' : 'products use' }} this specification, so this cannot change.</span>@endif
                            @error('kind')<span class="err">{{ $message }}</span>@enderror
                        </fieldset>

                        @if ($kind === 'choice')
                            <div style="display:flex;flex-direction:column;gap:12px">
                                {!! $step(3, 'Write the choices') !!}
                                <div style="display:flex;flex-wrap:wrap;align-items:center;gap:8px 12px">
                                    <span class="seg-tabs" role="group" aria-label="Answers per product">
                                        <button type="button" wire:click="$set('multiple', false)" aria-pressed="{{ $multiple ? 'false' : 'true' }}">One answer</button>
                                        <button type="button" wire:click="$set('multiple', true)" aria-pressed="{{ $multiple ? 'true' : 'false' }}">Several answers</button>
                                    </span>
                                    <span class="help">{{ $multiple ? 'A product can have more than one, e.g. Skin type → Oily + Dry.' : 'A product has one, e.g. Condition → New.' }}</span>
                                </div>
                                @error('multiple')<span class="err">{{ $message }}</span>@enderror
                                <div style="display:flex;flex-direction:column;gap:6px">
                                    @foreach ($choices as $i => $c)
                                        @php $n = (int) ($choiceUse[$c['id'] ?? 0] ?? 0); @endphp
                                        <div wire:key="c-{{ $i }}-{{ $c['id'] ?? 'new' }}" style="display:flex;gap:6px;align-items:center">
                                            <input type="text" class="input input-sm" style="flex:1;min-width:0" wire:model.live.debounce.400ms="choices.{{ $i }}.label" maxlength="80" placeholder="Choice {{ $i + 1 }}" aria-label="Choice {{ $i + 1 }}" @error('choices.'.$i.'.label') aria-invalid="true" @enderror>
                                            <button type="button" class="icon-btn icon-btn-sm" wire:click="moveChoice({{ $i }}, -1)" @disabled($loop->first) aria-label="Move choice {{ $i + 1 }} up"><x-admin.lucide name="arrow-up" /></button>
                                            <button type="button" class="icon-btn icon-btn-sm" wire:click="moveChoice({{ $i }}, 1)" @disabled($loop->last) aria-label="Move choice {{ $i + 1 }} down"><x-admin.lucide name="arrow-down" /></button>
                                            <button type="button" class="icon-btn icon-btn-sm" wire:click="removeChoice({{ $i }})" @if ($n) wire:confirm="{{ $n }} {{ $n === 1 ? 'product uses' : 'products use' }} this choice. It is taken off {{ $n === 1 ? 'it' : 'them' }} when you save. Continue?" @endif aria-label="Remove choice {{ $i + 1 }}">{!! $xIcon !!}</button>
                                        </div>
                                        @error('choices.'.$i.'.label')<span class="err">{{ $message }}</span>@enderror
                                    @endforeach
                                    @error('choices')<span class="err">{{ $message }}</span>@enderror
                                    <div><button type="button" class="btn btn-ghost btn-sm" wire:click="addChoice"><svg class="i i-sm" width="16" height="16" viewBox="0 0 24 24" aria-hidden="true">{!! $plus !!}</svg> Add choice</button></div>
                                </div>
                                <details style="border:1px dashed var(--line);border-radius:8px;padding:10px 12px">
                                    <summary class="link" style="cursor:pointer;font-size:13px">Have a long list? Paste it all at once</summary>
                                    <div style="display:flex;flex-direction:column;gap:8px;margin-top:10px">
                                        <label class="field"><span style="{{ $sr }}">Paste a list</span><textarea id="d-paste" class="input" rows="3" wire:model="paste" placeholder="One per line, or separated by commas: Cotton, Linen, Silk"></textarea></label>
                                        <div><button type="button" class="btn btn-outline btn-sm" wire:click="addPasted">Add these choices</button></div>
                                    </div>
                                </details>
                            </div>
                        @elseif ($kind === 'table')
                            <div style="display:flex;flex-direction:column;gap:12px">
                                {!! $step(3, 'Make the table') !!}
                                <p class="help">Write the headings on top and one row per size or nutrient. Leave values empty when each product has its own, such as nutrition facts: staff fill them in on the product.</p>
                                <div class="scroll-x" style="border:1px solid var(--line);border-radius:8px"><table class="tbl">
                                    <thead><tr>
                                        @foreach ($tableColumns as $c => $column)
                                            <th wire:key="th-{{ $c }}-{{ count($tableColumns) }}" style="padding:6px 8px"><span style="display:flex;gap:4px;align-items:center">
                                                <input type="text" class="input input-sm" style="flex:1;width:100%;min-width:90px;font-weight:600" wire:model.live.debounce.400ms="tableColumns.{{ $c }}" maxlength="40" placeholder="{{ $c === 0 ? 'e.g. Size or Nutrient' : 'e.g. Chest (inch) or Per 100 g' }}" aria-label="Heading {{ $c + 1 }}" @error('tableColumns.'.$c) aria-invalid="true" @enderror>
                                                @if (count($tableColumns) > 1)<button type="button" class="icon-btn icon-btn-sm" wire:click="removeColumn({{ $c }})" aria-label="Remove column {{ $c + 1 }}">{!! $xIcon !!}</button>@endif
                                            </span></th>
                                        @endforeach
                                        <th style="width:40px"><span style="{{ $sr }}">Remove</span></th>
                                    </tr></thead>
                                    <tbody>
                                        @foreach ($tableRows as $r => $row)
                                            <tr wire:key="tr-{{ $r }}-{{ count($tableRows) }}">
                                                @foreach ($tableColumns as $c => $column)
                                                    <td wire:key="td-{{ $r }}-{{ $c }}-{{ count($tableColumns) }}" style="padding:6px 8px"><input type="text" class="input input-sm" style="width:100%;min-width:90px" wire:model.live.debounce.400ms="tableRows.{{ $r }}.{{ $c }}" maxlength="40" placeholder="{{ $c === 0 ? 'e.g. M or Protein' : '' }}" aria-label="{{ $column ?: 'Column '.($c + 1) }}, row {{ $r + 1 }}"></td>
                                                @endforeach
                                                <td style="padding:6px 8px"><button type="button" class="icon-btn icon-btn-sm" wire:click="removeRow({{ $r }})" aria-label="Remove row {{ $r + 1 }}">{!! $xIcon !!}</button></td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table></div>
                                @foreach (['tableColumns', 'tableColumns.*', 'tableRows', 'tableRows.*.*'] as $f)@error($f)<span class="err">{{ $message }}</span>@enderror @endforeach
                                <div style="display:flex;gap:8px;flex-wrap:wrap">
                                    @if (count($tableRows) < \App\Domain\Catalog\Models\ProductDetail::MAX_ROWS)<button type="button" class="btn btn-ghost btn-sm" wire:click="addRow"><svg class="i i-sm" width="16" height="16" viewBox="0 0 24 24" aria-hidden="true">{!! $plus !!}</svg> Add row</button>@endif
                                    @if (count($tableColumns) < \App\Domain\Catalog\Models\ProductDetail::MAX_COLUMNS)<button type="button" class="btn btn-ghost btn-sm" wire:click="addColumn"><svg class="i i-sm" width="16" height="16" viewBox="0 0 24 24" aria-hidden="true">{!! $plus !!}</svg> Add column</button>@endif
                                </div>
                                <label class="field"><span>Note under the table <span class="help">(optional)</span></span><textarea id="d-table-note" class="input" rows="2" wire:model="tableNote" maxlength="500" placeholder="e.g. Measured flat. It can differ by half an inch."></textarea>@error('tableNote')<span class="err">{{ $message }}</span>@enderror</label>
                                <label style="display:flex;align-items:center;justify-content:space-between;gap:16px;cursor:pointer"><div><p class="v">It is a size chart</p><p class="help">Customers open it from a "Size chart" button beside the size choice.</p></div><span class="swl"><input type="checkbox" wire:model.live="nearSizes" aria-label="It is a size chart"><span class="sw"></span></span></label>
                            </div>
                        @elseif ($kind === 'number')
                            <div style="display:flex;flex-direction:column;gap:10px">
                                {!! $step(3, 'Unit') !!}
                                <label class="field"><span style="{{ $sr }}">Unit</span><input id="d-unit" class="input" type="text" wire:model.live.debounce.400ms="unit" maxlength="20" placeholder="e.g. g, ml, GB, inch, months (optional)">@error('unit')<span class="err">{{ $message }}</span>@enderror</label>
                            </div>
                        @endif

                        <details @if ($required || $hint !== '' || $group !== '' || $categoryIds || $errors->hasAny(['hint', 'group', 'categoryIds.*'])) open @endif style="border-top:1px solid var(--line);padding-top:14px">
                            <summary style="cursor:pointer;font-weight:600;font-size:14px">More options <span class="help" style="font-weight:400">filter, required, note for staff, group, categories</span></summary>
                            <div style="display:flex;flex-direction:column;gap:16px;margin-top:14px">
                                @if ($kindCase->canFilter())
                                    <label style="display:flex;align-items:center;justify-content:space-between;gap:16px;cursor:pointer"><div><p class="v">Customers can filter by it</p><p class="help">Shown beside product lists when it can narrow the list</p></div><span class="swl"><input type="checkbox" wire:model.live="isFilter" aria-label="Customers can filter by it"><span class="sw"></span></span></label>
                                @endif
                                <label style="display:flex;align-items:center;justify-content:space-between;gap:16px;cursor:pointer"><div><p class="v">Must be filled in</p><p class="help">A product cannot be saved without it</p></div><span class="swl"><input type="checkbox" wire:model.live="required" aria-label="Must be filled in"><span class="sw"></span></span></label>
                                <label class="field"><span>Note for staff</span><input id="d-hint" class="input" type="text" wire:model="hint" maxlength="120" placeholder="e.g. As printed on the pack">
                                    <span class="help">Shown under the box on the product form.</span>@error('hint')<span class="err">{{ $message }}</span>@enderror</label>
                                <label class="field"><span>Group</span><input id="d-group" class="input" type="text" wire:model.live.debounce.400ms="group" maxlength="40" placeholder="e.g. Display" list="d-groups">
                                    <datalist id="d-groups">@foreach ($groups as $g)<option value="{{ $g }}"></option>@endforeach</datalist>
                                    <span class="help">Same group = one heading on the product page. Examples: Display, Battery, Camera (phones) · Size &amp; fit, Fabric &amp; care (clothes) · Nutrition, Ingredients (food).</span>@error('group')<span class="err">{{ $message }}</span>@enderror</label>
                                @if ($categories->isNotEmpty())
                                    <fieldset class="field" style="border:0;padding:0;margin:0"><legend style="margin-bottom:4px">Ask for it in</legend>
                                        <span class="help">Tick nothing to ask for it on every product. A main category includes its sub-categories.</span>
                                        <div style="display:flex;flex-direction:column;gap:8px;max-height:180px;overflow-y:auto;margin-top:8px">
                                            @foreach ($categories as $c)
                                                <label style="display:flex;align-items:center;gap:8px;cursor:pointer{{ $c->parent_id ? ';padding-left:24px' : '' }}" wire:key="dc-{{ $c->id }}"><input type="checkbox" class="cb" value="{{ $c->id }}" wire:model="categoryIds"> {{ $c->name }}</label>
                                            @endforeach
                                        </div>
                                        @error('categoryIds.*')<span class="err">{{ $message }}</span>@enderror
                                    </fieldset>
                                @endif
                            </div>
                        </details>
                    </div>

                    {{-- Right: what customers and staff will see --}}
                    <aside style="flex:1 1 230px;min-width:0;display:flex;flex-direction:column;gap:12px;position:sticky;top:0" aria-label="Preview">
                        <p class="k" style="text-transform:uppercase;letter-spacing:.04em">Preview</p>
                        <div class="card" style="padding:14px 16px;background:var(--surface-2)">
                            @if ($kindCase === DetailKind::Table)
                                <p class="help" style="margin-bottom:8px">{{ $nearSizes ? 'Opened from the “Size chart” button' : 'On the product page' }}</p>
                                <p class="v" style="font-size:13px;margin-bottom:6px">{{ $nearSizes ? 'Size chart' : (trim($name) ?: 'Name') }}</p>
                                <div class="scroll-x"><table style="border-collapse:collapse;font-size:12px;width:100%">
                                    <tr>@foreach ($tableColumns as $column)<th style="border:1px solid var(--line);padding:4px 6px;text-align:left;background:var(--surface)">{{ trim($column) ?: '…' }}</th>@endforeach</tr>
                                    @foreach (array_slice($tableRows, 0, 4) as $row)
                                        <tr>@foreach ($tableColumns as $c => $column)<td style="border:1px solid var(--line);padding:4px 6px">{{ trim((string) ($row[$c] ?? '')) }}</td>@endforeach</tr>
                                    @endforeach
                                </table></div>
                                @if (count($tableRows) > 4)<p class="help" style="margin-top:4px">and {{ count($tableRows) - 4 }} more rows</p>@endif
                            @else
                            <p class="help" style="margin-bottom:8px">On the product page</p>
                            @if (trim($group) !== '')<p class="v" style="font-size:13px;margin-bottom:4px">{{ trim($group) }}</p>@endif
                            <div style="display:flex;gap:12px;padding:8px 0;border-bottom:1px solid var(--line);font-size:13px">
                                <span class="muted" style="width:45%;flex:none;overflow-wrap:anywhere">{{ trim($name) ?: 'Name' }}</span>
                                <span style="min-width:0;overflow-wrap:anywhere">{{ $sample }}</span>
                            </div>
                            @endif
                        </div>
                        @if ($kindCase->canFilter() && $isFilter)
                            <div class="card" style="padding:14px 16px;background:var(--surface-2)">
                                <p class="help" style="margin-bottom:8px">Filter beside product lists</p>
                                <p class="v" style="font-size:13px;margin-bottom:6px">{{ trim($name) ?: 'Name' }}</p>
                                @if ($kindCase === DetailKind::Choice)
                                    @foreach ($labels->take(4)->whenEmpty(fn ($c) => $c->push('Choice 1', 'Choice 2')) as $l)
                                        <p style="display:flex;align-items:center;gap:8px;font-size:13px;margin-top:4px"><span style="width:14px;height:14px;border:1.5px solid var(--muted);border-radius:3px;flex:none"></span>{{ $l }}</p>
                                    @endforeach
                                @elseif ($kindCase === DetailKind::Number)
                                    <p class="help">From – to{{ trim($unit) !== '' ? ' ('.trim($unit).')' : '' }}</p>
                                @else
                                    <p style="display:flex;align-items:center;gap:8px;font-size:13px"><span style="width:14px;height:14px;border:1.5px solid var(--muted);border-radius:3px;flex:none"></span>Yes</p>
                                @endif
                            </div>
                        @endif
                    </aside>
                </div>

                <div style="display:flex;gap:12px;justify-content:flex-end;flex-wrap:wrap;padding:16px 20px;border-top:1px solid var(--line)">
                    @if ($detailId)
                        <button type="button" wire:click="delete" wire:confirm="Delete “{{ $name }}”?{{ $inUse ? ' It is taken off '.$inUse.($inUse === 1 ? ' product.' : ' products.') : '' }}" class="btn btn-danger" style="margin-right:auto"><x-icon name="trash" class="i i-sm" /> Delete</button>
                    @endif
                    <button type="button" class="btn btn-ghost" wire:click="cancel">Cancel</button>
                    <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="save">{{ $detailId ? 'Save changes' : 'Add specification' }}</button>
                </div>
            </form>
        </div>
    @endif
</div>
