<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * - product_questions: signed-in shoppers ask about a product; the shop answers.
 * - wishlist_items: the wishlist of signed-in shoppers (guests keep theirs in the browser only).
 * - product_alerts: "tell me when it is back" and pre-order waitlist sign-ups (SMS once when ready).
 * - products.preorder_*: pre-order waitlist or pre-order with an advance payment.
 * - orders.is_preorder / advance_percent: what the pre-order asked for, worked out on the server.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->text('question');
            $table->text('answer')->nullable();
            $table->foreignId('answered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('answered_at')->nullable();
            $table->boolean('is_hidden')->default(false);
            $table->timestamps();
            $table->index(['product_id', 'is_hidden', 'answered_at']);
        });

        Schema::create('wishlist_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['customer_id', 'product_id']);
        });

        Schema::create('product_alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('landing_page_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 20);                 // back_in_stock | preorder_waitlist
            $table->string('name', 120)->nullable();
            $table->string('phone', 20);
            $table->timestamp('notified_at')->nullable();
            $table->timestamps();
            $table->index(['product_id', 'notified_at']);
            $table->index(['phone', 'product_id']);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->string('preorder_mode', 20)->default('off')->after('allow_backorder'); // off | waitlist | preorder
            $table->unsignedTinyInteger('preorder_advance_percent')->default(50)->after('preorder_mode');
            $table->string('preorder_note', 190)->nullable()->after('preorder_advance_percent');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->boolean('is_preorder')->default(false)->after('risk_decision');
            $table->unsignedTinyInteger('advance_percent')->nullable()->after('is_preorder');
        });
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn(['is_preorder', 'advance_percent']));
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn(['preorder_mode', 'preorder_advance_percent', 'preorder_note']));
        Schema::dropIfExists('product_alerts');
        Schema::dropIfExists('wishlist_items');
        Schema::dropIfExists('product_questions');
    }
};
