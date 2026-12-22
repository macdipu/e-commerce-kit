<?php

use App\Domain\Catalog\SizeChartTables;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_details', function (Blueprint $table) {
            $table->json('standard_table')->nullable()->after('unit');          // {columns, rows, note}
            $table->boolean('near_sizes')->default(false)->after('standard_table'); // a "Size chart" button beside the size choice
        });
        Schema::table('product_detail_values', function (Blueprint $table) {
            $table->json('table_value')->nullable()->after('date_value');       // a product's own table
        });

        // Size charts are Table specifications now. The size_charts table and its links stay as they were.
        SizeChartTables::copy();
    }

    public function down(): void
    {
        DB::table('product_details')->where('kind', 'table')->delete();
        Schema::table('product_detail_values', fn (Blueprint $table) => $table->dropColumn('table_value'));
        Schema::table('product_details', fn (Blueprint $table) => $table->dropColumn(['standard_table', 'near_sizes']));
    }
};
