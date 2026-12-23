@php
    use App\Domain\Support\Money;
    use App\Domain\Support\Phone;
    $payment = $order->payments->first();
    $offers = $order->discount_amount - $order->staff_discount;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Receipt {{ $order->order_number }}</title>
    <style>
        @page { size: {{ $width }}mm auto; margin: 0; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #eee; font: 12px/1.35 ui-monospace, "SFMono-Regular", Menlo, Consolas, monospace; color: #000; }
        .r { width: {{ $width }}mm; margin: 12px auto; padding: 4mm 3mm; background: #fff; }
        .c { text-align: center; }
        h1 { font-size: 15px; margin: 0 0 2px; }
        p { margin: 0; }
        hr { border: 0; border-top: 1px dashed #000; margin: 6px 0; }
        table { width: 100%; border-collapse: collapse; }
        td { vertical-align: top; padding: 1px 0; }
        td.n { text-align: right; white-space: nowrap; padding-left: 6px; }
        .big td { font-size: 15px; font-weight: 700; }
        .bar { display: flex; gap: 8px; justify-content: center; margin: 12px; font-family: system-ui, sans-serif; }
        .bar button, .bar a { font: inherit; padding: 8px 14px; border-radius: 8px; border: 1px solid #999; background: #fff; color: #000; text-decoration: none; cursor: pointer; }
        @media print { body { background: #fff; } .r { margin: 0; } .bar { display: none; } }
    </style>
</head>
<body>
    <div class="bar">
        <button type="button" onclick="window.print()">Print</button>
        <a href="?width={{ $width === 80 ? 58 : 80 }}">{{ $width === 80 ? 'Narrow roll (58 mm)' : 'Wide roll (80 mm)' }}</a>
    </div>
    <main class="r">
        <header class="c">
            <h1>{{ $shop['name'] }}</h1>
            @if ($shop['address'])<p>{{ $shop['address'] }}</p>@endif
            @if ($shop['phone'])<p>{{ $shop['phone'] }}</p>@endif
            @if ($shop['bin'])<p>BIN {{ $shop['bin'] }}</p>@endif
        </header>
        <hr>
        <p>Receipt {{ $order->order_number }}</p>
        <p>{{ $order->placed_at->timezone(config('app.timezone'))->format('d M Y, h:i A') }}</p>
        @if ($order->creator)<p>Served by {{ $order->creator->name }}</p>@endif
        @if ($order->shipping_phone !== '')<p>{{ $order->shipping_name }} · {{ Phone::mask($order->shipping_phone) }}</p>@endif
        <hr>
        <table>
            @foreach ($order->items as $item)
                <tr><td colspan="2">{{ $item->name }}@if ($item->variant_title) ({{ $item->variant_title }})@endif</td></tr>
                <tr><td>&nbsp;&nbsp;{{ $item->quantity }} × {{ Money::format($item->unit_price) }}</td><td class="n">{{ Money::format($item->line_total) }}</td></tr>
                @if ($item->serials->isNotEmpty())<tr><td colspan="2" style="overflow-wrap:anywhere">&nbsp;&nbsp;S/N {{ $item->serials->whereNull('returned_at')->pluck('serial')->implode(', ') }}</td></tr>@endif
                @if ($until = \App\Domain\Warranty\Warranty::until($order, $item))<tr><td colspan="2">&nbsp;&nbsp;Warranty until {{ $until->format('d M Y') }}</td></tr>@endif
            @endforeach
        </table>
        <hr>
        <table>
            <tr><td>Subtotal</td><td class="n">{{ Money::format($order->subtotal) }}</td></tr>
            @if ($offers > 0)<tr><td>Offers</td><td class="n">− {{ Money::format($offers) }}</td></tr>@endif
            @if ($order->staff_discount > 0)<tr><td>Discount</td><td class="n">− {{ Money::format($order->staff_discount) }}</td></tr>@endif
            <tr class="big"><td>Total</td><td class="n">{{ Money::format($order->total) }}</td></tr>
            @if ($vat = \App\Domain\Finance\Vat::of($order))<tr><td>VAT included</td><td class="n">{{ Money::format($vat) }}</td></tr>@endif
            @if ($order->onAccount())
                <tr class="big"><td>On account, to pay</td><td class="n">{{ Money::format($order->owed()) }}</td></tr>
            @elseif ($payment)
                <tr><td>Paid by {{ $payment->payer_account }}</td><td class="n">{{ Money::format($payment->amount) }}</td></tr>
                @if ($payment->gateway_trx_id)<tr><td colspan="2">Ref {{ $payment->gateway_trx_id }}</td></tr>@endif
                @if ($payment->note)<tr><td colspan="2">{{ $payment->note }}</td></tr>@endif
            @endif
        </table>
        <hr>
        <footer class="c">
            <p>{{ $shop['footer'] !== '' ? $shop['footer'] : 'Thank you for shopping with '.$shop['shop'].'.' }}</p>
            @if ($shop['website'])<p>{{ $shop['website'] }}</p>@endif
            {{-- NOTICE (AGPL-3.0 section 7(b)): keep this credit. --}}
            <p style="margin-top:4px;font-size:10px">{{ $shop['credit'] }}</p>
        </footer>
    </main>
    <script>if (new URLSearchParams(location.search).get('print') === '1') window.addEventListener('load', () => window.print());</script>
</body>
</html>
