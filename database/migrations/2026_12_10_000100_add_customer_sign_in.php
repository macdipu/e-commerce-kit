<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Customer accounts: password sign-in (column already exists), Google sign-in and "keep me signed in".
 * A Google account may not have a mobile number yet, so phone becomes optional (still unique).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->string('phone', 11)->nullable()->change();
            $table->string('google_id', 64)->nullable()->unique()->after('password');
            $table->rememberToken()->after('google_id');
            $table->index('email');
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropIndex(['email']);
            $table->dropUnique(['google_id']);
            $table->dropColumn(['google_id', 'remember_token']);
        });
    }
};
