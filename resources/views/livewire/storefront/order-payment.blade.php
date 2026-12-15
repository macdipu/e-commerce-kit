@php use App\Domain\Support\Money; $pendingManual = $payments->firstWhere(fn ($p) => $p->gateway === 'manual' && $p->status === 'pending'); @endphp
<div class="mx-auto max-w-2xl px-4 py-10">
    <h1 class="text-2xl font-bold text-stone-900">{{ __('Payment for order :number', ['number' => $order->order_number]) }}</h1>

    @if ($order->payment_status === 'paid')
        <div class="mt-6 rounded-2xl border border-brand-200 bg-brand-50 p-5 text-brand-800">
            <p class="font-semibold">{{ __('This order is fully paid. Thank you!') }}</p>
        </div>
    @else
        @if (in_array($result, ['failed', 'cancelled'], true))
            <p class="mt-4 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">{{ __('The payment was not completed. You can try again below.') }}</p>
        @elseif ($result === 'pending')
            <p class="mt-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-800" role="status">{{ __('We are still confirming your payment with the bank. This page will update — you can also refresh in a minute.') }}</p>
        @elseif ($result === 'needs_review')
            <p class="mt-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-800" role="status">{{ __('Your payment is being checked by our team. We will call you.') }}</p>
        @endif

        <div class="mt-6 rounded-2xl border border-stone-200 p-5">
            <p class="text-sm text-stone-600">{{ $purpose === 'full' ? __('Amount to pay') : __('Advance needed to confirm your order') }}</p>
            <p class="text-3xl font-bold text-brand-700">{{ Money::format($toPay) }}</p>
            @if ($purpose !== 'full')
                <p class="mt-1 text-sm text-stone-600">{{ __('The rest (:rest) is paid in cash on delivery.', ['rest' => Money::format(max(0, $order->amountDue() - $toPay))]) }}</p>
            @endif
        </div>

        @if ($error)<p class="mt-4 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">{{ $error }}</p>@endif

        @if ($gateways)
            <div class="mt-6 grid gap-3">
                @foreach ($gateways as $key => $gateway)
                    <button type="button" wire:click="pay('{{ $key }}')" wire:loading.attr="disabled" class="hs-btn-primary justify-between px-5 py-4 text-base">
                        <span>{{ __('Pay with :method', ['method' => $gateway->label()]) }}</span><x-icon name="chevron-right" class="size-5" />
                    </button>
                @endforeach
            </div>
        @endif

        @if ($manual)
            <section class="mt-8 rounded-2xl border border-stone-200 p-5" aria-labelledby="manual-title">
                <h2 id="manual-title" class="font-semibold text-stone-900">{{ __('Pay by Send Money') }}</h2>
                <p class="mt-1 text-sm whitespace-pre-line text-stone-700">{{ $manualAccounts }}</p>
                <p class="mt-2 text-sm text-stone-600">{{ __('Send :amount, then enter the transaction ID (TrxID) from the confirmation SMS.', ['amount' => Money::format($toPay)]) }}</p>
                @if ($submitted || $pendingManual)
                    <p class="mt-4 rounded-lg bg-brand-50 px-4 py-3 text-sm text-brand-800" role="status">{{ __('Thank you! We received your transaction ID and will confirm it shortly.') }}</p>
                @else
                    <form wire:submit="submitManual" class="mt-4 grid gap-3 sm:grid-cols-2">
                        <div>
                            <label for="manualSender" class="hs-label">{{ __('Sent from number') }}</label>
                            <input id="manualSender" type="tel" inputmode="tel" wire:model="manualSender" placeholder="01XXXXXXXXX" class="hs-input">
                            @error('manualSender')<p class="hs-error">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="manualTrxId" class="hs-label">{{ __('Transaction ID (TrxID)') }}</label>
                            <input id="manualTrxId" type="text" wire:model="manualTrxId" autocomplete="off" class="hs-input font-mono uppercase">
                            @error('manualTrxId')<p class="hs-error">{{ $message }}</p>@enderror
                        </div>
                        <button type="submit" class="hs-btn-primary sm:col-span-2">{{ __('Submit payment details') }}</button>
                    </form>
                @endif
            </section>
        @endif

        @if (! $gateways && ! $manual)
            <p class="mt-6 text-stone-600">{{ __('Online payment is not available right now. Please call us to complete your order.') }}</p>
        @endif
    @endif

    <p class="mt-8 text-center text-sm"><a href="{{ route('orders.thanks', ['order' => $order->order_number, 'key' => $order->tracking_key]) }}" class="font-medium text-brand underline">{{ __('View order details') }}</a></p>
</div>
