@php use App\Domain\Content\ShopMenu; @endphp
<div style="display:flex;flex-direction:column;gap:20px;max-width:820px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end"><div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Top menu</h1></div><a href="{{ route('home') }}" target="_blank" rel="noopener" class="btn btn-ghost">View shop</a></div>

    @if (! $own)
        <x-admin.settings-card title="Automatic menu">
            <p>Your menu shows Offer Zone and your first 12 main categories. New categories join by themselves.</p>
            <div><button type="button" class="btn btn-outline" wire:click="start">Make my own menu</button></div>
        </x-admin.settings-card>
    @else
        <form wire:submit="save" style="display:flex;flex-direction:column;gap:20px">
            <x-admin.settings-card title="Your menu" sub="Up to {{ ShopMenu::MAX }} links. A category also shows its sub-categories. New categories are not added by themselves.">
                <x-slot:actions><button type="button" class="btn btn-ghost btn-sm" wire:click="automatic" wire:confirm="Go back to the automatic menu? Your own menu is removed.">Use automatic menu</button></x-slot:actions>
                @foreach ($items as $i => $item)
                    @php
                        $kind = is_array($item) ? ($item['kind'] ?? '') : '';
                        $ref = is_array($item) ? ($item['ref'] ?? null) : null;
                        $target = match ($kind) { 'category' => $categoryNames->get($ref), 'page' => $pages->get($ref), default => null };
                        $name = match ($kind) { 'category' => $target?->name, 'page' => $target?->title, 'link' => (string) $ref, 'shop' => 'All products', 'offers' => 'Offer Zone', default => null };
                        $hidden = in_array($kind, ['category', 'page'], true) && ! ($target?->is_active ?? $target?->is_published);
                    @endphp
                    <div class="row" wire:key="menu-{{ $i }}-{{ $kind }}-{{ md5((string) $ref) }}">
                        <div style="flex:1;min-width:0;display:flex;flex-direction:column;gap:6px">
                            <p class="help" style="overflow-wrap:anywhere">{{ ShopMenu::KINDS[$kind] ?? '' }}{{ in_array($kind, ['category', 'page', 'link'], true) ? ': '.($name ?? 'deleted') : '' }}@if ($hidden) · not shown to customers now @endif</p>
                            <input type="text" class="input" wire:model="items.{{ $i }}.label" maxlength="{{ ShopMenu::LABEL_MAX }}" placeholder="{{ $kind === 'link' ? 'Text customers see' : $name }}" aria-label="Text for {{ $name ?? 'link' }}">
                            @error('items.'.$i)<p class="err">{{ $message }}</p>@enderror
                        </div>
                        <button type="button" class="icon-btn icon-btn-sm" wire:click="move({{ $i }}, -1)" @disabled($loop->first) aria-label="Move {{ $name }} up" title="Move up"><x-admin.lucide name="arrow-up" class="i i-sm" /></button>
                        <button type="button" class="icon-btn icon-btn-sm" wire:click="move({{ $i }}, 1)" @disabled($loop->last) aria-label="Move {{ $name }} down" title="Move down"><x-admin.lucide name="arrow-down" class="i i-sm" /></button>
                        <button type="button" class="icon-btn icon-btn-sm" wire:click="remove({{ $i }})" aria-label="Remove {{ $name }}" title="Remove"><x-admin.lucide name="x" class="i i-sm" /></button>
                    </div>
                @endforeach
            </x-admin.settings-card>

            <x-admin.settings-card title="Add a link">
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:16px;align-items:start">
                    <x-admin.settings-field label="Goes to" for="tm-kind" error="kind">
                        <select id="tm-kind" class="input" wire:model.live="kind">@foreach (ShopMenu::KINDS as $value => $text)<option value="{{ $value }}">{{ $text }}</option>@endforeach</select>
                    </x-admin.settings-field>
                    @if ($this->kind === 'category' || $this->kind === 'page')
                        <x-admin.settings-field :label="ShopMenu::KINDS[$this->kind]" for="tm-ref" error="ref">
                            <select id="tm-ref" class="input" wire:model="ref" wire:key="ref-{{ $this->kind }}">
                                <option value="">Choose…</option>
                                @if ($this->kind === 'category')
                                    @foreach ($categories as $c)<option value="{{ $c->id }}">{{ $c->parent_id ? '— ' : '' }}{{ $c->name }}</option>@endforeach
                                @else
                                    @foreach ($pages as $p)<option value="{{ $p->id }}">{{ $p->title }}</option>@endforeach
                                @endif
                            </select>
                        </x-admin.settings-field>
                    @elseif ($this->kind === 'link')
                        <x-admin.settings-field label="Link" for="tm-link" error="ref">
                            <input id="tm-link" class="input" type="text" wire:model="ref" wire:key="ref-link" maxlength="300" placeholder="/shop or https://…" autocomplete="off">
                        </x-admin.settings-field>
                    @endif
                    <x-admin.settings-field :label="$this->kind === 'link' ? 'Text customers see' : 'Your own text (optional)'" for="tm-label" error="label">
                        <input id="tm-label" class="input" type="text" wire:model="label" maxlength="{{ ShopMenu::LABEL_MAX }}" wire:keydown.enter.prevent="add">
                    </x-admin.settings-field>
                </div>
                <div><button type="button" class="btn btn-outline btn-sm" wire:click="add">Add to menu</button></div>
            </x-admin.settings-card>
            <x-admin.settings-save-bar target="save" />
        </form>
    @endif
</div>
