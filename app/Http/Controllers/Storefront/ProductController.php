<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\ProductLinks;
use App\Domain\Catalog\ProductPageDesign;
use App\Domain\Recommendations\RelatedProducts;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class ProductController extends Controller
{
    public function show(string $slug, RelatedProducts $relatedProducts): View|RedirectResponse
    {
        $product = Product::query()->visible()->where('slug', $slug)->first();
        if (! $product) {
            // An old slug (the owner renamed the link): send shoppers to the product's address now.
            $to = ProductLinks::redirectFor('products/'.$slug);
            abort_if($to === null, 404);

            return redirect()->to($to, 301);
        }

        return $this->page($product, $relatedProducts);
    }

    /** /{word}: a product's short link or an old one (D-060); anything else is the normal 404 page. */
    public function shortLink(string $shortLink, RelatedProducts $relatedProducts): View|RedirectResponse
    {
        $path = $shortLink;
        $product = ProductLinks::byShortLink($path);
        if ($product) {
            return $this->page($product, $relatedProducts);
        }
        $to = preg_match(ProductLinks::PATTERN, $path) ? ProductLinks::redirectFor($path) : null;
        abort_if($to === null, 404);

        return redirect()->to($to, 301);
    }

    private function page(Product $product, RelatedProducts $relatedProducts): View
    {
        $product->load([
            'images', 'categories' => fn ($q) => $q->where('is_active', true),
            'options.values', 'variants' => fn ($q) => $q->where('is_active', true)->with('optionValues'),
            'bundleItems.component.primaryImage', 'bundleItems.componentVariant', 'tags', 'detailValues.detail', 'detailValues.choice',
        ]);

        // Not even looked up when the owner switched the row off (shop setting or this product's design).
        $related = ProductPageDesign::shows($product, 'related') ? $relatedProducts->for($product, 10) : collect();
        $design = ProductPageDesign::forPage($product);

        // Table specifications: a size chart opens from beside the size choice, the others sit under the description.
        $tables = collect($product->specTables());
        $sizeChart = $tables->firstWhere('near_sizes', true);
        $specTables = $tables->reject(fn (array $t) => $t === $sizeChart)->values()->all();

        return view('storefront.product', compact('product', 'related', 'design', 'sizeChart', 'specTables'));
    }
}
