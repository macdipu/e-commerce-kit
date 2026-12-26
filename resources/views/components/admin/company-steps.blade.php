{{-- "Which company?" with its steps (HasCompanies). Extra, not in the design; built from its fields and notes. --}}
@props(['companies', 'chosen', 'last', 'errorBox'])
@php $company = $companies[$chosen] ?? null; @endphp
<x-admin.settings-field label="Which company?" for="company" :error="$chosen === '' ? $errorBox : null" help="Not in the list? Choose Custom.">
    <select id="company" class="input" wire:model.live="company">
        <option value="">Choose…</option>
        @foreach ($companies as $key => $one)<option value="{{ $key }}">{{ $one['label'] }} ({{ $one['about'] }})</option>@endforeach
        <option value="custom">Custom: any other company</option>
    </select>
</x-admin.settings-field>
@if ($company)
    <div class="banner-note" wire:key="steps-{{ $chosen }}">
        <ol style="list-style:decimal;padding-left:20px;display:flex;flex-direction:column;gap:8px;min-width:0">
            @foreach ($company['steps'] as $step)
                <li>{{ $step[0] }}@isset($step[1]) <a href="{{ $step[1] }}" target="_blank" rel="noopener noreferrer" style="text-decoration:underline;overflow-wrap:anywhere">{{ preg_replace('#^https://(www\.)?|/$#', '', $step[1]) }}</a>@endisset</li>
            @endforeach
            <li>{{ $last }}</li>
            @unless ($company['tested'])<li>This company has no public page we could compare with. If the test fails, compare "Technical details" with the API page in their panel.</li>@endunless
        </ol>
    </div>
@endif
