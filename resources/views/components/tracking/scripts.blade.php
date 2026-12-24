{{--
    Ad & analytics pixels (Admin → Settings → Tracking). Loaded only in production
    mode, only for enabled platforms, and only after consent when consent is required.
    Event ids from the server are shared with the Conversions APIs for deduplication.
--}}
@php
    use App\Domain\Tracking\Tracking;
    $live = Tracking::live();
    $consent = Tracking::consentGranted();
    $cfg = [
        'meta' => Tracking::enabled('meta'),
        'ga4' => Tracking::enabled('ga4'),
        'gtm' => Tracking::enabled('gtm'),
        'tiktok' => Tracking::enabled('tiktok'),
        'gads' => Tracking::enabled('gads') && settings('tracking.gads_purchase_label') ? settings('tracking.gads_conversion_id').'/'.settings('tracking.gads_purchase_label') : null,
        'ttPurchase' => (string) settings('tracking.tiktok_purchase_event', 'Purchase'),
        'currency' => settings('business.currency', 'USD'),
        // The shop's events and their name on each platform: [Meta, GA4, TikTok].
        'events' => Tracking::EVENTS,
        'metaStandard' => Tracking::META_STANDARD,
        // GA4 counts a purchase once: from the server when it sends one (Measurement Protocol), else from the browser.
        'ga4Purchase' => ! Tracking::serverEnabled('ga4'),
    ];
    // Hashed shopper details for Google (Ads enhanced conversions, GA4, a server GTM container). Never the plain phone or e-mail.
    $googleUser = \App\Domain\Tracking\GoogleUserData::forGoogle();
    $container = \App\Domain\Tracking\ServerMode::containerUrl();
    $pageViewId = Tracking::newEventId('pv');
    $idPattern = '/^[A-Za-z0-9\-_]+$/';
    $safe = fn ($v) => is_string($v) && preg_match($idPattern, $v) ? $v : null;
@endphp
@if (! $live)
    <!-- Tracking pixels are disabled in demo mode. -->
@elseif (! $consent)
    <x-tracking.consent-banner />
@elseif (Tracking::anyBrowserPlatform())
    <script>window.HS_TRACKING = @json($cfg);</script>
    {{-- Events kept for this page by the page before it (after a redirect: sign-up). Already sent from the server. --}}
    @foreach ((array) session()->pull('hs_track_next', []) as $next)
        @if (is_array($next) && isset($next['name'], $next['eventId']))
            <script>document.addEventListener('DOMContentLoaded', function () { window.hsTrack && window.hsTrack(@js($next['name']), @js($next['data'] ?? []), @js($next['eventId'])); });</script>
        @endif
    @endforeach
    @if ($cfg['gtm'] && ($gtm = $safe(settings('tracking.gtm_id'))))
        @if ($googleUser)<script>window.dataLayer=window.dataLayer||[];window.dataLayer.push({user_data:@json($googleUser)});</script>@endif
        <script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src='{{ \App\Domain\Tracking\ServerMode::gtmScript() }}'+i+dl;f.parentNode.insertBefore(j,f);})(window,document,'script','dataLayer','{{ $gtm }}');</script>
    @endif
    @if (($cfg['ga4'] && ($ga = $safe(settings('tracking.ga4_measurement_id')))) || $cfg['gads'])
        @php $first = $ga ?? $safe(settings('tracking.gads_conversion_id')); @endphp
        <script async src="{{ \App\Domain\Tracking\ServerMode::gtagScript($first) }}"></script>
        {{-- Pixels load only after consent (when the shop asks for it), so Google is told consent is given, before anything else. --}}
        <script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag('consent','default',{ad_storage:'granted',ad_user_data:'granted',ad_personalization:'granted',analytics_storage:'granted'});gtag('js',new Date());
            @if ($googleUser) gtag('set','user_data',@json($googleUser)); @endif
            @if ($ga ?? null) gtag('config','{{ $ga }}'@if ($container),{server_container_url:'{{ $container }}'}@endif); @endif
            @if ($cfg['gads'] && ($aw = $safe(settings('tracking.gads_conversion_id')))) gtag('config','{{ $aw }}'); @endif
        </script>
    @endif
    @if ($cfg['meta'] && ($pixel = $safe(settings('tracking.meta_pixel_id'))))
        <script>!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');
            fbq('init','{{ $pixel }}',@json((object) \App\Domain\Tracking\MetaUserData::forBrowser()));fbq('track','PageView',{},{eventID:'{{ $pageViewId }}'});</script>
        @php app(\App\Domain\Tracking\ServerTracker::class)->mirror('PageView', [], $pageViewId); @endphp
    @endif
    @if ($cfg['tiktok'] && ($tt = $safe(settings('tracking.tiktok_pixel_id'))))
        <script>!function(w,d,t){w.TiktokAnalyticsObject=t;var ttq=w[t]=w[t]||[];ttq.methods=["page","track","identify","instances","debug","on","off","once","ready","alias","group","enableCookie","disableCookie"],ttq.setAndDefer=function(t,e){t[e]=function(){t.push([e].concat(Array.prototype.slice.call(arguments,0)))}};for(var i=0;i<ttq.methods.length;i++)ttq.setAndDefer(ttq,ttq.methods[i]);ttq.instance=function(t){for(var e=ttq._i[t]||[],n=0;n<ttq.methods.length;n++)ttq.setAndDefer(e,ttq.methods[n]);return e},ttq.load=function(e,n){var i="https://analytics.tiktok.com/i18n/pixel/events.js";ttq._i=ttq._i||{},ttq._i[e]=[],ttq._i[e]._u=i,ttq._t=ttq._t||{},ttq._t[e]=+new Date,ttq._o=ttq._o||{},ttq._o[e]=n||{};var o=document.createElement("script");o.type="text/javascript",o.async=!0,o.src=i+"?sdkid="+e+"&lib="+t;var a=document.getElementsByTagName("script")[0];a.parentNode.insertBefore(o,a)};ttq.load('{{ $tt }}');@if ($ttUser = \App\Domain\Tracking\GoogleUserData::forTikTokBrowser())ttq.identify(@json($ttUser));@endif ttq.page();}(window,document,'ttq');</script>
    @endif
    @if (Tracking::enabled('clarity') && ($clarity = $safe(settings('tracking.clarity_id'))))
        <script>(function(c,l,a,r,i,t,y){c[a]=c[a]||function(){(c[a].q=c[a].q||[]).push(arguments)};t=l.createElement(r);t.async=1;t.src="https://www.clarity.ms/tag/"+i;y=l.getElementsByTagName(r)[0];y.parentNode.insertBefore(t,y);})(window,document,"clarity","script","{{ $clarity }}");</script>
    @endif
@endif
