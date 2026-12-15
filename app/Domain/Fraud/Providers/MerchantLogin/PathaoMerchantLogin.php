<?php

namespace App\Domain\Fraud\Providers\MerchantLogin;

use App\Domain\Fraud\CourierRecord;
use Illuminate\Http\Client\Response;

/**
 * Pathao merchant panel: sign in with the merchant's email + password, then the "customer success"
 * check that the panel shows when creating a parcel. Some merchant accounts get the parcel counts,
 * others only a rating (excellent / good / regular / new / fraud customer). Counts are shown when the
 * account gets them; otherwise the record says "count not available" and keeps the rating.
 */
class PathaoMerchantLogin extends MerchantLoginProvider
{
    private const SITE = 'https://merchant.pathao.com';

    public function key(): string
    {
        return 'pathao';
    }

    public function name(): string
    {
        return 'Pathao';
    }

    public function loginLabel(): string
    {
        return 'email';
    }

    protected function signIn(): array
    {
        $response = $this->http(self::SITE)->post(self::SITE.'/api/v1/login', ['username' => $this->login, 'password' => $this->password]);
        $token = trim((string) $response->json('access_token'));
        if (! $response->successful() || $token === '') {
            $this->failedSignIn($response);
        }

        return ['token' => $token];
    }

    protected function request(array $session, string $phone): Response
    {
        return $this->http(self::SITE)->withToken((string) $session['token'])
            ->post(self::SITE.'/api/v1/user/success', ['phone' => $phone]);
    }

    protected function parse(Response $response): CourierRecord
    {
        $data = $response->json('data');
        if (! $response->successful() || ! is_array($data)) {
            $this->unexpected();
        }
        $customer = is_array($data['customer'] ?? null) ? $data['customer'] : [];
        $rating = $data['customer_rating'] ?? ($customer['rating'] ?? null);
        $rating = is_string($rating) ? strtolower($rating) : null;
        [$label, $level] = match ($rating) {
            'excellent_customer' => ['Excellent customer', 'good'],
            'good_customer' => ['Good customer', 'good'],
            'regular_customer' => ['Regular customer', 'ok'],
            'new_customer' => ['New customer', null],
            'fraud_customer' => ['Marked as fraud', 'bad'],
            null => [null, null],
            default => [ucfirst(str_replace('_', ' ', $rating)), null],
        };
        $total = self::firstInt(['total_delivery', 'total_deliveries', 'total', 'total_parcel', 'total_order'], $customer, $data);
        $delivered = self::firstInt(['successful_delivery', 'successful_deliveries', 'success', 'delivered', 'total_delivered'], $customer, $data);

        if (self::countsHidden($total, $delivered, $rating, $data['show_count'] ?? null)) {
            return new CourierRecord(null, null, null, null, null, ['rating' => $rating, 'counts' => 'hidden'], $label, $level);
        }

        return CourierRecord::fromCounts((int) $total, (int) $delivered, null, $label, $level, ['rating' => $rating, 'counts' => 'shown']);
    }

    /**
     * Pathao shows parcel counts to some merchant accounts and only a rating to others. Open-source
     * checkers read data.customer.total_delivery / successful_delivery and turn anything missing into
     * 0, which makes a hidden record look like "no parcels". Here the counts count as hidden when:
     *  - either number is missing or not a number, or
     *  - both are 0 while Pathao says the panel hides counts (show_count false) or rates the customer
     *    from past parcels (excellent / good / regular / fraud): a rating like that cannot come from 0 parcels.
     * Real numbers are always shown, even with show_count false, so an account that gets them sees them.
     */
    private static function countsHidden(?int $total, ?int $delivered, ?string $rating, mixed $showCount): bool
    {
        if ($total === null || $delivered === null) {
            return true;
        }
        if ($total > 0 || $delivered > 0) {
            return false;
        }

        return $showCount === false || in_array($rating, ['excellent_customer', 'good_customer', 'regular_customer', 'fraud_customer'], true);
    }
}
