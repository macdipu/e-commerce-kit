{{-- The owner's SMS providers or email accounts, tried from top to bottom (HasAccountList). Extra, not in the design; built from its rows.
     rows: list of ['id', 'on', 'label', 'note' => …|null, 'usage' => what was sent, 'chip' => [class, text]]. --}}
@props(['rows', 'editing', 'noun' => 'account'])
@if ($rows === [])
    <div class="empty">No {{ $noun }} yet. Fill in the form below and press Save.</div>
@else
    <div>
        @foreach ($rows as $row)
            <div class="row" wire:key="ac-{{ $row['id'] }}" style="flex-wrap:wrap">
                <div style="min-width:0;flex:1 1 200px">
                    <p class="v" style="overflow-wrap:anywhere">{{ $loop->iteration }}. {{ $row['label'] }} <span class="chip {{ $row['chip'][0] }}">{{ $row['chip'][1] }}</span></p>
                    @if ($row['note'])<p class="help" style="overflow-wrap:anywhere">{{ $row['note'] }}</p>@endif
                    <p class="help">{{ $row['usage'] }}</p>
                </div>
                <div style="display:flex;align-items:center;gap:6px">
                    <button type="button" class="icon-btn icon-btn-sm" wire:click="move('{{ $row['id'] }}', -1)" @disabled($loop->first) aria-label="Move {{ $row['label'] }} up"><x-admin.lucide name="arrow-up" /></button>
                    <button type="button" class="icon-btn icon-btn-sm" wire:click="move('{{ $row['id'] }}', 1)" @disabled($loop->last) aria-label="Move {{ $row['label'] }} down"><x-admin.lucide name="arrow-down" /></button>
                    <button type="button" @class(['btn btn-sm', 'btn-outline' => $editing === $row['id'], 'btn-ghost' => $editing !== $row['id']]) wire:click="edit('{{ $row['id'] }}')" aria-label="Edit {{ $row['label'] }}">Edit</button>
                    <button type="button" class="icon-btn icon-btn-sm" wire:click="remove('{{ $row['id'] }}')" wire:confirm="Delete {{ $row['label'] }}? Its saved key or password is deleted too." aria-label="Delete {{ $row['label'] }}"><x-icon name="trash" class="i-sm" /></button>
                    <label class="swl"><input type="checkbox" wire:click="toggle('{{ $row['id'] }}')" wire:key="sw-{{ $row['id'] }}-{{ $row['on'] ? 1 : 0 }}" @checked($row['on']) aria-label="Use {{ $row['label'] }}"><span class="sw"></span></label>
                </div>
            </div>
        @endforeach
    </div>
    <div><button type="button" class="btn btn-outline btn-sm" wire:click="edit" @disabled($editing === '' || count($rows) >= \App\Domain\Messaging\AccountList::MAX)><x-icon name="plus" class="i" /> Add {{ $noun }}</button></div>
@endif
<x-admin.settings-switch :label="'If one fails or is full, use the next '.$noun" wire:model="fallback">{{ $slot }}</x-admin.settings-switch>
