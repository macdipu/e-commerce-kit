{{-- Shown on sheets that are not the last one for an order. --}}
@unless ($last)<p class="cont">Continued on the next page ({{ $pg }} of {{ $pages }})</p>@endunless
