{{-- Builder and template previews: a picture of the order form (the page is not saved, so nothing can be ordered here). --}}
@php use App\Domain\Support\Money; @endphp
<div class="space-y-4 rounded-2xl border border-stone-200 bg-white p-5 text-stone-900 shadow-sm">
    @forelse ($page->products->filter(fn ($lp) => $lp->product) as $lp)
        @php $regular = $lp->variant->price ?? $lp->product->price; $price = $lp->offer_price ?? $regular; @endphp
        <div class="flex items-center gap-3 rounded-xl border border-stone-200 p-3">
            @if ($lp->product->primaryImage)<img src="{{ $lp->product->primaryImage->url('card') }}" alt="" class="size-14 rounded-lg object-cover">@endif
            <div class="min-w-0 flex-1"><p class="truncate font-semibold">{{ $lp->product->name }}@if ($lp->variant) — {{ $lp->variant->title }}@endif</p>
                <p class="text-sm"><b class="text-brand-700">{{ Money::format($price) }}</b>@if ($price < $regular) <s class="text-stone-400">{{ Money::format($regular) }}</s>@endif</p></div>
            <span class="rounded-lg border border-stone-200 px-3 py-1 text-sm">− {{ max(1, (int) $lp->default_quantity) }} +</span>
        </div>
    @empty
        <p class="rounded-xl border border-dashed border-stone-300 p-4 text-center text-sm text-stone-500">Your product appears here once you connect it.</p>
    @endforelse
    @foreach ([__('Your name'), __('Mobile number'), __('Full address')] as $label)
        <div><p class="mb-1 text-sm font-medium">{{ $label }}</p><div class="h-11 rounded-xl border border-stone-300 bg-stone-50"></div></div>
    @endforeach
    <div class="w-full rounded-xl bg-accent py-3.5 text-center text-lg font-bold text-white">{{ $buttonText }}</div>
</div>
