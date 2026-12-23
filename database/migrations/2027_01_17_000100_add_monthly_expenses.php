<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Expenses that come back every month, such as rent: the next month offers to add them again. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->boolean('monthly')->default(false);
            // The expense this one was copied from, so a month never gets it twice.
            $table->foreignId('copied_from')->nullable()->constrained('expenses')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('copied_from');
            $table->dropColumn('monthly');
        });
    }
};
