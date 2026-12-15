<?php

namespace App\Domain\Fraud\Providers;

use App\Domain\Fraud\Contracts\CourierHistoryProvider;
use App\Domain\Fraud\CourierRecord;
use App\Domain\Fraud\ProviderUnavailable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Steadfast's official fraud score API (docs/research/couriers.md §2):
 *   GET https://portal.packzy.com/api/v1/fraud_check/score/{phone}
 *   headers Api-Key, Secret-Key (same credentials as booking)
 * The response's counts may be null; ratios are preferred. Lookups have a
 * small quota (HTTP 429 when exhausted) — results are cached by the caller.
 * The legacy /fraud_check/{phone} endpoint returns zeros since 2026-09-27 and must not be used.
 */
class SteadfastFraudCheck implements CourierHistoryProvider
{
    private const BASE = 'https://portal.packzy.com/api/v1';

    public function __construct(private readonly ?string $apiKey, private readonly ?string $secretKey) {}

    public function key(): string
    {
        return 'steadfast';
    }

    public function isConfigured(): bool
    {
        return filled($this->apiKey) && filled($this->secretKey);
    }

    public function lookup(string $phone): CourierRecord
    {
        if (! $this->isConfigured()) {
            throw new ProviderUnavailable('Steadfast API keys are not set.');
        }

        try {
            $response = Http::withHeaders(['Api-Key' => $this->apiKey, 'Secret-Key' => $this->secretKey])
                ->acceptJson()->timeout(8)->connectTimeout(4)
                ->get(self::BASE.'/fraud_check/score/'.$phone);
        } catch (ConnectionException $e) {
            throw ProviderUnavailable::unreachable('Steadfast', $e);
        }

        if ($response->status() === 429) {
            throw new ProviderUnavailable('Steadfast fraud-check quota reached.', quotaExceeded: true);
        }
        if (! $response->successful()) {
            throw new ProviderUnavailable('Steadfast returned HTTP '.$response->status().'.');
        }

        $d = (array) $response->json();
        $delivered = isset($d['delivered_count']) ? (int) $d['delivered_count'] : null;
        $cancelled = isset($d['cancelled_count']) ? (int) $d['cancelled_count'] : null;
        $total = $delivered !== null && $cancelled !== null ? $delivered + $cancelled : null;
        $ratio = isset($d['delivery_ratio']) && is_numeric($d['delivery_ratio'])
            ? (int) round(((float) $d['delivery_ratio'] > 1 ? (float) $d['delivery_ratio'] / 100 : (float) $d['delivery_ratio']) * 10000)
            : ($total ? (int) round($delivered * 10000 / $total) : null);

        return new CourierRecord(
            total: $total,
            delivered: $delivered,
            cancelled: $cancelled,
            successRatioBp: $ratio !== null ? max(0, min(10000, $ratio)) : null,
            fraudReports: isset($d['total_reports']) ? (int) $d['total_reports'] : null,
            raw: array_intersect_key($d, array_flip(['score', 'level', 'delivery_ratio', 'cancellation_ratio', 'return_ratio', 'volume_band', 'delivered_count', 'cancelled_count', 'total_reports', 'scoring_disabled'])),
        );
    }
}
