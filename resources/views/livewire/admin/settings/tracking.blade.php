@php
    $check = '<svg class="i i-sm" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"></path></svg>';
    $secretPh = fn (string $key) => $meta[$key]['saved'] ? '•••••••• saved — type to replace' : '';
@endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end"><div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Tracking &amp; pixels</h1></div><div style="display:flex;gap:12px;flex-wrap:wrap"></div></div>

    <form wire:submit="save" style="display:flex;flex-direction:column;gap:20px">
        <div style="display:flex;flex-wrap:wrap;gap:20px;align-items:flex-start">
            <div style="flex:1 1 480px;min-width:0;display:flex;flex-direction:column;gap:20px">
                {{-- Extra (D-058): who sends the server-side events. --}}
                <x-admin.settings-card title="Server-side tracking" sub="Events sent from a server reach Meta, Google and TikTok even when the shopper's browser blocks pixels. Choose one way.">
                    <label class="opt"><input type="radio" wire:model.live="serverMode" value="builtin" class="cb"> <span><span class="v" style="display:block">Built in (recommended, free)</span><span class="help">Your shop's own server sends the events. Nothing to buy or set up: just paste the access tokens below.</span></span></label>
                    <label class="opt"><input type="radio" wire:model.live="serverMode" value="cloudflare" class="cb"> <span><span class="v" style="display:block">Built in + Cloudflare (free)</span><span class="help">The same, and Google's scripts load from your own domain through Cloudflare's “Google tag gateway”, so fewer are blocked. Your domain must be on Cloudflare.</span></span></label>
                    <label class="opt"><input type="radio" wire:model.live="serverMode" value="sgtm" class="cb"> <span><span class="v" style="display:block">Stape or your own server Tag Manager</span><span class="help">For shops that already pay for a server GTM container (Stape is about $20 a month). Your container sends the events; the shop's own sending is switched off so nothing is counted twice.</span></span></label>
                    <label class="opt"><input type="radio" wire:model.live="serverMode" value="off" class="cb"> <span><span class="v" style="display:block">Off</span><span class="help">Browser pixels only. Not recommended when you run ads.</span></span></label>
                    @error('serverMode')<p class="err">{{ $message }}</p>@enderror

                    @if ($serverMode === 'cloudflare')
                        <div class="banner-note">In your Cloudflare dashboard open your domain, find <b>Google tag gateway</b>, switch it on, and type your Google tag ID and a path such as <span class="code">/metrics</span>. If Cloudflare changes the scripts for you (automatic setup), leave the box below empty. If you chose manual setup, or you use the cookie consent banner, type the same path here.</div>
                        <x-admin.settings-field label="Gateway path (optional)" for="t-gateway" error="gatewayPath">
                            <input id="t-gateway" class="input" type="text" wire:model="gatewayPath" autocomplete="off" placeholder="/metrics">
                        </x-admin.settings-field>
                    @elseif ($serverMode === 'sgtm')
                        <x-admin.settings-field label="Server container address" for="t-sgtm" error="sgtmUrl" help="From Stape (or your own server), e.g. https://ss.myshop.com. Google Tag Manager and Analytics scripts load from it.">
                            <input id="t-sgtm" class="input" type="text" wire:model="sgtmUrl" autocomplete="off" placeholder="https://ss.myshop.com">
                        </x-admin.settings-field>
                        <div class="banner-note warn">Your container must send Purchase to Meta, GA4 and TikTok itself, using the <span class="code">event_id</span> and <span class="code">user_data</span> the shop puts in the dataLayer. “Purchase when staff confirm” and refund events need the built-in way and do not work here.</div>
                    @elseif ($serverMode === 'off')
                        <div class="banner-note warn">No server-side events are sent. Ad blockers and iPhone privacy settings will hide part of your sales from the ad platforms.</div>
                    @endif
                </x-admin.settings-card>

                <x-admin.settings-card title="Meta (Facebook) pixel">
                    <x-admin.settings-field label="Pixel ID" for="t-meta_pixel_id" error="values.meta_pixel_id">
                        <input id="t-meta_pixel_id" class="input" type="text" wire:model="values.meta_pixel_id" autocomplete="off">
                    </x-admin.settings-field>
                    <x-admin.settings-switch label="Send server-side events (Conversions API)" help="More accurate for ad reports" wire:model="metaCapi" />
                    <x-admin.settings-switch label="Also send shop events from the server" help="View content, add to cart, checkout, search and payment info, with the shopper's details for a higher Event Match Quality" wire:model="metaCapiAll" />
                    <x-admin.settings-switch label="Also send page views from the server" help="One extra call to Meta per page. Leave off on a small server" wire:model="metaCapiPageView" />
                    <x-admin.settings-field label="Access token" for="t-meta_capi_token" error="values.meta_capi_token">
                        <input id="t-meta_capi_token" class="input" type="password" wire:model="values.meta_capi_token" autocomplete="off" placeholder="{{ $secretPh('meta_capi_token') }}">
                    </x-admin.settings-field>
                    {{-- Extras: test code and the on/off switch for Meta. --}}
                    <x-admin.settings-field label="Test event code (only while testing)" for="t-meta_test_code" error="values.meta_test_code">
                        <input id="t-meta_test_code" class="input" type="text" wire:model="values.meta_test_code" autocomplete="off">
                    </x-admin.settings-field>
                    <x-admin.settings-switch label="Use Meta tracking" help="Pixel in the browser + Conversions API for Purchase, with the same event ID so Meta counts each sale once." wire:model="enabled.meta" />
                </x-admin.settings-card>

                <x-admin.settings-card title="Google">
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">
                        <x-admin.settings-field label="Analytics 4 ID" for="t-ga4_measurement_id" error="values.ga4_measurement_id">
                            <input id="t-ga4_measurement_id" class="input" type="text" wire:model="values.ga4_measurement_id" autocomplete="off" placeholder="G-XXXXXXX">
                        </x-admin.settings-field>
                        <x-admin.settings-field label="Tag Manager ID" for="t-gtm_id" error="values.gtm_id">
                            <input id="t-gtm_id" class="input" type="text" wire:model="values.gtm_id" autocomplete="off" placeholder="GTM-XXXXXXX">
                        </x-admin.settings-field>
                    </div>
                    {{-- Extras: GA4 server secret and the on/off switches. --}}
                    <x-admin.settings-field label="GA4 Measurement Protocol API secret" for="t-ga4_api_secret" error="values.ga4_api_secret" help="For server-side purchase and refund events.">
                        <input id="t-ga4_api_secret" class="input" type="password" wire:model="values.ga4_api_secret" autocomplete="off" placeholder="{{ $secretPh('ga4_api_secret') }}">
                    </x-admin.settings-field>
                    <x-admin.settings-switch label="Use Google Analytics 4" wire:model="enabled.ga4" />
                    <x-admin.settings-switch label="Use Google Tag Manager (advanced)" help="Pushes e-commerce events to the dataLayer. Do not also add the same tags inside GTM, or they count twice." wire:model="enabled.gtm" />
                </x-admin.settings-card>

                <x-admin.settings-card title="TikTok pixel">
                    <x-admin.settings-field label="Pixel ID" for="t-tiktok_pixel_id" error="values.tiktok_pixel_id">
                        <input id="t-tiktok_pixel_id" class="input" type="text" wire:model="values.tiktok_pixel_id" autocomplete="off">
                    </x-admin.settings-field>
                    {{-- Extras: Events API token, test code, on/off. --}}
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">
                        <x-admin.settings-field label="Events API access token" for="t-tiktok_access_token" error="values.tiktok_access_token">
                            <input id="t-tiktok_access_token" class="input" type="password" wire:model="values.tiktok_access_token" autocomplete="off" placeholder="{{ $secretPh('tiktok_access_token') }}">
                        </x-admin.settings-field>
                        <x-admin.settings-field label="Test event code (only while testing)" for="t-tiktok_test_code" error="values.tiktok_test_code">
                            <input id="t-tiktok_test_code" class="input" type="text" wire:model="values.tiktok_test_code" autocomplete="off">
                        </x-admin.settings-field>
                    </div>
                    <x-admin.settings-switch label="Also send shop events from the server" help="View content, add to cart, checkout, search and payment info through the Events API (Purchase is always sent). Needs the access token." wire:model="tiktokAll" />
                    <x-admin.settings-switch label="Use TikTok tracking" wire:model="enabled.tiktok" />
                </x-admin.settings-card>

                {{-- Extras (not in the design): Google Ads and Microsoft Clarity. --}}
                <x-admin.settings-card title="Google Ads">
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">
                        <x-admin.settings-field label="Conversion ID" for="t-gads_conversion_id" error="values.gads_conversion_id">
                            <input id="t-gads_conversion_id" class="input" type="text" wire:model="values.gads_conversion_id" autocomplete="off" placeholder="AW-XXXXXXXXX">
                        </x-admin.settings-field>
                        <x-admin.settings-field label="Purchase conversion label" for="t-gads_purchase_label" error="values.gads_purchase_label">
                            <input id="t-gads_purchase_label" class="input" type="text" wire:model="values.gads_purchase_label" autocomplete="off">
                        </x-admin.settings-field>
                    </div>
                    <x-admin.settings-switch label="Use Google Ads" wire:model="enabled.gads" />
                </x-admin.settings-card>

                <x-admin.settings-card title="Microsoft Clarity">
                    <x-admin.settings-field label="Project ID" for="t-clarity_id" error="values.clarity_id" help="Heatmaps and session recordings (browser only). Do not use on sites aimed at children.">
                        <input id="t-clarity_id" class="input" type="text" wire:model="values.clarity_id" autocomplete="off">
                    </x-admin.settings-field>
                    <x-admin.settings-switch label="Use Microsoft Clarity" wire:model="enabled.clarity" />
                </x-admin.settings-card>
            </div>

            <div style="flex:0 1 340px;min-width:0;display:flex;flex-direction:column;gap:20px">
                <x-admin.settings-card title="Privacy" pad="16px">
                    {{-- One setting: the banner is shown exactly when tracking waits for consent. --}}
                    <x-admin.settings-switch label="Show cookie consent banner" wire:model.live="consentRequired" />
                    <x-admin.settings-switch label="Track only after consent" wire:model.live="consentRequired" />
                </x-admin.settings-card>

                <x-admin.settings-card title="Events sent">
                    <div style="display:flex;flex-direction:column;gap:8px;font-size:13.5px">
                        @foreach (['ViewContent', 'AddToCart', 'InitiateCheckout', 'Purchase', 'Refund'] as $name)
                            <span style="display:inline-flex;align-items:center;gap:4px">{!! $check !!} {{ $name }}</span>
                        @endforeach
                    </div>
                </x-admin.settings-card>

                {{-- Extra: when an order counts as a Purchase. --}}
                <x-admin.settings-card title="When is an order a “Purchase”?">
                    <label class="opt"><input type="radio" wire:model="purchaseTrigger" value="placed" class="cb"> <span><span class="v" style="display:block">When a cash-on-delivery order is placed</span><span class="help">Recommended: ad platforms learn fastest.</span></span></label>
                    <label class="opt"><input type="radio" wire:model="purchaseTrigger" value="confirmed" class="cb"> <span><span class="v" style="display:block">When staff confirm the order</span><span class="help">Fewer fake orders reported, reported later; server-side only.</span></span></label>
                    @error('purchaseTrigger')<p class="err">{{ $message }}</p>@enderror
                    <p class="help">Online-paid orders always count only after the payment is verified. Incomplete checkouts never count.</p>
                </x-admin.settings-card>
            </div>
        </div>

        <x-admin.settings-save-bar />
    </form>

    @if ($demo)
        <div class="banner-note warn">Demo mode: pixels are not loaded and nothing is sent to ad platforms. Server events are recorded below as “skipped” so you can see what would be sent.</div>
    @endif

    {{-- Extra: log of server-side events, 10 per page. --}}
    <x-admin.settings-card title="Server-side events" :flush="true">
        <div class="scroll-x">
            <table class="tbl" style="min-width:640px">
                <thead><tr><th scope="col">When</th><th scope="col">Platform</th><th scope="col">Event</th><th scope="col">Event ID</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Action</span></th></tr></thead>
                <tbody>
                    @forelse ($events as $e)
                        <tr wire:key="te-{{ $e->id }}">
                            <td class="muted" style="white-space:nowrap">{{ $e->created_at->diffForHumans() }}</td>
                            <td>{{ $e->platform }}</td>
                            <td>{{ $e->event_name }}</td>
                            <td><span class="code">{{ $e->event_id }}</span></td>
                            <td>
                                <span @class(['chip', 'c-delivered' => $e->status === 'sent', 'c-failed' => $e->status === 'failed', 'c-draft' => ! in_array($e->status, ['sent', 'failed'])])>{{ $e->status }}</span>
                                @if ($e->error)<div class="help" style="margin-top:2px">{{ $e->error }}</div>@endif
                            </td>
                            <td class="r">@if ($e->status === 'failed')<button type="button" wire:click="resend({{ $e->id }})" class="btn btn-ghost btn-sm">Resend</button>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><div class="empty">No server-side events yet.</div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($events->hasPages())<div style="padding:14px 20px;border-top:1px solid var(--line)"><x-admin.list-pager :paginator="$events" noun="events" one="event" /></div>@endif
    </x-admin.settings-card>
</div>
