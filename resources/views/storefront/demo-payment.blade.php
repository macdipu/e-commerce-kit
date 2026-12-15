@php use App\Domain\Support\Money; @endphp
<x-layouts.store title="Demo payment" noindex>
    <div class="mx-auto max-w-md px-4 py-16">
        <div class="rounded-2xl border-2 border-dashed border-amber-400 bg-amber-50 p-6 text-center">
            <p class="text-sm font-bold tracking-wide text-amber-800 uppercase">Demo payment gateway</p>
            <p class="mt-2 text-sm text-amber-900">This page imitates a bank or bKash page. No real money moves. Real stores use bKash, SSLCommerz or aamarPay here.</p>
            <p class="mt-6 text-3xl font-bold text-stone-900">{{ Money::format($payment->amount) }}</p>
            <p class="text-sm text-stone-600">Order {{ $payment->order->order_number }} · {{ $payment->purposeLabel() }}</p>
            <form method="post" action="{{ route('payments.mock.decide', $payment->attempt_id) }}" class="mt-6 grid gap-3">
                @csrf
                <button type="submit" name="result" value="pay" class="hs-btn-primary py-3 text-base">Pay {{ Money::format($payment->amount) }}</button>
                <button type="submit" name="result" value="fail" class="hs-btn-secondary py-3">Simulate a failed payment</button>
            </form>
        </div>
    </div>
</x-layouts.store>
