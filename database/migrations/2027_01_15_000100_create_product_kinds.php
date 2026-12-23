<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Products sent online (App\Domain\Digital), bookings (App\Domain\Bookings) and an age limit. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('kind', 12)->default('goods');          // goods | online | booking
            $table->text('online_text')->nullable();               // shown once paid: a link, a code, instructions
            $table->string('booking_at', 10)->default('shop');     // shop | customer (then it needs an address)
            $table->unsignedSmallInteger('booking_days')->default(30);  // how far ahead
            $table->unsignedSmallInteger('booking_notice')->default(2); // hours
            $table->unsignedTinyInteger('min_age')->nullable();
        });
        Schema::create('product_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('name', 160);
            $table->string('path');  // private disk
            $table->unsignedBigInteger('size');
            $table->timestamps();
        });
        Schema::create('booking_times', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->json('days');
            $table->string('starts', 5);
            $table->string('ends', 5);
            $table->unsignedInteger('places')->default(1);
            $table->timestamps();
        });
        Schema::table('order_items', function (Blueprint $table) {
            $table->foreignId('booking_time_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('booked_from')->nullable()->index();
            $table->dateTime('booked_until')->nullable();
        });
        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedTinyInteger('min_age')->nullable(); // the customer said they are at least this old
        });
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('min_age'));
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('booking_time_id');
            $table->dropColumn(['booked_from', 'booked_until']);
        });
        Schema::dropIfExists('booking_times');
        Schema::dropIfExists('product_files');
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn(['kind', 'online_text', 'booking_at', 'booking_days', 'booking_notice', 'min_age']));
    }
};
