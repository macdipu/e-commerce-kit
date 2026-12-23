@php
    $swatches = ['#3B59E4', '#0E9F6E', '#E5484D', '#FE974A', '#7C3AED', '#02061D'];
    $tzHours = now()->getOffset() / 3600;
    $tzOffset = $tzHours == 0 ? '' : ($tzHours > 0 ? '+' : '-').rtrim(rtrim(number_format(abs($tzHours), 2), '0'), '.');
    $preview = preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($form['primary_color'] ?? '')) ? $form['primary_color'] : null;
@endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end"><div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Business</h1></div><div style="display:flex;gap:12px;flex-wrap:wrap"></div></div>

    <form wire:submit="save" style="display:flex;flex-direction:column;gap:20px">
        <div style="display:flex;flex-wrap:wrap;gap:20px;align-items:flex-start">
            <div style="flex:1 1 480px;min-width:0;display:flex;flex-direction:column;gap:20px">
                <x-admin.settings-card title="Shop details">
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">
                        <x-admin.settings-field label="Shop name" for="f-name" error="form.name">
                            <input id="f-name" class="input" type="text" wire:model="form.name" @error('form.name') aria-invalid="true" @enderror>
                        </x-admin.settings-field>
                        <x-admin.settings-field label="Phone" for="f-phone" error="form.phone">
                            <input id="f-phone" class="input" type="text" inputmode="tel" wire:model="form.phone" placeholder="01XXXXXXXXX" @error('form.phone') aria-invalid="true" @enderror>
                        </x-admin.settings-field>
                        <x-admin.settings-field label="Email" for="f-email" error="form.email">
                            <input id="f-email" class="input" type="email" wire:model="form.email" @error('form.email') aria-invalid="true" @enderror>
                        </x-admin.settings-field>
                        <x-admin.settings-field label="WhatsApp number" for="f-whatsapp" error="form.whatsapp">
                            <input id="f-whatsapp" class="input" type="text" inputmode="tel" wire:model="form.whatsapp" placeholder="01XXXXXXXXX" @error('form.whatsapp') aria-invalid="true" @enderror>
                        </x-admin.settings-field>
                    </div>
                    <x-admin.settings-field label="Address" for="f-address" error="form.address">
                        <textarea id="f-address" class="input" rows="2" wire:model="form.address"></textarea>
                    </x-admin.settings-field>
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">
                        <x-admin.settings-field label="Currency" for="f-currency" error="form.currency" help="Payments and couriers work in taka only.">
                            <select id="f-currency" class="input" wire:model="form.currency">
                                @foreach ($currencies as $code => $name)
                                    <option value="{{ $code }}" wire:key="cur-{{ $code }}">{{ $name }}</option>
                                @endforeach
                            </select>
                        </x-admin.settings-field>
                        <x-admin.settings-field label="Time zone" for="f-tz">
                            <select id="f-tz" class="input" disabled title="Set by the server (APP_TIMEZONE)."><option>{{ config('app.timezone') }} (UTC{{ $tzOffset }})</option></select>
                        </x-admin.settings-field>
                        <x-admin.settings-field label="Language" for="f-locale" error="locale">
                            <select id="f-locale" class="input" wire:model="locale">
                                @foreach ($locales as $code => $name)
                                    <option value="{{ $code }}" wire:key="loc-{{ $code }}">{{ $code === 'bn' ? 'বাংলা' : $name }}</option>
                                @endforeach
                            </select>
                        </x-admin.settings-field>
                    </div>
                </x-admin.settings-card>

                <x-admin.settings-card title="Invoice">
                    <x-admin.settings-field label="Business name on invoice" for="f-invoice_name" error="form.invoice_name">
                        <input id="f-invoice_name" class="input" type="text" wire:model="form.invoice_name" maxlength="100" placeholder="{{ $form['name'] ?? '' }}">
                    </x-admin.settings-field>
                    <x-admin.settings-field label="Trade licence / BIN (optional)" for="f-bin" error="form.bin">
                        <input id="f-bin" class="input" type="text" wire:model="form.bin" maxlength="40">
                    </x-admin.settings-field>
                    <x-admin.settings-field label="Invoice footer" for="f-invoice_footer" error="form.invoice_footer">
                        <textarea id="f-invoice_footer" class="input" rows="2" wire:model="form.invoice_footer" maxlength="300" placeholder="e.g. Exchange within 7 days with the invoice."></textarea>
                    </x-admin.settings-field>
                </x-admin.settings-card>

                @if (\App\Domain\ShopTypes\Modules::on('vat'))
                    <x-admin.settings-card title="VAT" sub="Your prices already include VAT. This only works out how much of them it is, for invoices and the Profit page. Ask your accountant which rates apply to you.">
                        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">
                            <x-admin.settings-field label="VAT on your products (%)" for="f-vat" error="vatRate" help="A product can have its own rate. Counts for new orders only."><input id="f-vat" class="input" type="text" inputmode="decimal" maxlength="5" wire:model="vatRate"></x-admin.settings-field>
                            <x-admin.settings-field label="VAT on delivery and gift wrap (%)" for="f-vat-charges" error="vatCharges" help="0 when there is none."><input id="f-vat-charges" class="input" type="text" inputmode="decimal" maxlength="5" wire:model="vatCharges"></x-admin.settings-field>
                        </div>
                    </x-admin.settings-card>
                @endif

                {{-- Extras (not in the design): website name, tagline, currency symbol, social links and the licence credit. --}}
                <x-admin.settings-card title="More shop details">
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">
                        <x-admin.settings-field label="Website name" for="f-site_name" error="form.site_name" help="Shown in the browser tab and the shop header.">
                            <input id="f-site_name" class="input" type="text" wire:model="form.site_name" @error('form.site_name') aria-invalid="true" @enderror>
                        </x-admin.settings-field>
                        <x-admin.settings-field label="Currency symbol" for="f-currency_symbol" error="form.currency_symbol">
                            <input id="f-currency_symbol" class="input" type="text" wire:model="form.currency_symbol" maxlength="4">
                        </x-admin.settings-field>
                    </div>
                    <x-admin.settings-field label="Tagline" for="f-tagline" error="form.tagline" help="A short sentence under your name, e.g. “Quality you can trust, delivered.”">
                        <input id="f-tagline" class="input" type="text" wire:model="form.tagline">
                    </x-admin.settings-field>
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">
                        @foreach (['facebook_url' => 'Facebook page', 'instagram_url' => 'Instagram', 'youtube_url' => 'YouTube', 'tiktok_url' => 'TikTok'] as $key => $label)
                            <x-admin.settings-field :label="$label" for="f-{{ $key }}" error="form.{{ $key }}" wire:key="social-{{ $key }}">
                                <input id="f-{{ $key }}" class="input" type="url" wire:model="form.{{ $key }}" placeholder="https://…">
                            </x-admin.settings-field>
                        @endforeach
                    </div>
                    <x-admin.settings-field label="“Powered by HelloSquare” credit" for="f-attribution" help="Required by the HelloSquare licence; you choose where it appears.">
                        <select id="f-attribution" class="input" wire:model="form.attribution_placement">
                            <option value="footer">In the footer</option>
                            <option value="about">On the About Us page</option>
                        </select>
                    </x-admin.settings-field>
                </x-admin.settings-card>
            </div>

            <div style="flex:0 1 340px;min-width:0;display:flex;flex-direction:column;gap:20px">
                <x-admin.settings-card title="Logo & icon">
                    <label for="f-logo" class="drop" style="cursor:pointer">
                        @if ($logo && $logo->isPreviewable() && ! $errors->has('logo'))
                            <img src="{{ $logo->temporaryUrl() }}" alt="New logo preview" style="max-height:56px;object-fit:contain">
                        @elseif ($logoPath)
                            <img src="{{ Storage::disk('public')->url($logoPath) }}" alt="Current logo" style="max-height:56px;object-fit:contain">
                        @else
                            <span class="tile t-soft"><svg class="i" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2"></rect><circle cx="9" cy="9" r="2"></circle><path d="m21 15-3.1-3.1a2 2 0 0 0-2.8 0L6 21"></path></svg></span>
                        @endif
                        <span>Logo <span class="link">upload</span></span>
                    </label>
                    <input id="f-logo" type="file" wire:model="logo" accept="image/png,image/jpeg,image/webp" class="sr-only">
                    @error('logo')<p class="err">{{ $message }}</p>@enderror
                    @if ($logoPath)
                        <div><button type="button" wire:click="removeLogo" wire:confirm="Remove the logo?" class="btn btn-danger btn-xs">Remove logo</button></div>
                    @endif
                    <label for="f-favicon" class="drop" style="cursor:pointer">
                        @if ($favicon && $favicon->isPreviewable() && ! $errors->has('favicon'))
                            <img src="{{ $favicon->temporaryUrl() }}" alt="New icon preview" style="width:40px;height:40px">
                        @elseif ($faviconPath)
                            <img src="{{ Storage::disk('public')->url($faviconPath) }}" alt="Current icon" style="width:40px;height:40px">
                        @else
                            <span class="tile t-soft"><svg class="i" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2"></rect><circle cx="9" cy="9" r="2"></circle><path d="m21 15-3.1-3.1a2 2 0 0 0-2.8 0L6 21"></path></svg></span>
                        @endif
                        <span>Favicon <span class="link">upload</span></span>
                    </label>
                    <input id="f-favicon" type="file" wire:model="favicon" accept="image/png,image/jpeg,image/webp" class="sr-only">
                    @error('favicon')<p class="err">{{ $message }}</p>@enderror
                    <p class="help" wire:loading.remove wire:target="logo,favicon">Logo and favicon: PNG, JPG or WebP photo. They are made smaller and converted for you (the favicon works best square).</p>
                    <p class="help" wire:loading wire:target="logo,favicon">Uploading…</p>
                </x-admin.settings-card>

                <x-admin.settings-card title="Brand colour">
                    <div style="display:flex;gap:10px;flex-wrap:wrap" role="group" aria-label="Quick colours">
                        @foreach ($swatches as $hex)
                            <button type="button" wire:click="$set('form.primary_color', '{{ $hex }}')" @class(['swatch', 'on' => strtolower($form['primary_color'] ?? '') === strtolower($hex)]) style="background:{{ $hex }}" aria-label="Use {{ $hex }}"></button>
                        @endforeach
                    </div>
                    <x-admin.settings-field label="Hex" for="f-primary_color" error="form.primary_color">
                        <input id="f-primary_color" class="input" type="text" wire:model.live.debounce.500ms="form.primary_color" maxlength="7">
                    </x-admin.settings-field>
                    <p class="help">Your shop’s buttons, links and badges use this colour. The admin keeps its own blue look.</p>
                    @if ($preview)
                        <div class="brand-preview" style="display:flex;gap:10px;flex-wrap:wrap;--brand: {{ $preview }}"><span class="btn btn-primary">Primary button</span><span class="btn btn-outline">Outline</span></div>
                    @endif
                    {{-- Extra (not in the design): the highlight colour for offers and badges. --}}
                    <x-admin.settings-field as="div" label="Highlight colour (offers, badges)" for="f-accent_color" error="form.accent_color">
                        <div style="display:flex;gap:8px">
                            <input type="color" wire:model.live="form.accent_color" class="input" style="width:52px;padding:4px;cursor:pointer" aria-label="Highlight colour picker">
                            <input id="f-accent_color" class="input" type="text" wire:model.live.debounce.500ms="form.accent_color" maxlength="7">
                        </div>
                    </x-admin.settings-field>
                </x-admin.settings-card>
            </div>
        </div>

        <x-admin.settings-save-bar target="save,logo,favicon" />
    </form>
</div>
