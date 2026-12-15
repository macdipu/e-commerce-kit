<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reviews and product questions the shop copies in from outside the website (Facebook, WhatsApp,
 * a phone call...). `source` stays empty for ones written on the website and is shown to shoppers
 * ("via Facebook") for the rest. `added_by` records which staff member typed it in.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reviews', function (Blueprint $table) {
            $table->string('source', 20)->nullable()->after('ip');            // App\Domain\Reviews\Enums\FeedbackSource
            $table->string('source_link', 500)->nullable()->after('source');  // link to the original post or comment
            $table->json('screenshot')->nullable()->after('images');          // {thumb, large} of the original review
            $table->string('avatar_path')->nullable()->after('name');        // the customer's profile photo
            $table->foreignId('added_by')->nullable()->after('source_link')->constrained('users')->nullOnDelete();
        });

        Schema::table('product_questions', function (Blueprint $table) {
            $table->unsignedBigInteger('customer_id')->nullable()->change();  // empty for questions asked outside the website
            $table->string('asker_name', 80)->nullable()->after('customer_id');
            $table->string('source', 20)->nullable()->after('is_hidden');
            $table->foreignId('added_by')->nullable()->after('source')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('product_questions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('added_by');
            $table->dropColumn(['asker_name', 'source']);
        });
        Schema::table('reviews', function (Blueprint $table) {
            $table->dropConstrainedForeignId('added_by');
            $table->dropColumn(['source', 'source_link', 'screenshot', 'avatar_path']);
        });
    }
};
