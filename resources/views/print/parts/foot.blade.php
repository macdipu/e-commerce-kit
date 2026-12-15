{{-- Invoice footer line: the shop's own footer, then the HelloSquare credit (NOTICE, AGPL-3.0 section 7(b)). Params: $ftCls --}}
<p class="{{ $ftCls ?? 'mute' }}" style="font-size:.85em">{{ $shop['footer'] !== '' ? $shop['footer'] : 'Thank you for shopping with '.$shop['shop'].'.' }} <span style="opacity:.75">· {{ $shop['credit'] }}</span></p>
