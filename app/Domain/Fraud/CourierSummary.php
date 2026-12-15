<?php

namespace App\Domain\Fraud;

use App\Domain\Fraud\Models\CourierHistory;

/**
 * A short courier summary per phone for lists (the orders page), built only from SAVED courier
 * answers (checkout and Courier check save them for some days). It never asks a courier, so a
 * list of 25 orders uses no courier checks.
 */
class CourierSummary
{
    /**
     * @param  list<string>  $phones  normalised 01XXXXXXXXX numbers
     * @return array<string, array{percent: int|null, delivered: int, total: int, name: string|null, pathao: string|null, pathaoLevel: string|null, pathaoCount: string|null, steadfast: string|null, reports: int}>
     */
    public static function forPhones(array $phones): array
    {
        $phones = array_values(array_unique(array_filter($phones)));
        if ($phones === []) {
            return [];
        }

        $rows = CourierHistory::query()
            ->whereIn('phone', $phones)
            ->where('fetched_at', '>=', now()->subDays(CourierHistoryService::cacheDays()))
            ->whereIn('provider', array_keys(CourierHistoryService::NAMES))
            ->orderByDesc('fetched_at')
            ->get();

        $out = [];
        foreach ($rows->groupBy('phone') as $phone => $records) {
            $s = ['percent' => null, 'delivered' => 0, 'total' => 0, 'name' => null, 'pathao' => null, 'pathaoLevel' => null, 'pathaoCount' => null, 'steadfast' => null, 'reports' => 0];
            foreach ($records->unique('provider') as $r) {
                $raw = (array) $r->raw;
                if ($r->total !== null && $r->delivered !== null) {
                    $s['total'] += $r->total;
                    $s['delivered'] += $r->delivered;
                }
                $s['reports'] += (int) $r->fraud_reports;
                match ($r->provider) {
                    'carrybee' => $s['name'] = is_string($raw['customer_name'] ?? null) && $raw['customer_name'] !== '' ? $raw['customer_name'] : null,
                    'pathao' => [$s['pathao'], $s['pathaoLevel'], $s['pathaoCount']] = [
                        isset($raw['_label']) ? (string) $raw['_label'] : null,
                        isset($raw['_level']) ? (string) $raw['_level'] : null,
                        // Some Pathao accounts get counts, some only a rating: null = count not available.
                        $r->total === null ? null : ($r->total === 0 ? 'no parcels' : "{$r->delivered}/{$r->total}"),
                    ],
                    'steadfast' => $s['steadfast'] = $r->total === null ? null : ($r->total === 0 ? 'no parcels' : "{$r->delivered}/{$r->total}"),
                    default => null,
                };
            }
            $s['percent'] = $s['total'] > 0 ? (int) floor($s['delivered'] * 100 / $s['total']) : null;
            $out[(string) $phone] = $s;
        }

        return $out;
    }
}
