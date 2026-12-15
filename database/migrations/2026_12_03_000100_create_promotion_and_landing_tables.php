<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Coupons, dynamic bundle offers (promotions) and landing pages.
 * Money in poisha; percentages in basis points (10% = 1000).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('landing_pages', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200);
            $table->string('slug', 200)->unique();
            $table->string('status', 16)->default('draft');          // draft | active | archived
            $table->json('settings')->nullable();                     // free_delivery, coupon_code, countdown_ends_at, button_text…
            $table->string('seo_title', 160)->nullable();
            $table->string('seo_description', 320)->nullable();
            $table->string('og_image_path')->nullable();
            $table->unsignedInteger('views')->default(0);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamps();
        });

        Schema::create('landing_page_sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('landing_page_id')->constrained()->cascadeOnDelete();
            $table->string('type', 32);
            $table->json('data')->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->boolean('is_visible')->default(true);
            $table->timestamps();

            $table->index(['landing_page_id', 'position']);
        });

        Schema::create('landing_page_products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('landing_page_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('label', 120)->nullable();                // e.g. "Family pack"
            $table->unsignedBigInteger('offer_price')->nullable();   // landing-only price
            $table->unsignedInteger('default_quantity')->default(1);
            $table->boolean('is_preselected')->default(false);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();

            $table->unique(['landing_page_id', 'product_id', 'product_variant_id'], 'landing_product_unique');
        });

        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('description', 255)->nullable();
            $table->string('type', 20);                               // fixed | percent | free_delivery
            $table->unsignedBigInteger('value')->default(0);          // poisha (fixed) or basis points (percent)
            $table->unsignedBigInteger('min_subtotal')->default(0);
            $table->unsignedBigInteger('max_discount')->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->unsignedInteger('usage_limit')->nullable();
            $table->unsignedInteger('per_phone_limit')->nullable();
            $table->unsignedInteger('used_count')->default(0);
            $table->json('product_ids')->nullable();                  // limit to these products
            $table->json('category_ids')->nullable();                 // or these categories
            $table->foreignId('landing_page_id')->nullable()->constrained()->nullOnDelete(); // only on this landing page
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('coupon_redemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coupon_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('phone', 11)->index();
            $table->unsignedBigInteger('discount_amount');
            $table->timestamps();

            $table->unique(['coupon_id', 'order_id']);
        });

        Schema::create('promotions', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('type', 20);                               // combo_price | quantity_tier
            $table->json('rule');                                     // see App\Domain\Promotions\Models\Promotion
            $table->foreignId('landing_page_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('priority')->default(0);
            $table->timestamps();
        });

        Schema::table('cart_items', function (Blueprint $table) {
            $table->foreign('landing_page_id')->references('id')->on('landing_pages')->nullOnDelete();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->json('applied_discounts')->nullable()->after('discount_amount');
            $table->foreign('landing_page_id')->references('id')->on('landing_pages')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropForeign(['landing_page_id']);
            $table->dropColumn('applied_discounts');
        });
        Schema::table('cart_items', fn (Blueprint $t) => $t->dropForeign(['landing_page_id']));
        foreach (['promotions', 'coupon_redemptions', 'coupons', 'landing_page_products', 'landing_page_sections', 'landing_pages'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
