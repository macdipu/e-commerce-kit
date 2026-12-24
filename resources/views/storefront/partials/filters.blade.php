{{--
    Filters beside a product list. Used inside <form method="get" x-data="{ filters: false }" x-ref="f">.
    $filters: App\Domain\Catalog\ProductFilters · $children: sub-categories · $clearUrl: this list without filters
--}}
@php
    $cardTitle = 'relative mb-4 flex items-center justify-between border-b border-stone-200 pb-3 text-[13px] font-bold tracking-[0.08em] text-[#232930] uppercase';
    $underline = 'absolute -bottom-px left-0 h-[2px] w-[148px] bg-accent';
    $box = 'size-4 rounded-[3px] border-stone-300 accent-[var(--accent)]';
    $active = $filters->active();
@endphp
{{-- Sidebar filters (drawer on phones) --}}
<div class="fixed inset-0 z-50 bg-black/40 lg:hidden" x-cloak x-show="filters" x-on:click="filters = false"></div>
<aside class="fixed inset-y-0 left-0 z-50 w-[85%] max-w-xs space-y-2.5 overflow-y-auto bg-[#f4f4f4] p-3 transition-transform lg:static lg:z-auto lg:w-auto lg:max-w-none lg:translate-x-0 lg:overflow-visible lg:bg-transparent lg:p-0"
       :class="filters ? 'translate-x-0' : '-translate-x-full'" aria-label="{{ __('Filters') }}">
    @if ($children->isNotEmpty())
        <section x-data="{ open: true }" class="rounded-md bg-white px-3.5 py-4 shadow-[0_1px_4px_rgba(0,0,0,.05)]">
            <button type="button" x-on:click="open = !open" class="{{ $cardTitle }} w-full">{{ __('Filter by category') }}<span class="{{ $underline }}"></span><span class="text-[18px] leading-none text-[#646464]" x-text="open ? '−' : '+'"></span></button>
            <div x-show="open" class="space-y-2.5">
                @foreach ($children as $child)
                    <label class="flex cursor-pointer items-center gap-2.5 text-[14px] text-[#444] hover:text-accent">
                        <input type="checkbox" name="sub[]" value="{{ $child->slug }}" @checked(in_array($child->slug, $filters->sub, true)) x-on:change="$refs.f.submit()" class="{{ $box }}"> {{ $child->name }}
                    </label>
                @endforeach
            </div>
        </section>
    @endif

    @if ($filters->bounds['max'] > $filters->bounds['min'])
        <section x-data="{ open: true, lo: {{ $filters->min ?? $filters->bounds['min'] }}, hi: {{ $filters->max ?? $filters->bounds['max'] }}, min: {{ $filters->bounds['min'] }}, max: {{ $filters->bounds['max'] }} }" class="rounded-md bg-white px-3.5 py-4 shadow-[0_1px_4px_rgba(0,0,0,.05)]">
            <button type="button" x-on:click="open = !open" class="{{ $cardTitle }} w-full">{{ __('Price range') }}<span class="{{ $underline }} !w-[94px]"></span><span class="text-[18px] leading-none text-[#646464]" x-text="open ? '−' : '+'"></span></button>
            <div x-show="open">
                <div class="flex justify-between px-1 text-[13px] text-[#232930]"><span>{{ \App\Domain\Support\Money::symbol() }} <span x-text="lo"></span></span><span>{{ \App\Domain\Support\Money::symbol() }} <span x-text="hi"></span></span></div>
                <div class="relative mx-2 mt-3 h-5">
                    <div class="absolute top-1/2 h-1 w-full -translate-y-1/2 rounded bg-stone-200"></div>
                    <div class="absolute top-1/2 h-1 -translate-y-1/2 rounded bg-accent" :style="`left:${(lo - min) / (max - min) * 100}%;right:${100 - (hi - min) / (max - min) * 100}%`"></div>
                    <input type="range" name="min" :min="min" :max="max" x-model.number="lo" x-on:input="lo = Math.min(lo, hi)" x-on:change="$refs.f.submit()" aria-label="{{ __('Minimum price') }}" class="hs-range absolute inset-0 w-full">
                    <input type="range" name="max" :min="min" :max="max" x-model.number="hi" x-on:input="hi = Math.max(hi, lo)" x-on:change="$refs.f.submit()" aria-label="{{ __('Maximum price') }}" class="hs-range absolute inset-0 w-full">
                </div>
            </div>
        </section>
    @endif

    {{-- Brand, variation options (size, colour…) and the owner's own product details --}}
    @php
        $lists = collect([['name' => __('Brand'), 'field' => 'brand[]', 'values' => array_map(fn ($b) => ['key' => $b, 'label' => $b, 'on' => in_array($b, $filters->brand, true)], $filters->brands)]])
            ->concat(array_map(fn ($o) => $o + ['field' => 'o[]'], $filters->options))
            ->concat(array_map(fn ($d) => $d + ['field' => 'd['.$d['slug'].'][]'], $filters->details));
    @endphp
    @foreach ($lists as $list)
        @continue(! $list['values'] && ($list['kind'] ?? '') !== 'number')
        <section x-data="{ open: true }" class="rounded-md bg-white px-3.5 py-4 shadow-[0_1px_4px_rgba(0,0,0,.05)]">
            <button type="button" x-on:click="open = !open" :aria-expanded="open" class="{{ $cardTitle }} w-full text-left">{{ $list['name'] }}<span class="{{ $underline }} !w-[94px]"></span><span class="text-[18px] leading-none text-[#646464]" x-text="open ? '−' : '+'"></span></button>
            @if ($list['values'])
                <div x-show="open" class="max-h-64 space-y-2.5 overflow-y-auto">
                    @foreach ($list['values'] as $value)
                        <label class="flex cursor-pointer items-center gap-2.5 text-[14px] text-[#444] hover:text-accent">
                            <input type="checkbox" name="{{ $list['field'] }}" value="{{ $value['key'] }}" @checked($value['on']) x-on:change="$refs.f.submit()" class="{{ $box }}"> @if ($value['colour'] ?? null)<span class="size-4 shrink-0 rounded-full border border-black/15" style="background:{{ $value['colour'] }}" aria-hidden="true"></span>@endif{{ $value['label'] }}
                        </label>
                    @endforeach
                </div>
            @else
                <div x-show="open"><div class="flex items-center gap-2 text-[13px] text-[#444]">
                    <input type="number" step="any" name="dmin[{{ $list['slug'] }}]" value="{{ $list['from'] }}" placeholder="{{ $list['low'] }}" x-on:change="$refs.f.submit()" aria-label="{{ $list['name'] }}: {{ __('from') }}" class="h-10 w-full min-w-0 rounded-[4px] border border-stone-200 bg-white pr-2 pl-2.5 text-[13px]">
                    <span aria-hidden="true">–</span>
                    <input type="number" step="any" name="dmax[{{ $list['slug'] }}]" value="{{ $list['to'] }}" placeholder="{{ $list['high'] }}" x-on:change="$refs.f.submit()" aria-label="{{ $list['name'] }}: {{ __('to') }}" class="h-10 w-full min-w-0 rounded-[4px] border border-stone-200 bg-white pr-2 pl-2.5 text-[13px]">
                    @if ($list['unit'])<span>{{ $list['unit'] }}</span>@endif
                </div></div>
            @endif
        </section>
    @endforeach

    <section x-data="{ open: true }" class="rounded-md bg-white px-3.5 py-4 shadow-[0_1px_4px_rgba(0,0,0,.05)]">
        <button type="button" x-on:click="open = !open" class="{{ $cardTitle }} w-full">{{ __('Product flag') }}<span class="{{ $underline }} !w-[106px]"></span><span class="text-[18px] leading-none text-[#646464]" x-text="open ? '−' : '+'"></span></button>
        <div x-show="open" class="space-y-2.5">
            <label class="flex cursor-pointer items-center gap-2.5 text-[14px] text-[#444] hover:text-accent">
                <input type="checkbox" name="stock" value="1" @checked($filters->stock) x-on:change="$refs.f.submit()" class="{{ $box }}"> {{ __('In stock') }}
            </label>
            @foreach (['best' => __('Best Selling'), 'new' => __('New Arrival'), 'offer' => __('Offered Items')] as $key => $label)
                <label class="flex cursor-pointer items-center gap-2.5 text-[14px] text-[#444] hover:text-accent">
                    <input type="checkbox" name="flag[]" value="{{ $key }}" @checked(in_array($key, $filters->flag, true)) x-on:change="$refs.f.submit()" class="{{ $box }}"> {{ $label }}
                </label>
            @endforeach
        </div>
    </section>
    @if ($active > 0)
        <a href="{{ $clearUrl }}" class="block rounded-md bg-white px-3.5 py-3 text-center text-[13px] font-semibold text-accent shadow-[0_1px_4px_rgba(0,0,0,.05)]">{{ __('Clear filters') }} ({{ $active }})</a>
    @endif
    <noscript><button type="submit" class="w-full rounded-md bg-accent py-2 text-white">{{ __('Apply') }}</button></noscript>
</aside>
