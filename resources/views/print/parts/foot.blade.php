{{-- Invoice footer line: the shop's own footer. Params: $ftCls --}}
<p class="{{ $ftCls ?? 'mute' }}" style="font-size:.85em">{{ $shop['footer'] !== '' ? $shop['footer'] : 'Thank you for shopping with '.$shop['shop'].'.' }}</p>
