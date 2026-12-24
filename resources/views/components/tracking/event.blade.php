{{--
    Fire one browser tracking event (only when pixels are live).
    <x-tracking.event name="ViewContent" :data="[...]" event-id="vc.123" />
    data: value (shop currency), items: [{id, name, price, quantity, variant}], order_id, search_term
--}}
@props(['name', 'data' => [], 'eventId' => null])
@if (\App\Domain\Tracking\Tracking::live() && \App\Domain\Tracking\Tracking::consentGranted() && \App\Domain\Tracking\Tracking::anyBrowserPlatform())
    @php
        $eventId ??= \App\Domain\Tracking\Tracking::newEventId(strtolower($name));
        // The same event from the server too (Meta Conversions API), with the same id.
        app(\App\Domain\Tracking\ServerTracker::class)->mirror($name, $data, $eventId);
    @endphp
    <script>document.addEventListener('DOMContentLoaded', function () { window.hsTrack && window.hsTrack(@js($name), @js($data), @js($eventId)); });</script>
@endif
