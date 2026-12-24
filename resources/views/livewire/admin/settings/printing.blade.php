@php
    // Thumbnail box for the design pictures (each design is drawn at its real size inside a scaled frame).
    $boxW = 148; $boxH = 176;
    $thumb = function (array $d) use ($boxW, $boxH) {
        $w = $d['w'] * 96 / 25.4;
        $h = ($d['h'] ?? 150) * 96 / 25.4;
        $s = min($boxW / $w, $boxH / $h);

        return ['w' => round($w), 'h' => round($h), 's' => round($s, 4), 'bw' => round($w * $s), 'bh' => round($h * $s)];
    };
    $groups = ['invoiceDesign' => ['Invoice design', 'Printed with “Print invoice”. A4 and A5 work on any office printer; half-page sizes print on A4 too.', $invoices], 'stickerDesign' => ['Sticker design', 'Printed with “Print sticker” for the parcel. Made for thermal label printers, in black only.', $stickers]];
@endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end"><div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Printing</h1></div></div>

    <form wire:submit="save" style="display:flex;flex-direction:column;gap:20px">
        @foreach ($groups as $model => [$heading, $help, $list])
            <x-admin.settings-card :title="$heading" :sub="$help">
                <div class="pr-grid" role="radiogroup" aria-label="{{ $heading }}">
                    @foreach ($list as $d)
                        @php $t = $thumb($d); @endphp
                        <label wire:key="{{ $model }}-{{ $d['key'] }}" @class(['pr-card', 'on' => $this->{$model} === $d['key']])>
                            <input type="radio" class="sr-only" name="{{ $model }}" value="{{ $d['key'] }}" wire:model.live="{{ $model }}">
                            <span class="pr-pic" style="height:{{ $boxH }}px"><span style="width:{{ $t['bw'] }}px;height:{{ $t['bh'] }}px;overflow:hidden;display:block;position:relative;border-radius:4px;box-shadow:0 0 0 1px var(--line)"><iframe src="{{ route('admin.print.preview', ['design' => $d['key']]) }}" loading="lazy" tabindex="-1" aria-hidden="true" title="{{ $d['name'] }}" style="width:{{ $t['w'] }}px;height:{{ $t['h'] }}px;transform:scale({{ $t['s'] }});transform-origin:0 0;border:0;pointer-events:none;position:absolute;left:0;top:0;background:#fff"></iframe></span></span>
                            <span class="pr-name"><b>{{ $d['name'] }}</b><span class="k">{{ $d['size'] }}</span></span>
                            <span class="pr-about">{{ $d['about'] }}</span>
                            <a class="pr-open" href="{{ route('admin.print.preview', ['design' => $d['key']]) }}" target="_blank" rel="noopener" onclick="event.stopPropagation()">Full size</a>
                        </label>
                    @endforeach
                </div>
                @error($model)<p class="err">{{ $message }}</p>@enderror
            </x-admin.settings-card>
        @endforeach

        <div style="display:flex;flex-wrap:wrap;gap:20px;align-items:flex-start">
            <x-admin.settings-card title="Different design per courier" sub="Optional. Orders booked with this courier print with these designs; “Shop default” uses the choices above." style="flex:1 1 480px;min-width:0" :flush="true">
                <div class="scroll-x"><table class="tbl" style="min-width:460px">
                    <thead><tr><th>Courier</th><th>Invoice</th><th>Sticker</th></tr></thead>
                    <tbody>
                    @foreach ($couriers as $ck => $cn)
                        <tr wire:key="courier-{{ $ck }}">
                            <td><b>{{ $cn }}</b></td>
                            <td><select class="input" aria-label="{{ $cn }} invoice design" wire:model="byCourier.{{ $ck }}.invoice"><option value="">Shop default</option>@foreach ($invoices as $d)<option value="{{ $d['key'] }}">{{ $d['name'] }} · {{ $d['size'] }}</option>@endforeach</select></td>
                            <td><select class="input" aria-label="{{ $cn }} sticker design" wire:model="byCourier.{{ $ck }}.sticker"><option value="">Shop default</option>@foreach ($stickers as $d)<option value="{{ $d['key'] }}">{{ $d['name'] }} · {{ $d['size'] }}</option>@endforeach</select></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table></div>
            </x-admin.settings-card>

            <x-admin.settings-card title="Printed text" style="flex:1 1 340px;min-width:0">
                <x-admin.settings-field label="Shipping note" for="pr-note" error="shippingNote">
                    <textarea id="pr-note" class="input" rows="3" maxlength="350" wire:model="shippingNote" placeholder="e.g. Please check the parcel in front of the delivery person." style="height:auto;padding-top:8px"></textarea>
                </x-admin.settings-field>
                <p class="help" style="margin-top:-8px">Printed on designs with a shipping-note box. Up to 350 characters. The customer’s own note prints as the order note.</p>
                <x-admin.settings-field label="Header line" for="pr-head" error="headerText">
                    <input id="pr-head" class="input" type="text" maxlength="200" wire:model="headerText" placeholder="e.g. Free delivery over {{ \App\Domain\Support\Money::symbol() }}2,000">
                </x-admin.settings-field>
                <x-admin.settings-field label="SKU prefix" for="pr-sku" error="skuPrefix">
                    <input id="pr-sku" class="input" type="text" maxlength="10" wire:model="skuPrefix" placeholder="None" autocomplete="off">
                </x-admin.settings-field>
                <p class="help" style="margin-top:-8px">Added in front of every SKU on printouts, e.g. “MS-”.</p>
            </x-admin.settings-card>
        </div>

        <x-admin.settings-save-bar />
    </form>

    <style>
        .hs .pr-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(172px, 1fr)); gap: 12px; }
        .hs .pr-card { position: relative; display: flex; flex-direction: column; gap: 6px; padding: 10px; border: 1px solid var(--line); border-radius: 10px; cursor: pointer; background: var(--surface); min-width: 0; }
        .hs .pr-card:hover { border-color: var(--ink-2); }
        .hs .pr-card.on { border-color: var(--brand); box-shadow: 0 0 0 2px var(--brand); }
        .hs .pr-card:has(input:focus-visible) { outline: 2px solid var(--brand); outline-offset: 2px; }
        .hs .pr-pic { display: grid; place-items: center; background: var(--surface-2); border-radius: 6px; padding: 6px; }
        .hs .pr-name { display: flex; justify-content: space-between; gap: 6px; align-items: baseline; font-size: 13px; }
        .hs .pr-name .k { white-space: nowrap; }
        .hs .pr-about { font-size: 12px; color: var(--muted); line-height: 1.35; }
        .hs .pr-open { font-size: 12px; color: var(--link); align-self: flex-start; }
        @media (max-width: 699px) { .hs .pr-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; } .hs .pr-card { padding: 8px; } .hs .pr-pic > span { zoom: .8; } .hs .pr-pic { height: 150px !important; } }
    </style>
</div>
