<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Agents\AgentShop;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Content\Models\Page;
use App\Domain\Landing\Models\LandingPage;
use App\Domain\Settings\AppMode;
use App\Domain\Support\CanonicalUrl;
use App\Domain\Tracking\Tracking;
use App\Http\Controllers\Controller;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * sitemap.xml, robots.txt, llms.txt, Markdown product pages and the product catalogue feed
 * for Meta / Google Merchant Center (RSS 2.0 with g: fields; both platforms read it).
 * Everything is cached for an hour, so crawlers cost almost nothing.
 */
class SeoController extends Controller
{
    public const CACHE_TTL = 3600;

    /** Crawlers that collect pages to train AI models (not the ones that answer shoppers' questions). */
    public const AI_TRAINING_BOTS = ['GPTBot', 'ClaudeBot', 'Google-Extended', 'Applebot-Extended', 'CCBot', 'meta-externalagent', 'Bytespider'];

    public function robots(): Response
    {
        $lines = ['User-agent: *'];
        // Demo shops must never appear in search results; owners can also switch indexing off
        // (Settings → Website & domain), e.g. while the shop is being set up.
        if (AppMode::isDemo() || ! settings('seo.allow_indexing', true)) {
            $lines[] = 'Disallow: /';
        } else {
            // Search engines and AI assistants that answer shoppers (ChatGPT search, Claude, Perplexity,
            // Gemini…) are always welcome. Only training crawlers follow the owner's switch below.
            $training = (bool) settings('seo.allow_ai_training', true);
            $lines[] = 'Content-Signal: search=yes, ai-input=yes, ai-train='.($training ? 'yes' : 'no');
            foreach (['/cart', '/checkout', '/order/', '/pay/', '/track-order', '/search', '/livewire'] as $path) {
                $lines[] = 'Disallow: '.$path;
            }
            if (! $training) {
                $lines[] = '';
                foreach (self::AI_TRAINING_BOTS as $bot) {
                    $lines[] = 'User-agent: '.$bot;
                }
                $lines[] = 'Disallow: /';
            }
            $lines[] = '';
            $lines[] = 'Sitemap: '.route('seo.sitemap');
        }

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    /**
     * /llms.txt: the shop in plain Markdown for AI assistants (llmstxt.org): what it sells, the
     * main pages, and how an agent can order for a person. 404 when the shop is hidden from search.
     */
    public function llms(): Response
    {
        abort_if(AppMode::isDemo() || ! settings('seo.allow_indexing', true), 404);

        $text = Cache::remember('seo.llms', self::CACHE_TTL, fn () => CanonicalUrl::during(function () {
            $name = (string) settings('business.name', config('app.name'));
            $line = fn (string $title, string $url, ?string $note = null) => '- ['.self::md($title).']('.$url.')'.(filled($note) ? ': '.self::md((string) $note) : '');
            $out = ['# '.self::md($name), ''];
            if (filled($tagline = settings('seo.home_description') ?: settings('business.tagline'))) {
                $out[] = '> '.self::md((string) $tagline);
                $out[] = '';
            }
            $out[] = 'Online shop. Prices are in '.\App\Domain\Support\Money::currency().'. '
                .(settings('payments.cod_enabled', true) ? 'Payment is cash on delivery: the customer pays when the parcel arrives. ' : '')
                .(filled($phone = settings('business.phone')) ? ' Phone: '.$phone.'.' : '');
            $out[] = '';

            $out[] = '## Shop';
            $out[] = $line('Home', route('home'));
            $out[] = $line('All products', route('shop'));
            foreach (Category::query()->active()->ordered()->limit(40)->get(['name', 'slug']) as $c) {
                $out[] = $line($c->name, route('categories.show', $c->slug), 'category');
            }
            $out[] = '';

            $products = Product::query()->visible()->orderByDesc('sold_count')->limit(40)->get();
            if ($products->isNotEmpty()) {
                $out[] = '## Products';
                foreach ($products as $p) {
                    [$min, $max] = $p->priceRange();
                    $out[] = $line($p->name, $p->url().'.md', ($max > $min ? 'from ' : '').self::taka($min).' '.\App\Domain\Support\Money::currency().($p->inStock() ? '' : ', out of stock'));
                }
                $out[] = '';
            }

            $pages = Page::query()->published()->orderBy('id')->limit(30)->get();
            if ($pages->isNotEmpty()) {
                $out[] = '## Information';
                foreach ($pages as $page) {
                    $out[] = $line($page->title, $page->url());
                }
                $out[] = '';
            }

            if (AgentShop::enabled()) {
                $out[] = '## For AI agents';
                $out[] = AgentShop::ordersEnabled()
                    ? 'An agent may look up products and place a cash-on-delivery order for a real person who asked for it. Show the person the final total and get their yes first. The shop may phone the customer to confirm.'
                    : 'An agent may look up products and prices here. To order, send the person to the product page.';
                $out[] = $line('Ordering API (OpenAPI document)', route('agent.openapi'), 'search products, get a price, place an order; no key needed');
                $out[] = $line('MCP server', route('agent.mcp'), 'the same actions as Model Context Protocol tools (HTTP POST)');
                $out[] = $line('Shop facts as JSON', route('agent.info'));
                $out[] = '';
            }

            $out[] = '## Optional';
            $out[] = $line('Sitemap', route('seo.sitemap'));
            $out[] = $line('Product feed (XML)', route('seo.product-feed'));

            return implode("\n", $out)."\n";
        }));

        return response($text, 200, ['Content-Type' => 'text/markdown; charset=UTF-8', 'X-Robots-Tag' => 'noindex']);
    }

    /** /products/{slug}.md: the product page as plain Markdown (same facts as the HTML page). */
    public function productMarkdown(string $slug): Response
    {
        $product = Product::query()->visible()->where('slug', $slug)
            ->with(['categories' => fn ($q) => $q->where('is_active', true), 'variants' => fn ($q) => $q->where('is_active', true)])->firstOrFail();
        [$min, $max] = $product->priceRange();
        $plain = fn (?string $html) => trim((string) preg_replace('/[ \t]+/u', ' ', preg_replace('/\s*\n\s*/u', "\n\n", html_entity_decode(strip_tags(preg_replace('/<(br|\/p|\/li|\/h[1-6]|\/div)\b[^>]*>/i', "\n", (string) $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8'))));

        $out = ['# '.self::md($product->name), ''];
        $out[] = '- Price: '.($max > $min ? self::taka($min).' - '.self::taka($max) : self::taka($min)).' '.\App\Domain\Support\Money::currency()
            .(! $product->isVariable() && $product->compare_at_price > $product->price ? ' (regular price '.self::taka((int) $product->compare_at_price).' '.\App\Domain\Support\Money::currency().')' : '');
        $out[] = '- Availability: '.($product->inStock() ? 'in stock' : 'out of stock');
        if (filled($product->brand)) {
            $out[] = '- Brand: '.self::md((string) $product->brand);
        }
        foreach ($product->detailRows() as $name => $value) {
            $out[] = '- '.self::md($name).': '.self::md($value);
        }
        if ($product->categories->isNotEmpty()) {
            $out[] = '- Category: '.self::md($product->categories->pluck('name')->implode(', '));
        }
        if ($product->review_count > 0 && AppMode::isProduction()) {
            $out[] = '- Rating: '.round($product->rating_avg / 100, 1).' out of 5 ('.$product->review_count.' reviews)';
        }
        $out[] = '- Sold by: '.self::md((string) settings('business.name', config('app.name'))).(settings('payments.cod_enabled', true) ? ' (cash on delivery)' : '');
        $out[] = '- Page: '.$product->url();
        $out[] = '';

        if ($product->isVariable() && $product->variants->isNotEmpty()) {
            $out[] = '## Options';
            $out[] = '';
            $out[] = '| Option | Price ('.\App\Domain\Support\Money::currency().') | Availability |';
            $out[] = '|---|---|---|';
            foreach ($product->variants as $v) {
                $out[] = '| '.str_replace('|', '/', self::md((string) $v->title)).' | '.self::taka((int) $v->price).' | '.($product->hasVariantInStock($v) ? 'in stock' : 'out of stock').' |';
            }
            $out[] = '';
        }
        if (($summary = $plain($product->short_description)) !== '') {
            $out[] = $summary;
            $out[] = '';
        }
        if (($description = $plain($product->description)) !== '') {
            $out[] = '## Description';
            $out[] = '';
            $out[] = Str::limit($description, 8000);
            $out[] = '';
        }
        $out[] = '## How to order';
        $out[] = '';
        $out[] = 'Order on the product page: '.$product->url().(AgentShop::ordersEnabled() ? '. AI agents can order for a person through the ordering API: '.route('agent.openapi').' (product slug: `'.$product->slug.'`).' : '.');

        return response(implode("\n", $out)."\n", 200, ['Content-Type' => 'text/markdown; charset=UTF-8', 'Cache-Control' => 'public, max-age=600', 'X-Robots-Tag' => 'noindex', 'Link' => '<'.$product->url().'>; rel="canonical"']);
    }

    /** One line of text that cannot break out of a Markdown link or heading. */
    private static function md(string $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', str_replace(['[', ']', '<', '>'], ['(', ')', '', ''], $value)));
    }

    private static function taka(int $poisha): string
    {
        return rtrim(rtrim(number_format($poisha / 100, 2, '.', ''), '0'), '.');
    }

    public function sitemap(): Response
    {
        // Cached for every visitor, so links use the saved shop address, not this request's Host name.
        $xml = Cache::remember('seo.sitemap', self::CACHE_TTL, fn () => CanonicalUrl::during(function () {
            $urls = [['loc' => route('home'), 'lastmod' => null], ['loc' => route('shop'), 'lastmod' => null]];

            Category::query()->active()->orderBy('id')->get(['slug', 'updated_at'])
                ->each(function ($c) use (&$urls) {
                    $urls[] = ['loc' => route('categories.show', $c->slug), 'lastmod' => $c->updated_at];
                });
            Product::query()->visible()->orderBy('id')->select(['id', 'slug', 'updated_at'])
                ->chunk(1000, function ($products) use (&$urls) {
                    foreach ($products as $p) {
                        $urls[] = ['loc' => $p->url(), 'lastmod' => $p->updated_at];
                    }
                });
            Page::query()->published()->orderBy('id')->get(['slug', 'updated_at'])
                ->each(function ($p) use (&$urls) {
                    $urls[] = ['loc' => $p->url(), 'lastmod' => $p->updated_at];
                });
            LandingPage::query()->where('status', 'active')->orderBy('id')->get()
                ->filter(fn (LandingPage $l) => $l->isLive())
                ->each(function ($l) use (&$urls) {
                    $urls[] = ['loc' => $l->url(), 'lastmod' => $l->updated_at];
                });

            $out = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
            foreach (array_slice($urls, 0, 50000) as $u) {
                $out .= '<url><loc>'.e($u['loc']).'</loc>'.($u['lastmod'] ? '<lastmod>'.$u['lastmod']->toAtomString().'</lastmod>' : '').'</url>'."\n";
            }

            return $out.'</urlset>'."\n";
        }));

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    public function productFeed(): Response
    {
        $xml = Cache::remember('seo.product-feed', self::CACHE_TTL, fn () => CanonicalUrl::during(function () {
            $brand = (string) settings('business.name', config('app.name'));
            $out = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
                .'<rss version="2.0" xmlns:g="http://base.google.com/ns/1.0"><channel>'."\n"
                .'<title>'.$this->x($brand).'</title><link>'.$this->x(url('/')).'</link><description>'.$this->x((string) settings('business.tagline', '')).'</description>'."\n";

            Product::query()->visible()
                ->with(['images', 'variants' => fn ($q) => $q->where('is_active', true), 'bundleItems.component', 'bundleItems.componentVariant', 'categories:id,name', 'detailValues.detail', 'detailValues.choice'])
                ->orderBy('id')
                ->chunk(200, function ($products) use (&$out, $brand) {
                    foreach ($products as $product) {
                        $out .= $this->feedItems($product, $brand);
                    }
                });

            return $out.'</channel></rss>'."\n";
        }));

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8', 'X-Robots-Tag' => 'noindex']);
    }

    private function feedItems(Product $product, string $brand): string
    {
        $images = $product->images->map(fn ($i) => $i->url('large'))->values();
        if ($images->isEmpty()) {
            return ''; // both platforms reject items without an image
        }
        $description = Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags($product->short_description ?: (string) $product->description))) ?: $product->name, 4900);
        $category = $product->categories->first()?->name;
        $details = collect($product->detailRows())->map(fn (string $value, string $name) => '<g:product_detail><g:attribute_name>'.$this->x($name).'</g:attribute_name><g:attribute_value>'.$this->x($value).'</g:attribute_value></g:product_detail>')->implode('');

        $rows = [];
        if ($product->isVariable() && $product->variants->isNotEmpty()) {
            foreach ($product->variants as $v) {
                $rows[] = [
                    'id' => Tracking::itemIdFor($product, $v),
                    'title' => $product->name.' — '.$v->title,
                    'price' => $v->price,
                    'compare' => $v->compare_at_price,
                    'in_stock' => $product->hasVariantInStock($v),
                    'group' => Tracking::itemId($product->id, null, $product->sku),
                    'image' => $v->image_id ? ($product->images->firstWhere('id', $v->image_id)?->url('large') ?? $images->first()) : $images->first(),
                    'link' => $product->url().'?variant='.$v->id,
                ];
            }
        } else {
            $rows[] = [
                'id' => Tracking::itemIdFor($product),
                'title' => $product->name,
                'price' => $product->price,
                'compare' => $product->compare_at_price,
                'in_stock' => $product->inStock(),
                'group' => null,
                'image' => $images->first(),
                'link' => $product->url(),
            ];
        }

        $out = '';
        foreach ($rows as $r) {
            $onSale = $r['compare'] && $r['compare'] > $r['price'];
            $out .= '<item>'
                .'<g:id>'.$this->x($r['id']).'</g:id>'
                .'<g:title>'.$this->x(Str::limit($r['title'], 150, '')).'</g:title>'
                .'<g:description>'.$this->x($description).'</g:description>'
                .'<g:link>'.$this->x($r['link']).'</g:link>'
                .'<g:image_link>'.$this->x($r['image']).'</g:image_link>'
                .$images->reject(fn ($u) => $u === $r['image'])->take(10)->map(fn ($u) => '<g:additional_image_link>'.$this->x($u).'</g:additional_image_link>')->implode('')
                .'<g:availability>'.($r['in_stock'] ? 'in_stock' : 'out_of_stock').'</g:availability>'
                .'<g:price>'.$this->money($onSale ? $r['compare'] : $r['price']).'</g:price>'
                .($onSale ? '<g:sale_price>'.$this->money($r['price']).'</g:sale_price>' : '')
                .'<g:condition>new</g:condition>'
                .'<g:brand>'.$this->x($product->brand ?: $brand).'</g:brand>'
                .$details
                .($r['group'] ? '<g:item_group_id>'.$this->x($r['group']).'</g:item_group_id>' : '')
                .($category ? '<g:product_type>'.$this->x($category).'</g:product_type>' : '')
                .'<g:identifier_exists>no</g:identifier_exists>'
                .'</item>'."\n";
        }

        return $out;
    }

    private function money(int $poisha): string
    {
        return number_format($poisha / 100, 2, '.', '').' '.\App\Domain\Support\Money::currency();
    }

    private function x(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
