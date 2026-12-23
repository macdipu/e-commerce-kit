<?php

namespace App\Livewire\Admin\Purchases;

use App\Domain\Purchasing\Models\Purchase;
use App\Domain\Purchasing\Models\Supplier;
use App\Domain\Purchasing\Models\SupplierPayment;
use App\Domain\Purchasing\Purchasing;
use App\Domain\Purchasing\PurchasingException;
use App\Domain\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;

/**
 * The "Record payment" dialog on a supplier's page and a purchase's page. The component gives the supplier
 * (paymentSupplier()) and checks the permission in allow().
 */
trait RecordsSupplierPayments
{
    public bool $paying = false;

    public string $payAmount = '';

    public string $payMethod = 'cash';

    public string $payDate = '';

    /** Paid for this purchase, or towards what is owed (null). */
    #[Locked]
    public ?int $payPurchaseId = null;

    public string $payReference = '';

    public string $payNote = '';

    abstract protected function allow(): void;

    abstract protected function paymentSupplier(): Supplier;

    /** Screen only. */
    public function startPay(?int $purchaseId = null): void
    {
        $this->cancelPay();
        $this->paying = true;
        $this->payDate = now()->toDateString();
        $this->payPurchaseId = $purchaseId ? Purchase::query()->whereKey($purchaseId)->where('supplier_id', $this->paymentSupplier()->id)->value('id') : null;
        $owed = $this->payPurchaseId ? null : $this->paymentSupplier()->owed();
        $this->payAmount = $owed !== null && $owed > 0 ? Money::toInput($owed) : '';
    }

    /** Screen only. */
    public function cancelPay(): void
    {
        $this->reset('paying', 'payAmount', 'payMethod', 'payDate', 'payPurchaseId', 'payReference', 'payNote');
        $this->resetValidation();
    }

    public function recordPayment(Purchasing $purchasing): void
    {
        $this->allow();
        $this->validate([
            'payAmount' => ['required', 'regex:/^\d{1,9}(\.\d{1,2})?$/'],
            'payMethod' => ['required', Rule::in(array_keys(SupplierPayment::METHODS))],
            'payDate' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'payReference' => ['nullable', 'string', 'max:100'],
            'payNote' => ['nullable', 'string', 'max:255'],
        ], [
            'payAmount.required' => 'Enter the amount paid.', 'payAmount.regex' => 'Enter an amount like 15000 or 15000.50.',
            'payDate.before_or_equal' => 'The date paid cannot be in the future.',
        ]);
        $supplier = $this->paymentSupplier();
        $purchase = $this->payPurchaseId ? Purchase::query()->find($this->payPurchaseId) : null;
        try {
            $purchasing->pay($supplier, Money::toPoisha($this->payAmount), $this->payMethod, CarbonImmutable::parse($this->payDate),
                $purchase, $this->payReference, $this->payNote, auth()->user());
        } catch (PurchasingException $e) {
            $this->addError('payAmount', $e->getMessage());

            return;
        }
        $amount = Money::format(Money::toPoisha($this->payAmount));
        $this->cancelPay();
        $this->dispatch('hs-toast', message: 'Payment of '.$amount.' to '.$supplier->name.' saved.');
    }
}
