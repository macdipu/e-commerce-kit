{{-- Shop logo: the uploaded logo, or a mark + the name stacked on two lines (e.g. HELLO / SQUARE). --}}
@props(['size' => 'header'])
@php
    use Illuminate\Support\Facades\Storage;
    $siteName = (string) settings('business.site_name', config('app.name'));
    $logo = settings('business.logo_path');
    // Two lines: split on spaces, else on CamelCase, else in the middle.
    $words = preg_split('/\s+/', trim($siteName)) ?: [$siteName];
    if (count($words) === 1) {
        $words = preg_split('/(?<=[a-z])(?=[A-Z])/', $siteName) ?: [$siteName];
    }
    $half = (int) ceil(count($words) / 2);
    $lines = count($words) > 1 ? [implode(' ', array_slice($words, 0, $half)), implode(' ', array_slice($words, $half))] : [$siteName];
    $big = $size === 'footer';
@endphp
@if ($logo)
    <img src="{{ Storage::disk('public')->url($logo) }}" alt="{{ $siteName }}" {{ $attributes->merge(['class' => $big ? 'h-[50px] w-auto max-w-[190px] object-contain' : 'h-[32px] w-auto max-w-[120px] object-contain lg:h-[50px] lg:max-w-[190px]']) }}>
@else
    <span {{ $attributes->merge(['class' => 'inline-flex items-center gap-1.5']) }}>
        <span @class(['grid shrink-0 place-items-center rounded-[10px] bg-accent font-bold text-white', 'size-[42px] text-[22px]' => $big, 'size-[30px] rounded-[8px] text-[16px] lg:size-[42px] lg:rounded-[10px] lg:text-[22px]' => ! $big])>{{ mb_strtoupper(mb_substr($siteName, 0, 1)) }}</span>
        <span @class(['flex flex-col leading-[0.95] font-bold tracking-tight text-accent uppercase', 'text-[19px]' => $big, 'text-[12.5px] lg:text-[19px]' => ! $big])>
            @foreach ($lines as $line)<span>{{ $line }}</span>@endforeach
        </span>
    </span>
@endif
