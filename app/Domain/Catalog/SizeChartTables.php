<?php

namespace App\Domain\Catalog;

use App\Domain\Catalog\Models\ProductDetail;
use App\Domain\Support\Slugger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Size charts became Table specifications (2026-12-23). Copies every chart into one, once:
 * the categories that used a chart ask for its table; a product that had its own chart keeps it as
 * its own table. The old size_charts table is left as it was, so nothing is lost.
 */
class SizeChartTables
{
    /** @return int how many charts were copied */
    public static function copy(): int
    {
        if (! Schema::hasTable('size_charts')) {
            return 0;
        }
        $copied = 0;
        $position = (int) DB::table('product_details')->max('position');
        $names = DB::table('product_details')->pluck('name')->map(fn ($n) => mb_strtolower($n))->all();

        foreach (DB::table('size_charts')->orderBy('id')->get() as $chart) {
            $table = ['columns' => (array) json_decode($chart->columns, true), 'rows' => (array) json_decode($chart->rows, true), 'note' => $chart->note];
            $categories = DB::table('categories')->where('size_chart_id', $chart->id)->pluck('id')->all();
            $products = DB::table('products')->where('size_chart_id', $chart->id)->pluck('id')->all();

            $name = $chart->name;
            if (in_array(mb_strtolower($name), $names, true)) {
                $name = mb_substr($chart->name, 0, 45).' (size chart)';
            }
            $names[] = mb_strtolower($name);

            // Without categories a standard table would show on every product: keep only the sizes then (no
            // measurements), so it shows nowhere by itself. Products that used it get their own copy below.
            $standard = $categories === [] ? ['rows' => array_map(fn ($row) => array_replace(array_fill(0, count($table['columns']), ''), [0 => $row[0] ?? '']), $table['rows'])] + $table : $table;

            $id = DB::table('product_details')->insertGetId([
                'name' => $name, 'slug' => Slugger::unique(ProductDetail::class, $name), 'kind' => 'table', 'multiple' => false,
                'is_filter' => false, 'required' => false, 'near_sizes' => true, 'standard_table' => json_encode($standard, JSON_UNESCAPED_UNICODE),
                'position' => ++$position, 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('category_product_detail')->insert(array_map(fn ($c) => ['category_id' => $c, 'product_detail_id' => $id], $categories));
            DB::table('product_detail_values')->insert(array_map(fn ($p) => [
                'product_id' => $p, 'product_detail_id' => $id, 'table_value' => json_encode($table, JSON_UNESCAPED_UNICODE), 'created_at' => now(), 'updated_at' => now(),
            ], $products));
            $copied++;
        }

        return $copied;
    }
}
