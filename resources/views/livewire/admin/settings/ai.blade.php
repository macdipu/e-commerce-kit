<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end"><div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">AI assistant</h1></div><div style="display:flex;gap:12px;flex-wrap:wrap"></div></div>

    <form wire:submit="save" style="display:flex;flex-direction:column;gap:20px">
        <div style="display:flex;flex-wrap:wrap;gap:20px;align-items:flex-start">
            <div style="flex:1 1 480px;min-width:0;display:flex;flex-direction:column;gap:20px">
                <x-admin.settings-card title="Assistant">
                    <x-admin.settings-switch label="Show the assistant on the shop" help="Answers from your products and policies only" wire:model="showOnShop" />
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">
                        <x-admin.settings-field label="Provider" for="ai-provider" error="provider">
                            <select id="ai-provider" class="input" wire:model.live="provider">
                                @foreach ($providers as $key => $label)<option value="{{ $key }}" wire:key="aip-{{ $key }}">{{ $label }}</option>@endforeach
                            </select>
                        </x-admin.settings-field>
                        <x-admin.settings-field label="Tone" for="ai-tone" error="tone">
                            <select id="ai-tone" class="input" wire:model="tone">
                                @foreach ($tones as $key => $label)<option value="{{ $key }}" wire:key="ait-{{ $key }}">{{ $label }}</option>@endforeach
                            </select>
                        </x-admin.settings-field>
                    </div>
                    @if (in_array($provider, ['anthropic', 'openai_compatible'], true))
                        <x-admin.settings-field label="API key" for="ai-key" error="apiKey">
                            <input id="ai-key" class="input" type="password" wire:model="apiKey" autocomplete="off" placeholder="{{ $keySaved ? '•••••••• saved — type to replace' : '' }}">
                        </x-admin.settings-field>
                        @if ($keySaved)<div><button type="button" wire:click="removeKey" wire:confirm="Remove the saved key? The assistant will turn off." class="btn btn-danger btn-sm">Remove saved key</button></div>@endif
                    @endif
                    <x-admin.settings-field label="Extra instructions" for="ai-notes" error="instructions">
                        <textarea id="ai-notes" class="input" rows="3" wire:model="instructions" maxlength="500" placeholder="e.g. Suggest our gift boxes for presents."></textarea>
                    </x-admin.settings-field>
                    {{-- Extras: model and API address for the chosen provider, and what it costs. --}}
                    @if (in_array($provider, ['anthropic', 'openai_compatible'], true))
                        <x-admin.settings-field label="Model" for="ai-model" error="model" :help="$provider === 'anthropic' ? 'Leave empty for '.$defaultModel.'. You can enter another Claude model id to lower cost.' : null">
                            <input id="ai-model" class="input" type="text" wire:model="model" placeholder="{{ $provider === 'anthropic' ? $defaultModel : 'model name from your provider' }}">
                        </x-admin.settings-field>
                    @endif
                    @if ($provider === 'openai_compatible')
                        <x-admin.settings-field label="API address" for="ai-base" error="baseUrl">
                            <input id="ai-base" class="input" type="url" wire:model="baseUrl" placeholder="https://api.example.com/v1">
                        </x-admin.settings-field>
                    @endif
                    <p class="help">Your products are found in your own database first; the AI only chooses among them and explains why. Prices, stock and delivery always come from your shop. Each answer costs a little with your AI provider; answers are reused for 6 hours.</p>
                </x-admin.settings-card>

                {{-- Extra: try a question once a provider is set up. --}}
                @if ($ready)
                    <x-admin.settings-card title="Try it">
                        <div style="display:flex;gap:12px;flex-wrap:wrap">
                            <input type="text" wire:model="testQuestion" class="input" style="flex:1 1 220px;min-width:0" aria-label="Test question" wire:keydown.enter.prevent="test">
                            <button type="button" wire:click="test" class="btn btn-outline" wire:loading.attr="disabled" wire:target="test">Ask</button>
                        </div>
                        @error('testQuestion')<p class="err">{{ $message }}</p>@enderror
                        @if ($testResult)<div class="banner-note" role="status">{{ $testResult }}</div>@endif
                    </x-admin.settings-card>
                @endif
            </div>

            <div style="flex:0 1 340px;min-width:0;display:flex;flex-direction:column;gap:20px">
                <x-admin.settings-card title="Limits">
                    <x-admin.settings-field label="Messages per customer per day" for="ai-daily" error="dailyLimit">
                        <input id="ai-daily" class="input" type="text" inputmode="numeric" wire:model="dailyLimit">
                    </x-admin.settings-field>
                    <x-admin.settings-switch label="Hand over to WhatsApp for orders" :help="$whatsappSet ? null : 'Add a WhatsApp number in Business settings first.'" wire:model="whatsappHandover" />
                    <div class="banner-note"><svg class="i" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"></path></svg><span>The assistant never places orders or shares customer data.</span></div>
                    {{-- Extra: monthly cost cap. --}}
                    <x-admin.settings-field label="Maximum AI answers per month" for="ai-limit" error="monthlyLimit" help="0 = no limit. Used this month: {{ $used }}. After the limit, shoppers get plain search matches.">
                        <input id="ai-limit" class="input" type="number" min="0" wire:model="monthlyLimit">
                    </x-admin.settings-field>
                    <p class="help">Daily messages are counted per internet connection; 0 = no daily limit. “You may also like” on product pages works without AI.</p>
                </x-admin.settings-card>
            </div>
        </div>

        <x-admin.settings-save-bar />
    </form>
</div>
