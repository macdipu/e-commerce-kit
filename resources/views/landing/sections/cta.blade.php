<section class="mx-auto max-w-5xl px-4 py-10">
    <div @class(["rounded-3xl px-6 py-10 text-center", "bg-brand text-white lp-dark" => ! ($hasBg ?? false)])>
        <h2 class="text-2xl font-bold sm:text-3xl">{{ $section->get('heading') }}</h2>
        @if ($t = $section->get('text'))<p class="mx-auto mt-3 max-w-2xl opacity-90">{{ $t }}</p>@endif
        <a href="#order" class="mt-6 inline-flex rounded-xl bg-accent px-7 py-3.5 text-lg font-bold text-white shadow-lg">{{ $section->get('button_text') ?: $buttonText }}</a>
    </div>
</section>
