<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Count sheet {{ $count->number }}</title>
    <style>
        @page { size: A4; margin: 12mm; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #eef0f4; font: 13px/1.4 system-ui, 'Noto Sans Bengali', sans-serif; color: #02061d; }
        .setup, .sheet { max-width: 190mm; margin: 20px auto; }
        .setup { display: flex; justify-content: flex-end; padding: 0 12px; }
        .setup button { font: inherit; padding: 8px 14px; border-radius: 8px; border: 0; background: #3b5bdb; color: #fff; cursor: pointer; }
        .sheet { background: #fff; padding: 8mm; }
        h1 { font-size: 20px; margin: 0; }
        table { width: 100%; border-collapse: collapse; margin-top: 5mm; }
        th, td { border: 1px solid #c5cad3; padding: 2mm; text-align: left; overflow-wrap: anywhere; }
        thead { display: table-header-group; }
        tr { break-inside: avoid; }
        .sign { display: flex; gap: 20mm; margin-top: 14mm; }
        .sign div { flex: 1; border-top: 1px solid #02061d; padding-top: 1mm; }
        @media print { body { background: #fff; } .setup { display: none; } .sheet { margin: 0; padding: 0; max-width: none; } }
    </style>
</head>
<body>
    <div class="setup"><button type="button" onclick="window.print()">Print</button></div>
    <main class="sheet">
        <h1>Count sheet {{ $count->number }}</h1>
        <p>{{ $shop['name'] }} · {{ $count->scope }} · printed {{ now()->format('d M Y, g:i a') }}</p>
        <p>Do not count goods that are sold but not sent yet.</p>
        <table>
            <thead><tr><th style="width:22%">SKU</th><th>Product</th><th style="width:16%">Counted</th></tr></thead>
            <tbody>
                @forelse ($items as $item)
                    <tr><td>{{ $item->sku ?: '—' }}</td><td>{{ $item->name }}@if ($item->variant_title) · {{ $item->variant_title }}@endif</td><td></td></tr>
                @empty
                    @for ($i = 0; $i < 25; $i++)<tr><td>&nbsp;</td><td></td><td></td></tr>@endfor
                @endforelse
            </tbody>
        </table>
        <div class="sign"><div>Counted by</div><div>Date</div></div>
    </main>
</body>
</html>
