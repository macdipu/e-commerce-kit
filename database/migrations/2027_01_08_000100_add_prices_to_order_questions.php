<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Add-ons: a choice of a product question can cost extra ("Extra cheese"), and several can be chosen. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_questions', function (Blueprint $table) {
            $table->json('prices')->nullable();                      // choice => poisha added per unit
            $table->unsignedTinyInteger('max_choices')->nullable();  // kind "multi": at most this many
        });
    }

    public function down(): void
    {
        Schema::table('order_questions', fn (Blueprint $table) => $table->dropColumn(['prices', 'max_choices']));
    }
};
