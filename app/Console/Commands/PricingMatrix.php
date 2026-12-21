<?php

namespace App\Console\Commands;

use App\Domain\Settings\AppMode;
use App\Domain\Shipping\Models\District;
use Database\Seeders\LocationSeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Tests\Support\Matrix\MatrixGenerator;
use Tests\Support\Matrix\MatrixRunner;
use Tests\Support\Matrix\RuleViolation;
use Throwable;

/**
 * Developer check: places many generated orders (product, quantity, offer, coupon, area,
 * delivery rule, shop free-delivery limit, buyer) with the real checkout code and checks
 * the pricing, delivery, coupon and stock rules on each one. Everything runs inside
 * transactions that are rolled back. Test databases only (name ends in _test or _e2e).
 * The generator lives in tests/Support/Matrix, so this needs a development install.
 */
#[Signature('hellosquare:matrix {--count=5000 : How many combinations to run} {--seed= : Seed to repeat an earlier run}')]
#[Description('Run generated order combinations against the pricing, delivery, coupon and stock rules (test databases only).')]
class PricingMatrix extends Command
{
    public function handle(): int
    {
        $connection = (string) config('database.default');
        $database = (string) config("database.connections.{$connection}.database");
        $allowedMode = app()->environment('testing') || AppMode::isDemo();
        if (! $allowedMode || ! preg_match('/_(test|e2e)$/', $database)) {
            $this->components->error('Refused: run this only in the testing environment or demo mode, on a database whose name ends in _test or _e2e (now: '.($database ?: 'none').').');

            return self::FAILURE;
        }
        if (! class_exists(MatrixRunner::class)) {
            $this->components->error('The test helpers are not installed (run composer install with dev packages).');

            return self::FAILURE;
        }

        $count = max(1, (int) $this->option('count'));
        $seed = $this->option('seed') !== null && $this->option('seed') !== '' ? (int) $this->option('seed') : random_int(1, 999_999_999);
        $this->components->info("Pricing matrix: {$count} combinations, seed {$seed}.");

        $started = microtime(true);
        MatrixRunner::isolate();
        DB::beginTransaction();
        try {
            if (! District::query()->exists()) {
                $this->call('db:seed', ['--class' => LocationSeeder::class, '--force' => true]);
            }
            $combinations = (new MatrixGenerator($seed))->generate($count);
            $runner = new MatrixRunner($seed);
            $bar = $this->output->createProgressBar(count($combinations));
            $bar->start();

            foreach ($combinations as $index => $combination) {
                try {
                    $runner->check($combination);
                } catch (RuleViolation $e) {
                    $bar->clear();
                    $this->newLine();
                    $this->components->error('Rule broken: '.$e->rule);
                    $this->line('  Seed:        '.$seed.'  (repeat with --seed='.$seed.' --count='.($index + 1).')');
                    $this->line('  Combination: #'.($index + 1).' '.MatrixGenerator::describe($combination));
                    $this->line('  Detail:      '.$e->getMessage());

                    return self::FAILURE;
                } catch (Throwable $e) {
                    $bar->clear();
                    $this->newLine();
                    $this->components->error('Combination #'.($index + 1).' crashed: '.get_class($e).': '.$e->getMessage());
                    $this->line('  Seed:        '.$seed);
                    $this->line('  Combination: '.MatrixGenerator::describe($combination));

                    return self::FAILURE;
                }
                $bar->advance();
            }
            $bar->finish();
            $this->newLine(2);
            $this->components->info(sprintf('All rules held: %d combinations (%d orders placed, %d correctly refused) in %.1f s, seed %d.',
                count($combinations), $runner->placed, $runner->refused, microtime(true) - $started, $seed));

            return self::SUCCESS;
        } finally {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            settings()->flush();
        }
    }
}
