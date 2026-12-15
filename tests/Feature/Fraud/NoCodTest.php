<?php

use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Product;
use App\Domain\Customers\Models\Customer;
use App\Domain\Fraud\RiskDecision;
use App\Domain\Fraud\RiskEngine;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Payments\Gateways\BkashGateway;
use App\Domain\Shipping\Models\District;
use App\Domain\Tracking\PurchaseRules;
use App\Livewire\Admin\Settings\Fraud;
use App\Livewire\Admin\Settings\Payments;
use App\Livewire\Storefront\Checkout;
use App\Livewire\Storefront\ProductPurchase;
use Database\Seeders\LocationSeeder;
use Illuminate\Support\Facades\Http;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

/*
 * "No cash on delivery below X% delivery success": the shopper must pay online first.
 * Demo courier mock: a number ending in 1 has a 40% courier record, ending in 5 a good one.
 */

beforeEach(function () {
    $this->seed(LocationSeeder::class);
    settings()->set('fraud.no_cod_below', 50);
    $this->product = Product::query()->create(['type' => 'simple', 'name' => 'Oil', 'slug' => 'oil', 'price' => 50000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $this->product->forceFill(['stock' => 5])->save();
    Livewire::test(ProductPurchase::class, ['productId' => $this->product->id])->call('addToCart');
    $this->dhaka = District::query()->where('name', 'Dhaka')->value('id');
});

function riskyCheckout(string $phone = '01712345671')
{
    return Livewire::test(Checkout::class)
        ->set('name', 'Risky Buyer')->set('address', 'Road 1, House 2')->set('districtId', test()->dhaka)
        ->set('phone', $phone);
}

it('asks for payment first when the delivery success is below the limit', function () {
    $r = app(RiskEngine::class)->assess('01712345671', 50000);

    expect($r->decision)->toBe(RiskDecision::AdvanceDelivery)
        ->and(implode(' ', $r->reasons))->toContain('40% is below 50%');
});

it('uses our own records too, and the action the owner picked', function () {
    settings()->set('fraud.no_cod_action', 'full_payment');
    $c = Customer::query()->create(['phone' => '01712345675']);
    $c->forceFill(['delivered_count' => 1, 'returned_count' => 3])->save(); // 25% with us

    expect(app(RiskEngine::class)->assess('01712345675', 50000)->decision)->toBe(RiskDecision::FullPayment);
});

it('leaves good numbers and the switched-off rule alone', function () {
    expect(app(RiskEngine::class)->assess('01712345675', 50000)->decision)->toBe(RiskDecision::Allow);

    settings()->set('fraud.no_cod_below', 0);
    expect(app(RiskEngine::class)->assess('01712345671', 50000)->decision)->toBe(RiskDecision::Otp); // score band only
});

it('never lowers a stricter decision such as manual review', function () {
    settings()->set('fraud.bands', [['min' => 0, 'action' => 'manual_review']]);

    expect(app(RiskEngine::class)->assess('01712345671', 50000)->decision)->toBe(RiskDecision::ManualReview);
});

it('previews without saving an assessment', function () {
    app(RiskEngine::class)->preview('01712345671', 50000);

    $this->assertDatabaseCount('risk_assessments', 0);
});

it('greys out cash on delivery at checkout as soon as the number is typed', function () {
    riskyCheckout()
        ->assertSet('codBlockedAction', 'advance_delivery')
        ->assertSet('paymentMethod', 'mock') // moved to the online method (bKash when it is on)
        ->assertSee('Cash on delivery is not available for this number.')
        ->set('paymentMethod', 'cod')
        ->assertSet('paymentMethod', 'mock'); // cannot be picked again
});

it('does not let the browser clear the block', function () {
    riskyCheckout()->set('codBlockedAction', null);
})->throws(CannotUpdateLockedPropertyException::class);

it('refuses cash on delivery when the order is placed, and sends nothing to the pixels', function () {
    // The early check was skipped (rate limit), so the shopper still has COD selected.
    settings()->set('fraud.no_cod_below', 0);
    $c = riskyCheckout()->assertSet('paymentMethod', 'cod');
    settings()->set('fraud.no_cod_below', 50);

    $c->call('placeOrder')
        ->assertSet('paymentMethod', 'mock')
        ->assertSet('error', __('Cash on delivery is not available for this number. Please pay online to place your order.'));

    expect(Order::query()->count())->toBe(0);
});

it('places the order only through online payment, and counts the Purchase only after payment', function () {
    $c = riskyCheckout()->call('placeOrder')->assertHasNoErrors();

    $order = Order::query()->sole();
    $payment = $order->payments()->sole();
    $c->assertRedirect(route('payments.mock', $payment->attempt_id));
    expect($order->status)->toBe(OrderStatus::PaymentPending)
        ->and($order->payment_method)->toBe('mock')
        ->and($payment->amount)->toBe($order->delivery_charge) // the advance: delivery charge
        ->and(PurchaseRules::qualifies($order))->toBeFalse();

    // The (demo) bank confirms → the order moves on and now counts as a Purchase.
    $this->followingRedirects()->post(route('payments.mock.decide', $payment->attempt_id), ['result' => 'pay']);
    $order->refresh();
    expect($order->paid_amount)->toBe($payment->amount)
        ->and($order->status)->toBe(OrderStatus::Pending)
        ->and(PurchaseRules::qualifies($order))->toBeTrue();
});

it('lets staff with fraud permission set the rule', function () {
    $owner = staff(Role::Admin);

    Livewire::actingAs($owner)->test(Fraud::class)
        ->set('noCodBelow', 60)->set('noCodAction', 'partial_payment')
        ->call('save')->assertHasNoErrors();

    expect(settings('fraud.no_cod_below'))->toBe(60)
        ->and(settings('fraud.no_cod_action'))->toBe('partial_payment');

    Livewire::actingAs($owner)->test(Fraud::class)->set('noCodAction', 'allow')->call('save')->assertHasErrors('noCodAction');
});

it('fills the bKash sandbox test keys and tests the connection', function () {
    $owner = staff(Role::Admin);
    Http::fake(['tokenized.sandbox.bka.sh/*' => Http::response(['statusCode' => '0000', 'id_token' => 'tok', 'refresh_token' => 'ref', 'expires_in' => 3600])]);

    Livewire::actingAs($owner)->test(Payments::class)
        ->call('useBkashSandbox')
        ->assertSet('values.bkash_username', BkashGateway::SANDBOX_TEST_KEYS['username'])
        ->call('save')->assertHasNoErrors()
        ->call('testBkash')
        ->assertSet('bkashTest.ok', true)
        ->assertSee('Connected to bKash sandbox');

    expect(settings('payments.bkash_app_secret'))->toBe(BkashGateway::SANDBOX_TEST_KEYS['app_secret']);
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/auth/grant-token') && $r->header('username')[0] === 'sandboxTokenizedUser02');
});
