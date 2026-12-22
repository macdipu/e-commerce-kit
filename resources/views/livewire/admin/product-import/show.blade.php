@php
    $chips = ['create' => ['c-delivered', 'New'], 'update' => ['c-confirmed', 'Change'], 'same' => ['c-draft', 'No change'], 'error' => ['c-cancelled', 'Mistake']];
    $ready = $counts['create'] + $counts['update'];
    $running = $import->status === 'running';
    $percent = $import->total ? (int) floor($import->position / $import->total * 100) : 0;
@endphp
<div style="display:flex;flex-direction:column;gap:20px;max-width:1100px" @if ($running) wire:poll.2s @endif>
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end">
        <div style="display:flex;flex-direction:column;gap:4px;min-width:0"><h1 class="h1">Import products</h1></div>
        <div style="display:flex;gap:12px;flex-wrap:wrap">
            @if ($import->status === 'preview')
                <button type="button" class="btn btn-ghost" wire:click="discard">Choose another file</button>
            @else
                <a href="{{ route('admin.products.import') }}" wire:navigate class="btn btn-ghost">Import another file</a>
                <a href="{{ route('admin.products.index') }}" wire:navigate class="btn btn-primary">Go to products</a>
            @endif
        </div>
    </div>

    @if ($import->status === 'preview')
        <x-admin.settings-card title="What will happen" :sub="$import->file_name">
            <div style="display:flex;flex-wrap:wrap;gap:8px">
                <span class="chip c-delivered">{{ $counts['create'] }} new</span>
                <span class="chip c-confirmed">{{ $counts['update'] }} to change</span>
                @if ($counts['same'])<span class="chip c-draft">{{ $counts['same'] }} without a change</span>@endif
                @if ($counts['error'])<span class="chip c-cancelled">{{ $counts['error'] }} with a mistake</span>@endif
            </div>
            @if ($counts['error'])<p>Rows with a mistake are left out. You can correct them in your file and choose it again, before or after this import.</p>@endif
            @if ($import->unused)<p>These columns are not used: <b>{{ implode(', ', $import->unused) }}</b>. If you need one, check its name against the sample file, or make it first in Product details.</p>@endif
            @if ($counts['create'])
                <x-admin.settings-field label="New products without a Status" for="pi-status" error="newStatus">
                    <select id="pi-status" class="input" style="max-width:360px" wire:model.live="newStatus"><option value="draft">Keep them hidden, I will check them first</option><option value="active">Show them in the shop</option></select>
                </x-admin.settings-field>
            @endif
            <div><button type="button" class="btn btn-primary" wire:click="start" wire:loading.attr="disabled" wire:target="start" @disabled($ready === 0)>{{ $ready === 0 ? 'Nothing to import' : 'Import '.$ready.($ready === 1 ? ' product' : ' products') }}</button></div>
        </x-admin.settings-card>

        <section class="card" style="overflow:hidden">
            <div class="scroll-x"><table class="tbl" style="min-width:720px">
                <thead><tr><th scope="col" style="width:8%">Row</th><th scope="col" style="width:34%">Product</th><th scope="col" style="width:14%">Result</th><th scope="col">What</th></tr></thead>
                <tbody>
                    @foreach ($plans as $plan)
                        <tr wire:key="plan-{{ $plan['line'] }}">
                            <td>{{ $plan['line'] }}</td>
                            <td><div class="v" style="overflow-wrap:anywhere">{{ $plan['name'] ?: '—' }}</div><div class="k">SKU {{ $plan['sku'] ?? 'made for you' }}</div></td>
                            <td><span class="chip {{ $chips[$plan['action']][0] }}">{{ $chips[$plan['action']][1] }}</span></td>
                            <td style="overflow-wrap:anywhere">@if ($plan['action'] === 'error')@foreach ($plan['text'] as $text)<p class="err">{{ $text }}</p>@endforeach @else{{ implode(' · ', $plan['text']) ?: '—' }}@endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
            @if ($import->total > count($plans))<p class="help" style="padding:12px 20px">The first {{ count($plans) }} of {{ number_format($import->total) }} products, mistakes first.</p>@endif
        </section>
    @else
        <x-admin.settings-card :title="match ($import->status) { 'running' => 'Importing…', 'stopped' => 'The import stopped', default => 'Finished' }" :sub="$import->file_name">
            @if ($running)
                <div role="progressbar" aria-label="Import" aria-valuenow="{{ $percent }}" aria-valuemin="0" aria-valuemax="100" style="height:8px;border-radius:4px;background:var(--surface-2);overflow:hidden"><div style="height:100%;width:{{ $percent }}%;background:var(--brand)"></div></div>
                <p>{{ number_format($import->position) }} of {{ number_format($import->total) }} done. You can leave this page: the work goes on.</p>
                @if ($import->position === 0 && $import->updated_at?->lt(now()->subMinutes(3)))<p class="err">Nothing has started for a few minutes. The background worker of your server may be off: ask the person who installed the shop.</p>@endif
            @elseif ($import->status === 'stopped')
                <p>{{ number_format($import->position) }} of {{ number_format($import->total) }} products were done. Choose the same file again to do the rest: what is done already is not added twice.</p>
            @endif
            <div style="display:flex;flex-wrap:wrap;gap:8px">
                <span class="chip c-delivered">{{ $import->created_count }} added</span>
                <span class="chip c-confirmed">{{ $import->updated_count }} changed</span>
                <span class="chip c-draft">{{ $import->same_count }} without a change</span>
                @if ($import->failed_count)<span class="chip c-cancelled">{{ $import->failed_count }} not used</span>@endif
            </div>
            @if (! $running)<p class="help">Photos from web addresses are added in the background and can take a few minutes more.</p>@endif
        </x-admin.settings-card>
        @if ($import->problems)
            <section class="card" style="overflow:hidden"><div class="card-h">What went wrong</div>
                <div class="scroll-x"><table class="tbl" style="min-width:640px">
                    <thead><tr><th scope="col" style="width:8%">Row</th><th scope="col" style="width:34%">Product</th><th scope="col">Why</th></tr></thead>
                    <tbody>@foreach ($import->problems as $i => $problem)<tr wire:key="problem-{{ $i }}"><td>{{ $problem['line'] ?: '—' }}</td><td style="overflow-wrap:anywhere">{{ $problem['name'] ?: '—' }}</td><td style="overflow-wrap:anywhere">{{ $problem['text'] }}</td></tr>@endforeach</tbody>
                </table></div>
            </section>
        @endif
    @endif
</div>
