<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The owner's own questions: once per order (checkout) or on a product ("Name to print").
        Schema::create('order_questions', function (Blueprint $table) {
            $table->id();
            $table->string('place', 10);                        // order | product
            $table->string('label', 120);
            $table->string('help', 200)->nullable();
            $table->string('kind', 10);                         // text | long | choice | yesno | date
            $table->json('choices')->nullable();
            $table->boolean('is_required')->default(false);
            $table->boolean('is_active')->default(true);
            $table->boolean('for_all')->default(true);          // product questions: every product, or only the lists below
            $table->json('category_ids')->nullable();
            $table->json('product_ids')->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        // Answers are copied with the question text, so changing a question never changes an old order.
        Schema::table('orders', fn (Blueprint $table) => $table->json('answers')->nullable()->after('customer_note'));
        Schema::table('order_items', fn (Blueprint $table) => $table->json('answers')->nullable()->after('bundle_components'));

        // The same product with another answer (another name to print) is its own cart line.
        Schema::table('cart_items', function (Blueprint $table) {
            $table->json('answers')->nullable()->after('quantity');
            $table->char('answers_key', 40)->default('')->after('answers');
            $table->unique(['cart_id', 'product_id', 'product_variant_id', 'answers_key'], 'cart_line_answers_unique');
        });
        Schema::table('cart_items', fn (Blueprint $table) => $table->dropUnique('cart_line_unique'));
    }

    public function down(): void
    {
        // Lines that differ only by their answers cannot exist in the old table.
        DB::table('cart_items')->where('answers_key', '!=', '')->delete();
        Schema::table('cart_items', fn (Blueprint $table) => $table->unique(['cart_id', 'product_id', 'product_variant_id'], 'cart_line_unique'));
        Schema::table('cart_items', function (Blueprint $table) {
            $table->dropUnique('cart_line_answers_unique');
            $table->dropColumn(['answers', 'answers_key']);
        });
        Schema::table('order_items', fn (Blueprint $table) => $table->dropColumn('answers'));
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('answers'));
        Schema::dropIfExists('order_questions');
    }
};
