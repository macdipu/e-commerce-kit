{{-- Home section "wide_banner" (App\Domain\Content\HomeLayout): the first live "Home middle" banner --}}
@if ($wideBanner)
    @include('storefront.partials.wide-banner', ['banner' => $wideBanner])
@endif
