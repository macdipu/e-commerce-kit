@php
    use App\Domain\Access\Permission as P;
    $xIcon = '<svg class="i i-sm" width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"></path></svg>';
@endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end"><div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Shop setup</h1></div></div>

    @if ($canApply)
        <x-admin.settings-card title="Make it your own" sub="Sell anything you like and use your own names. Do these in any order, skip what you do not need, and change them at any time.">
            @foreach ([
                ['1. Categories', 'The groups customers browse, such as Shirts or Puzzles.', 'categories', 'admin.categories.index', null],
                ['2. Product details', 'Facts you fill in on a product, such as Age, Fabric or RAM. Customers can filter by them.', 'details', 'admin.details.index', null],
                ['3. Order questions', 'Ask customers something of your own, such as a name to print or a delivery time.', 'questions', 'admin.settings.order-questions', null],
                ['4. Size charts', 'Only if you sell clothes or shoes.', 'size_charts', 'admin.size-charts.index', 'size-charts'],
            ] as [$label, $about, $part, $route, $module])
                @continue($module && ! \App\Domain\ShopTypes\Modules::on($module))
                <div class="row" wire:key="step-{{ $part }}">
                    <div style="min-width:0"><p class="v">{{ $label }}</p><p class="help">{{ $about }} You have {{ $counts[$part] }}.</p></div>
                    <a href="{{ route($route) }}" wire:navigate class="btn btn-outline btn-sm" aria-label="{{ $label }}: {{ $counts[$part] ? 'open' : 'make your own' }}">{{ $counts[$part] ? 'Open' : 'Make your own' }}</a>
                </div>
            @endforeach
            <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center">
                <span class="help">Also yours to change:</span>
                @foreach ([['Home page', 'admin.settings.storefront', P::ManageContent], ['Top menu', 'admin.settings.menu', P::ManageContent], ['Shop words', 'admin.settings.words', P::ManageContent], ['Order labels and cancel reasons', 'admin.settings.order-management', P::ManageOrderSync]] as [$text, $route, $permission])
                    @can($permission->value)<a href="{{ route($route) }}" wire:navigate class="btn btn-ghost btn-sm" wire:key="also-{{ $route }}">{{ $text }}</a>@endcan
                @endforeach
            </div>
        </x-admin.settings-card>

        <details class="card">
            <summary class="card-h" style="cursor:pointer;list-style:none;border-bottom:0">Need an example? <span class="btn btn-ghost btn-sm sp">Show ideas</span></summary>
            <div style="padding:0 20px 20px;display:flex;flex-direction:column;gap:16px">
            <p class="help">You are not limited to these. They are only ideas: your shop does not have to match any of them, and you can skip this. Copy only what you like, from as many as you like. Nothing you already have is changed.</p>
            <div style="display:flex;flex-wrap:wrap;gap:8px">
                @foreach ($types as $key => $type)
                    <button type="button" wire:key="type-{{ $key }}" wire:click="choose('{{ $key }}')" class="btn btn-ghost btn-sm" title="{{ $type['about'] }}" aria-label="Examples for {{ $type['name'] }}">{{ $type['name'] }}</button>
                @endforeach
            </div>
            </div>
        </details>
    @endif

    <form wire:submit="save" style="display:flex;flex-direction:column;gap:20px">
        <x-admin.settings-card title="Parts of your shop" sub="Switch off what you do not use. Nothing is deleted: switch it on again and everything is back.">
            @foreach ($moduleList as $key => $module)
                <x-admin.settings-switch :label="$module['name']" :help="$module['about']" wire:model="modules.{{ $key }}" wire:key="module-{{ $key }}" />
            @endforeach
        </x-admin.settings-card>
        <x-admin.settings-save-bar target="save" />
    </form>

    @if ($preview !== null)
        @php $total = count($preview['categories']) + count($preview['details']) + count($preview['size_charts']); @endphp
        <div class="modal-bg" role="dialog" aria-modal="true" aria-labelledby="type-title" wire:keydown.escape="cancel">
            <div class="card" style="width:100%;max-width:600px;box-shadow:0 24px 60px rgba(0,0,0,.4)">
                <div class="card-h" style="font-size:18px"><span id="type-title">Examples: {{ $types[$chosen]['name'] }}</span><button type="button" class="icon-btn sp" aria-label="Close" wire:click="cancel">{!! $xIcon !!}</button></div>
                <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
                    @if ($total === 0)
                        <p>Your shop already has all of these examples.</p>
                    @else
                        <div style="display:flex;gap:12px;align-items:center;justify-content:space-between;flex-wrap:wrap"><p class="help">Tick what you want to copy. You can rename or delete it later.</p><button type="button" class="btn btn-ghost btn-sm" wire:click="pickAll">Tick all</button></div>
                    @endif
                    @foreach (['categories' => 'Categories', 'details' => 'Product details', 'size_charts' => 'Size charts'] as $part => $label)
                        @if ($preview[$part])
                            <fieldset style="border:0;padding:0;margin:0"><legend class="v" style="margin-bottom:8px">{{ $label }}</legend><div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:8px 16px">@foreach ($preview[$part] as $name)<label wire:key="ex-{{ $part }}-{{ $name }}" style="display:flex;align-items:center;gap:8px;cursor:pointer"><input type="checkbox" class="cb" value="{{ $name }}" wire:model="picked.{{ $part }}"> {{ $name }}</label>@endforeach</div></fieldset>
                        @endif
                    @endforeach
                    @if ($preview['size_charts'])<p class="help">Size charts have no measurements yet. Customers see a chart after you fill it in.</p>@endif
                    @error('picked')<p class="err" role="alert">{{ $message }}</p>@enderror
                </div>
                <div style="display:flex;gap:12px;justify-content:flex-end;flex-wrap:wrap;padding:16px 20px;border-top:1px solid var(--line)">
                    <button type="button" class="btn btn-ghost" wire:click="cancel">{{ $total ? 'Cancel' : 'Close' }}</button>
                    @if ($total)<button type="button" class="btn btn-primary" wire:click="apply" wire:loading.attr="disabled" wire:target="apply">Add to my shop</button>@endif
                </div>
            </div>
        </div>
    @endif
</div>
