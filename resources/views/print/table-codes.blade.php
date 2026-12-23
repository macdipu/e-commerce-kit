@php use App\Domain\Printing\Qr; $t = fn (string $text, array $with = []) => __($text, $with, \App\Domain\Settings\SiteSettings::shopLocale()); @endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Table QR codes</title>
    <style>
        @page { size: A4; margin: 10mm; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #eef0f4; font: 14px/1.4 system-ui, 'Noto Sans Bengali', sans-serif; color: #02061d; }
        .setup { max-width: 190mm; margin: 20px auto; display: flex; gap: 12px; align-items: center; justify-content: space-between; flex-wrap: wrap; }
        .setup button { font: inherit; padding: 8px 14px; border-radius: 8px; border: 0; background: #3b5bdb; color: #fff; cursor: pointer; }
        .sheet { max-width: 190mm; margin: 0 auto 20px; background: #fff; display: grid; grid-template-columns: repeat(auto-fill, minmax(80mm, 1fr)); }
        .code { height: 90mm; border: 1px dashed #c5cad3; padding: 6mm; display: flex; flex-direction: column; align-items: center; justify-content: space-between; text-align: center; break-inside: avoid; }
        .code svg { width: 46mm; height: 46mm; }
        .code b { font-size: 22px; overflow-wrap: anywhere; }
        @media print { body { background: #fff; } .setup { display: none; } .sheet { margin: 0; } }
    </style>
</head>
<body>
    <div class="setup"><span>{{ $tables->count() }} table {{ $tables->count() === 1 ? 'code' : 'codes' }}. Scan one with your phone to check it before you print.</span><button type="button" onclick="window.print()">Print</button></div>
    <div class="sheet">
        @foreach ($tables as $table)
            <div class="code"><span>{{ $shop['name'] }}</span>{{ Qr::svg($table->url()) }}<b>{{ $t('Table :name', ['name' => $table->name]) }}</b><span>{{ $t('Scan to order') }}</span></div>
        @endforeach
    </div>
</body>
</html>
