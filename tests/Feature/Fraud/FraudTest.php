<?php

use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Models\CheckoutSession;
use App\Domain\Customers\Models\Customer;
use App\Domain\Fraud\CourierHistoryService;
use App\Domain\Fraud\Models\BlocklistEntry;
use App\Domain\Fraud\Models\CourierHistory;
use App\Domain\Fraud\Models\OtpCode;
use App\Domain\Fraud\OtpException;
use App\Domain\Fraud\OtpService;
use App\Domain\Fraud\Providers\SteadfastFraudCheck;
use App\Domain\Fraud\RiskDecision;
use App\Domain\Fraud\RiskEngine;
use App\Domain\Fraud\RiskResult;
use App\Domain\Messaging\Models\SmsMessage;
use App\Domain\Messaging\SmsService;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Shipping\Models\District;
use App\Livewire\Storefront\Checkout;
use App\Livewire\Storefront\ProductPurchase;
use Database\Seeders\LocationSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(LocationSeeder::class);
});

function assess(string $phone, int $subtotal = 50000): RiskResult
{
    return app(RiskEngine::class)->assess($phone, $subtotal, '198.51.100.7');
}

it('allows a new customer and never rejects when courier data is missing', function () {
    // Demo mock courier: last digit 0 = courier API down.
    $r = assess('01712345670');

    expect($r->decision)->toBe(RiskDecision::Allow)
        ->and($r->score)->toBe(25)
        ->and(implode(' ', $r->reasons))->toContain('fallback');
});

it('asks for an SMS code when the courier record is poor', function () {
    $r = assess('01712345671'); // mock: 40% delivered

    expect($r->score)->toBe(50)->and($r->decision)->toBe(RiskDecision::Otp); // 35 poor + 15 reports
});

it('rewards customers with a good record', function () {
    expect(assess('01712345675')->decision)->toBe(RiskDecision::Allow)
        ->and(assess('01712345675')->score)->toBe(0);
});

it('uses our own delivery history', function () {
    $c = Customer::query()->create(['phone' => '01712345673']);
    $c->forceFill(['delivered_count' => 1, 'returned_count' => 3])->save();

    $r = assess('01712345673');
    expect($r->score)->toBeGreaterThanOrEqual(40)
        ->and(implode(' ', $r->reasons))->toContain('25%');
});

it('falls back from advance payment to OTP while online payment is not set up', function () {
    settings()->set('fraud.bands', [['min' => 0, 'action' => 'advance_delivery']]);
    settings()->set('payments.mock_enabled', false); // no advance-payment method at all

    $r = assess('01712345675');
    expect($r->decision)->toBe(RiskDecision::Otp)
        ->and(implode(' ', $r->reasons))->toContain('Online payment is not set up');
});

it('sends blocklisted numbers to manual review', function () {
    BlocklistEntry::query()->create(['type' => 'phone', 'value' => '01712345675', 'reason' => 'Refused 5 parcels']);

    $r = assess('01712345675');
    expect($r->decision)->toBe(RiskDecision::ManualReview)->and($r->score)->toBe(100);
});

it('can be switched off', function () {
    settings()->set('fraud.enabled', false);

    expect(assess('01712345671')->decision)->toBe(RiskDecision::Allow);
});

it('reads the official Steadfast score API and caches the result', function () {
    Http::fake(['portal.packzy.com/*' => Http::response(['delivered_count' => 18, 'cancelled_count' => 2, 'delivery_ratio' => 90, 'total_reports' => 0])]);
    $provider = new SteadfastFraudCheck('key', 'secret');
    $service = app(CourierHistoryService::class);

    $first = $service->lookup('01811111111', [$provider]);
    $second = $service->lookup('01811111111', [$provider]);

    expect($first['records']['steadfast']->successRatioBp)->toBe(9000)
        ->and($second['records']['steadfast']->delivered)->toBe(18);
    Http::assertSentCount(1);
    Http::assertSent(fn ($request) => $request->url() === 'https://portal.packzy.com/api/v1/fraud_check/score/01811111111'
        && $request->hasHeader('Api-Key', 'key') && $request->hasHeader('Secret-Key', 'secret'));
});

it('pauses Steadfast after its quota is used up', function () {
    Http::fake(['portal.packzy.com/*' => Http::response(['error' => 'Rate limit exceeded'], 429)]);
    $provider = new SteadfastFraudCheck('key', 'secret');
    $service = app(CourierHistoryService::class);

    expect($service->lookup('01811111112', [$provider])['unavailable'])->toBe(['steadfast'])
        ->and($service->lookup('01811111113', [$provider])['unavailable'])->toBe(['steadfast']);
    Http::assertSentCount(1);
    expect(CourierHistory::query()->count())->toBe(0);
});

it('stores OTP codes hashed and verifies them once', function () {
    $code = app(OtpService::class)->send('01712345678', 'checkout');

    $stored = OtpCode::query()->firstOrFail();
    expect($code)->toMatch('/^\d{6}$/')->and($stored->code_hash)->not->toContain($code);
    expect(SmsMessage::query()->where('event', 'otp')->value('status'))->toBe('sent');

    app(OtpService::class)->verify('01712345678', $code, 'checkout');
    expect(fn () => app(OtpService::class)->verify('01712345678', $code, 'checkout'))->toThrow(OtpException::class);
});

it('locks an OTP after too many wrong guesses and expires old codes', function () {
    $code = app(OtpService::class)->send('01712345678', 'checkout');
    foreach (range(1, OtpService::MAX_ATTEMPTS) as $i) {
        try {
            app(OtpService::class)->verify('01712345678', '000000', 'checkout');
        } catch (OtpException) {
        }
    }
    expect(fn () => app(OtpService::class)->verify('01712345678', $code, 'checkout'))->toThrow(OtpException::class, 'Too many wrong attempts');

    $this->travel(10)->minutes();
    $code2 = app(OtpService::class)->send('01799999999', 'checkout');
    $this->travel(6)->minutes();
    expect(fn () => app(OtpService::class)->verify('01799999999', $code2, 'checkout'))->toThrow(OtpException::class, 'expired');
});

it('rate-limits OTP sending per phone', function () {
    foreach (range(1, 3) as $i) {
        app(OtpService::class)->send('01712345678', 'checkout');
    }
    app(OtpService::class)->send('01712345678', 'checkout');
})->throws(OtpException::class, 'Too many codes');

it('closes the SMS code step when the phone number changes', function () {
    $product = Product::query()->create(['type' => 'simple', 'name' => 'Oil', 'slug' => 'oil', 'price' => 50000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $product->forceFill(['stock' => 5])->save();
    Livewire::test(ProductPurchase::class, ['productId' => $product->id])->call('addToCart');

    Livewire::test(Checkout::class)
        ->set('name', 'Risky Buyer')->set('phone', '01712345671')->set('address', 'Road 1, House 2')
        ->set('districtId', District::query()->where('name', 'Dhaka')->value('id'))
        ->call('placeOrder')->assertSet('otpRequired', true)
        ->set('phone', '01712345679')->assertSet('otpRequired', false)->assertSet('otpDemoCode', null);
});

it('requires an SMS code at checkout for risky numbers, then places the order', function () {
    $product = Product::query()->create(['type' => 'simple', 'name' => 'Oil', 'slug' => 'oil', 'price' => 50000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $product->forceFill(['stock' => 5])->save();
    Livewire::test(ProductPurchase::class, ['productId' => $product->id])->call('addToCart');

    $c = Livewire::test(Checkout::class)
        ->set('name', 'Risky Buyer')->set('phone', '01712345671')->set('address', 'Road 1, House 2')
        ->set('districtId', District::query()->where('name', 'Dhaka')->value('id'))
        ->call('placeOrder')
        ->assertSet('otpRequired', true);

    expect(Order::query()->count())->toBe(0);
    $code = $c->get('otpDemoCode');

    // The phone box sends the same number again just after the button: the code step must stay.
    $c->set('phone', '01712345671')->assertSet('otpRequired', true)->assertSet('otpDemoCode', $code);

    $c->set('otpCode', '111111')->call('verifyOtp')->assertHasErrors('otpCode');
    $c->set('otpCode', $code)->call('verifyOtp')->assertHasNoErrors();

    $order = Order::query()->firstOrFail();
    expect($order->risk_decision)->toBe('otp')
        ->and($order->risk_score)->toBe(50)
        ->and($order->customer->phone_verified_at)->not->toBeNull();
    $this->assertDatabaseHas('risk_assessments', ['order_id' => $order->id, 'decision' => 'otp']);
});

it('keeps manual-review orders but puts them on hold', function () {
    BlocklistEntry::query()->create(['type' => 'phone', 'value' => '01712345675', 'reason' => 'Test']);
    $product = Product::query()->create(['type' => 'simple', 'name' => 'Oil', 'slug' => 'oil', 'price' => 50000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $product->forceFill(['stock' => 5])->save();
    Livewire::test(ProductPurchase::class, ['productId' => $product->id])->call('addToCart');

    Livewire::test(Checkout::class)
        ->set('name', 'Held Buyer')->set('phone', '01712345675')->set('address', 'Road 1, House 2')
        ->set('districtId', District::query()->where('name', 'Dhaka')->value('id'))
        ->call('placeOrder')->assertHasNoErrors();

    $order = Order::query()->firstOrFail();
    expect($order->status)->toBe(OrderStatus::OnHold)
        ->and($order->history()->first()->note)->toContain('Manual review');
});

it('never uses the demo SMS driver in production', function () {
    config(['ecom.mode' => 'production']);

    expect(app(SmsService::class)->onlyLogs())->toBeFalse()
        ->and(app(SmsService::class)->isAvailable())->toBeFalse();
});

it('prevents duplicate SMS with a dedupe key', function () {
    app(SmsService::class)->send('01712345678', 'Shipped', 'order_shipped', 'order.1.shipped');
    $second = app(SmsService::class)->send('01712345678', 'Shipped', 'order_shipped', 'order.1.shipped');

    expect($second)->toBeNull()->and(SmsMessage::query()->count())->toBe(1);
});

it('marks abandoned checkouts and deletes old personal data', function () {
    $recent = (new CheckoutSession)->forceFill(['uuid' => (string) Str::uuid(), 'phone' => '01712345678', 'status' => 'started', 'subtotal' => 1]);
    $recent->save();
    $stale = (new CheckoutSession)->forceFill(['uuid' => (string) Str::uuid(), 'phone' => '01712345679', 'status' => 'started', 'subtotal' => 1]);
    $stale->save();
    CheckoutSession::query()->whereKey($stale->id)->update(['updated_at' => now()->subHours(3)]);
    $old = (new CheckoutSession)->forceFill(['uuid' => (string) Str::uuid(), 'phone' => '01712345670', 'status' => 'abandoned', 'subtotal' => 1]);
    $old->save();
    CheckoutSession::query()->whereKey($old->id)->update(['updated_at' => now()->subDays(100)]);

    $this->artisan('ecom:prune')->assertSuccessful();

    expect($recent->fresh()->status)->toBe('started')
        ->and($stale->fresh()->status)->toBe('abandoned')
        ->and(CheckoutSession::query()->find($old->id))->toBeNull();
});

it('restricts fraud settings to permitted staff', function () {
    $this->actingAs(staff(Role::Sales))->get(adminUrl('settings/fraud'))->assertForbidden();
    $this->actingAs(staff(Role::Admin))->get(adminUrl('settings/fraud'))->assertOk()->assertSee('Test a phone number');
});
