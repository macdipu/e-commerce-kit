{{-- Small extra notes: parcel booked, in EcomDrive, calls made, damaged return, who works on it. Needs $r. --}}
@foreach ($r['notes'] as [$text, $cls])<span class="xs {{ $cls }}" style="font-weight:500">{{ $text }}</span>@endforeach
@if ($r['assignee'])<span class="xs muted">Assigned to {{ $r['assignee'] }}</span>@endif
