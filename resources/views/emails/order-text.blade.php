@php use App\Domain\Support\Money; @endphp
{!! $shop !!}

{!! $title !!}
{!! __('Order number') !!}: {!! $order->order_number !!}

@foreach ($lines as $line)
{!! $line !!}
@endforeach
@if ($reply)
{!! __('Shop') !!}: {!! $reply !!}
@endif
@if ($courier)
{!! __('Courier') !!}: {!! $courier !!}{!! $tracking ? ' - '.$tracking : '' !!}
@endif

@if ($event !== 'request_answered')
@foreach ($order->items as $item)
{!! $item->quantity !!} x {!! $item->name !!}{!! $item->variant_title ? ' ('.$item->variant_title.')' : '' !!}: {!! Money::format($item->unit_price * $item->quantity) !!}
@if ($event === 'review_request' && $item->product?->isVisible())
{!! $item->product->url() !!}
@endif
@endforeach
{!! __('Total') !!}: {!! Money::format($order->total) !!}

@endif
{!! __('See your order') !!}: {!! $link !!}
@if ($phone !== '')
{!! __('Questions? Call us:') !!} {!! $phone !!}
@endif
