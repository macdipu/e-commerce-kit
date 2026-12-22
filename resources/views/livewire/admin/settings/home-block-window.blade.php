{{-- "Add your own section" (Settings → Storefront), see EditsHomeBlocks. --}}
@php use App\Domain\Content\HomeBlocks; @endphp
<div class="modal-bg" role="dialog" aria-modal="true" aria-labelledby="block-title" wire:keydown.escape="closeBlock">
    <form wire:submit="keepBlock" class="card" style="width:100%;max-width:520px;box-shadow:0 24px 60px rgba(0,0,0,.4)">
        <div class="card-h" style="font-size:18px"><span id="block-title">{{ $blockKey === 'new' ? 'Add your own section' : 'Edit section' }}</span><button type="button" class="icon-btn sp" aria-label="Close" wire:click="closeBlock"><x-admin.lucide name="x" /></button></div>
        <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
            <x-admin.settings-field label="What is in it?" for="hb-kind" error="blockKind">
                <select id="hb-kind" class="input" wire:model.live="blockKind">@foreach (HomeBlocks::KINDS as $value => $text)<option value="{{ $value }}">{{ $text }}</option>@endforeach</select>
            </x-admin.settings-field>
            <x-admin.settings-field :label="$blockKind === 'photo' ? 'What the photo shows' : 'Heading'" for="hb-title" error="blockTitle" :help="$blockKind === 'photo' ? 'Read out to customers who cannot see the photo.' : null">
                <input id="hb-title" class="input" type="text" wire:model="blockTitle" maxlength="{{ \App\Domain\Content\HomeLayout::TITLE_MAX }}">
            </x-admin.settings-field>
            @if ($blockKind === 'text')
                <x-admin.settings-field label="Text" for="hb-body" error="blockBody">
                    <textarea id="hb-body" class="input" rows="5" wire:model="blockBody" maxlength="{{ HomeBlocks::BODY_MAX }}"></textarea>
                </x-admin.settings-field>
                <x-admin.settings-field label="Button text (optional)" for="hb-button" error="blockButton">
                    <input id="hb-button" class="input" type="text" wire:model="blockButton" maxlength="40">
                </x-admin.settings-field>
            @elseif ($blockKind === 'photo')
                <x-admin.settings-field label="Photo" for="hb-photo" error="blockPhoto">
                    @if ($blockImage && ! $blockPhoto)<img src="{{ $blockImage }}" alt="" style="max-height:120px;border-radius:8px;margin-bottom:8px">@endif
                    <input id="hb-photo" class="input" type="file" wire:model="blockPhoto" accept="image/png,image/jpeg,image/webp">
                    <p class="help" wire:loading wire:target="blockPhoto">Uploading…</p>
                </x-admin.settings-field>
            @else
                <x-admin.settings-field label="Products" for="hb-search" error="blockSearch" :help="'Up to '.HomeBlocks::MAX_PRODUCTS.', shown in the order you add them.'">
                    <input id="hb-search" class="input" type="search" wire:model.live.debounce.300ms="blockSearch" placeholder="Type a product name" autocomplete="off">
                    @foreach ($foundProducts as $id => $name)<button type="button" class="pop-i" wire:key="hbf-{{ $id }}" wire:click="addBlockProduct({{ $id }})">{{ $name }}</button>@endforeach
                    @if ($chosenProducts->isNotEmpty())<div style="display:flex;flex-wrap:wrap;gap:6px;margin-top:4px">@foreach ($chosenProducts as $id => $name)<span class="tag" wire:key="hbp-{{ $id }}">{{ $name }} <button type="button" wire:click="removeBlockProduct({{ $id }})" aria-label="Remove {{ $name }}" style="margin-left:4px">×</button></span>@endforeach</div>@endif
                </x-admin.settings-field>
            @endif
            <x-admin.settings-field label="Link (optional)" for="hb-url" error="blockUrl">
                <input id="hb-url" class="input" type="text" wire:model="blockUrl" maxlength="300" placeholder="/shop or https://…" autocomplete="off">
            </x-admin.settings-field>
        </div>
        <div style="display:flex;gap:12px;justify-content:flex-end;flex-wrap:wrap;padding:16px 20px;border-top:1px solid var(--line)">
            @if ($blockKey !== 'new')<button type="button" class="btn btn-danger" style="margin-right:auto" wire:click="removeBlock('{{ $blockKey }}')" wire:confirm="Remove this section?">Remove</button>@endif
            <button type="button" class="btn btn-ghost" wire:click="closeBlock">Cancel</button>
            <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="keepBlock,blockPhoto">{{ $blockKey === 'new' ? 'Add section' : 'Done' }}</button>
        </div>
    </form>
</div>
