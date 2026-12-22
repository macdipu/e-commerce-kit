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
                        <td class="v">{{ $d->name }}</td>
                        <td>{{ $d->kind === DetailKind::Choice ? \Illuminate\Support\Str::limit($d->choices->pluck('label')->implode(', '), 90) : $d->kind->label().($d->unit ? ' ('.$d->unit.')' : '') }}</td>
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
        @php $inUse = $detailId ? (int) ($used[$detailId] ?? 0) : 0; @endphp
        <div class="modal-bg" role="dialog" aria-modal="true" aria-labelledby="detail-title" wire:keydown.escape="cancel">
            <form wire:submit="save" class="card" style="width:100%;max-width:520px;box-shadow:0 24px 60px rgba(0,0,0,.4)">
                <div class="card-h" style="font-size:18px"><span id="detail-title">{{ $detailId ? 'Edit specification' : 'Add specification' }}</span><button type="button" class="icon-btn sp" aria-label="Close" wire:click="cancel">{!! $xIcon !!}</button></div>
                <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
                    @error('general')<div class="banner-note bad" role="alert">{{ $message }}</div>@enderror
                    <label class="field"><span>Name</span><input id="d-name" class="input" type="text" wire:model="name" maxlength="60" placeholder="e.g. Origin" autofocus @error('name') aria-invalid="true" @enderror>@error('name')<span class="err">{{ $message }}</span>@enderror</label>
                    <label class="field"><span>How is it answered?</span>
                        <select id="d-kind" class="input" wire:model.live="kind" @disabled($inUse > 0)>
                            @foreach (DetailKind::cases() as $k)<option value="{{ $k->value }}">{{ $k->label() }}</option>@endforeach
                        </select>
                        @if ($inUse > 0)<span class="help">{{ $inUse }} {{ $inUse === 1 ? 'product uses' : 'products use' }} this specification, so this cannot change.</span>@endif
                        @error('kind')<span class="err">{{ $message }}</span>@enderror
                    </label>
                    @if ($kind === 'choice')
                        <div class="field"><span>Choices</span>
                            @foreach ($choices as $i => $c)
                                @php $n = (int) ($choiceUse[$c['id'] ?? 0] ?? 0); @endphp
                                <div wire:key="c-{{ $i }}-{{ $c['id'] ?? 'new' }}" style="display:flex;gap:6px;align-items:center">
                                    <input type="text" class="input input-sm" style="flex:1;min-width:0" wire:model="choices.{{ $i }}.label" maxlength="80" placeholder="e.g. 3–5 years" aria-label="Choice {{ $i + 1 }}" @error('choices.'.$i.'.label') aria-invalid="true" @enderror>
                                    <button type="button" class="icon-btn icon-btn-sm" wire:click="moveChoice({{ $i }}, -1)" @disabled($loop->first) aria-label="Move choice {{ $i + 1 }} up"><x-admin.lucide name="arrow-up" /></button>
                                    <button type="button" class="icon-btn icon-btn-sm" wire:click="moveChoice({{ $i }}, 1)" @disabled($loop->last) aria-label="Move choice {{ $i + 1 }} down"><x-admin.lucide name="arrow-down" /></button>
                                    <button type="button" class="icon-btn icon-btn-sm" wire:click="removeChoice({{ $i }})" @if ($n) wire:confirm="{{ $n }} {{ $n === 1 ? 'product uses' : 'products use' }} this choice. It is taken off {{ $n === 1 ? 'it' : 'them' }} when you save. Continue?" @endif aria-label="Remove choice {{ $i + 1 }}">{!! $xIcon !!}</button>
                                </div>
                                @error('choices.'.$i.'.label')<span class="err">{{ $message }}</span>@enderror
                            @endforeach
                            @error('choices')<span class="err">{{ $message }}</span>@enderror
                            <div><button type="button" class="btn btn-ghost btn-sm" wire:click="addChoice"><svg class="i i-sm" width="16" height="16" viewBox="0 0 24 24" aria-hidden="true">{!! $plus !!}</svg> Add choice</button></div>
                        </div>
                    @elseif ($kind === 'number')
                        <label class="field"><span>Unit <span class="help">(optional)</span></span><input id="d-unit" class="input" type="text" wire:model="unit" maxlength="20" placeholder="e.g. GB">@error('unit')<span class="err">{{ $message }}</span>@enderror</label>
                    @endif
                    @if ($kind !== 'text')
                        <label style="display:flex;align-items:center;justify-content:space-between;gap:16px;cursor:pointer"><div><p class="v">Customers can filter by it</p><p class="help">Shown beside product lists when it can narrow the list</p></div><span class="swl"><input type="checkbox" wire:model="isFilter" aria-label="Customers can filter by it"><span class="sw"></span></span></label>
                    @endif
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
                <div style="display:flex;gap:12px;justify-content:flex-end;flex-wrap:wrap;padding:16px 20px;border-top:1px solid var(--line)">
                    @if ($detailId)
                        <button type="button" wire:click="delete" wire:confirm="Delete “{{ $name }}”?{{ $inUse ? ' It is taken off '.$inUse.($inUse === 1 ? ' product.' : ' products.') : '' }}" class="btn btn-danger" style="margin-right:auto"><x-icon name="trash" class="i i-sm" /> Delete</button>
                    @endif
                    <button type="button" class="btn btn-ghost" wire:click="cancel">Cancel</button>
                    <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="save">Save changes</button>
                </div>
            </form>
        </div>
    @endif
</div>
