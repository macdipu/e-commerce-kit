@php use App\Domain\Support\Money; @endphp
{{-- Plain tables and inline styles: many mail apps ignore everything else. --}}
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{{ $title }}</title></head>
<body style="margin:0;padding:0;background:#f5f5f4;color:#292524;font-family:'Noto Sans Bengali',Arial,sans-serif;font-size:16px;line-height:1.6">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:24px 12px">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:12px">
        <tr><td style="padding:24px 24px 0;font-weight:bold">{{ $shop }}</td></tr>
        <tr><td style="padding:12px 24px">
            <h1 style="margin:0 0 4px;font-size:22px;line-height:1.35">{{ $title }}</h1>
            <p style="margin:0 0 16px;color:#57534e">{{ __('Order number') }}: <strong>{{ $order->order_number }}</strong></p>
            @if ($wanted = $order->wantedText())<p style="margin:0 0 12px"><strong>{{ $wanted }}</strong></p>@endif
            @foreach ($lines as $line)<p style="margin:0 0 12px">{{ $line }}</p>@endforeach
            @if ($reply)<p style="margin:0 0 12px;padding:12px;background:#f5f5f4;border-radius:8px"><strong>{{ __('Shop') }}:</strong> {!! nl2br(e($reply)) !!}</p>@endif
            @if ($courier)<p style="margin:0 0 12px">{{ __('Courier') }}: <strong>{{ $courier }}</strong>@if ($tracking)<br>{{ __('Tracking number') }}: <strong>{{ $tracking }}</strong>@endif</p>@endif
        </td></tr>
        @if ($event !== 'request_answered')
            <tr><td style="padding:0 24px"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-top:1px solid #e7e5e4;font-size:15px">
                @foreach ($order->items as $item)
                    <tr><td style="padding:8px 8px 8px 0">{{ $item->quantity }} × @if ($event === 'review_request' && $item->product?->isVisible())<a href="{{ $item->product->url() }}#product-tabs" style="color:#0f5c4d">{{ $item->name }}</a>@else{{ $item->name }}@endif @if ($item->variant_title) ({{ $item->variant_title }})@endif</td><td align="right" style="padding:8px 0;white-space:nowrap">{{ Money::format($item->unit_price * $item->quantity) }}</td></tr>
                @endforeach
                @if ($order->isDelivery())<tr><td style="padding:8px 8px 2px 0;border-top:1px solid #e7e5e4">{{ __('Delivery charge') }}</td><td align="right" style="padding:8px 0 2px;border-top:1px solid #e7e5e4">{{ Money::format($order->delivery_charge) }}</td></tr>@endif
                @if ($order->gift_charge > 0)<tr><td style="padding:2px 8px 2px 0">{{ __('Gift wrap') }}</td><td align="right">{{ Money::format($order->gift_charge) }}</td></tr>@endif
                @if ($order->discount_amount > 0)<tr><td style="padding:2px 8px 2px 0">{{ __('Discount') }}</td><td align="right">−{{ Money::format($order->discount_amount) }}</td></tr>@endif
                <tr><td style="padding:2px 8px 2px 0"><strong>{{ __('Total') }}</strong></td><td align="right"><strong>{{ Money::format($order->total) }}</strong></td></tr>
                @if (in_array($event, ['order_placed', 'order_ready', 'order_shipped'], true))<tr><td style="padding:2px 8px 2px 0"><strong>{{ $order->onAccount() ? __('To pay later, on your account') : \App\Domain\Handover\Handover::payLabel($order->handover) }}</strong></td><td align="right"><strong>{{ Money::format($order->amountDue() + $order->owed()) }}</strong></td></tr>@endif
            </table></td></tr>
        @endif
        <tr><td style="padding:20px 24px 24px">
            <a href="{{ $link }}" style="display:inline-block;padding:12px 20px;background:#0f5c4d;color:#ffffff;border-radius:8px;font-weight:bold;text-decoration:none">{{ __('See your order') }}</a>
            @if ($phone !== '')<p style="margin:16px 0 0;color:#57534e;font-size:14px">{{ __('Questions? Call us:') }} {{ $phone }}</p>@endif
        </td></tr>
    </table>
</td></tr></table>
</body>
</html>
