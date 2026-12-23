<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Access\Permission as P;
use App\Domain\Orders\Models\Order;
use App\Domain\Support\Money;
use App\Domain\Support\Phone;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Top bar live search: the 3 newest orders matching what staff typed, plus how many match
 * in all (the dropdown then offers "See all N results" on the Orders list).
 * Same matching rule as the Orders list (Order::scopeMatching). Route needs ManageOrders;
 * phone numbers stay masked for staff without ViewCustomerPhone, as on the list.
 */
class OrderSearchController extends Controller
{
    public const SHOWN = 3;

    public function __invoke(Request $request): JsonResponse
    {
        $term = Str::limit(trim((string) $request->query('q', '')), 100, '');
        if (mb_strlen($term) < 2) {
            return response()->json(['items' => [], 'total' => 0]);
        }

        $showPhone = $request->user()->can(P::ViewCustomerPhone->value);
        $matches = Order::query()->seenBy(auth()->user())->matching($term);
        $total = (clone $matches)->count();

        $items = $matches->latest('placed_at')->limit(self::SHOWN)
            ->get(['id', 'order_number', 'status', 'total', 'shipping_name', 'shipping_phone', 'placed_at'])
            ->map(fn (Order $o) => [
                'number' => $o->order_number,
                'url' => route('admin.orders.show', $o),
                'name' => $o->shipping_name,
                'phone' => $showPhone ? $o->shipping_phone : Phone::mask($o->shipping_phone),
                'total' => Money::format($o->total),
                'status' => $o->status->label(),
                'chip' => $o->status->chipClass(),
                'when' => $o->placed_at->diffForHumans(),
            ]);

        return response()->json(['items' => $items, 'total' => $total])
            ->header('Cache-Control', 'private, no-store');
    }
}
