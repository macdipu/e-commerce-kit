<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Orders\Models\Order;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    /**
     * Order confirmation page. Requires the secret tracking key from the
     * redirect link, so order numbers alone never reveal someone's order.
     */
    public function thanks(Request $request, string $order): View
    {
        $model = Order::query()->where('order_number', $order)->with('items', 'zone')->first();
        $key = (string) $request->query('key', '');

        abort_unless($model && $key !== '' && hash_equals($model->tracking_key, $key), 404);

        return view('storefront.thanks', ['order' => $model]);
    }
}
