<?php

namespace App\Console\Commands;

use App\Domain\OrderSync\OrderSync;
use App\Domain\Settings\SettingsRepository;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Safety net for the EcomDrive webhook: reads EcomDrive's list of recent order changes
 * and applies any this shop missed (server was down, webhook not set up yet...).
 * Applying the same change twice does nothing, and an older change never moves an order back.
 */
class OrderSyncCatchUp extends Command
{
    protected $signature = 'hellosquare:order-sync-catch-up';

    protected $description = 'Apply order status changes from EcomDrive that the webhook missed';

    /** EcomDrive keeps 7 days of changes. */
    private const MAX_DAYS = 7;

    public function handle(OrderSync $sync, SettingsRepository $settings): int
    {
        if (! $sync->active()) {
            return self::SUCCESS;
        }
        $driver = $sync->driver();
        $startedAt = now();
        $since = Carbon::parse((string) $settings->get('order_sync.feed_checked_at', now()->subDay()->toIso8601String()));
        $since = $since->max(now()->subDays(self::MAX_DAYS)->addMinutes(5))->subMinutes(5); // small overlap; repeats are harmless

        $cursor = null;
        $counts = [];
        try {
            for ($page = 0; $page < 25; $page++) { // at most 5,000 changes a run
                $result = $driver->changes($since, $cursor);
                foreach ($result->updates as $update) {
                    $outcome = $sync->apply($update, 'feed');
                    $counts[$outcome] = ($counts[$outcome] ?? 0) + 1;
                }
                if (! $result->hasMore || ! $result->nextCursor) {
                    break;
                }
                $cursor = $result->nextCursor;
            }
        } catch (Throwable $e) {
            $this->components->warn('Could not read the changes from '.$driver->label().': '.$e->getMessage());

            return self::FAILURE; // feed_checked_at is not moved, so the next run tries the same window
        }

        $settings->set('order_sync.feed_checked_at', $startedAt->toIso8601String());
        $this->components->info('Changes checked: '.json_encode($counts));

        return self::SUCCESS;
    }
}
