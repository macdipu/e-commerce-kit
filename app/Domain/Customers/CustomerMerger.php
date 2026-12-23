<?php

namespace App\Domain\Customers;

use App\Domain\Customers\Models\Customer;
use Illuminate\Support\Facades\DB;

/**
 * Moves everything of one shopper record onto another and removes the first one.
 *
 * Used when a mobile number moves onto an account (a shopper changes number, or staff do it for
 * them) and that number already has a guest record from earlier orders: the orders, addresses,
 * questions, reviews, wishlist and stock alerts follow, the order counters are added up and a
 * block on either record stays (a number change can never lift a block).
 */
class CustomerMerger
{
    /** Tables whose rows simply change owner. */
    private const MOVE = ['orders', 'customer_addresses', 'carts', 'reviews', 'product_questions', 'product_alerts', 'customer_payments'];

    private const COUNTERS = ['orders_count', 'delivered_count', 'cancelled_count', 'returned_count', 'total_spent'];

    /** Call inside a transaction that has both rows locked. */
    public function merge(Customer $from, Customer $into): void
    {
        if ($from->is($into)) {
            return;
        }

        foreach (self::MOVE as $table) {
            DB::table($table)->where('customer_id', $from->id)->update(['customer_id' => $into->id]);
        }
        // Wishlist rows are unique per shopper and product: keep one of each.
        $have = DB::table('wishlist_items')->where('customer_id', $into->id)->pluck('product_id')->all();
        DB::table('wishlist_items')->where('customer_id', $from->id)->whereNotIn('product_id', $have)->update(['customer_id' => $into->id]);
        DB::table('wishlist_items')->where('customer_id', $from->id)->delete();

        foreach (self::COUNTERS as $counter) {
            $into->{$counter} = (int) $into->{$counter} + (int) $from->{$counter};
        }
        if ($from->last_order_at && (! $into->last_order_at || $from->last_order_at->gt($into->last_order_at))) {
            $into->last_order_at = $from->last_order_at;
        }
        $into->name = $into->name ?: $from->name;
        $into->customer_group_id ??= $from->customer_group_id;
        $into->credit_limit ??= $from->credit_limit;
        if ($from->is_blocked && ! $into->is_blocked) {
            $into->is_blocked = true;
            $into->blocked_reason = $from->blocked_reason;
        }
        $notes = trim(implode("\n", array_filter([(string) $into->notes, (string) $from->notes])));
        $into->notes = $notes !== '' ? $notes : null;

        $from->delete();
    }
}
