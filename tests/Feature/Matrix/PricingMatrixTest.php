<?php

use Database\Seeders\LocationSeeder;
use Tests\Support\Matrix\MatrixGenerator;
use Tests\Support\Matrix\MatrixRunner;

/*
| Pricing matrix: a fixed, seeded sample of order combinations (product type, quantity,
| offer, coupon, area, product delivery rule, shop free-delivery limit, buyer) placed with
| the real PlaceOrder and checked against PricingEngine::quote and the money, delivery,
| coupon and stock rules. Many more random combinations: php artisan hellosquare:matrix
*/

const MATRIX_SEED = 20261221;
const MATRIX_SAMPLE = 300;
const MATRIX_CHUNK = 50;

beforeEach(function () {
    $this->seed(LocationSeeder::class);
    MatrixRunner::isolate();
});

it('keeps every pricing rule for combinations :dataset', function (int $from) {
    $all = (new MatrixGenerator(MATRIX_SEED))->generate(MATRIX_SAMPLE);
    $runner = new MatrixRunner(MATRIX_SEED + $from);

    foreach (array_slice($all, $from, MATRIX_CHUNK) as $combination) {
        $runner->check($combination);
    }

    // Both outcomes are exercised in every chunk.
    expect($runner->placed + $runner->refused)->toBe(MATRIX_CHUNK)
        ->and($runner->placed)->toBeGreaterThan(0)
        ->and($runner->refused)->toBeGreaterThan(0);

})->with(array_combine(
    array_map(fn (int $i) => ($i + 1).'-'.($i + MATRIX_CHUNK), range(0, MATRIX_SAMPLE - 1, MATRIX_CHUNK)),
    array_map(fn (int $i) => [$i], range(0, MATRIX_SAMPLE - 1, MATRIX_CHUNK)),
));

it('starts with a pairwise set that covers every pair of values', function () {
    $rows = (new MatrixGenerator(MATRIX_SEED))->pairwise();
    $names = array_keys(MatrixGenerator::DIMENSIONS);

    foreach ($names as $i => $a) {
        foreach (array_slice($names, $i + 1) as $b) {
            foreach (array_keys(MatrixGenerator::DIMENSIONS[$a]) as $va) {
                foreach (array_keys(MatrixGenerator::DIMENSIONS[$b]) as $vb) {
                    $hit = array_filter($rows, fn ($r) => $r[$a] === (string) $va && $r[$b] === (string) $vb);
                    expect($hit)->not->toBeEmpty("{$a}={$va} with {$b}={$vb} is never combined");
                }
            }
        }
    }
    expect(count($rows))->toBeLessThan(MATRIX_SAMPLE);
});

it('gives the same combinations for the same seed', function () {
    expect((new MatrixGenerator(7))->generate(120))->toBe((new MatrixGenerator(7))->generate(120))
        ->and((new MatrixGenerator(7))->generate(120))->not->toBe((new MatrixGenerator(8))->generate(120));
});
