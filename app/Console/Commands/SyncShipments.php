<?php

namespace App\Console\Commands;

use App\Domain\Shipping\Couriers\CourierException;
use App\Domain\Shipping\Models\Shipment;
use App\Domain\Shipping\ShipmentService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Backup for webhooks: asks couriers for the status of active parcels that
 * have not been updated recently. Small batches keep memory and API use low.
 */
#[Signature('hellosquare:sync-shipments {--limit=40}')]
#[Description('Refresh the status of active courier parcels.')]
class SyncShipments extends Command
{
    public function handle(ShipmentService $service): int
    {
        $shipments = Shipment::query()
            ->where('is_active', true)
            ->whereNotIn('status', ['delivered', 'partial_delivered', 'returned', 'cancelled'])
            ->where(fn ($q) => $q->whereNull('last_synced_at')->orWhere('last_synced_at', '<', now()->subHours(2)))
            ->where('booked_at', '>', now()->subDays(30))
            ->orderBy('last_synced_at')
            ->limit((int) $this->option('limit'))
            ->get();

        $ok = 0;
        foreach ($shipments as $shipment) {
            try {
                $service->sync($shipment);
                $ok++;
            } catch (CourierException $e) {
                $shipment->forceFill(['last_synced_at' => now()])->save(); // try again later
                $this->components->warn($shipment->courier.' '.$shipment->consignment_id.': '.$e->getMessage());
            }
        }

        $this->components->info("Synced {$ok} of {$shipments->count()} parcel(s).");

        return self::SUCCESS;
    }
}
