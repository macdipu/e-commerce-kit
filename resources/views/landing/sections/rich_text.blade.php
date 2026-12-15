{{-- HTML is sanitised when saved (App\Domain\Support\HtmlSanitizer). --}}
<section class="mx-auto max-w-3xl space-y-3 px-4 py-10 leading-relaxed text-stone-700 [&_a]:text-brand [&_a]:underline [&_h3]:mt-5 [&_h3]:text-xl [&_h3]:font-bold [&_h3]:text-stone-900 [&_ol]:list-decimal [&_ol]:pl-6 [&_ul]:list-disc [&_ul]:pl-6">
    {!! $section->get('html') !!}
</section>
