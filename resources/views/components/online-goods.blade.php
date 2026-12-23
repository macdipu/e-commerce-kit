{{-- What the customer gets online, once the order is paid (DigitalGoods). --}}
@props(['order'])
@php $goods = \App\Domain\Digital\DigitalGoods::items($order); @endphp
@if ($goods->isNotEmpty() && ! $order->status->isVoid())
    <section {{ $attributes->class('rounded-2xl border border-stone-200 p-4 sm:p-6') }} data-online-goods>
        <h2 class="font-semibold text-stone-900">{{ __('Your downloads') }}</h2>
        @if (\App\Domain\Digital\DigitalGoods::open($order))
            @foreach ($goods as $item)
                <div class="mt-3 text-sm">
                    <p class="font-medium text-stone-900">{{ $item->name }}</p>
                    @if ($item->product->online_text)<p class="mt-1 break-words text-stone-700">{!! nl2br(preg_replace('~https?://[^\s<]+~', '<a class="text-accent underline" href="$0" target="_blank" rel="noopener nofollow">$0</a>', e($item->product->online_text))) !!}</p>@endif
                    @foreach ($item->product->files as $file)
                        <p class="mt-2"><a class="hs-btn-secondary" href="{{ route('orders.file', ['order' => $order->order_number, 'file' => $file->id, 'key' => $order->tracking_key]) }}" download>{{ __('Download :name', ['name' => $file->name]) }}</a></p>
                    @endforeach
                </div>
            @endforeach
        @else
            <p class="mt-2 text-sm text-stone-600">{{ __('You can open them here as soon as your order is paid.') }}</p>
        @endif
    </section>
@endif
