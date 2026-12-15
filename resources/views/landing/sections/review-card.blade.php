<p class="text-amber-500" aria-label="{{ __(':n out of 5 stars', ['n' => $r->rating]) }}">{{ str_repeat('★', (int) $r->rating) }}<span class="text-stone-300">{{ str_repeat('★', 5 - (int) $r->rating) }}</span></p>
<p class="mt-2 line-clamp-5 text-stone-700">{{ $r->body }}</p>
<p class="mt-3 text-sm font-semibold text-stone-900">{{ $r->name }}</p>
