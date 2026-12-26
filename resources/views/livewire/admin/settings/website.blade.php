@php
    $svg = 'fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"';
    $savedUrl = (string) config('app.url');
    $shopHost = parse_url($savedUrl ?: $host, PHP_URL_HOST) ?: $host;
    $connected = $shopHost === parse_url($host, PHP_URL_HOST);
    $ip = $serverIp ?? null;
@endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end"><div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Website &amp; domain</h1></div><div style="display:flex;gap:12px;flex-wrap:wrap"></div></div>

    <form wire:submit="save" style="display:flex;flex-direction:column;gap:20px">
        <div style="display:flex;flex-wrap:wrap;gap:20px;align-items:flex-start">
            <div style="flex:1 1 480px;min-width:0;display:flex;flex-direction:column;gap:20px">
                <x-admin.settings-card title="Domain">
                    <div style="display:flex;gap:12px;align-items:center;flex-wrap:wrap">
                        <span class="v" style="font-size:17px">{{ $shopHost }}</span>
                        @if ($connected)<span class="chip c-active">Connected</span>@else<span class="chip c-draft" title="You are using this panel on a different address">Not in use here</span>@endif
                        @if (str_starts_with($savedUrl, 'https://'))<span class="chip c-delivered">SSL on</span>@endif
                    </div>
                    <x-admin.settings-field label="Add or change domain" for="ws-url" error="url">
                        <input id="ws-url" class="input" type="text" wire:model="url" placeholder="https://myshop.com" autocomplete="off">
                    </x-admin.settings-field>
                    <div><button type="button" wire:click="check" wire:loading.attr="disabled" wire:target="check" class="btn btn-outline"><svg class="i" width="18" height="18" viewBox="0 0 24 24" {!! $svg !!} aria-hidden="true"><path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"></path><path d="m9 12 2 2 4-4"></path></svg> Check connection</button></div>
                    {{-- Extras: check result, "save anyway" and where this panel is open. --}}
                    @if ($checkResult)
                        <div @class(['banner-note', 'good' => $checkOk, 'warn' => ! $checkOk]) role="status">{{ $checkResult }}</div>
                    @endif
                    <label style="display:flex;align-items:center;gap:10px;font-size:14px"><input type="checkbox" wire:model="force" class="cb"> Save anyway, even if the check fails (for example while the domain is still being set up)</label>
                    <p class="help">The address customers type to reach your shop, used in SMS, emails, the sitemap and payment pages. Point your domain to this server first (records below), then save it here. You are using this panel at {{ $host }}.</p>
                </x-admin.settings-card>

                <x-admin.settings-card title="DNS records" :flush="true">
                    <div class="scroll-x">
                        <table class="tbl" style="min-width:520px">
                            <thead><tr><th scope="col" style="width:16%">Type</th><th scope="col" style="width:16%">Name</th><th scope="col" style="width:44%">Value</th><th scope="col" style="width:24%">Status</th></tr></thead>
                            <tbody>
                                @foreach (['@', 'www'] as $name)
                                    <tr wire:key="dns-{{ $name }}">
                                        <td><span class="code">A</span></td>
                                        <td>{{ $name }}</td>
                                        <td>{{ $ip ?? "This server's IP address" }}</td>
                                        <td>
                                            @if ($checkResult && $checkOk)<span class="chip c-delivered">Verified</span>
                                            @elseif ($checkResult)<span class="chip c-hold">Not reaching yet</span>
                                            @else<span class="chip c-draft">Not checked</span>@endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if ($helper)
                        {{-- Extra: this server can connect the domain itself (free HTTPS). --}}
                        <div @if ($connecting) wire:poll.3s="poll" @endif style="padding:16px 20px;border-top:1px solid var(--line);display:flex;flex-direction:column;gap:12px">
                            <p class="v">Connect your own domain</p>
                            <p class="help">Add these records where you bought the domain (or in Cloudflare), wait 5–30 minutes, then type the domain and press Connect. This server sets it up with free HTTPS in about a minute.</p>
                            <div style="display:flex;gap:8px;flex-wrap:wrap">
                                <label for="ws-domain" class="sr-only">Your domain</label>
                                <input id="ws-domain" type="text" wire:model="newDomain" class="input" style="flex:1 1 200px;min-width:0" placeholder="myshop.com" autocomplete="off" @disabled($connecting)>
                                <button type="button" wire:click="connect" class="btn btn-primary" @disabled($connecting)>{{ $connecting ? 'Connecting…' : 'Connect' }}</button>
                            </div>
                            @error('newDomain')<p class="err">{{ $message }}</p>@enderror
                            @if ($connecting)<p class="help">Setting up {{ $newDomain }} on the server. This page moves to the new address when it is ready (usually under a minute).</p>@endif
                            @if ($connectError)<div class="banner-note warn">{{ $connectError }}</div>@endif
                        </div>
                    @else
                        <p class="help" style="padding:12px 20px 16px">Add the <span class="code">www</span> record only if you want www.{{ $shopHost }} too.</p>
                    @endif
                </x-admin.settings-card>

                <x-admin.settings-card title="Search engines">
                    <x-admin.settings-field label="Shop title" for="ws-seo-title" error="seoTitle">
                        <input id="ws-seo-title" class="input" type="text" wire:model="seoTitle" maxlength="70" placeholder="{{ settings('business.site_name') }}">
                    </x-admin.settings-field>
                    <x-admin.settings-field label="Description" for="ws-seo-desc" error="seoDescription">
                        <textarea id="ws-seo-desc" class="input" rows="2" wire:model="seoDescription" maxlength="160" placeholder="{{ settings('business.tagline') }}"></textarea>
                    </x-admin.settings-field>
                    <x-admin.settings-switch label="Let search engines index the shop" wire:model="allowIndexing" />
                </x-admin.settings-card>

                {{-- Extra: AI assistants and shopping agents (D-059). --}}
                <x-admin.settings-card title="AI assistants and agents" sub="ChatGPT, Claude, Gemini and Perplexity can read your shop when people ask them for products. Search engines must be allowed above.">
                    <x-admin.settings-switch label="Let AI agents look up products" help="Opens a small product list for assistants (/llms.txt, /agent/v1 and an MCP connector). No customer data is shown." wire:model.live="agentsEnabled" />
                    <x-admin.settings-switch label="Let AI agents place orders for customers" help="Cash on delivery only. Same fraud checks and limits as your checkout; the order is marked “AI agent” in Orders and you confirm it by phone like any order." wire:model="agentOrders" :disabled="! $agentsEnabled" />
                    <x-admin.settings-switch label="Let AI companies learn from your pages" help="Training crawlers such as GPTBot and ClaudeBot. Off only stops training; assistants can still find and recommend your products." wire:model="allowAiTraining" />
                    @if ($agentsEnabled)
                        <p class="help">Connector address for assistants: <span class="code">{{ rtrim($url ?: url('/'), '/') }}/agent/mcp</span></p>
                    @endif
                </x-admin.settings-card>

                {{-- Extra: REST API for a customer mobile app (D-071). --}}
                <x-admin.settings-card title="Mobile app" sub="Only needed when you have your own Android or iPhone app. Give the address below and docs/guides/CUSTOMER_API.md to the person who builds it.">
                    <x-admin.settings-switch label="Let a customer app use this shop" help="Customers can browse, sign in, order, pay and follow their orders in the app. Same prices, fraud checks and limits as the website. Nothing from the admin panel can be reached." wire:model.live="customerApi" />
                    @if ($customerApi)
                        <p class="help">Address for the app: <span class="code">{{ rtrim($url ?: url('/'), '/') }}/api/v1</span></p>
                    @endif
                </x-admin.settings-card>

                {{-- Extra: admin panel address. --}}
                <x-admin.settings-card title="Admin panel address" sub="A word only your team knows makes the sign-in page harder to find. After saving, the panel moves at once: bookmark the new address.">
                    <x-admin.settings-field as="div" label="Address" for="ws-admin" error="adminPath">
                        <div class="input" style="display:flex;align-items:center;padding:0">
                            <span class="muted" style="padding-left:12px;font-size:13px;white-space:nowrap">{{ rtrim($url ?: $host, '/') }}/</span>
                            <input id="ws-admin" type="text" wire:model="adminPath" style="flex:1;min-width:0;border:0;background:transparent;padding:8px 12px 8px 0;font:inherit;color:inherit;outline:none" autocomplete="off">
                        </div>
                    </x-admin.settings-field>
                </x-admin.settings-card>
            </div>

            <div style="flex:0 1 340px;min-width:0;display:flex;flex-direction:column;gap:20px">
                <x-admin.settings-card title="Shop status">
                    <x-admin.settings-switch label="Shop is open" help="Turn off to show a “Coming soon” page" wire:model.live="shopOpen" />
                    <x-admin.settings-field label="Coming soon message" for="ws-closed" error="closedMessage">
                        <input id="ws-closed" class="input" type="text" wire:model="closedMessage" maxlength="200" placeholder="We are getting ready. Back soon!">
                    </x-admin.settings-field>
                    @unless ($shopOpen)
                        <div class="banner-note warn">Customers cannot browse or order until you switch the shop on again. You and your team still see the shop while signed in; order tracking and payment pages keep working.</div>
                    @endunless
                </x-admin.settings-card>
            </div>
        </div>

        <x-admin.settings-save-bar />
    </form>
</div>
