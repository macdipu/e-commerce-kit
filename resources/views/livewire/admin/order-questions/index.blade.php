@php
    use App\Domain\Checkout\Models\OrderQuestion;
    $sr = 'position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)';
    $xIcon = '<svg class="i i-sm" width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"></path></svg>';
    $plus = '<path d="M12 5v14M5 12h14"></path>';
    $where = function (OrderQuestion $q) use ($categoryNames): string {
        if ($q->place === 'order') {
            return 'Checkout';
        }
        if ($q->for_all) {
            return 'All products';
        }
        $names = collect($q->category_ids ?? [])->map(fn ($id) => $categoryNames[$id] ?? null)->filter()->implode(', ');
        $count = count($q->product_ids ?? []);

        return implode(' + ', array_filter([\Illuminate\Support\Str::limit($names, 60), $count ? $count.($count === 1 ? ' product' : ' products') : ''])) ?: 'No product (its categories were deleted)';
    };
@endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end">
        <div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Order questions</h1></div>
        <div style="display:flex;gap:12px;flex-wrap:wrap"><button type="button" wire:click="create" class="btn btn-primary"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true">{!! $plus !!}</svg> Add question</button></div>
    </div>

    @if ($rows->isEmpty())
        <div class="card empty">
            <x-icon name="question" class="i-lg" />
            <p class="v">No questions yet.</p>
            <p class="help" style="max-width:460px">Ask customers what you need to know: a delivery time at checkout, a name to print on a toy, a gift message. The answers are saved with the order and printed on the invoice.</p>
            <button type="button" wire:click="create" class="btn btn-primary btn-sm" style="margin-top:8px"><x-icon name="plus" class="i i-sm" /> Add your first question</button>
        </div>
    @else
        <section class="card" style="overflow:hidden"><div class="scroll-x"><table class="tbl" style="min-width:820px">
            <thead><tr><th style="width:32%">Question</th><th>Asked</th><th>Answer</th><th>Must answer</th><th>Status</th><th style="width:130px"><span style="{{ $sr }}">Actions</span></th></tr></thead>
            <tbody>
                @foreach ($rows as $q)
                    <tr wire:key="question-{{ $q->id }}">
                        <td class="v">{{ $q->label }}</td>
                        <td>{{ $where($q) }}</td>
                        <td>{{ OrderQuestion::KINDS[$q->kind] ?? $q->kind }}</td>
                        <td>{{ $q->is_required ? 'Yes' : 'No' }}</td>
                        <td><span class="chip {{ $q->is_active ? 'c-active' : 'c-draft' }}">{{ $q->is_active ? 'On' : 'Off' }}</span></td>
                        <td><div style="display:flex;gap:6px;justify-content:flex-end">
                            <button type="button" class="icon-btn icon-btn-sm" wire:click="move({{ $q->id }}, -1)" @disabled($loop->first) aria-label="Move {{ $q->label }} up"><x-admin.lucide name="arrow-up" /></button>
                            <button type="button" class="icon-btn icon-btn-sm" wire:click="move({{ $q->id }}, 1)" @disabled($loop->last) aria-label="Move {{ $q->label }} down"><x-admin.lucide name="arrow-down" /></button>
                            <button type="button" class="btn btn-outline btn-sm" wire:click="edit({{ $q->id }})" aria-label="Edit {{ $q->label }}">Edit</button>
                        </div></td>
                    </tr>
                @endforeach
            </tbody>
        </table></div></section>
    @endif

    @if ($editing)
        <div class="modal-bg" role="dialog" aria-modal="true" aria-labelledby="question-title" wire:keydown.escape="cancel">
            <form wire:submit="save" class="card" style="width:100%;max-width:520px;box-shadow:0 24px 60px rgba(0,0,0,.4)">
                <div class="card-h" style="font-size:18px"><span id="question-title">{{ $questionId ? 'Edit question' : 'Add question' }}</span><button type="button" class="icon-btn sp" aria-label="Close" wire:click="cancel">{!! $xIcon !!}</button></div>
                <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
                    <label class="field"><span>Question</span><input class="input" type="text" wire:model="label" maxlength="120" placeholder="e.g. Name to print" autofocus @error('label') aria-invalid="true" @enderror>@error('label')<span class="err">{{ $message }}</span>@enderror</label>
                    <label class="field"><span>Where is it asked?</span><select class="input" wire:model.live="place">@foreach (OrderQuestion::PLACES as $k => $text)<option value="{{ $k }}">{{ $text }}</option>@endforeach</select></label>
                    <label class="field"><span>How is it answered?</span><select class="input" wire:model.live="kind">@foreach (OrderQuestion::KINDS as $k => $text)<option value="{{ $k }}">{{ $text }}</option>@endforeach</select></label>
                    @if (in_array($kind, OrderQuestion::LISTS, true))
                        <label class="field"><span>Choices, one on each line</span><textarea class="input" rows="4" wire:model="choices" placeholder="{{ $place === 'product' ? "Extra cheese = 50\nOlives = 30\nNo onion" : "Morning\nEvening" }}" @error('choices') aria-invalid="true" @enderror></textarea>@if ($place === 'product')<span class="help">Write = and an amount in taka when a choice costs extra. It is added to the price of each one.</span>@endif@error('choices')<span class="err">{{ $message }}</span>@enderror</label>
                    @endif
                    @if ($kind === 'multi')
                        <label class="field"><span>How many can they choose? <span class="help">(empty = as many as they like)</span></span><input class="input" type="number" min="1" max="40" wire:model="maxChoices">@error('maxChoices')<span class="err">{{ $message }}</span>@enderror</label>
                    @endif
                    <label class="field"><span>Help text <span class="help">(optional)</span></span><input class="input" type="text" wire:model="help" maxlength="200" placeholder="e.g. Up to 12 letters">@error('help')<span class="err">{{ $message }}</span>@enderror</label>
                    @if ($place === 'product')
                        <label class="field"><span>Which products?</span><select class="input" wire:model.live="scope"><option value="all">All products</option><option value="some">Only the ones I choose</option></select>@error('scope')<span class="err">{{ $message }}</span>@enderror</label>
                        @if ($scope === 'some')
                            @if ($categories->isNotEmpty())
                                <fieldset class="field" style="border:0;padding:0;margin:0"><legend style="margin-bottom:4px">Categories</legend>
                                    <span class="help">A main category includes its sub-categories.</span>
                                    <div style="display:flex;flex-direction:column;gap:8px;max-height:160px;overflow-y:auto;margin-top:8px">
                                        @foreach ($categories as $c)<label style="display:flex;align-items:center;gap:8px;cursor:pointer{{ $c->parent_id ? ';padding-left:24px' : '' }}" wire:key="qc-{{ $c->id }}"><input type="checkbox" class="cb" value="{{ $c->id }}" wire:model="categoryIds"> {{ $c->name }}</label>@endforeach
                                    </div>
                                </fieldset>
                            @endif
                            <div class="field"><label for="q-product">Single products</label>
                                <input id="q-product" class="input" type="search" wire:model.live.debounce.300ms="productSearch" placeholder="Type a product name" autocomplete="off">
                                @foreach ($found as $p)<button type="button" class="btn btn-ghost btn-sm" style="justify-content:flex-start" wire:key="qf-{{ $p->id }}" wire:click="addProduct({{ $p->id }})">+ {{ $p->name }}</button>@endforeach
                                @if ($products->isNotEmpty())<div style="display:flex;flex-wrap:wrap;gap:6px;margin-top:4px">@foreach ($products as $p)<span class="tag" wire:key="qp-{{ $p->id }}">{{ $p->name }} <button type="button" wire:click="removeProduct({{ $p->id }})" aria-label="Remove {{ $p->name }}" style="margin-left:4px">×</button></span>@endforeach</div>@endif
                            </div>
                        @endif
                    @endif
                    <label style="display:flex;align-items:center;justify-content:space-between;gap:16px;cursor:pointer"><div><p class="v">Customers must answer it</p><p class="help">Staff can still leave it empty on phone orders</p></div><span class="swl"><input type="checkbox" wire:model="isRequired" aria-label="Customers must answer it"><span class="sw"></span></span></label>
                    <label style="display:flex;align-items:center;justify-content:space-between;gap:16px;cursor:pointer"><div><p class="v">Ask this question</p><p class="help">Switch off to stop asking. Old orders keep their answers.</p></div><span class="swl"><input type="checkbox" wire:model="isActive" aria-label="Ask this question"><span class="sw"></span></span></label>
                </div>
                <div style="display:flex;gap:12px;justify-content:flex-end;flex-wrap:wrap;padding:16px 20px;border-top:1px solid var(--line)">
                    @if ($questionId)<button type="button" wire:click="delete" wire:confirm="Delete this question? Old orders keep their answers." class="btn btn-danger" style="margin-right:auto"><x-icon name="trash" class="i i-sm" /> Delete</button>@endif
                    <button type="button" class="btn btn-ghost" wire:click="cancel">Cancel</button>
                    <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="save">Save changes</button>
                </div>
            </form>
        </div>
    @endif
</div>
