<?php

namespace App\Http\Controllers\Webhooks;

use App\Domain\Shipping\CourierManager;
use App\Domain\Shipping\Couriers\CourierException;
use App\Domain\Shipping\Couriers\TrackingUpdate;
use App\Domain\Shipping\Models\Shipment;
use App\Domain\Shipping\ShipmentService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * POST /webhooks/couriers/{courier}/{token}
 * The random {token} (Settings → Couriers shows the full URL) authenticates
 * the caller; drivers add their own checks (e.g. Steadfast bearer token).
 * Always answers quickly with 2xx for accepted requests; processing is idempotent.
 */
class CourierWebhookController extends Controller
{
    public function __invoke(Request $request, string $courier, string $token, CourierManager $couriers, ShipmentService $shipments): JsonResponse
    {
        try {
            $driver = $couriers->driver($courier);
        } catch (CourierException) {
            abort(404);
        }

        if (! hash_equals($couriers->webhookToken($courier), $token)) {
            Log::warning('Courier webhook with wrong URL token', ['courier' => $courier, 'ip' => $request->ip()]);
            abort(404);
        }
        // Courier-specific check: Steadfast's bearer token, Pathao's secret header
        // (when sent). Couriers without webhook support always fail here.
        if (! $driver->verifyWebhook($request)) {
            abort(401);
        }

        $applied = 0;
        foreach ($driver->parseWebhook($request) as $update) {
            $shipment = Shipment::query()->with('order:id,order_number')
                ->where('courier', $courier)->where('consignment_id', $update->consignmentId)->first();
            if (! $shipment) {
                continue; // unknown parcel (e.g. booked outside this shop)
            }
            // Both must match: the courier's consignment ID and our order number (sent as the
            // courier's invoice / merchant order ID when the parcel was booked). Anything else is
            // not written to the order; the 30-minute status check still catches the parcel up.
            if (! self::sameOrder($shipment, $update)) {
                Log::warning('Courier webhook order number does not match the parcel', [
                    'courier' => $courier, 'consignment' => $update->consignmentId,
                    'sent' => $update->invoice, 'order' => $shipment->order?->order_number,
                ]);

                continue;
            }
            $shipments->apply($shipment, $update, 'webhook');
            $applied++;
        }

        return response()->json(['ok' => true, 'applied' => $applied], 202, $driver->webhookResponseHeaders());
    }

    /** The order number the courier sent back is the one this parcel was booked for. */
    public static function sameOrder(Shipment $shipment, TrackingUpdate $update): bool
    {
        $sent = mb_strtolower(trim((string) $update->invoice));
        $ours = mb_strtolower(trim((string) $shipment->order?->order_number));
        if ($sent === '' || $ours === '') {
            return false;
        }

        // Couriers cap the field's length (Carrybee 49, Steadfast 100): we sent the start of the number.
        return $sent === $ours || (mb_strlen($sent) >= 40 && str_starts_with($ours, $sent));
    }
}
