<section class="mx-auto max-w-3xl px-4 py-10">
    <h2 class="mb-6 text-center text-2xl font-bold sm:text-3xl">{{ $section->get('heading') ?: __('Frequently asked questions') }}</h2>
    <div class="divide-y divide-stone-200 rounded-2xl border border-stone-200">
        @foreach ((array) $section->get('items', []) as $item)
            <details class="group px-5 py-4">
                <summary class="flex cursor-pointer list-none items-center justify-between gap-3 font-semibold">{{ $item['question'] ?? '' }}<x-icon name="chevron-down" class="size-4 transition group-open:rotate-180" /></summary>
                <p class="mt-2 whitespace-pre-line text-stone-600">{{ $item['answer'] ?? '' }}</p>
            </details>
        @endforeach
    </div>
</section>
