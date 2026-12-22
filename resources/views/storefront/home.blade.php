<x-layouts.store :full-title="settings('seo.home_title') ?: null" :description="settings('seo.home_description') ?: null">
    <x-slot:head>
        <script type="application/ld+json">{!! json_encode([
            "\x40context" => 'https://schema.org', '@type' => 'WebSite',
            'name' => settings('business.site_name', settings('business.name')), 'url' => url('/'), 'inLanguage' => str_replace('_', '-', app()->getLocale()),
            'potentialAction' => ['@type' => 'SearchAction', 'target' => ['@type' => 'EntryPoint', 'urlTemplate' => route('search').'?q={search_term_string}'], 'query-input' => 'required name=search_term_string'],
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
    </x-slot:head>
    <div class="bg-[#faf8f3] pb-16">
        <h1 class="sr-only">{{ settings('storefront.hero_title') ?: settings('business.name') }}</h1>

        {{-- Sections in the owner's order (Settings → Storefront); each is a partial in storefront/home/.
             One that fails is left out (and logged) so the page still opens. --}}
        @php($sectionData = compact('categories', 'topSelling', 'rows', 'more', 'heroBanners', 'sideBanner', 'wideBanner', 'testimonials', 'ownProducts'))
        @foreach ($order as $key)
            {!! \App\Domain\Content\HomeLayout::render($key, $sectionData + ['first' => $loop->first]) !!}
        @endforeach

        @if ($topSelling->isEmpty() && $more->isEmpty() && $rows->isEmpty() && in_array('best_sellers', $order, true) && in_array('all_products', $order, true))
            <section class="mx-auto max-w-3xl px-4 py-20 text-center">
                <p class="text-lg text-[#646464]">{{ __('Our products will appear here soon.') }}</p>
            </section>
        @endif
    </div>
</x-layouts.store>
