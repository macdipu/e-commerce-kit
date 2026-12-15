<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * New order statuses (see App\Domain\Orders\Enums\OrderStatus).
 * - orders.follow_up_at: the date a "Scheduled" order comes back to Pending.
 * - orders.return_condition: restock | damaged, chosen when a return arrives.
 * - Orders that were "On hold" only because they wait for an online or
 *   advance payment move to the new "Payment pending" status.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->timestamp('follow_up_at')->nullable()->after('last_contacted_at');
            $table->string('return_condition', 12)->nullable()->after('stock_restored');
            $table->index(['status', 'follow_up_at']);
        });

        DB::table('orders')
            ->where('status', 'on_hold')
            ->where('paid_amount', 0)
            ->where(fn ($q) => $q
                ->where('is_preorder', true)
                ->orWhereIn('risk_decision', ['advance_delivery', 'partial_payment', 'full_payment'])
                ->orWhereExists(fn ($h) => $h->from('order_status_histories')
                    ->whereColumn('order_status_histories.order_id', 'orders.id')
                    ->where('note', 'like', '%waiting for online payment%')))
            ->update(['status' => 'payment_pending']);
    }

    public function down(): void
    {
        DB::table('orders')->whereIn('status', ['payment_pending', 'no_answer', 'scheduled', 'pre_order'])->update(['status' => 'on_hold']);
        DB::table('orders')->where('status', 'partial_delivered')->update(['status' => 'delivered']);
        DB::table('orders')->where('status', 'returning')->update(['status' => 'shipped']);
        DB::table('orders')->whereIn('status', ['duplicate', 'fraud'])->update(['status' => 'cancelled']);

        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['status', 'follow_up_at']);
            $table->dropColumn(['follow_up_at', 'return_condition']);
        });
    }
};
