@php $h = ['small' => 'h-4', 'large' => 'h-20'][$section->get('height')] ?? 'h-10'; @endphp
<div class="{{ $h }} mx-auto flex max-w-5xl items-center px-4" aria-hidden="true">
    @if ($section->get('line'))<hr class="w-full border-stone-200">@endif
</div>
