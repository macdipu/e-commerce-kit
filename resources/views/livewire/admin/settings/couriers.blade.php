@php
    $svg = 'fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"';
    $truck = '<path d="M14 18V6a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2v11a1 1 0 0 0 1 1h2"></path><path d="M15 18H9"></path><path d="M19 18h2a1 1 0 0 0 1-1v-3.65a1 1 0 0 0-.22-.62l-3.48-4.35A1 1 0 0 0 17.52 8H14"></path><circle cx="17" cy="18" r="2"></circle><circle cx="7" cy="18" r="2"></circle>';
    $groups = ['steadfast' => ['Steadfast', 't-brand'], 'pathao' => ['Pathao', 't-orange'], 'carrybee' => ['Carrybee', 't-green']];
    $help = [
        'steadfast' => 'Find the API key and secret key in the Steadfast merchant panel under API. The webhook bearer token is any long password you choose; paste the same one in Steadfast.',
        'pathao' => 'Find the client ID and secret in the Pathao merchant panel under Developers API (Merchant API credentials). The email and password are the ones you use to log in to Pathao.',
        'carrybee' => 'Find the Client ID, Client Secret and Client Context on Carrybee’s API Credentials page. Production and sandbox have different keys.',
    ];
    $defaultKey = $default !== '' ? $default : (array_key_first(array_filter($drivers, fn ($d) => $d->isConfigured())) ?? '');
    $pickupStore = match ($defaultKey) {
        'pathao', 'carrybee' => filled($values[$defaultKey.'_store_id'] ?? null) ? $drivers[$defaultKey]->label().' store ID '.$values[$defaultKey.'_store_id'] : 'Not chosen yet: press Test connection',
        'steadfast' => 'Your Steadfast account address',
        default => 'Choose a default courier first',
    };
@endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end"><div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Couriers</h1></div><div style="display:flex;gap:12px;flex-wrap:wrap"></div></div>

    <form wire:submit="save" style="display:flex;flex-direction:column;gap:20px">
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:16px">
            @foreach ($groups as $key => [$label, $tile])
                @php
                    $driver = $drivers[$key];
                    $canTest = method_exists($driver, 'hasLogin') ? $driver->hasLogin() : $driver->isConfigured();
                @endphp
                <x-admin.settings-card wire:key="courier-{{ $key }}">
                    <x-slot:head><span style="display:flex;gap:10px;align-items:center"><span class="tile {{ $tile }}" style="width:32px;height:32px"><svg class="i i-sm" width="16" height="16" viewBox="0 0 24 24" {!! $svg !!} aria-hidden="true">{!! $truck !!}</svg></span>{{ $label }}</span></x-slot:head>
                    <div style="display:flex;justify-content:space-between;align-items:center;gap:12px">
                        @if ($driver->isConfigured())<span class="chip c-active">Connected</span>@else<span class="chip c-draft">Not connected</span>@endif
                        <label class="swl" title="Off: not offered when you send a parcel (sent parcels keep updating)"><input type="checkbox" wire:model="enabled.{{ $key }}" aria-label="Use {{ $label }}"><span class="sw"></span></label>
                    </div>
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">
                        @foreach ($fields as $field => $meta)
                            @continue(! str_starts_with($field, $key.'_'))
                            <x-admin.settings-field :label="ucfirst(trim(str_replace($label, '', $meta['label'])))" for="c-{{ $field }}" error="values.{{ $field }}" wire:key="cf-{{ $field }}">
                                @if ($meta['env'])
                                    <input class="input" type="text" value="Set in the .env file" disabled>
                                @else
                                    <input id="c-{{ $field }}" class="input" type="{{ $meta['secret'] ? 'password' : 'text' }}" wire:model="values.{{ $field }}" autocomplete="off" placeholder="{{ $meta['secret'] && $meta['saved'] ? '•••••••• saved — type to replace' : '' }}">
                                @endif
                            </x-admin.settings-field>
                        @endforeach
                    </div>
                    <div><button type="button" wire:click="test('{{ $key }}')" wire:loading.attr="disabled" wire:target="test('{{ $key }}')" class="btn btn-outline btn-sm" @disabled(! $canTest)><svg class="i" width="18" height="18" viewBox="0 0 24 24" {!! $svg !!} aria-hidden="true"><path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"></path><path d="m9 12 2 2 4-4"></path></svg> Test connection</button></div>

                    {{-- Extras: test result, pickup stores, sandbox, help and the webhook URL. --}}
                    @if (isset($testResults[$key]))
                        <div @class(['banner-note', 'good' => $testResults[$key]['ok'], 'bad' => ! $testResults[$key]['ok']]) role="status">{{ $testResults[$key]['message'] }}</div>
                    @endif
                    @if (! empty($stores[$key]))
                        <div class="field">
                            <span>Pickup store: {{ $label }} collects parcels from here</span>
                            <div style="border:1px solid var(--line);border-radius:8px;padding:0 12px">
                                @foreach ($stores[$key] as $store)
                                    <div class="row" wire:key="{{ $key }}-store-{{ $store['id'] }}">
                                        <div style="min-width:0">
                                            <p class="v">{{ $store['name'] }} <span class="muted" style="font-weight:400">· ID {{ $store['id'] }}</span>@unless ($store['active'])<span class="bad" style="font-size:12px"> not active</span>@endunless</p>
                                            <p class="help" style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap">{{ $store['address'] }}</p>
                                        </div>
                                        @if ((string) $store['id'] === (string) ($values[$key.'_store_id'] ?? ''))
                                            <span class="chip c-delivered">In use</span>
                                        @elseif ($store['active'])
                                            <button type="button" wire:click="useStore('{{ $key }}', '{{ $store['id'] }}')" class="btn btn-ghost btn-xs">Use this store</button>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif
                    @if ($key !== 'steadfast')
                        <x-admin.settings-switch :label="'Use the '.$label.' sandbox (test) server'" help="Test keys only, no real parcels." wire:model="{{ $key }}Sandbox" />
                    @endif
                    <p class="help">{{ $help[$key] }} Save, press <b>Test connection</b>{{ $key !== 'steadfast' ? ', then pick your pickup store' : '' }}.</p>
                    <x-admin.settings-field as="div" :label="'Webhook URL for '.$label"
                        :help="'Paste this in your '.$label.' merchant panel so delivery updates arrive automatically'.(['steadfast' => ', together with the bearer token above', 'carrybee' => ', and copy Carrybee’s webhook secret into the box above'][$key] ?? '').'.'">
                        <div style="display:flex;gap:8px" x-data="{ copied: false }">
                            <input type="text" readonly value="{{ $webhookUrls[$key] }}" class="input" style="flex:1;min-width:0;font-size:12px" x-ref="url" x-on:click="$el.select()" aria-label="{{ $label }} webhook URL">
                            <button type="button" class="btn btn-outline btn-sm" x-on:click="navigator.clipboard.writeText($refs.url.value); copied = true; setTimeout(() => copied = false, 1500)" x-text="copied ? 'Copied' : 'Copy'">Copy</button>
                        </div>
                    </x-admin.settings-field>
                </x-admin.settings-card>
            @endforeach
        </div>

        <x-admin.settings-card title="Defaults">
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">
                <x-admin.settings-field label="Default courier" for="default" error="default">
                    <select id="default" class="input" wire:model="default">
                        <option value="">First available</option>
                        @foreach ($drivers as $k => $d)<option value="{{ $k }}">{{ $d->label() }}</option>@endforeach
                    </select>
                </x-admin.settings-field>
                <label class="field" title="Each courier keeps its own pickup store: choose it after Test connection above.">
                    <span>Pickup store</span>
                    <select class="input" disabled><option>{{ $pickupStore }}</option></select>
                </label>
            </div>
            <div class="row" title="The COD amount is always the order's amount due, worked out on the server"><div style="min-width:0"><p class="v">Fill COD amount automatically</p><p class="help">Always on: the order's amount due, worked out on the server.</p></div><label class="swl"><input type="checkbox" checked disabled aria-label="Fill COD amount automatically"><span class="sw"></span></label></div>
            <p class="help">Keys are stored encrypted and never shown again after saving. Values set in the server's .env file take priority.</p>
        </x-admin.settings-card>

        <x-admin.settings-save-bar />
    </form>
</div>
