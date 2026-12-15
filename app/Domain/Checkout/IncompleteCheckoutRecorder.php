<?php

namespace App\Domain\Checkout;

use App\Domain\Cart\CartLine;
use App\Domain\Checkout\Models\CheckoutSession;
use App\Domain\OrderSync\OrderSync;
use App\Domain\Support\Phone;
use App\Domain\Tracking\Tracking;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Saves an "incomplete checkout" as soon as a valid phone number is typed,
 * so staff can follow up if the customer leaves. One record per cart+phone,
 * refreshed while the customer keeps typing. Never treated as an order.
 */
class IncompleteCheckoutRecorder
{
    /**
     * @param  Collection<int, CartLine>  $lines
     * @param  array<string, mixed>  $fields  name, address, district_id, thana_id
     * @param  array<string, string>  $utm
     */
    public function record(string $phone, Collection $lines, ?string $cartToken, array $fields = [], array $utm = []): ?CheckoutSession
    {
        $phone = Phone::normalize($phone);
        if (! $phone || $lines->isEmpty()) {
            return null;
        }

        $session = CheckoutSession::query()
            ->where('phone', $phone)
            ->where('status', 'started')
            ->when($cartToken, fn ($q) => $q->where('cart_token', $cartToken))
            ->where('updated_at', '>=', now()->subDay())
            ->latest('id')->first() ?? new CheckoutSession;

        $session->forceFill([
            'uuid' => $session->uuid ?? (string) Str::uuid(),
            'cart_token' => $cartToken,
            'phone' => $phone,
            'name' => Str::limit(trim((string) ($fields['name'] ?? '')), 120, '') ?: $session->name,
            'address' => Str::limit(trim((string) ($fields['address'] ?? '')), 500, '') ?: $session->address,
            'district_id' => $fields['district_id'] ?? $session->district_id,
            'thana_id' => $fields['thana_id'] ?? $session->thana_id,
            'items' => $lines->map(fn (CartLine $l) => [
                'product_id' => $l->product->id,
                'variant_id' => $l->variant?->id,
                'name' => $l->name(),
                'variant' => $l->variantTitle(),
                'quantity' => $l->quantity,
                'unit_price' => $l->unitPrice,
            ])->values()->all(),
            'subtotal' => (int) $lines->sum(fn (CartLine $l) => $l->total()),
            'status' => 'started',
            'ip' => request()->ip(),
            'user_agent' => Str::limit((string) request()->userAgent(), 250, ''),
            'utm' => $utm ?: $session->utm,
        ])->save();

        // This shopper's browser: their next events (InitiateCheckout, Purchase…) match them for ads.
        Tracking::remember(['phone' => $phone, 'name' => $session->name, 'district_id' => $session->district_id, 'thana_id' => $session->thana_id]);

        // Also sent to the order management system (EcomDrive), if connected.
        app(OrderSync::class)->queueCheckout($session);

        return $session;
    }
}
