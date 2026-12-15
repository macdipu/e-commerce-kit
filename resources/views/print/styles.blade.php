{{-- Print page styles. Plain CSS inside <style>, no build step, so printing never depends on Vite. --}}
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
:root {
    --ink: #0B1020; --ink2: #2B3245; --mute: #5B6275; --line: #D6DAE1; --soft: #F3F5F8;
    --pa-soft: color-mix(in srgb, var(--pa) 10%, #fff); --pa-mid: color-mix(in srgb, var(--pa) 22%, #fff);
    --font: var(--font-inter, 'Inter'), var(--font-hind, 'Hind Siliguri'), 'Nirmala UI', 'Segoe UI', system-ui, sans-serif;
}
html { -webkit-text-size-adjust: 100%; }
body { font-family: var(--font); color: var(--ink); background: #E9ECF1; -webkit-print-color-adjust: exact; print-color-adjust: exact; line-height: 1.35; }
img { display: block; max-width: 100%; }
table { border-collapse: collapse; width: 100%; }
th, td { text-align: left; vertical-align: middle; }

/* ---------- Screen toolbar ---------- */
.pd-bar { position: sticky; top: 0; z-index: 5; background: #fff; border-bottom: 1px solid var(--line); padding: 10px 16px; display: flex; flex-wrap: wrap; gap: 10px 16px; align-items: center; font-size: 14px; }
.pd-l { display: flex; gap: 12px; align-items: center; min-width: 0; flex: 1 1 220px; }
.pd-back { color: var(--mute); text-decoration: none; white-space: nowrap; }
.pd-back:hover { color: var(--ink); }
.pd-title { font-size: 16px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.pd-tabs { display: flex; gap: 4px; background: var(--soft); padding: 3px; border-radius: 9px; overflow-x: auto; max-width: 100%; }
.pd-tabs a { padding: 6px 12px; border-radius: 7px; color: var(--mute); text-decoration: none; white-space: nowrap; font-weight: 500; }
.pd-tabs a.on { background: #fff; color: var(--ink); box-shadow: 0 1px 2px rgba(2, 6, 29, .12); }
.pd-r { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
.pd-pick { display: flex; gap: 8px; align-items: center; }
.pd-pick label { color: var(--mute); }
.pd-pick select { font: inherit; height: 36px; border: 1px solid var(--line); border-radius: 8px; padding: 0 10px; background: #fff; color: var(--ink); max-width: 260px; }
.pd-btn { font: inherit; font-weight: 600; height: 36px; padding: 0 16px; border-radius: 8px; border: 1px solid var(--pa); background: var(--pa); color: #fff; cursor: pointer; display: inline-flex; align-items: center; text-decoration: none; }
.pd-btn.ghost { background: #fff; color: var(--ink); border-color: var(--line); }
.pd-hint { flex-basis: 100%; color: var(--mute); font-size: 12.5px; }
.pd-sheets { display: flex; flex-direction: column; align-items: center; gap: 20px; padding: 20px 12px 48px; }
.sheet { background: #fff; position: relative; overflow: hidden; box-shadow: 0 1px 3px rgba(2, 6, 29, .12), 0 8px 24px rgba(2, 6, 29, .08); flex: none; display: flex; flex-direction: column; }
.pd-thumb { background: #fff; }
.pd-thumb .pd-sheets { padding: 0; display: block; }
.pd-thumb .sheet { box-shadow: none; }
@media print {
    body { background: #fff; }
    .no-print { display: none !important; }
    .pd-sheets { display: block; padding: 0; zoom: 1 !important; }
    .sheet { box-shadow: none; break-after: page; break-inside: avoid; margin: 0; }
    .sheet:last-child { break-after: auto; }
}

/* ---------- Shared pieces for the designs ---------- */
.sheet .row { display: flex; gap: 8px; }
.sheet .col { display: flex; flex-direction: column; }
.sheet .between { justify-content: space-between; }
.sheet .center { align-items: center; }
.sheet .end { align-items: flex-end; }
.sheet .grow { flex: 1 1 0; min-width: 0; }
.sheet .r { text-align: right; }
.sheet .c { text-align: center; }
.sheet .b { font-weight: 700; }
.sheet .sb { font-weight: 600; }
.sheet .mute { color: var(--mute); }
.sheet .up { text-transform: uppercase; letter-spacing: .06em; }
.sheet .k { font-size: .78em; color: var(--mute); text-transform: uppercase; letter-spacing: .07em; font-weight: 600; }
.sheet .mono { font-family: ui-monospace, 'Cascadia Mono', Consolas, monospace; }
.sheet .nw { white-space: nowrap; }
.sheet .clip { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.sheet .clamp2 { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
.sheet .clamp3 { display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden; }
.sheet .bc { display: block; width: 100%; height: 12mm; }
.sheet .qr { display: block; width: 18mm; height: 18mm; }
.sheet .logo { max-height: 14mm; max-width: 50mm; object-fit: contain; object-position: left center; }
.sheet .mark { width: 10mm; height: 10mm; border-radius: 2.5mm; background: var(--pa); color: #fff; display: grid; place-items: center; font-weight: 700; font-size: 5mm; flex: none; }
.sheet .chip { display: inline-block; padding: .25em .7em; border-radius: 99px; font-weight: 700; font-size: .85em; background: var(--pa); color: #fff; letter-spacing: .04em; }
.sheet .chip.ink { background: var(--ink); }
.sheet .chip.line { background: none; color: var(--ink); border: 1px solid currentColor; }
.sheet .box { border: 1px solid var(--line); border-radius: 2mm; padding: 2.5mm 3mm; }
.sheet .hr { border-top: 1px solid var(--line); }
.sheet .dash { border-top: 1px dashed var(--mute); }
.sheet .soft { background: var(--soft); }
.sheet .pa { color: var(--pa); }
.sheet .pa-bg { background: var(--pa); color: #fff; }
.sheet .pa-soft { background: var(--pa-soft); }
.sheet .page-no { font-size: .8em; color: var(--mute); }
.sheet .cont { font-size: .85em; color: var(--mute); font-style: italic; }
.sheet .thumb { width: 10mm; height: 10mm; border-radius: 1.5mm; object-fit: cover; background: var(--soft); }
.sheet .thumb-ph { width: 10mm; height: 10mm; border-radius: 1.5mm; background: var(--pa-soft); color: var(--pa); display: grid; place-items: center; font-weight: 700; }

/* Items table */
.sheet .it th { font-size: .78em; text-transform: uppercase; letter-spacing: .06em; font-weight: 700; padding: 2mm 2mm; color: var(--mute); border-bottom: 1.5px solid var(--ink); }
.sheet .it td { padding: 2mm 2mm; border-bottom: 1px solid var(--line); }
.sheet .it th:first-child, .sheet .it td:first-child { padding-left: 0; }
.sheet .it th:last-child, .sheet .it td:last-child { padding-right: 0; }
.sheet .it.dark th { background: var(--ink); color: #fff; border: 0; }
.sheet .it.brand th { background: var(--pa); color: #fff; border: 0; }
.sheet .it.light th { background: var(--soft); color: var(--ink2); border: 0; }
.sheet .it.dark th:first-child, .sheet .it.dark td:first-child, .sheet .it.brand th:first-child, .sheet .it.brand td:first-child, .sheet .it.light th:first-child, .sheet .it.light td:first-child { padding-left: 2mm; }
.sheet .it.dark th:last-child, .sheet .it.dark td:last-child, .sheet .it.brand th:last-child, .sheet .it.brand td:last-child, .sheet .it.light th:last-child, .sheet .it.light td:last-child { padding-right: 2mm; }
.sheet .it.stripe tbody tr:nth-child(even) td { background: var(--soft); }
.sheet .it.grid td, .sheet .it.grid th { border: 1px solid var(--ink); padding: 1.2mm 1.5mm; }
.sheet .it .v { font-size: .85em; color: var(--mute); }
.sheet .it .old { text-decoration: line-through; color: var(--mute); font-size: .85em; display: block; }

/* Totals */
.sheet .tot { display: flex; flex-direction: column; gap: 1.2mm; }
.sheet .tot > div { display: flex; justify-content: space-between; gap: 4mm; }
.sheet .tot .due { font-weight: 700; font-size: 1.2em; border-top: 1.5px solid var(--ink); padding-top: 1.5mm; margin-top: .5mm; }
.sheet .tot.grid { gap: 0; border: 1px solid var(--ink); }
.sheet .tot.grid > div { padding: 1.2mm 2mm; border-bottom: 1px solid var(--ink); }
.sheet .tot.grid > div:last-child { border-bottom: 0; }
.sheet .tot.grid .due { border-top: 0; margin: 0; padding: 1.5mm 2mm; background: var(--ink); color: #fff; }

/* Thermal stickers: pure black only (thermal heads cannot print grey). */
.sheet.sticker { --mute: #000; --line: #000; --soft: #fff; --pa: #000; --pa-soft: #fff; --pa-mid: #fff; color: #000; font-size: 8.5px; line-height: 1.25; }
.sheet.sticker .k { font-weight: 700; }
.sheet.sticker .thumb-ph { border: 1px solid #000; }
.sheet .inv { background: #000; color: #fff; }
.sheet .frame { border: 1px solid #000; }
.sheet .frame2 { border: 2px solid #000; }
.sheet .cod { display: inline-block; border: 1.5px solid #000; border-radius: 99px; padding: .3mm 2mm; font-weight: 800; }
.sheet .big { font-size: 1.6em; font-weight: 800; letter-spacing: .01em; }
.sheet .huge { font-size: 2.2em; font-weight: 800; letter-spacing: .01em; line-height: 1.05; }
.sheet .tiny { font-size: .82em; }

/* Picking list and delivery sheet (A4 documents) */
.pd-doc { width: 210mm; min-height: 297mm; background: #fff; padding: 12mm; box-shadow: 0 1px 3px rgba(2, 6, 29, .12), 0 8px 24px rgba(2, 6, 29, .08); font-size: 11.5px; }
.pd-doc h1 { font-size: 20px; }
.pd-doc .meta { color: var(--mute); margin: 1mm 0 6mm; }
.pd-doc table th { font-size: 10px; text-transform: uppercase; letter-spacing: .06em; color: var(--mute); border-bottom: 1.5px solid var(--ink); padding: 2mm 2mm; }
.pd-doc table td { border-bottom: 1px solid var(--line); padding: 2.2mm 2mm; vertical-align: top; }
.pd-doc .r { text-align: right; }
.pd-doc .c { text-align: center; }
.pd-doc .tick { width: 5mm; height: 5mm; border: 1.5px solid var(--ink); border-radius: 1mm; display: inline-block; }
.pd-doc tfoot td { font-weight: 700; border-bottom: 0; border-top: 1.5px solid var(--ink); }
.pd-doc .sign { display: flex; gap: 20mm; margin-top: 18mm; }
.pd-doc .sign div { flex: 1; border-top: 1px solid var(--ink); padding-top: 2mm; color: var(--mute); }
@media print { .pd-doc { box-shadow: none; width: auto; min-height: 0; padding: 0; } }

/* Sticker tables: tighter padding and black rules */
.sheet.sticker .it th { padding: .8mm 1mm; font-size: .9em; color: #000; border-bottom: 1px solid #000; }
.sheet.sticker .it td { padding: .8mm 1mm; border-bottom: .5px solid #000; }
.sheet.sticker .it th:first-child, .sheet.sticker .it td:first-child { padding-left: 0; }
.sheet.sticker .it th:last-child, .sheet.sticker .it td:last-child { padding-right: 0; }
.sheet.sticker .it.grid th, .sheet.sticker .it.grid td { border: .75px solid #000; padding: .8mm 1mm; }
.sheet.sticker .it.stripe tbody tr:nth-child(even) td { background: #000; color: #fff; }
.sheet.sticker .it.dark th { background: #000; color: #fff; }
.sheet.sticker .bc { height: 9mm; }
.sheet.sticker .qr { width: 16mm; height: 16mm; }
.sheet.sticker .logo { max-height: 7mm; filter: grayscale(1) contrast(1.4); }
.sheet.sticker .mark { width: 6mm; height: 6mm; font-size: 3.2mm; border-radius: 1.2mm; }
