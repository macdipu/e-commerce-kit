<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Tables with a QR code, times customers can choose, and "sold out today". */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dining_tables', function (Blueprint $table) {
            $table->id();
            $table->string('name', 40)->unique();
            $table->string('token', 32)->unique(); // in the QR code
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('time_slots', function (Blueprint $table) {
            $table->id();
            $table->json('days'); // 0 = Sunday … 6 = Saturday
            $table->string('starts', 5); // 16:00
            $table->string('ends', 5);
            $table->string('for', 12)->default('both'); // delivery | pickup | both
            $table->unsignedSmallInteger('max_orders')->nullable(); // null = no limit
            $table->timestamps();
        });
        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('dining_table_id')->nullable()->after('handover')->constrained('dining_tables')->nullOnDelete();
            $table->string('table_name', 40)->nullable()->after('dining_table_id'); // as it was called that day
            $table->foreignId('time_slot_id')->nullable()->after('table_name')->constrained('time_slots')->nullOnDelete();
            $table->dateTime('wanted_from')->nullable()->after('time_slot_id')->index();
            $table->dateTime('wanted_until')->nullable()->after('wanted_from');
        });
        Schema::table('products', fn (Blueprint $table) => $table->dateTime('sold_out_until')->nullable()->after('track_stock'));
    }

    public function down(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('sold_out_until'));
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('time_slot_id');
            $table->dropConstrainedForeignId('dining_table_id');
            $table->dropColumn(['table_name', 'wanted_from', 'wanted_until']);
        });
        Schema::dropIfExists('time_slots');
        Schema::dropIfExists('dining_tables');
    }
};
