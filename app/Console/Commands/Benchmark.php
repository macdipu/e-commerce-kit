<?php

namespace App\Console\Commands;

use App\Domain\Catalog\Models\Product;
use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Measures the main storefront pages inside PHP: time, database queries and
 * peak memory per request (median of several runs). Run it on your server
 * after `php artisan optimize` to see what one request costs.
 * For many visitors at once, use scripts/loadtest.sh (docs/PERFORMANCE.md).
 */
class Benchmark extends Command
{
    protected $signature = 'hellosquare:benchmark {--runs=7 : Requests per page} {--path=* : Extra paths to measure}';

    protected $description = 'Measure time, queries and memory of the main storefront pages';

    public function handle(Kernel $kernel): int
    {
        $product = Product::query()->visible()->orderByDesc('sold_count')->value('slug');
        $paths = array_merge(
            ['/', '/shop', '/search?q=honey', '/cart', '/checkout', '/track-order', '/sitemap.xml', '/feeds/products.xml'],
            $product ? ['/products/'.$product] : [],
            (array) $this->option('path'),
        );
        $runs = max(1, (int) $this->option('runs'));

        $rows = [];
        foreach ($paths as $path) {
            $times = $queries = [];
            $status = 0;
            $peak = 0;
            for ($i = 0; $i < $runs; $i++) {
                $count = 0;
                DB::listen(function () use (&$count) {
                    $count++;
                });
                memory_reset_peak_usage();
                $start = hrtime(true);
                $response = $kernel->handle($request = Request::create($path, 'GET', server: ['REMOTE_ADDR' => '127.0.0.'.($i + 10)]));
                $times[] = (hrtime(true) - $start) / 1e6;
                $kernel->terminate($request, $response);
                $queries[] = $count;
                $status = $response->getStatusCode();
                $peak = max($peak, memory_get_peak_usage(true));
                DB::flushQueryLog();
                app('events')->forget('Illuminate\Database\Events\QueryExecuted');
            }
            sort($times);
            sort($queries);
            $rows[] = [$path, $status, number_format($times[intdiv(count($times), 2)], 1).' ms', $queries[intdiv(count($queries), 2)], round($peak / 1048576, 1).' MB'];
        }

        $this->table(['Page', 'Status', 'Median time', 'Queries', 'Peak memory'], $rows);
        $this->line('First run of each page warms caches; the median ignores it. Measure on your server after `php artisan optimize`.');

        return self::SUCCESS;
    }
}
