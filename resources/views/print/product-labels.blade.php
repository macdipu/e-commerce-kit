@php
    use App\Domain\Printing\Code128;
    use App\Domain\Support\Money;
    $a4 = $size === 'a4';
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Barcode labels</title>
    <style>
        @page { size: {{ $a4 ? 'A4' : $paper['w'].'mm '.$paper['h'].'mm' }}; margin: {{ $a4 ? '10mm 0 0 0' : '0' }}; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #eef0f4; font: 14px/1.4 system-ui, sans-serif; color: #02061d; }
        .setup { max-width: 860px; margin: 20px auto; background: #fff; border-radius: 12px; padding: 20px; display: flex; flex-direction: column; gap: 14px; }
        .setup h1 { font-size: 20px; margin: 0; }
        .setup table { width: 100%; border-collapse: collapse; }
        .setup td, .setup th { text-align: left; padding: 6px 8px; border-top: 1px solid #e3e6ec; }
        .setup input[type=number] { width: 72px; padding: 4px 6px; }
        .setup .warn { color: #b42318; }
        .setup .row { display: flex; gap: 10px; flex-wrap: wrap; align-items: center; }
        .setup button, .setup select { font: inherit; padding: 8px 14px; border-radius: 8px; border: 1px solid #c5cad3; background: #fff; cursor: pointer; }
        .setup .primary { background: #3b5bdb; color: #fff; border-color: #3b5bdb; }
        .sheet { {{ $a4 ? 'width:210mm;display:grid;grid-template-columns:repeat(3,70mm);' : 'width:'.$paper['w'].'mm;' }} margin: 0 auto 20px; background: #fff; }
        .lbl { width: {{ $paper['w'] }}mm; height: {{ $paper['h'] }}mm; padding: 1.5mm 2mm; overflow: hidden; display: flex; flex-direction: column; justify-content: space-between; text-align: center; {{ $a4 ? '' : 'page-break-after: always; break-after: page;' }} }
        .lbl .n { font-size: {{ $paper['w'] < 45 ? '7.5pt' : '9pt' }}; font-weight: 600; line-height: 1.15; max-height: 2.3em; overflow: hidden; }
        .lbl .bc { width: 100%; height: {{ round($paper['h'] * 0.36, 1) }}mm; display: block; }
        .lbl .s { font: {{ $paper['w'] < 45 ? '7pt' : '8pt' }}/1 ui-monospace, Menlo, Consolas, monospace; letter-spacing: .5px; }
        .lbl .p { font-size: {{ $paper['w'] < 45 ? '9pt' : '11pt' }}; font-weight: 700; }
        @media print { body { background: #fff; } .setup { display: none; } .sheet { margin: 0; } }
    </style>
</head>
<body>
    <form class="setup" method="get">
        <input type="hidden" name="ids" value="{{ $ids }}">
        <h1>Barcode labels</h1>
        <p>Each label shows the SKU as a barcode. Scan it at the Counter to add the product. Set how many of each, then print.</p>
        <div class="row">
            <label>Label size <select name="size">@foreach ($sizes as $key => $s)<option value="{{ $key }}" @selected($key === $size)>{{ $s['name'] }}</option>@endforeach</select></label>
            <button type="submit">Update</button>
            <button type="button" class="primary" onclick="window.print()" @disabled($total === 0)>Print {{ $total }} {{ $total === 1 ? 'label' : 'labels' }}</button>
        </div>
        @if ($rows === [])
            <p class="warn">No products chosen. Tick products in the Products list, then choose Print labels.</p>
        @else
            <table>
                <thead><tr><th>Product</th><th>SKU</th><th>Price</th><th>Labels</th></tr></thead>
                <tbody>
                    @foreach ($rows as $r)
                        <tr>
                            <td>{{ $r['name'] }}@if ($r['variant']) — {{ $r['variant'] }}@endif</td>
                            <td>@if ($r['sku']){{ $r['sku'] }}@else<span class="warn">No SKU: give it one on <a href="{{ route('admin.products.edit', $r['id']) }}">the product page</a></span>@endif</td>
                            <td>{{ Money::format((int) $r['price']) }}</td>
                            <td><input type="number" name="copies[{{ $r['key'] }}]" value="{{ $r['copies'] }}" min="0" max="200" aria-label="Labels for {{ $r['name'] }} {{ $r['variant'] }}" @disabled(! $r['sku'])></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </form>

    <div class="sheet">
        @foreach ($rows as $r)
            @if ($r['sku'])
                @for ($i = 0; $i < $r['copies']; $i++)
                    <div class="lbl">
                        <div class="n">{{ \Illuminate\Support\Str::limit($r['name'].($r['variant'] ? ' — '.$r['variant'] : ''), 60) }}</div>
                        {{ Code128::svg($r['sku']) }}
                        <div class="s">{{ $r['sku'] }}</div>
                        <div class="p">{{ Money::format((int) $r['price']) }}</div>
                    </div>
                @endfor
            @endif
        @endforeach
    </div>
</body>
</html>
