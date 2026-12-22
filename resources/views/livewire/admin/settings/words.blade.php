@php $xIcon = '<svg class="i i-sm" width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"></path></svg>'; @endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end"><div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Shop words</h1></div></div>

    <section class="card" style="overflow:hidden">
        <div style="padding:16px 20px;display:flex;flex-wrap:wrap;gap:12px;align-items:center">
            <input class="input" style="flex:1 1 220px;min-width:0" type="search" wire:model.live.debounce.300ms="search" placeholder="Search, e.g. Add to cart" aria-label="Search the shop's texts">
            <select class="input" style="width:auto" wire:model.live="locale" aria-label="Language">@foreach ($locales as $key => $name)<option value="{{ $key }}">{{ $name }}</option>@endforeach</select>
            <label style="display:flex;gap:8px;align-items:center;cursor:pointer"><input type="checkbox" class="cb" wire:model.live="changedOnly"> Only changed ({{ $changed }})</label>
        </div>
        @if ($rows->total() === 0)
            <p class="muted" style="text-align:center;padding:24px">{{ $changedOnly && $search === '' ? 'You have not changed any text in this language.' : 'No text found.' }}</p>
        @else
            <div class="scroll-x"><table class="tbl" style="min-width:620px">
                <thead><tr><th style="width:44%">Normal text</th><th>Your text</th><th style="width:110px">Change</th></tr></thead>
                <tbody>
                    @foreach ($rows as $r)
                        <tr wire:key="w-{{ $locale }}-{{ md5($r['original']) }}">
                            <td>{{ $r['normal'] }}@if ($r['normal'] !== $r['original'])<br><span class="k">{{ $r['original'] }}</span>@endif</td>
                            <td class="v">{{ $r['own'] ?? '—' }}</td>
                            <td><button type="button" class="btn btn-outline btn-sm" wire:click="edit(@js($r['original']))" aria-label="Change {{ $r['original'] }}">Change</button></td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
        @endif
    </section>
    <x-admin.list-pager :paginator="$rows" noun="texts" one="text" />

    @if ($editing !== null)
        <div class="modal-bg" role="dialog" aria-modal="true" aria-labelledby="word-title" wire:keydown.escape="cancel">
            <form wire:submit="save" class="card" style="width:100%;max-width:520px;box-shadow:0 24px 60px rgba(0,0,0,.4)">
                <div class="card-h" style="font-size:18px"><span id="word-title">Change text</span><button type="button" class="icon-btn sp" aria-label="Close" wire:click="cancel">{!! $xIcon !!}</button></div>
                <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
                    <div class="field"><span>Normal text</span><p>{{ $editing }}</p></div>
                    <label class="field"><span>Your text ({{ $locales[$locale] }})</span><textarea class="input" rows="3" wire:model="text" maxlength="600" autofocus @error('text') aria-invalid="true" @enderror></textarea>@error('text')<span class="err">{{ $message }}</span>@enderror</label>
                    @if (preg_match('/:[a-z_]+/i', $editing))<p class="help">Words that start with “:” are filled in by the shop. Keep them as they are.</p>@endif
                </div>
                <div style="display:flex;gap:12px;justify-content:flex-end;flex-wrap:wrap;padding:16px 20px;border-top:1px solid var(--line)">
                    <button type="button" class="btn btn-ghost" style="margin-right:auto" wire:click="useOriginal">Use normal text</button>
                    <button type="button" class="btn btn-ghost" wire:click="cancel">Cancel</button>
                    <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="save">Save changes</button>
                </div>
            </form>
        </div>
    @endif
</div>
