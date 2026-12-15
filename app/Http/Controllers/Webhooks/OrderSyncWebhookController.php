<?php

namespace App\Http\Controllers\Webhooks;

use App\Domain\OrderSync\Models\OrderSyncDelivery;
use App\Domain\OrderSync\OrderSync;
use App\Http\Controllers\Controller;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * POST /webhooks/order-sync/{provider}
 * Status updates from the order management system (EcomDrive). Each one is signed
 * with the shop's own webhook secret; unsigned or wrongly signed calls get 401.
 * A delivery that was already handled is answered 200 again without doing anything,
 * and an update older than one already applied changes nothing (see OrderSync::apply).
 */
class OrderSyncWebhookController extends Controller
{
    public function __invoke(Request $request, string $provider, OrderSync $sync): JsonResponse
    {
        // Only the provider this shop uses; any other URL looks like it does not exist.
        if ($sync->provider() !== $provider || ! ($driver = $sync->driver($provider))) {
            abort(404);
        }
        if (! $driver->verifyWebhook($request)) {
            Log::warning('Order management webhook with a wrong signature', ['provider' => $provider, 'ip' => $request->ip()]);
            abort(401);
        }
        if (! $sync->enabled()) {
            // Switched off (or left): answer OK so it stops retrying, but change nothing.
            return response()->json(['ok' => true, 'result' => 'disabled']);
        }

        $update = $driver->parseWebhook($request);
        if (! $update) {
            return response()->json(['ok' => true, 'result' => 'ignored']);
        }

        try {
            $result = DB::transaction(function () use ($update, $provider, $sync) {
                $delivery = null;
                if ($update->deliveryId) {
                    if (OrderSyncDelivery::query()->where('provider', $provider)->where('delivery_id', $update->deliveryId)->exists()) {
                        return 'duplicate';
                    }
                    $delivery = new OrderSyncDelivery;
                    $delivery->forceFill([
                        'provider' => $provider,
                        'delivery_id' => mb_substr($update->deliveryId, 0, 80),
                        'event' => mb_substr($update->event, 0, 40),
                        'order_id' => $update->externalOrderId,
                        'result' => 'processing',
                    ])->save();
                }

                $result = $sync->apply($update, 'webhook');
                $delivery?->forceFill(['result' => $result])->save();

                return $result;
            });
        } catch (UniqueConstraintViolationException) {
            $result = 'duplicate'; // the same delivery arrived twice at the same moment
        }

        return response()->json(['ok' => true, 'result' => $result]);
    }
}
