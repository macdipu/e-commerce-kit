{{-- Licence credit and source code link (NOTICE, AGPL-3.0 sections 7(b) and 13). Required: do not remove. --}}
@php $a = config('ecom.attribution'); @endphp
<p {{ $attributes->merge(['class' => 'text-xs']) }}>
    E-Commerce Kit (<a href="{{ $a['source'] }}" target="_blank" rel="noopener" class="hover:underline">source code</a>),
    based on <a href="{{ $a['url'] }}" target="_blank" rel="noopener" class="hover:underline">{{ $a['project'] }}</a> by {{ $a['author'] }}
</p>
