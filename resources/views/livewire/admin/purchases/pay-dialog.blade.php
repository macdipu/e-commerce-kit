{{-- "Record payment" dialog (App\Livewire\Admin\Purchases\RecordsSupplierPayments). Needs $supplier. --}}
@php use App\Domain\Purchasing\Models\SupplierPayment; use App\Domain\Support\Money; @endphp
@if ($paying)
    @php $owed = $supplier->owed(); @endphp
    <div class="modal-bg" role="dialog" aria-modal="true" aria-labelledby="pay-title" wire:keydown.escape="cancelPay">
        <form wire:submit="recordPayment" class="card modal" style="width:100%;max-width:480px">
            <div class="card-h" style="font-size:18px"><span id="pay-title">Pay {{ $supplier->name }}</span><button type="button" class="icon-btn sp" aria-label="Close" wire:click="cancelPay"><x-admin.lucide name="x" class="i" width="18" height="18" /></button></div>
            <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
                <p class="help">{{ $owed > 0 ? 'You owe '.Money::format($owed).' for goods that came in.' : ($owed < 0 ? 'You have paid '.Money::format(-$owed).' ahead.' : 'You owe nothing now.') }}@if ($payPurchaseId) This payment is for {{ \App\Domain\Purchasing\Models\Purchase::query()->whereKey($payPurchaseId)->value('number') }}.@endif</p>
                <label class="field"><span>Amount paid ({{ \App\Domain\Support\Money::symbol() }})</span>
                    <input id="pay-amount" class="input" type="text" inputmode="decimal" wire:model="payAmount" maxlength="13" @error('payAmount') aria-invalid="true" @enderror>
                    @error('payAmount')<span class="err">{{ $message }}</span>@enderror
                </label>
                <div class="field"><span id="pay-method-l">Paid by</span>
                    <div class="seg-tabs" role="group" aria-labelledby="pay-method-l">
                        @foreach (SupplierPayment::METHODS as $key => $label)
                            <button type="button" wire:click="$set('payMethod', '{{ $key }}')" aria-pressed="{{ $payMethod === $key ? 'true' : 'false' }}">{{ $label }}</button>
                        @endforeach
                    </div>
                </div>
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px">
                    <label class="field"><span>Date paid</span>
                        <input id="pay-date" class="input" type="date" wire:model="payDate" max="{{ now()->toDateString() }}" @error('payDate') aria-invalid="true" @enderror>
                        @error('payDate')<span class="err">{{ $message }}</span>@enderror
                    </label>
                    <label class="field"><span>Reference <span class="help">(optional)</span></span>
                        <input id="pay-ref" class="input" type="text" wire:model="payReference" maxlength="100" placeholder="Cheque or transaction no.">
                    </label>
                </div>
                <label class="field"><span>Note <span class="help">(optional)</span></span>
                    <input id="pay-note" class="input" type="text" wire:model="payNote" maxlength="255">
                </label>
            </div>
            <div style="display:flex;gap:12px;justify-content:flex-end;padding:16px 20px;border-top:1px solid var(--line)">
                <button type="button" class="btn btn-ghost" wire:click="cancelPay">Cancel</button>
                <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="recordPayment">Save payment</button>
            </div>
        </form>
    </div>
@endif
