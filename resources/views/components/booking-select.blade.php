{{-- Times of a service (Bookings::choices). --}}
@props(['choices', 'model', 'id'])
<select id="{{ $id }}" wire:model.live="{{ $model }}" {{ $attributes }}>
    <option value="">{{ $choices === [] ? __('No times free right now') : __('Choose a time') }}</option>
    @foreach ($choices as $day => $times)
        <optgroup label="{{ $day }}">@foreach ($times as $key => $time)<option value="{{ $key }}" @disabled($time['left'] < 1)>{{ $time['label'] }}@if ($time['left'] < 1) ({{ __('Full') }})@endif</option>@endforeach</optgroup>
    @endforeach
</select>
