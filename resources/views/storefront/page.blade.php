<x-layouts.store :title="$page->seo_title ?: $page->title" :description="$page->seo_description ?: Str::limit(strip_tags($page->renderedBody()), 160)" :canonical="$page->url()">
    <div class="mx-auto max-w-3xl px-4 py-8 sm:px-6 sm:py-12">
        <nav aria-label="{{ __('Breadcrumb') }}" class="mb-4 text-sm text-stone-500">
            <ol class="flex flex-wrap items-center gap-1.5">
                <li><a href="{{ route('home') }}" class="hover:text-brand">{{ __('Home') }}</a></li>
                <li aria-hidden="true">/</li>
                <li aria-current="page" class="text-stone-800">{{ $page->title }}</li>
            </ol>
        </nav>
        <h1 class="text-2xl font-bold text-stone-900 sm:text-3xl">{{ $page->title }}</h1>
        {{-- Body HTML is sanitised when saved (HtmlSanitizer); shop details are escaped. --}}
        <div class="mt-6 space-y-3 leading-relaxed text-stone-700 [&_a]:text-brand [&_a]:underline [&_h3]:mt-6 [&_h3]:text-lg [&_h3]:font-semibold [&_h3]:text-stone-900 [&_ol]:list-decimal [&_ol]:pl-6 [&_ul]:list-disc [&_ul]:pl-6">
            {!! $page->renderedBody() !!}
        </div>
    </div>
</x-layouts.store>
