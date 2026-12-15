@php
    use App\Domain\Support\Phone;
    $phone = Phone::normalize($section->get('phone') ?: settings('business.phone'));
    $wa = Phone::normalize($section->get('whatsapp') ?: settings('business.whatsapp'));
@endphp
@if ($phone || $wa)
    <section class="mx-auto max-w-3xl px-4 py-10 text-center">
        @if ($h = $section->get('heading'))<h2 class="text-2xl font-bold sm:text-3xl">{{ $h }}</h2>@endif
        @if ($t = $section->get('text'))<p class="mx-auto mt-2 max-w-xl text-stone-600">{{ $t }}</p>@endif
        <div class="mt-6 flex flex-wrap justify-center gap-3">
            @if ($phone)<a href="tel:{{ $phone }}" class="inline-flex items-center gap-2 rounded-xl bg-accent px-6 py-3.5 text-lg font-bold text-white shadow-lg"><x-icon name="phone" class="size-5" /> {{ __('Call') }} {{ $phone }}</a>@endif
            @if ($wa)<a href="https://wa.me/{{ Phone::toE164Digits($wa) }}" target="_blank" rel="noopener" class="inline-flex items-center gap-2 rounded-xl bg-[#25d366] px-6 py-3.5 text-lg font-bold text-white shadow-lg"><x-icon name="chat" class="size-5" /> WhatsApp</a>@endif
        </div>
    </section>
@elseif ($builder ?? false)
    @include('landing.sections.empty', ['text' => 'Add a phone or WhatsApp number (here or in Settings → Business).'])
@endif
