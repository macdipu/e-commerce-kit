<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Digital\DigitalGoods;
use App\Domain\Digital\Models\ProductFile;
use App\Domain\Orders\Models\Order;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrderController extends Controller
{
    /**
     * Order confirmation page. Requires the secret tracking key from the
     * redirect link, so order numbers alone never reveal someone's order.
     */
    public function thanks(Request $request, string $order): View
    {
        return view('storefront.thanks', ['order' => $this->order($request, $order)->load('items', 'zone')]);
    }

    /** A file the customer bought (DigitalGoods decides). Always a download, never opened in the shop's own address. */
    public function file(Request $request, string $order, int $file): StreamedResponse
    {
        $found = DigitalGoods::file($this->order($request, $order), $file);
        abort_unless($found && Storage::disk(ProductFile::DISK)->exists($found->path), 404);

        return Storage::disk(ProductFile::DISK)->download($found->path, $found->name, ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }

    private function order(Request $request, string $number): Order
    {
        $order = Order::query()->where('order_number', $number)->first();
        $key = (string) $request->query('key', '');
        abort_unless($order && $key !== '' && hash_equals($order->tracking_key, $key), 404);

        return $order;
    }
}
