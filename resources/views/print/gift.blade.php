{{-- Gift slip (A5), one per order, to put inside the parcel: the message and the items. Never a price, a phone number or
     the payment. In the shop's language, because the customer's friend reads it. Params: $gfOrders. --}}
@php $gfT = fn (string $text) => __($text, [], \App\Domain\Settings\SiteSettings::shopLocale()); @endphp
@foreach ($gfOrders as $gfO)
    <article class="pd-doc pd-gift">
        <div style="text-align:center">@if ($shop['logo'])<img src="{{ $shop['logo'] }}" alt="" style="height:12mm;margin:0 auto 2mm">@endif<b style="font-size:16px">{{ $shop['name'] }}</b></div>
        <h1 style="text-align:center;margin:10mm 0 2mm">{{ $gfT('A gift for you') }}</h1>
        <p style="text-align:center;font-size:14px">{{ $gfO->name }}</p>
        @if ($gfO->giftMessage)<p style="margin:8mm 0;padding:6mm;border:1px solid var(--line);border-radius:3mm;text-align:center;font-size:15px;line-height:1.6;white-space:pre-line;overflow-wrap:anywhere">{{ $gfO->giftMessage }}</p>@endif
        <table style="margin-top:6mm">
            <thead><tr><th>{{ $gfT('Items') }}</th><th class="c" style="width:16%">{{ $gfT('Qty') }}</th></tr></thead>
            <tbody>
            @foreach ($gfO->items as $gfI)
                <tr><td><b>{{ $gfI['name'] }}</b>@if ($gfI['variant'])<span style="color:var(--mute)"> · {{ $gfI['variant'] }}</span>@endif @if ($gfI['parts'])<div style="color:var(--mute)">{{ $gfI['parts'] }}</div>@endif</td><td class="c">{{ $gfI['qty'] }}</td></tr>
            @endforeach
            </tbody>
        </table>
        <p style="margin-top:8mm;color:var(--mute);font-size:10px;text-align:center">{{ $gfO->number }} · {{ $shop['credit'] }}</p>
    </article>
@endforeach
