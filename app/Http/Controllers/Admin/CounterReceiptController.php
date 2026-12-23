<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Access\Permission as P;
use App\Domain\Orders\Models\Order;
use App\Domain\Printing\PrintSettings;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** A narrow receipt (58 or 80 mm roll) for a counter sale, printed from the browser. */
class CounterReceiptController extends Controller
{
    public function __invoke(Request $request, string $order): View
    {
        abort_unless($request->user()->canAny([P::SellAtCounter->value, P::ManageOrders->value]), 403);
        $sale = Order::query()->where('order_number', $order)->where('source', Order::COUNTER)
            ->with(['items.serials', 'creator:id,name', 'payments' => fn ($q) => $q->where('status', 'paid')])->firstOrFail();

        return view('admin.counter-receipt', [
            'order' => $sale,
            'shop' => PrintSettings::shop(),
            'width' => $request->query('width') === '58' ? 58 : 80,
        ]);
    }
}
