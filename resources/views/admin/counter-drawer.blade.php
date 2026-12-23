@php
    use App\Domain\Support\Money;
    $diff = $drawer->difference();
    $at = fn ($t) => $t->timezone(config('app.timezone'))->format('d M Y, h:i A');
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Drawer {{ $drawer->id }} · {{ $drawer->cashier?->name }}</title>
    <style>
        @page { size: 80mm auto; margin: 0; }
        body { margin: 0; background: #eee; font: 12px/1.4 ui-monospace, Menlo, Consolas, monospace; color: #000; }
        .r { width: 80mm; margin: 12px auto; padding: 4mm 3mm; background: #fff; box-sizing: border-box; }
        h1 { font-size: 15px; margin: 0; text-align: center; }
        p { margin: 0; }
        hr { border: 0; border-top: 1px dashed #000; margin: 6px 0; }
        table { width: 100%; border-collapse: collapse; }
        td.n { text-align: right; white-space: nowrap; }
        .big td { font-weight: 700; font-size: 14px; }
        .bar { text-align: center; margin: 12px; font-family: system-ui, sans-serif; }
        .bar button { font: inherit; padding: 8px 14px; border-radius: 8px; border: 1px solid #999; background: #fff; cursor: pointer; }
        @media print { body { background: #fff; } .r { margin: 0; } .bar { display: none; } }
    </style>
</head>
<body>
    <div class="bar"><button type="button" onclick="window.print()">Print</button></div>
    <main class="r">
        <h1>{{ $shop['name'] }}</h1>
        <p style="text-align:center">Cash drawer report</p>
        <hr>
        <p>Cashier: {{ $drawer->cashier?->name ?? 'Removed staff member' }}</p>
        <p>Opened: {{ $at($drawer->opened_at) }}</p>
        <p>Closed: {{ $drawer->closed_at ? $at($drawer->closed_at) : 'still open' }}@if ($drawer->closer && $drawer->closed_by !== $drawer->user_id) by {{ $drawer->closer->name }}@endif</p>
        <hr>
        <table>
            <tr><td>Sales</td><td class="n">{{ $totals['sales'] }}</td></tr>
            @foreach ($methods as $key => $label)
                <tr><td>{{ $label }}</td><td class="n">{{ Money::format($totals['methods'][$key]) }}</td></tr>
            @endforeach
            @if (array_sum($totals['returned']) > 0)<tr><td>Given back for returns</td><td class="n">− {{ Money::format(array_sum($totals['returned'])) }}</td></tr>@endif
            <tr><td>All payments</td><td class="n">{{ Money::format(array_sum($totals['methods'])) }}</td></tr>
        </table>
        <hr>
        <table>
            <tr><td>Cash at opening</td><td class="n">{{ Money::format($drawer->opening_cash) }}</td></tr>
            <tr><td>Cash taken</td><td class="n">{{ Money::format($totals['cash']) }}</td></tr>
            @if ($totals['returned']['cash'] > 0)<tr><td>Cash given back</td><td class="n">− {{ Money::format($totals['returned']['cash']) }}</td></tr>@endif
            <tr class="big"><td>Cash expected</td><td class="n">{{ Money::format($drawer->expected_cash ?? $totals['expected']) }}</td></tr>
            @if ($drawer->counted_cash !== null)
                <tr><td>Cash counted</td><td class="n">{{ Money::format($drawer->counted_cash) }}</td></tr>
                <tr class="big"><td>{{ $diff === 0 ? 'Difference' : ($diff < 0 ? 'Missing' : 'Too much') }}</td><td class="n">{{ Money::format(abs((int) $diff)) }}</td></tr>
            @endif
        </table>
        @if ($drawer->note)<hr><p>Note: {{ $drawer->note }}</p>@endif
        <hr>
        {{-- NOTICE (AGPL-3.0 section 7(b)): keep this credit. --}}
        <p style="text-align:center;font-size:10px">{{ $shop['credit'] }}</p>
    </main>
</body>
</html>
