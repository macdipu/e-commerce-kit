<?php

use Illuminate\Database\Migrations\Migration;

/**
 * Courier answers are now kept 10 days (D-046). Shops still on the old default of 7 move to 10;
 * an owner who chose another number keeps it. The old daily-limit setting is no longer used.
 */
return new class extends Migration
{
    public function up(): void
    {
        $settings = settings();
        if ((int) $settings->get('fraud.courier_cache_days', 0) === 7) {
            $settings->set('fraud.courier_cache_days', 10);
        }
        $settings->forget('fraud.daily_lookup_limit');
    }

    public function down(): void
    {
        // Nothing to undo: the owner can change the number in Settings → Courier records.
    }
};
