<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The cash drawer of each cashier at the counter (App\Domain\Counter\CashDrawer): opened with the cash already in it,
 * closed with the cash counted, so the difference shows. Every counter sale belongs to the drawer that was open.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('counter_drawers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users');
            $table->boolean('is_open')->nullable()->default(true);      // true, or null once closed: one open drawer per cashier
            $table->timestamp('opened_at');
            $table->unsignedBigInteger('opening_cash');                  // poisha in the drawer when opened
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('expected_cash')->nullable();     // poisha that should be there at closing
            $table->unsignedBigInteger('counted_cash')->nullable();      // poisha the cashier counted
            $table->string('note', 255)->nullable();                     // why the cash differs
            $table->timestamps();

            $table->unique(['user_id', 'is_open']);
            $table->index('opened_at');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('counter_drawer_id')->nullable()->after('source')->constrained('counter_drawers')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('counter_drawer_id');
        });
        Schema::dropIfExists('counter_drawers');
    }
};
