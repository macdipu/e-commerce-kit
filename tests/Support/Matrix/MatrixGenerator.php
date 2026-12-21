<?php

namespace Tests\Support\Matrix;

use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Builds order "combinations" for the pricing matrix: one value per dimension
 * (product, quantity, offer, coupon, area, ...). The same seed always gives the
 * same list, so a failing combination can be run again.
 *
 * The list starts with a pairwise set (every pair of values of any two
 * dimensions appears at least once), then is filled with random combinations
 * that lean towards valid orders, so most of them reach the money checks.
 */
final class MatrixGenerator
{
    /**
     * Dimension => [value => weight used for the random part].
     *
     * @var array<string, array<string, int>>
     */
    public const DIMENSIONS = [
        'product' => ['simple' => 4, 'variable' => 3, 'bundle' => 3, 'out_of_stock' => 1, 'hidden' => 1, 'preorder' => 2],
        'quantity' => ['1' => 4, '2' => 4, '3' => 3, '50' => 2, '0' => 1, '-1' => 1, '51' => 1],
        'offer' => ['none' => 3, 'combo' => 2, 'tier' => 2, 'landing_live' => 2, 'landing_ended' => 1],
        'coupon' => ['none' => 4, 'fixed' => 3, 'percent' => 3, 'free_delivery' => 3, 'expired' => 1, 'used_up' => 1, 'wrong_scope' => 1, 'phone_limit' => 1, 'min_spend' => 1],
        'area' => ['dhaka' => 3, 'outside' => 3, 'foreign_thana' => 2, 'none' => 2],
        'delivery_rule' => ['none' => 3, 'free' => 2, 'fixed' => 2],
        'shop_free' => ['off' => 3, 'below' => 2, 'above' => 2],
        'buyer' => ['new' => 6, 'blocked' => 1],
        'second_line' => ['no' => 1, 'yes' => 1],
        'landing_free_delivery' => ['no' => 1, 'yes' => 1],
    ];

    private Randomizer $random;

    public function __construct(public readonly int $seed)
    {
        $this->random = new Randomizer(new Mt19937($seed));
    }

    /**
     * Pairwise set first, then random combinations, $count in total
     * (the pairwise part alone may be longer than a very small $count).
     *
     * @return list<array<string, string>>
     */
    public function generate(int $count): array
    {
        $list = $this->pairwise();
        while (count($list) < $count) {
            $list[] = $this->randomCombination();
        }

        return array_slice($list, 0, max($count, 1));
    }

    /**
     * Greedy pairwise cover: each round tries a few random candidates and keeps
     * the one that covers the most pairs not seen yet.
     *
     * @return list<array<string, string>>
     */
    public function pairwise(): array
    {
        $dims = array_map(fn (array $values) => array_map('strval', array_keys($values)), self::DIMENSIONS);
        $names = array_keys($dims);

        $uncovered = [];
        foreach ($names as $i => $a) {
            foreach (array_slice($names, $i + 1) as $b) {
                foreach ($dims[$a] as $va) {
                    foreach ($dims[$b] as $vb) {
                        $uncovered[self::pairKey($a, $va, $b, $vb)] = true;
                    }
                }
            }
        }

        $rows = [];
        while ($uncovered !== []) {
            // Seed the candidates with one uncovered pair so every round makes progress.
            $pair = explode('|', (string) array_key_first($uncovered));
            $best = null;
            $bestGain = -1;
            for ($try = 0; $try < 40; $try++) {
                $candidate = [];
                foreach ($dims as $name => $values) {
                    $candidate[$name] = $values[$this->random->getInt(0, count($values) - 1)];
                }
                $candidate[$pair[0]] = $pair[1];
                $candidate[$pair[2]] = $pair[3];

                $gain = 0;
                foreach ($names as $i => $a) {
                    foreach (array_slice($names, $i + 1) as $b) {
                        if (isset($uncovered[self::pairKey($a, $candidate[$a], $b, $candidate[$b])])) {
                            $gain++;
                        }
                    }
                }
                if ($gain > $bestGain) {
                    $best = $candidate;
                    $bestGain = $gain;
                }
            }

            /** @var array<string, string> $best */
            foreach ($names as $i => $a) {
                foreach (array_slice($names, $i + 1) as $b) {
                    unset($uncovered[self::pairKey($a, $best[$a], $b, $best[$b])]);
                }
            }
            $rows[] = $best;
        }

        return $rows;
    }

    /** @return array<string, string> */
    public function randomCombination(): array
    {
        $combination = [];
        foreach (self::DIMENSIONS as $name => $weights) {
            $combination[$name] = $this->weighted($weights);
        }

        return $combination;
    }

    /** @param array<string, int> $weights */
    private function weighted(array $weights): string
    {
        $roll = $this->random->getInt(1, array_sum($weights));
        foreach ($weights as $value => $weight) {
            $roll -= $weight;
            if ($roll <= 0) {
                return (string) $value;
            }
        }

        return (string) array_key_last($weights);
    }

    private static function pairKey(string $a, string $va, string $b, string $vb): string
    {
        return $a.'|'.$va.'|'.$b.'|'.$vb;
    }

    /** One-line text of a combination, for failure messages. */
    public static function describe(array $combination): string
    {
        return implode(', ', array_map(fn ($k, $v) => $k.'='.$v, array_keys($combination), $combination));
    }
}
