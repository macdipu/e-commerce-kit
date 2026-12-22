{{-- What the customer answered to the shop's own questions (OrderQuestions). Plain text only. --}}
@props(['list' => null])
@if ($list)
    <span {{ $attributes->merge(['style' => 'display:block']) }}>@foreach ($list as $a)<span style="display:block;overflow-wrap:anywhere">{{ $a['question'] }}: <b>{{ $a['answer'] }}</b></span>@endforeach</span>
@endif
