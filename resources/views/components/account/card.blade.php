{{-- One simple card for every sign-in screen: a title, one line of help, then the form. --}}
@props(['title', 'subtitle' => null, 'icon' => 'user'])
<div class="mx-auto w-full max-w-[420px]">
    <div class="text-center">
        <h1 class="text-[30px] font-semibold tracking-[-0.02em] text-ink">{{ $title }}</h1>
        @if ($subtitle)<p class="mt-1.5 text-[16px] leading-relaxed text-ink-2">{{ $subtitle }}</p>@endif
    </div>
    <div class="mt-6">{{ $slot }}</div>
</div>
