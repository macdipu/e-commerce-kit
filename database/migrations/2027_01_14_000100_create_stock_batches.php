<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Goods with an expiry date (App\Domain\Expiry\ExpiryDates). They describe the stock; they do not change it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->restrictOnDelete(); // empty = main branch
            $table->foreignId('purchase_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('expires_on');
            $table->string('batch_number', 60)->nullable();
            $table->unsignedInteger('units'); // left the last time goods were added; see ExpiryDates::left()
            $table->timestamps();

            $table->index(['product_id', 'expires_on']);
            $table->index(['units', 'expires_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_batches');
    }
};
