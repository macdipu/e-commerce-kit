<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Catalog\Models\Product;
use App\Domain\Tracking\Tracking;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Shop events that begin in the browser (a tap on the heart, on a call / WhatsApp / Messenger link).
 * The browser names the event and, at most, a product; the price and the product name always come
 * from the shop's own records. The answer is the event to fire in the browser pixel, and the same
 * event is sent from the server with the same id (Tracking::shopEvent), so each platform counts one.
 */
class TrackEventController extends Controller
{
    private const CONTACT_METHODS = ['call', 'whatsapp', 'messenger'];

    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'in:AddToWishlist,Contact'],
            'product' => ['nullable', 'integer', 'min:1'],
            'method' => ['nullable', 'string', 'in:'.implode(',', self::CONTACT_METHODS)],
            // A Contact tap may leave the page at once, so the browser fires first and tells us its id.
            'event_id' => ['nullable', 'string', 'regex:/^contact\.[a-z0-9]{8,40}$/'],
        ]);

        if (! Tracking::active() || Tracking::isBot()) {
            return response()->json(['track' => null]);
        }

        if ($data['name'] === 'Contact') {
            return response()->json(['track' => Tracking::shopEvent('Contact', ['method' => $data['method'] ?? 'call'], $data['event_id'] ?? null)]);
        }

        $product = Product::query()->visible()->find($data['product'] ?? 0);
        if (! $product) {
            return response()->json(['track' => null]);
        }

        return response()->json(['track' => Tracking::shopEvent('AddToWishlist', [
            'value' => round($product->price / 100, 2),
            'items' => [Tracking::item(Tracking::itemIdFor($product), $product->name, $product->price)],
        ])]);
    }
}
