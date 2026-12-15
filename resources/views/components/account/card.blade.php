{{-- One simple card for every sign-in screen: an icon, a title, one line of help, then the form. --}}
@props(['title', 'subtitle' => null, 'icon' => 'user'])
<div class="mx-auto w-full max-w-[440px] rounded-2xl bg-white p-6 shadow-[0_10px_30px_rgba(0,0,0,.07)] sm:p-8">
    <div class="text-center">
        <span class="mx-auto grid size-14 place-items-center rounded-2xl bg-accent text-white"><x-icon :name="$icon" class="size-7" /></span>
        <h1 class="mt-4 text-[22px] font-bold text-[#232930]">{{ $title }}</h1>
        @if ($subtitle)<p class="mt-1.5 text-[14px] leading-relaxed text-[#646464]">{{ $subtitle }}</p>@endif
    </div>
    <div class="mt-6">{{ $slot }}</div>
</div>
