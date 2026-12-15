@php
    use App\Domain\Support\Phone;
    $initials = fn (?string $name) => collect(preg_split('/\s+/u', trim((string) $name)))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('') ?: '?';
    $sr = 'position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)';
    $chat = '<svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M7.9 20A9 9 0 1 0 4 16.1L2 22Z"></path></svg>';
@endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end"><div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Product questions</h1></div><div style="display:flex;gap:12px;flex-wrap:wrap"><button type="button" wire:click="openAdd" class="btn btn-primary"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"></path></svg> Add question</button></div></div>

    <div class="tabs" role="tablist" aria-label="Question status" style="margin-bottom:0">
        @foreach (['waiting' => 'Unanswered ('.number_format($waitingCount).')', 'answered' => 'Answered ('.number_format($answeredCount).')', 'hidden' => 'Hidden ('.number_format($hiddenCount).')', 'all' => 'All'] as $key => $label)
            @if ($key === 'hidden' && ! $hiddenCount && $status !== 'hidden')
                @continue
            @endif
            <button type="button" role="tab" wire:click="$set('status', '{{ $key }}')" @class(['tab', 'on' => $status === $key]) aria-selected="{{ $status === $key ? 'true' : 'false' }}">{{ $label }}</button>
        @endforeach
    </div>

    @forelse ($questions as $q)
        <article class="card" style="padding:18px 20px;display:flex;flex-direction:column;gap:10px" wire:key="q-{{ $q->id }}">
            <div style="display:flex;gap:12px;align-items:center;flex-wrap:wrap">
                <span style="display:flex;align-items:center;gap:10px"><span class="ava">{{ $initials($q->askerFullName()) }}</span><span style="display:flex;flex-direction:column;line-height:1.3"><span class="v">{{ $q->askerFullName() }}@if ($q->customer?->phone) <span class="k">· {{ $canSeePhone ? $q->customer->phone : Phone::mask($q->customer->phone) }}</span>@endif</span><span class="k">on @if ($q->product && ! $q->product->trashed())<a href="{{ $q->product->url() }}#questions" target="_blank" rel="noopener">{{ $q->product->name }}</a>@else{{ $q->product?->name ?? 'Deleted product' }}@endif · {{ $q->created_at->diffForHumans() }}@if ($q->source) · added by {{ $q->adder?->name ?? 'staff' }}@endif</span></span></span>
                <span style="margin-left:auto;display:flex;align-items:center;gap:4px">
                    @if ($q->source)<span class="chip c-draft no-dot">From {{ $q->source->label() }}</span>@endif
                    @if ($q->is_hidden)<span class="chip c-draft">Hidden</span>@elseif ($q->isAnswered())<span class="chip c-delivered">Answered</span>@else<span class="chip c-hold">Waiting</span>@endif
                    <span style="position:relative" x-data="{ open: false }" x-on:click.outside="open = false" x-on:keydown.escape="open = false">
                        <button type="button" class="icon-btn icon-btn-sm" x-on:click="open = ! open" aria-label="More actions" x-bind:aria-expanded="open"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="5" r="1"></circle><circle cx="12" cy="12" r="1"></circle><circle cx="12" cy="19" r="1"></circle></svg></button>
                        <span class="pop" style="right:0;top:36px" x-show="open" x-cloak>
                            @if ($q->isAnswered())
                                <button type="button" wire:click="edit({{ $q->id }})" x-on:click="open = false" class="pop-i"><x-icon name="pencil" class="i" /> Edit answer</button>
                            @endif
                            <button type="button" wire:click="toggleHidden({{ $q->id }})" class="pop-i"><x-icon name="{{ $q->is_hidden ? 'eye' : 'eye-slash' }}" class="i" /> {{ $q->is_hidden ? 'Show on product page' : 'Hide from product page' }}</button>
                            <button type="button" wire:click="delete({{ $q->id }})" wire:confirm="Delete this question?" class="pop-i danger"><x-icon name="trash" class="i" /> Delete</button>
                        </span>
                    </span>
                </span>
            </div>
            <p class="v" style="font-size:15px;white-space:pre-line">{{ $q->question }}</p>

            @if ($editing === $q->id)
                <form wire:submit="saveAnswer" style="display:flex;flex-direction:column;gap:10px">
                    <label class="field"><span style="{{ $sr }}">Answer</span><textarea id="answer-{{ $q->id }}" wire:model="answer" rows="3" maxlength="2000" class="input" placeholder="Your answer, shown on the product page"></textarea></label>
                    @error('answer')<p class="err">{{ $message }}</p>@enderror
                    <div style="display:flex;gap:8px;flex-wrap:wrap">
                        <button type="submit" class="btn btn-primary btn-sm">{!! $chat !!} Save answer</button>
                        <button type="button" wire:click="$set('editing', null)" class="btn btn-ghost btn-sm">Cancel</button>
                        @if ($q->isAnswered())
                            <button type="button" wire:click="clearAnswer({{ $q->id }})" wire:confirm="Remove the answer? The question goes back to unanswered." class="btn btn-ghost btn-sm" style="color:var(--bad-ink)">Remove answer</button>
                        @endif
                    </div>
                </form>
            @elseif ($q->isAnswered())
                <div style="padding:12px 14px;border-left:3px solid var(--brand);background:var(--surface-2);border-radius:0 8px 8px 0"><p class="k">Your answer @if ($q->answerer)· {{ $q->answerer->name }} @endif· {{ $q->answered_at?->diffForHumans() }}</p><p style="white-space:pre-line">{{ $q->answer }}</p></div>
            @else
                <form wire:submit="postAnswer({{ $q->id }})" style="display:flex;flex-direction:column;gap:10px">
                    <label class="field"><span style="{{ $sr }}">Answer</span><textarea id="quick-{{ $q->id }}" wire:model="answers.{{ $q->id }}" rows="2" maxlength="2000" class="input" placeholder="Write an answer" @error('answers.'.$q->id) aria-invalid="true" @enderror></textarea></label>
                    @error('answers.'.$q->id)<p class="err">{{ $message }}</p>@enderror
                    <div><button type="submit" class="btn btn-primary btn-sm" wire:loading.attr="disabled" wire:target="postAnswer({{ $q->id }})">{!! $chat !!} Post answer</button></div>
                </form>
            @endif
        </article>
    @empty
        <div class="card empty">
            <x-icon name="question" class="i-lg" />
            <p class="v">No questions here</p>
            <p class="help">{{ $status === 'waiting' ? 'All caught up. New questions show up here.' : 'Try another tab or search.' }}</p>
        </div>
    @endforelse

    <x-admin.list-pager :paginator="$questions" noun="questions" one="question" />

    {{-- Extra below the design: search --}}
    <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:center">
        <div class="search" style="flex:1 1 260px;max-width:420px"><label for="q-search" style="{{ $sr }}">Search questions</label><input id="q-search" class="input" type="search" wire:model.live.debounce.400ms="search" placeholder="Search question, answer or product"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><path d="m20 20-3.5-3.5"></path></svg></div>
        <p class="help" style="flex:1 1 260px">Answered questions show on the product page for everyone (unless hidden). The customer gets one SMS when you first answer.</p>
    </div>

    @if ($formOpen)
        <div class="modal-bg" wire:key="question-modal" x-data x-on:keydown.escape.window="$wire.cancelAdd()" role="dialog" aria-modal="true" aria-labelledby="question-add-title">
            <form wire:submit="addQuestion" class="modal modal-lg">
                <div class="card-h"><span id="question-add-title">Add a customer's question</span>
                    <button type="button" wire:click="cancelAdd" class="icon-btn icon-btn-sm sp" aria-label="Close"><x-icon name="x" class="i" /></button>
                </div>
                <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
                    <p class="help" style="margin:0">For a question customers really asked on Facebook, Messenger, WhatsApp or by phone. The product page shows where it was asked (for example "via WhatsApp").</p>

                    <label class="field">
                        <span>Product</span>
                        <select class="input" wire:model="productId" x-init="$el.focus()" @error('productId') aria-invalid="true" @enderror>
                            <option value="">Choose a product</option>
                            @foreach ($products as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach
                        </select>
                        @error('productId')<span class="err">{{ $message }}</span>@enderror
                    </label>

                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:16px">
                        <label class="field">
                            <span>Customer name</span>
                            <input class="input" type="text" wire:model="askerName" maxlength="80" placeholder="Who asked" @error('askerName') aria-invalid="true" @enderror>
                            <span class="help">The shop shows the first name only.</span>
                            @error('askerName')<span class="err">{{ $message }}</span>@enderror
                        </label>
                        <label class="field">
                            <span>Where they asked</span>
                            <select class="input" wire:model="source">
                                @foreach ($sources as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                            </select>
                            @error('source')<span class="err">{{ $message }}</span>@enderror
                        </label>
                        <label class="field">
                            <span>Date asked</span>
                            <input class="input" type="date" wire:model="askedOn" max="{{ now()->toDateString() }}" @error('askedOn') aria-invalid="true" @enderror>
                            @error('askedOn')<span class="err">{{ $message }}</span>@enderror
                        </label>
                    </div>

                    <label class="field">
                        <span>Question</span>
                        <textarea class="input" wire:model="newQuestion" rows="3" maxlength="500" placeholder="The customer's question" @error('newQuestion') aria-invalid="true" @enderror></textarea>
                        @error('newQuestion')<span class="err">{{ $message }}</span>@enderror
                    </label>

                    <label class="field">
                        <span>Your answer <span class="muted font-normal">(optional, you can answer later)</span></span>
                        <textarea class="input" wire:model="newAnswer" rows="3" maxlength="2000" placeholder="Shown under the question as the shop's answer" @error('newAnswer') aria-invalid="true" @enderror></textarea>
                        <span class="help">A question shows on the product page once it has an answer.</span>
                        @error('newAnswer')<span class="err">{{ $message }}</span>@enderror
                    </label>

                    <div style="display:flex;gap:8px;justify-content:flex-end">
                        <button type="button" wire:click="cancelAdd" class="btn btn-ghost">Cancel</button>
                        <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="addQuestion">Add question</button>
                    </div>
                </div>
            </form>
        </div>
    @endif
</div>
