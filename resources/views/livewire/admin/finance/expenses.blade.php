@php use App\Domain\Finance\Models\Expense; use App\Domain\Support\Money; @endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end">
        <h1 class="h1">Expenses</h1>
        <div style="display:flex;gap:10px;flex-wrap:wrap">
            @if ($canProfit)<a href="{{ route('admin.profit', ['month' => $chosen->format('Y-m')]) }}" wire:navigate class="btn btn-ghost">Profit</a>@endif
            <button type="button" class="btn btn-ghost" wire:click="export">Download CSV</button>
            <button type="button" class="btn btn-primary" wire:click="startEdit"><x-admin.lucide name="plus" class="i" width="18" height="18" /> Add expense</button>
        </div>
    </div>
    <div style="display:flex;gap:12px;flex-wrap:wrap;align-items:center">
        <label style="display:inline-flex;gap:8px;align-items:center"><span class="sub">Month</span><input id="ex-month" type="month" class="input input-sm" style="width:180px" value="{{ $chosen->format('Y-m') }}" max="{{ now()->format('Y-m') }}" wire:model.live="month"></label>
        <x-admin.select-menu label="For:" model="only" :value="$only" :options="['' => 'All'] + Expense::KINDS" />
        <span class="v">{{ $chosen->format('F Y') }}: {{ Money::format($total) }}</span>
    </div>
    <p class="help">Do not add goods you buy (use Purchases) or courier charges: Profit takes those from your orders.</p>
    @if ($missing->n > 0)
        <div class="banner-note" role="note"><span>{{ $missing->n }} monthly {{ $missing->n == 1 ? 'expense' : 'expenses' }} from {{ $chosen->subMonth()->format('F') }} ({{ Money::format((int) $missing->t) }}) {{ $missing->n == 1 ? 'is' : 'are' }} not in {{ $chosen->format('F') }} yet.</span> <button type="button" class="btn btn-outline btn-sm" wire:click="addMonthly" wire:loading.attr="disabled">Add them</button></div>
    @endif
    <section class="card" style="overflow:hidden">
        @if ($expenses->isEmpty())
            <div class="empty"><p>No expenses in {{ $chosen->format('F Y') }}.</p></div>
        @else
            <div class="scroll-x"><table class="tbl" style="min-width:560px">
                <thead><tr><th scope="col">Date</th><th scope="col">For</th><th scope="col">Amount</th><th scope="col">Note</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>
                    @foreach ($expenses as $e)
                        <tr wire:key="exp-{{ $e->id }}">
                            <td style="white-space:nowrap">{{ $e->spent_on->format('d M Y') }}</td>
                            <td>{{ $e->kindLabel() }}@if ($e->monthly)<span class="help" style="display:block">Every month</span>@endif</td>
                            <td class="v">{{ Money::format($e->amount) }}</td>
                            <td>{{ $e->note ?: '—' }}<span class="help" style="display:block">{{ $e->user?->name }}</span></td>
                            <td style="white-space:nowrap;text-align:right"><button type="button" class="link" wire:click="startEdit({{ $e->id }})">Edit</button> · <button type="button" class="link" wire:click="delete({{ $e->id }})" wire:confirm="Delete this expense of {{ Money::format($e->amount) }}?">Delete</button></td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
            @if ($expenses->hasPages())<div style="padding:14px 20px;border-top:1px solid var(--line)"><x-admin.list-pager :paginator="$expenses" noun="expenses" one="expense" /></div>@endif
        @endif
    </section>

    @if ($editing)
        <div class="modal-bg" role="dialog" aria-modal="true" aria-labelledby="ex-title" wire:keydown.escape="cancelEdit">
            <form wire:submit="save" class="card modal" style="max-width:480px">
                <div class="card-h" style="font-size:18px"><span id="ex-title">{{ $editId ? 'Edit expense' : 'Add expense' }}</span><button type="button" class="icon-btn sp" aria-label="Close" wire:click="cancelEdit"><x-admin.lucide name="x" class="i" width="18" height="18" /></button></div>
                <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
                    <label class="field"><span>What was it for?</span>
                        <select id="ex-kind" class="input" wire:model="kind" @error('kind') aria-invalid="true" @enderror>
                            <option value="">Choose…</option>
                            @foreach (Expense::KINDS as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
                        </select>
                        @error('kind')<span class="err">{{ $message }}</span>@enderror
                    </label>
                    <label class="field"><span>Amount ({{ \App\Domain\Support\Money::symbol() }})</span>
                        <input id="ex-amount" class="input" type="text" inputmode="decimal" maxlength="11" wire:model="amount" @error('amount') aria-invalid="true" @enderror>
                        @error('amount')<span class="err">{{ $message }}</span>@enderror
                    </label>
                    <label class="field"><span>Date</span>
                        <input id="ex-date" class="input" type="date" max="{{ now()->toDateString() }}" wire:model="spentOn" @error('spentOn') aria-invalid="true" @enderror>
                        @error('spentOn')<span class="err">{{ $message }}</span>@enderror
                    </label>
                    <label class="field"><span>Note <span class="help">(optional)</span></span>
                        <input id="ex-note" class="input" type="text" maxlength="255" wire:model="note" placeholder="e.g. Facebook ads, Eid campaign">
                    </label>
                    <label style="display:flex;gap:10px;align-items:center;cursor:pointer"><input id="ex-monthly" type="checkbox" class="cb" wire:model="monthly"><span><span class="v" style="display:block">Every month</span><span class="help">Next month, one click adds it again.</span></span></label>
                </div>
                <div style="display:flex;gap:12px;justify-content:flex-end;padding:16px 20px;border-top:1px solid var(--line)">
                    <button type="button" class="btn btn-ghost" wire:click="cancelEdit">Cancel</button>
                    <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="save">Save</button>
                </div>
            </form>
        </div>
    @endif
</div>
