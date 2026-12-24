{{-- Shop logo: the uploaded logo, or a mark + the shop's name. --}}
@props(['size' => 'header'])
@php
    use Illuminate\Support\Facades\Storage;
    $siteName = (string) settings('business.site_name', config('app.name'));
    $logo = settings('business.logo_path');
    $big = $size === 'footer';
@endphp
@if ($logo)
    <img src="{{ Storage::disk('public')->url($logo) }}" alt="{{ $siteName }}" {{ $attributes->merge(['class' => $big ? 'h-[58px] w-auto max-w-[200px] rounded-xl bg-white p-2 object-contain' : 'h-[44px] w-auto max-w-[140px] rounded-lg bg-white p-1.5 object-contain lg:h-[58px] lg:max-w-[200px]']) }}>
@else
    <span {{ $attributes->merge(['class' => 'inline-flex min-w-0 items-center gap-2']) }}>
        <span @class(['grid shrink-0 place-items-center rounded-xl bg-accent font-sign font-extrabold text-on-accent', 'size-10 text-[20px]' => $big, 'size-8 text-[17px] lg:size-9 lg:text-[18px]' => ! $big])>{{ mb_strtoupper(mb_substr($siteName, 0, 1)) }}</span>
        <span @class(['truncate font-sign font-extrabold tracking-[-0.01em] text-ink', 'text-[30px]' => $big, 'max-w-[190px] text-[22px] lg:max-w-[230px] lg:text-[28px]' => ! $big])>{{ $siteName }}</span>
    </span>
@endif
