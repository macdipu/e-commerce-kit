<section class="mx-auto max-w-3xl px-4 py-10">
    @if ($h = $section->get('heading'))<h2 class="mb-6 text-center text-2xl font-bold sm:text-3xl">{{ $h }}</h2>@endif
    <div class="divide-y divide-stone-200 overflow-hidden rounded-2xl border border-stone-200">
        @foreach ((array) $section->get('rows', []) as $row)
            <div class="flex items-center justify-between gap-4 bg-white px-5 py-4">
                <div><p class="font-semibold">{{ $row['label'] ?? '' }}</p>@if (! empty($row['note']))<p class="text-sm text-brand-700">{{ $row['note'] }}</p>@endif</div>
                <p class="text-xl font-bold text-brand-700">{{ $row['price'] ?? '' }}</p>
            </div>
        @endforeach
    </div>
</section>
