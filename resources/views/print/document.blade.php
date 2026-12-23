@php
    use App\Domain\Printing\PrintDesigns;
    use Illuminate\Support\Js;

    /** @var array<string, mixed> $shop */
    $count = $orders->count();
    $label = ['invoice' => 'Invoice', 'sticker' => 'Sticker', 'picking' => 'Picking list', 'sheet' => 'Delivery sheet', 'gift' => 'Gift slip'][$type];
    $title = $thumb ? ($chosen ?? 'Preview') : ($single && in_array($type, ['invoice', 'sticker'], true) ? $label.' '.$single->order_number : ($count > 1 && in_array($type, ['invoice', 'sticker'], true) ? $count.' '.strtolower($label).'s' : $label));
    $designs = in_array($type, ['invoice', 'sticker'], true) ? PrintDesigns::ofKind($type) : [];
    // One @page rule per design used (Chrome prints each sheet on its own paper size).
    $used = collect($sheets)->pluck('design')->unique('key');
    $mm = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.').'mm';
    $brand = preg_match('/^#[0-9a-fA-F]{6}$/', (string) settings('business.primary_color')) ? settings('business.primary_color') : '#0d5652';
    $markIds = in_array($type, ["invoice", "sticker"], true) ? $ids : "";
    $tabs = ['invoice' => 'Invoices', 'sticker' => 'Stickers', 'picking' => 'Picking list', 'sheet' => 'Delivery sheet', 'gift' => 'Gift slips'];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex">
    <title>{{ $title }} · {{ $shop['shop'] }}</title>
    @fonts
    <style>
        :root { --pa: {{ $brand }}; }
        @include('print.styles')
        @foreach ($used as $d)
            @if ($d['h'] !== null)
                @page {{ $d['key'] }} { size: {{ $mm($d['w']) }} {{ $mm($d['h']) }}; margin: 0; }
            @endif
        @endforeach
        @if (in_array($type, ['picking', 'sheet'], true))
            @page { size: A4; margin: 12mm; }
        @endif
        @if ($type === 'gift')
            @page { size: A5; margin: 10mm; }
            .pd-gift { width: 148mm; min-height: 210mm; padding: 10mm; }
            @media print { .pd-gift { width: auto; min-height: 0; padding: 0; break-after: page; } .pd-gift:last-child { break-after: auto; } }
        @endif
    </style>
</head>
<body @class(['pd', 'pd-thumb' => $thumb])>
@unless ($thumb)
    <header class="pd-bar no-print">
        <div class="pd-l">
            <a class="pd-back" href="{{ $single ? route('admin.orders.show', $single) : route('admin.orders.index') }}">← {{ $single ? $single->order_number : 'Orders' }}</a>
            <b class="pd-title">{{ $title }}</b>
        </div>
        <nav class="pd-tabs" aria-label="What to print">
            @foreach ($tabs as $t => $tl)
                <a href="{{ route('admin.orders.invoices', ['ids' => $ids, 'type' => $t]) }}" @class(['on' => $type === $t])>{{ $tl }}</a>
            @endforeach
        </nav>
        <div class="pd-r">
            @if ($designs !== [])
                <form method="get" action="{{ route('admin.orders.invoices') }}" class="pd-pick">
                    <input type="hidden" name="ids" value="{{ $ids }}"><input type="hidden" name="type" value="{{ $type }}">
                    <label for="pd-design">Design</label>
                    <select id="pd-design" name="design" onchange="this.form.submit()">
                        <option value="">{{ $count > 1 ? 'Saved choice (per courier)' : 'Saved choice' }}</option>
                        @foreach ($designs as $d)
                            <option value="{{ $d['key'] }}" @selected($chosen === $d['key'])>{{ $d['name'] }} · {{ $d['size'] }}</option>
                        @endforeach
                    </select>
                </form>
            @endif
            @can(\App\Domain\Access\Permission::ManageSettings->value)
                <a class="pd-btn ghost" href="{{ route('admin.settings.printing') }}">Settings</a>
            @endcan
            <button type="button" class="pd-btn" onclick="window.print()">Print / Save PDF</button>
        </div>
        @if ($designs !== [] && $used->count() === 1)
            <p class="pd-hint">{{ $used->first()['name'] }} prints on <b>{{ $used->first()['size'] }}</b> paper{{ $used->first()['h'] === null ? ' (the length follows the order)' : '' }}. In the print window choose your label printer or “Save as PDF”, set margins to “None” and scale to 100%.</p>
        @elseif ($used->count() > 1)
            <p class="pd-hint">These orders use different designs (chosen per courier in Settings → Printing). Each sheet prints on its own paper size.</p>
        @endif
    </header>
@endunless

<main class="pd-sheets" id="pd-sheets">
    @if ($type === 'picking')
        @include('print.picking', ['pkOrders' => $orders])
    @elseif ($type === 'sheet')
        @include('print.delivery-sheet', ['dsOrders' => $orders])
    @elseif ($type === 'gift')
        @include('print.gift', ['gfOrders' => $orders])
    @else
        @foreach ($sheets as $s)
            @php $d = $s['design']; @endphp
            <section class="sheet {{ $d['kind'] }} d-{{ $d['key'] }}" data-auto="{{ $d['h'] === null ? 1 : 0 }}" style="width:{{ $mm($d['w']) }};{{ $d['h'] !== null ? 'height:'.$mm($d['h']).';page:'.$d['key'] : '' }}">
                @include($d['view'], [
                    'o' => $s['order'], 'items' => $s['items'], 'pg' => $s['page'], 'pages' => $s['pages'],
                    'last' => $s['last'], 'from' => $s['from'], 'd' => $d,
                ])
            </section>
        @endforeach
    @endif
</main>

@unless ($thumb)
<script>
    (function () {
        var box = document.getElementById("pd-sheets"), rollCss = document.createElement("style");
        document.head.appendChild(rollCss);

        // Label rolls (no fixed length): each sheet gets its own page size from its drawn height.
        function rolls() {
            var css = "";
            document.querySelectorAll(".sheet[data-auto=\"1\"]").forEach(function (el, i) {
                var h = Math.ceil(el.offsetHeight * 25.4 / 96) + 1;
                css += "@page roll" + i + " { size: " + el.style.width + " " + h + "mm; margin: 0; }";
                el.style.page = "roll" + i;
            });
            rollCss.textContent = css;
        }

        // Fit wide sheets on small screens (screen only; printing is always 100%).
        function fit() {
            var widest = 0;
            box.style.zoom = 1;
            box.querySelectorAll(".sheet, .pd-doc").forEach(function (el) { widest = Math.max(widest, el.offsetWidth); });
            var room = document.documentElement.clientWidth - 24;
            box.style.zoom = widest > room ? (room / widest).toFixed(3) : 1;
        }
        rolls(); fit();
        window.addEventListener("resize", fit);
        if (document.fonts) { document.fonts.ready.then(function () { rolls(); fit(); }); }
        window.addEventListener("beforeprint", function () { box.style.zoom = 1; rolls(); });

        // Mark the orders as printed once the print window closes.
        var ids = {{ Js::from($markIds) }}, done = false;
        window.addEventListener("afterprint", function () {
            fit();
            if (done || !ids) return;
            done = true;
            fetch({{ Js::from(route("admin.orders.printed")) }}, {
                method: "POST", credentials: "same-origin",
                headers: { "Content-Type": "application/json", "Accept": "application/json", "X-CSRF-TOKEN": document.querySelector("meta[name=csrf-token]").content },
                body: JSON.stringify({ ids: ids })
            }).catch(function () { done = false; });
        });
        @if (request()->boolean("auto"))
            window.addEventListener("load", function () { setTimeout(function () { window.print(); }, 400); });
        @endif
    })();
</script>
@endunless
</body>
</html>
