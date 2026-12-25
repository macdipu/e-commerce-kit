{{-- Home section "window" (App\Domain\Content\ShopWindow): the headline as the shop's door, next to it products on a shelf.
     When the hero already shows the headline (no banners), only the shelf. --}}
@if ($window !== [])
@php
    $headline = settings('storefront.hero_title') ?: settings('business.name');
    $heroText = settings('storefront.hero_subtitle') ?: settings('business.tagline');
    // Short headlines are painted large; longer ones get smaller letters so they still fit the door.
    $size = mb_strlen($headline) <= 24 ? 'is-short' : (mb_strlen($headline) <= 50 ? '' : 'is-long');
    $keys = array_keys($window);
    $door = ! ($showHero && $heroBanners->isEmpty());
@endphp
<section @class(['shop-band shop-window', 'is-first' => $first]) aria-label="{{ __('In the shop window') }}">
    <div @class(['shop-wrap', 'shop-window-in' => $door])>
        @if ($door)
        <div class="shop-door">
            <p class="shop-door-title font-sign {{ $size }}">{{ $headline }}</p>
            @if ($heroText)<p class="mt-1 text-[16px] leading-snug font-medium lg:mt-4 lg:text-[18px]">{{ $heroText }}</p>@endif
            <a href="{{ route('shop') }}" class="shop-btn-brand mt-6 hidden! h-14! px-8! text-[17px]! lg:inline-flex!">{{ settings('storefront.hero_cta') ?: __('Shop now') }}</a>
        </div>
        @endif
        <div @class(['shop-window-glass min-w-0 bg-white pt-3 pb-5 lg:flex lg:flex-col lg:pb-7', 'lg:pl-9' => $door])
             x-data="{ tab: @js($keys[0]), keys: @js($keys), step(by) { this.tab = this.keys[(this.keys.indexOf(this.tab) + by + this.keys.length) % this.keys.length]; this.$nextTick(() => document.getElementById('window-tab-' + this.tab).focus()) } }">
            @if (count($keys) > 1)
                <div role="tablist" aria-label="{{ __('In the shop window') }}" class="flex gap-1.5 overflow-x-auto px-3 py-1 [scrollbar-width:none] lg:px-0 [&::-webkit-scrollbar]:hidden"
                     x-on:keydown.arrow-right.prevent="step(1)" x-on:keydown.arrow-left.prevent="step(-1)">
                    @foreach ($window as $key => $tab)
                        <button type="button" role="tab" id="window-tab-{{ $key }}" aria-controls="window-{{ $key }}" x-on:click="tab = '{{ $key }}'"
                                aria-selected="{{ $loop->first ? 'true' : 'false' }}" :aria-selected="tab === '{{ $key }}'" :tabindex="tab === '{{ $key }}' ? 0 : -1"
                                class="h-11 shrink-0 rounded-full px-4 text-[16px] font-semibold whitespace-nowrap text-ink-2 transition not-aria-selected:hover:bg-wash aria-selected:bg-ink aria-selected:text-white">{{ $tab['label'] }}</button>
                    @endforeach
                </div>
            @endif
            @foreach ($window as $key => $tab)
                <div id="window-{{ $key }}" class="shop-window-shelf" x-show="tab === '{{ $key }}'" @if (! $loop->first) x-cloak @endif
                     @if (count($keys) > 1) role="tabpanel" aria-labelledby="window-tab-{{ $key }}" @endif>
                    @foreach ($tab['products'] as $product)
                        @php
                            [$min, $max, $old] = \App\Domain\Wholesale\Wholesale::onCard($product);
                            $frame = \App\Domain\Content\ShopWindow::frame($product->primaryImage);
                        @endphp
                        <a href="{{ $product->url() }}" class="group shop-window-item">
                            <span class="shop-window-photo">
                                <span class="shop-window-cut" style="--r: {{ $frame['ratio'] ?? 1 }}">
                                    <img src="{{ $product->primaryImage->url('card') }}" alt="" @if (! $loop->parent->first) loading="lazy" @elseif ($first && $loop->first) fetchpriority="high" @endif
                                         @if ($frame) style="width: {{ $frame['width'] }}%; height: {{ $frame['height'] }}%; left: {{ $frame['left'] }}%; top: {{ $frame['top'] }}%" @endif>
                                </span>
                            </span>
                            <span class="shop-board" aria-hidden="true"></span>
                            <span @class(['shop-tag self-start', 'is-sale' => $old !== null])>{{ \App\Domain\Support\Money::format($min) }}@if ($max > $min)<span class="text-[15px]">+</span>@endif @if ($old !== null)<s>{{ \App\Domain\Support\Money::format((int) $old) }}</s>@endif</span>
                            <span class="mx-3 mt-2.5 line-clamp-2 text-[15px] leading-snug font-medium text-ink group-hover:underline">{{ $product->name }}</span>
                        </a>
                    @endforeach
                </div>
            @endforeach
        </div>
    </div>
</section>
@endif
