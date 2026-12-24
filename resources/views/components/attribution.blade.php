{{--
    Licence attribution (NOTICE, AGPL-3.0 section 7(b)). Required: do not remove.
    The owner may choose footer or About page placement in Business settings.
--}}
@php $a = config('ecom.attribution'); @endphp
<p {{ $attributes->merge(['class' => 'text-xs']) }}>
    @if ($a['customised_by'])<span>{{ $a['customised_by'] }}</span><br>@endif
    <a href="{{ $a['url'] }}" target="_blank" rel="noopener" class="hover:underline">{{ $a['text'] }}</a>, by {{ $a['author'] }}
</p>
