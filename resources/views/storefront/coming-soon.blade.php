{{-- Shown to visitors while the shop is switched off (Settings → Website & domain → Shop is open). --}}
@php $name = settings('business.site_name', config('app.name')); @endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, interactive-widget=resizes-content">
    <title>{{ $name }}</title>
    <meta name="robots" content="noindex">
    <meta name="description" content="{{ settings('business.tagline') }}">
    @if (settings('business.favicon_path'))
        <link rel="icon" type="image/png" href="{{ Storage::disk('public')->url(settings('business.favicon_path')) }}">
    @endif
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <x-brand-style />
</head>
<body class="flex h-full flex-col">
<main class="flex flex-1 flex-col items-center justify-center px-6 text-center">
    @if (settings('business.logo_path'))
        <img src="{{ Storage::disk('public')->url(settings('business.logo_path')) }}" alt="{{ $name }}" class="mb-6 max-h-16">
    @else
        <span class="mb-6 grid size-14 place-items-center rounded-2xl bg-brand text-2xl font-bold text-white">{{ mb_substr($name, 0, 1) }}</span>
    @endif
    <h1 class="text-3xl font-semibold text-stone-900">{{ $name }}</h1>
    <p class="mt-2 max-w-md text-stone-600">{{ settings('business.tagline') }}</p>
    <p class="mt-6 text-sm text-stone-500">{{ filled($message ?? null) ? $message : __('Our online store is opening soon.') }}</p>
    @if (settings('business.phone'))
        <a href="tel:{{ settings('business.phone') }}" class="hs-btn-primary mt-6"><x-icon name="phone" class="size-4" /> {{ settings('business.phone') }}</a>
    @endif
</main>
<footer class="border-t border-stone-200 px-6 py-5 text-center text-stone-500">
    <p class="text-xs">© {{ date('Y') }} {{ settings('business.name') }}</p>
    @if (settings('business.attribution_placement', 'footer') === 'footer')
        <x-attribution class="mt-1 text-stone-400" />
    @endif
</footer>
</body>
</html>
