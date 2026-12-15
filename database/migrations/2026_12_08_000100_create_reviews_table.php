<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();   // the delivered order that proves the purchase
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 80);
            $table->string('phone', 20)->nullable();             // normalised 01XXXXXXXXX, never shown publicly
            $table->unsignedTinyInteger('rating');                // 1–5
            $table->text('body');
            $table->json('images')->nullable();                   // list of {thumb, large} paths
            $table->string('status', 12)->default('pending');     // pending | approved | rejected
            $table->boolean('is_verified')->default(false);       // bought and received this product
            $table->boolean('is_demo')->default(false);           // sample review: never shown in production
            $table->text('reply')->nullable();                    // public answer from the shop
            $table->foreignId('moderated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('moderated_at')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamps();

            $table->index(['product_id', 'status', 'created_at']);
            $table->index(['status', 'created_at']);
            $table->index('phone');
        });

        Schema::table('products', function (Blueprint $table) {
            // Cached from approved reviews (ReviewService::refreshRating). Average ×100, e.g. 450 = 4.5 stars.
            $table->unsignedSmallInteger('rating_avg')->default(0)->after('sold_count');
            $table->unsignedInteger('review_count')->default(0)->after('rating_avg');
        });
    }

    public function down(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn(['rating_avg', 'review_count']));
        Schema::dropIfExists('reviews');
    }
};
