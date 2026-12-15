<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Recovered" incomplete checkouts: the order came in after the customer had
 * left the checkout (marked abandoned, idle for hours, or contacted by staff).
 * A checkout finished in one go is converted but NOT recovered.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('checkout_sessions', function (Blueprint $table) {
            $table->timestamp('recovered_at')->nullable()->after('contacted_at');
            $table->index('recovered_at');
        });
    }

    public function down(): void
    {
        Schema::table('checkout_sessions', function (Blueprint $table) {
            $table->dropIndex(['recovered_at']);
            $table->dropColumn('recovered_at');
        });
    }
};
