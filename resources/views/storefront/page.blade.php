<x-layouts.store :title="$page->seo_title ?: $page->title" :description="$page->seo_description ?: Str::limit(strip_tags($page->renderedBody()), 160)" :canonical="$page->url()">
    <div class="mx-auto max-w-3xl px-4 py-8 sm:px-6 sm:py-12">
        <nav aria-label="{{ __('Breadcrumb') }}" class="mb-4 text-sm text-muted">
            <ol class="flex flex-wrap items-center gap-1.5">
                <li><a href="{{ route('home') }}" class="hover:text-accent-ink">{{ __('Home') }}</a></li>
                <li aria-hidden="true">/</li>
                <li aria-current="page" class="text-ink">{{ $page->title }}</li>
            </ol>
        </nav>
        <h1 class="font-sign text-[38px] leading-none font-extrabold tracking-[-0.02em] text-ink sm:text-[56px]">{{ $page->title }}</h1>
        {{-- Body HTML is sanitised when saved (HtmlSanitizer); shop details are escaped. --}}
        <div class="mt-6 space-y-3 leading-relaxed text-ink-2 [&_a]:text-accent-ink [&_a]:underline [&_h3]:mt-6 [&_h3]:text-lg [&_h3]:font-semibold [&_h3]:text-ink [&_ol]:list-decimal [&_ol]:pl-6 [&_ul]:list-disc [&_ul]:pl-6">
            {!! $page->renderedBody() !!}
        </div>
    </div>
</x-layouts.store>
