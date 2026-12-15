<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Locations & delivery zones, customers, carts, incomplete checkouts and orders.
 * Money columns are integer poisha.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_zones', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);                                  // e.g. Inside Dhaka
            $table->string('name_bn', 80)->nullable();
            $table->unsignedBigInteger('charge');                        // poisha
            $table->unsignedBigInteger('free_delivery_over')->nullable(); // order subtotal for free delivery
            $table->string('estimated_days', 20)->nullable();
            $table->boolean('is_default')->default(false);               // used when a district has no zone
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('divisions', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60);
            $table->string('name_bn', 60)->nullable();
        });

        Schema::create('districts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('division_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('name_bn', 60)->nullable();
            $table->foreignId('delivery_zone_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->index(['is_active', 'name']);
        });

        Schema::create('thanas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('district_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('name_bn', 80)->nullable();
            $table->boolean('is_metro')->default(false);                 // city police-station area
            // Overrides the district's zone, e.g. Savar = "Dhaka suburbs".
            $table->foreignId('delivery_zone_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->index(['district_id', 'is_active']);
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('phone', 11)->unique();                       // 01XXXXXXXXX
            $table->string('name', 120)->nullable();
            $table->string('email', 190)->nullable();
            $table->string('password')->nullable();                      // optional accounts (later)
            $table->timestamp('phone_verified_at')->nullable();
            $table->boolean('is_blocked')->default(false);
            $table->string('blocked_reason', 255)->nullable();
            $table->text('notes')->nullable();                           // staff-only
            // Counters for fast risk checks and customer lists.
            $table->unsignedInteger('orders_count')->default(0);
            $table->unsignedInteger('delivered_count')->default(0);
            $table->unsignedInteger('cancelled_count')->default(0);
            $table->unsignedInteger('returned_count')->default(0);
            $table->unsignedBigInteger('total_spent')->default(0);
            $table->timestamp('last_order_at')->nullable();
            $table->timestamps();

            $table->index('name');
        });

        Schema::create('customer_addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('phone', 11);
            $table->string('address', 500);
            $table->foreignId('district_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('thana_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        Schema::create('carts', function (Blueprint $table) {
            $table->id();
            $table->string('token', 64)->unique();                       // random value stored in a cookie
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('coupon_code', 40)->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('cart_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cart_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('landing_page_id')->nullable();   // FK added in Phase 5
            $table->timestamps();

            $table->unique(['cart_id', 'product_id', 'product_variant_id'], 'cart_line_unique');
        });

        // Incomplete checkouts: started when a valid phone number is typed.
        // NEVER an order, NEVER a Purchase event.
        Schema::create('checkout_sessions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('cart_token', 64)->nullable()->index();
            $table->string('phone', 11)->index();
            $table->string('name', 120)->nullable();
            $table->string('address', 500)->nullable();
            $table->foreignId('district_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('thana_id')->nullable()->constrained()->nullOnDelete();
            $table->json('items')->nullable();                           // snapshot: name, qty, price
            $table->unsignedBigInteger('subtotal')->default(0);
            $table->string('status', 20)->default('started');           // started | converted | abandoned | contacted
            $table->unsignedSmallInteger('risk_score')->nullable();
            $table->string('risk_decision', 40)->nullable();
            $table->timestamp('verified_at')->nullable();                // OTP verified
            $table->foreignId('order_id')->nullable();                   // FK below
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->json('utm')->nullable();
            $table->foreignId('contacted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('contacted_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'updated_at']);
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_number', 20)->unique();               // random, e.g. HS-7K3M9Q2X
            $table->string('tracking_key', 40)->unique();               // secret for the customer's own links
            $table->uuid('checkout_token')->unique();                   // prevents duplicate submissions
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->string('status', 24)->default('pending')->index();
            $table->string('payment_status', 16)->default('unpaid');    // unpaid | partial | paid | refunded
            $table->string('payment_method', 24)->default('cod');
            $table->unsignedBigInteger('subtotal');
            $table->unsignedBigInteger('discount_amount')->default(0);
            $table->unsignedBigInteger('delivery_charge')->default(0);
            $table->unsignedBigInteger('total');
            $table->unsignedBigInteger('paid_amount')->default(0);
            $table->string('coupon_code', 40)->nullable();
            // Shipping address snapshot
            $table->string('shipping_name', 120);
            $table->string('shipping_phone', 11)->index();
            $table->string('shipping_address', 500);
            $table->foreignId('district_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('thana_id')->nullable()->constrained()->nullOnDelete();
            $table->string('district_name', 60)->nullable();
            $table->string('thana_name', 80)->nullable();
            $table->foreignId('delivery_zone_id')->nullable()->constrained()->nullOnDelete();
            $table->json('billing_address')->nullable();
            $table->string('customer_email', 190)->nullable();
            $table->text('customer_note')->nullable();
            $table->string('source', 16)->default('web');               // web | landing | admin | phone
            $table->unsignedBigInteger('landing_page_id')->nullable();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('confirmation_attempts')->default(0);
            $table->timestamp('last_contacted_at')->nullable();
            $table->unsignedSmallInteger('risk_score')->nullable();
            $table->json('tracking_context')->nullable();               // fbp, fbc, ttclid, ga client id, ip, ua
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('stock_restored')->default(false);
            $table->timestamp('placed_at')->index();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('shipped_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'placed_at']);
            $table->index(['customer_id', 'placed_at']);
        });

        Schema::table('checkout_sessions', function (Blueprint $table) {
            $table->foreign('order_id')->references('id')->on('orders')->nullOnDelete();
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 200);                                 // snapshot at time of order
            $table->string('variant_title', 160)->nullable();
            $table->string('sku', 64)->nullable();
            $table->unsignedBigInteger('unit_price');
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('discount_amount')->default(0);
            $table->unsignedBigInteger('line_total');
            $table->json('bundle_components')->nullable();               // for fixed bundles
            $table->timestamps();
        });

        Schema::create('order_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('note', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['order_id', 'id']);
        });

        Schema::create('order_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            $table->string('type', 20)->default('note');                 // note | call
            $table->boolean('is_customer_visible')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::table('checkout_sessions', fn (Blueprint $t) => $t->dropForeign(['order_id']));
        foreach ([
            'order_notes', 'order_status_histories', 'order_items', 'orders', 'checkout_sessions',
            'cart_items', 'carts', 'customer_addresses', 'customers', 'thanas', 'districts', 'divisions', 'delivery_zones',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
