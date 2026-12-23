<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Access\Permission as P;
use App\Domain\Catalog\Models\Product;
use App\Domain\Printing\PrintSettings;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Barcode labels for products (Products → select → Print labels): name, variation, price and the SKU as a Code 128
 * barcode, which the counter's search reads when scanned. Printed from the browser, on a label roll or A4 sheet.
 *
 * GET ?ids=1,2,3 (up to 100 products) &size=38x25|50x30|a4 &copies[<product>-<variant>]=n (0–200)
 */
class ProductLabelsController extends Controller
{
    public const SIZES = [
        '38x25' => ['name' => 'Roll 38 × 25 mm', 'w' => 38, 'h' => 25],
        '50x30' => ['name' => 'Roll 50 × 30 mm', 'w' => 50, 'h' => 30],
        'a4' => ['name' => 'A4 sheet, 3 × 8 (70 × 37 mm)', 'w' => 70, 'h' => 37],
    ];

    public function __invoke(Request $request): View
    {
        Gate::authorize(P::ManageProducts->value);

        $ids = collect(explode(',', (string) $request->query('ids')))->map(fn ($id) => (int) $id)->filter()->unique()->take(100)->values();
        $size = array_key_exists((string) $request->query('size'), self::SIZES) ? (string) $request->query('size') : '38x25';
        $copies = (array) $request->query('copies', []);

        $products = Product::query()->whereKey($ids)->with(['variants' => fn ($q) => $q->where('is_active', true)->orderBy('position')])
            ->orderBy('name')->get();
        $rows = [];
        foreach ($products as $product) {
            $lines = $product->isVariable()
                ? $product->variants->map(fn ($v) => ['key' => $product->id.'-'.$v->id, 'name' => $product->name, 'variant' => $v->title, 'sku' => $v->sku ?: null, 'price' => $v->price, 'id' => $product->id])
                : collect([['key' => $product->id.'-0', 'name' => $product->name, 'variant' => null, 'sku' => $product->sku ?: null, 'price' => $product->price, 'id' => $product->id]]);
            foreach ($lines as $line) {
                $line['copies'] = max(0, min(200, (int) ($copies[$line['key']] ?? 1)));
                $rows[] = $line;
            }
        }

        return view('print.product-labels', [
            'rows' => $rows,
            'size' => $size,
            'sizes' => self::SIZES,
            'paper' => self::SIZES[$size],
            'ids' => $ids->implode(','),
            'shop' => PrintSettings::shop(),
            'total' => array_sum(array_map(fn ($r) => $r['sku'] ? $r['copies'] : 0, $rows)),
        ]);
    }
}
