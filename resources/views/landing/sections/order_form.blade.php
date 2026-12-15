<section id="order" @class(['scroll-mt-4 py-10', 'bg-stone-50' => ! ($hasBg ?? false)])>
    <div class="mx-auto max-w-3xl px-4">
        <h2 class="text-center text-2xl font-bold sm:text-3xl">{{ $section->get('heading') ?: __('Place your order') }}</h2>
        @if ($note = $section->get('note'))<p class="mx-auto mt-2 max-w-xl text-center whitespace-pre-line text-stone-600">{{ $note }}</p>@endif
        <div class="mt-6">
            @if ($mock ?? false)
                @include('landing.sections.order-form-mock', ['buttonText' => $section->get('button_text') ?: $buttonText])
            @else
                <livewire:storefront.landing-order :page-id="$page->id" :button-text="$section->get('button_text') ?: $buttonText" />
            @endif
        </div>
    </div>
</section>
