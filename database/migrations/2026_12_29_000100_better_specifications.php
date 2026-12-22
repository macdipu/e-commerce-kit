<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_details', function (Blueprint $table) {
            // Lists made before this allowed several answers, so they keep doing so; the admin starts new ones at one.
            $table->boolean('multiple')->default(true)->after('unit');
            $table->boolean('required')->default(false)->after('is_filter');
            $table->string('hint', 120)->nullable()->after('required');      // shown to staff under the box
            $table->string('group', 40)->nullable()->after('hint');          // heading on the product page
        });

        Schema::table('product_detail_values', function (Blueprint $table) {
            $table->date('date_value')->nullable()->after('text_value');
        });
    }

    public function down(): void
    {
        Schema::table('product_detail_values', fn (Blueprint $table) => $table->dropColumn('date_value'));
        Schema::table('product_details', fn (Blueprint $table) => $table->dropColumn(['multiple', 'required', 'hint', 'group']));
    }
};
