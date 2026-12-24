<?php

use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Payments\Gateways\MockGateway;
use App\Domain\Payments\Gateways\PaymentException;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\PaymentManager;
use App\Domain\Payments\PaymentService;
use App\Domain\Shipping\Models\District;
use App\Domain\Support\Money;
use App\Domain\Tracking\PurchaseRules;
use App\Livewire\Admin\Orders\Show;
use App\Livewire\Storefront\Checkout;
use App\Livewire\Storefront\ProductPurchase;
use Database\Seeders\LocationSeeder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    settings()->set('business.currency', 'BDT'); // bKash, SSLCommerz and aamarPay only take taka
    $this->seed(LocationSeeder::class);
    $this->product = Product::query()->create(['type' => 'simple', 'name' => 'Ghee', 'slug' => 'ghee', 'price' => 100000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $this->product->forceFill(['stock' => 10])->save();
    $this->dhakaId = District::query()->where('name', 'Dhaka')->value('id');
});

function awaitingOrder(array $extra = []): Order
{
    return app(PlaceOrder::class)->handle(new OrderRequest(...array_merge([
        'checkoutToken' => (string) Str::uuid(),
        'items' => [['product_id' => test()->product->id, 'variant_id' => null, 'quantity' => 1]],
        'name' => 'Pay Customer', 'phone' => '01712345675', 'address' => 'House 1, Road 1',
        'districtId' => test()->dhakaId, 'thanaId' => null, 'awaitingPayment' => true,
    ], $extra)));
}

function enableBkash(): void
{
    foreach (['bkash_username' => 'u', 'bkash_password' => 'p', 'bkash_app_key' => 'ak', 'bkash_app_secret' => 'as'] as $k => $v) {
        settings()->set('payments.'.$k, $v, secret: true);
    }
    settings()->set('payments.bkash_enabled', true);
}

it('pays an online order end to end with the demo gateway', function () {
    Livewire::test(ProductPurchase::class, ['productId' => $this->product->id])->call('addToCart');

    Livewire::test(Checkout::class)
        ->set('name', 'Online Buyer')->set('phone', '01712345675')->set('address', 'House 1, Road 1')
        ->set('districtId', $this->dhakaId)->set('paymentMethod', 'mock')
        ->call('placeOrder')
        ->assertRedirectContains('/pay/demo/');

    $order = Order::query()->firstOrFail();
    $payment = Payment::query()->firstOrFail();
    expect($order->status)->toBe(OrderStatus::PaymentPending)
        ->and($payment->amount)->toBe($order->total)
        ->and($payment->status)->toBe('initiated');

    // Customer clicks "Pay" on the fake bank page, then returns to us.
    $this->post(route('payments.mock.decide', $payment->attempt_id), ['result' => 'pay'])->assertRedirect();
    $this->get(route('payments.return', ['gateway' => 'mock', 'attempt' => $payment->attempt_id]))
        ->assertRedirect(route('orders.thanks', ['order' => $order->order_number, 'key' => $order->tracking_key]));

    $order->refresh();
    expect($payment->fresh()->status)->toBe('paid')
        ->and($order->paid_amount)->toBe($order->total)
        ->and($order->payment_status)->toBe('paid')
        ->and($order->status)->toBe(OrderStatus::Confirmed) // paid in full: no confirmation call needed
        ->and($order->amountDue())->toBe(0);
});

it('confirms an order paid in full at once and counts it as a Purchase, even when Purchases wait for confirmation', function () {
    settings()->set('tracking.purchase_trigger', 'confirmed');
    $order = awaitingOrder(['paymentMethod' => 'mock']);
    expect(PurchaseRules::qualifies($order))->toBeFalse();

    $payment = app(PaymentService::class)->start($order, 'mock', 'full')['payment'];
    MockGateway::decide($payment->attempt_id, true);
    app(PaymentService::class)->process($payment, null, 'reconcile');

    $order->refresh();
    expect($order->status)->toBe(OrderStatus::Confirmed)
        ->and($order->history()->pluck('note')->implode(' | '))->toContain('confirmed automatically')
        ->and(PurchaseRules::qualifies($order))->toBeTrue();
});

it('keeps an advance-paid order in the call queue', function () {
    $order = awaitingOrder(['paymentMethod' => 'mock', 'riskDecision' => 'advance_delivery', 'riskScore' => 70]);
    $payment = app(PaymentService::class)->start($order, 'mock', 'advance_delivery')['payment'];
    MockGateway::decide($payment->attempt_id, true);
    app(PaymentService::class)->process($payment, null, 'reconcile');

    expect($order->fresh()->status)->toBe(OrderStatus::Pending)
        ->and($order->fresh()->payment_status)->toBe('partial');
});

it('leaves the status to EcomDrive when it is connected, but still counts the full payment as a Purchase', function () {
    settings()->set('order_sync.provider', 'mock');
    settings()->set('order_sync.enabled', true);
    $order = awaitingOrder(['paymentMethod' => 'mock']);
    $payment = app(PaymentService::class)->start($order, 'mock', 'full')['payment'];
    MockGateway::decide($payment->attempt_id, true);
    app(PaymentService::class)->process($payment, null, 'reconcile');

    $order->refresh();
    expect($order->status)->not->toBe(OrderStatus::Confirmed)
        ->and(PurchaseRules::qualifies($order))->toBeTrue();
});

it('never double-counts duplicate callbacks', function () {
    $order = awaitingOrder();
    $payment = app(PaymentService::class)->start($order, 'mock')['payment'];
    MockGateway::decide($payment->attempt_id, true);

    foreach (range(1, 3) as $i) {
        $this->get(route('payments.return', ['gateway' => 'mock', 'attempt' => $payment->attempt_id]));
        app(PaymentService::class)->process($payment->fresh(), null, 'reconcile');
    }

    expect($order->fresh()->paid_amount)->toBe($order->total);
});

it('holds a payment for review when the gateway reports a different amount', function () {
    enableBkash();
    Http::fake([
        '*/auth/grant-token' => Http::response(['id_token' => 'tok', 'refresh_token' => 'r', 'expires_in' => 3600]),
        '*/payment/create' => Http::response(['paymentID' => 'PID1', 'bkashURL' => 'https://sandbox.bka.sh/pay', 'transactionStatus' => 'Initiated']),
        '*/payment/execute' => Http::response(['paymentID' => 'PID1', 'trxID' => 'TRX1', 'transactionStatus' => 'Completed', 'amount' => '1.00', 'currency' => Money::currency(), 'merchantInvoiceNumber' => 'X']),
    ]);
    $order = awaitingOrder();
    $payment = app(PaymentService::class)->start($order, 'bkash')['payment'];

    $this->get(route('payments.return', ['gateway' => 'bkash', 'attempt' => $payment->attempt_id, 'paymentID' => 'PID1', 'status' => 'success']));

    expect($payment->fresh()->status)->toBe('needs_review')
        ->and($payment->fresh()->note)->toContain('amount')
        ->and($order->fresh()->paid_amount)->toBe(0);
});

it('falls back to bKash query when execute times out, and never executes twice', function () {
    enableBkash();
    $order = awaitingOrder();
    $executeCalls = 0;
    Http::fake(function ($request) use (&$executeCalls, $order) {
        $url = $request->url();
        if (str_ends_with($url, '/auth/grant-token')) {
            return Http::response(['id_token' => 'tok', 'refresh_token' => 'r', 'expires_in' => 3600]);
        }
        if (str_ends_with($url, '/payment/create')) {
            return Http::response(['paymentID' => 'PID2', 'bkashURL' => 'https://sandbox.bka.sh/pay', 'transactionStatus' => 'Initiated']);
        }
        if (str_ends_with($url, '/payment/execute')) {
            $executeCalls++;
            throw new ConnectionException('timeout');
        }
        if (str_ends_with($url, '/query/payment')) {
            $attempt = Payment::query()->value('attempt_id');

            return Http::response(['paymentID' => 'PID2', 'trxID' => 'TRX2', 'transactionStatus' => 'Completed', 'amount' => Money::toDecimal($order->total), 'currency' => Money::currency(), 'merchantInvoiceNumber' => $attempt]);
        }

        return Http::response([], 404);
    });

    $payment = app(PaymentService::class)->start($order, 'bkash')['payment'];
    $this->get(route('payments.return', ['gateway' => 'bkash', 'attempt' => $payment->attempt_id, 'status' => 'success']));
    $this->get(route('payments.return', ['gateway' => 'bkash', 'attempt' => $payment->attempt_id, 'status' => 'success']));

    expect($payment->fresh()->status)->toBe('paid')
        ->and($payment->fresh()->gateway_trx_id)->toBe('TRX2')
        ->and($executeCalls)->toBe(1);
    Http::assertSentCount(3); // grant token once (cached) + create + query (the timed-out execute is not recorded)
});

it('rejects a replayed transaction id from another payment', function () {
    $first = awaitingOrder();
    $p1 = app(PaymentService::class)->start($first, 'mock')['payment'];
    MockGateway::decide($p1->attempt_id, true);
    app(PaymentService::class)->process($p1, null, 'reconcile');
    $p1->refresh();

    $second = awaitingOrder(['phone' => '01712345676']);
    $p2 = app(PaymentService::class)->start($second, 'mock')['payment'];
    // Pretend the gateway reports the same bank transaction id for a different attempt.
    Payment::query()->whereKey($p1->id)->update(['gateway_trx_id' => 'MOCKTRX'.$p2->id]);
    MockGateway::decide($p2->attempt_id, true);
    app(PaymentService::class)->process($p2, null, 'reconcile');

    expect($p2->fresh()->status)->toBe('needs_review')
        ->and($second->fresh()->paid_amount)->toBe(0);
});

it('validates SSLCommerz returns server-side and flags risky payments', function () {
    settings()->set('payments.sslcommerz_store_id', 'testbox');
    settings()->set('payments.sslcommerz_store_password', 'qwerty', secret: true);
    settings()->set('payments.sslcommerz_enabled', true);
    $order = awaitingOrder();
    Http::fake(function ($request) use ($order) {
        if (str_contains($request->url(), '/gwprocess/')) {
            return Http::response(['status' => 'SUCCESS', 'GatewayPageURL' => 'https://sandbox.sslcommerz.com/pay/x', 'sessionkey' => 'SK1']);
        }

        return Http::response(['status' => 'VALID', 'tran_id' => Payment::query()->value('attempt_id'), 'amount' => Money::toDecimal($order->total), 'currency' => Money::currency(), 'bank_tran_id' => 'BANK1', 'risk_level' => '1']);
    });
    $payment = app(PaymentService::class)->start($order, 'sslcommerz')['payment'];

    // The browser POST claims a tiny amount — ignored; the validation API is the truth.
    $this->post(route('payments.return', ['gateway' => 'sslcommerz', 'attempt' => $payment->attempt_id]), ['val_id' => 'VAL1', 'amount' => '1.00', 'status' => 'VALID']);

    expect($payment->fresh()->status)->toBe('paid')
        ->and($payment->fresh()->risk_flag)->toBeTrue()
        ->and($order->fresh()->status)->toBe(OrderStatus::OnHold); // risky → stays on hold
    Http::assertSent(fn ($r) => str_contains($r->url(), 'val_id=VAL1') && str_contains($r->url(), 'store_passwd=qwerty'));
});

it('confirms aamarPay with the search transaction API using our own id', function () {
    settings()->set('payments.aamarpay_store_id', 'aamarpaytest');
    settings()->set('payments.aamarpay_signature_key', 'dbb74894e82415a2f7ff0ec3a97e4183', secret: true);
    settings()->set('payments.aamarpay_enabled', true);
    $order = awaitingOrder();
    Http::fake(['sandbox.aamarpay.com/jsonpost.php' => Http::response(['result' => 'true', 'payment_url' => 'https://sandbox.aamarpay.com/paynow.php?track=1'])]);
    $payment = app(PaymentService::class)->start($order, 'aamarpay')['payment'];
    Http::fake(['sandbox.aamarpay.com/api/v1/trxcheck/*' => Http::response(['mer_txnid' => $payment->attempt_id, 'pg_txnid' => 'PG1', 'pay_status' => 'Successful', 'status_code' => '2', 'amount' => Money::toDecimal($order->total), 'currency' => Money::currency()])]);

    $this->post(route('payments.return', ['gateway' => 'aamarpay', 'attempt' => $payment->attempt_id]), ['mer_txnid' => 'SOMEONE-ELSE', 'pay_status' => 'Successful']);

    expect($payment->fresh()->status)->toBe('paid');
    Http::assertSent(fn ($r) => str_contains($r->url(), 'request_id='.$payment->attempt_id));
});

it('ignores duplicate IPN deliveries', function () {
    settings()->set('payments.sslcommerz_store_id', 'testbox');
    settings()->set('payments.sslcommerz_store_password', 'qwerty', secret: true);
    settings()->set('payments.sslcommerz_enabled', true);
    Http::fake([
        'sandbox.sslcommerz.com/gwprocess/*' => Http::response(['status' => 'SUCCESS', 'GatewayPageURL' => 'https://sandbox.sslcommerz.com/pay/x', 'sessionkey' => 'SK1']),
        '*' => Http::response(['status' => 'PENDING', 'APIConnect' => 'DONE', 'element' => []]),
    ]);
    $payment = app(PaymentService::class)->start(awaitingOrder(), 'sslcommerz')['payment'];
    $notice = ['tran_id' => $payment->attempt_id, 'val_id' => 'V'];

    $this->postJson(route('webhooks.payment.ipn', 'sslcommerz'), $notice)->assertOk()->assertJsonMissing(['duplicate' => true]);
    $this->postJson(route('webhooks.payment.ipn', 'sslcommerz'), $notice)->assertOk()->assertJson(['duplicate' => true]);
    expect(DB::table('payment_events')->where('payment_id', $payment->id)->count())->toBe(1);
});

/** A payment the gateway confirmed with a different amount than asked for. */
function paymentToReview(Order $order): Payment
{
    $payment = app(PaymentService::class)->start($order, 'mock')['payment'];
    $payment->forceFill(['status' => 'needs_review', 'note' => 'Gateway reported another amount'])->save();

    return $payment;
}

it('PAY-078 lets staff record the amount that really arrived for a payment that needs a review', function () {
    $order = awaitingOrder();
    $payment = paymentToReview($order);

    // Order staff without the payments permission cannot decide about money.
    Livewire::actingAs(staff(Role::Sales))->test(Show::class, ['order' => $order])
        ->set('reviewAmount', '500')->call('acceptReviewedPayment', $payment->id)->assertForbidden();

    $page = Livewire::actingAs(staff(Role::Admin))->test(Show::class, ['order' => $order])->assertSee('Money arrived');
    $page->set('reviewAmount', '')->call('acceptReviewedPayment', $payment->id)->assertHasErrors('reviewAmount');
    $page->set('reviewAmount', '0')->call('acceptReviewedPayment', $payment->id)->assertHasErrors('payment');
    $page->set('reviewAmount', '500')->call('acceptReviewedPayment', $payment->id)->assertHasNoErrors();
    $page->set('reviewAmount', '500')->call('acceptReviewedPayment', $payment->id)->assertHasErrors('payment'); // once only

    expect($payment->fresh())->status->toBe('paid')->amount->toBe(50000)
        ->and($order->fresh())->paid_amount->toBe(50000)->payment_status->toBe('partial')->status->toBe(OrderStatus::Pending);
    $this->assertDatabaseHas('audit_logs', ['action' => 'payment.review_accepted']);
});

it('PAY-079 lets staff close a payment that needs a review when no money arrived', function () {
    $order = awaitingOrder();
    $payment = paymentToReview($order);

    Livewire::actingAs(staff(Role::Sales))->test(Show::class, ['order' => $order])->call('closeReviewedPayment', $payment->id)->assertForbidden();
    Livewire::actingAs(staff(Role::Admin))->test(Show::class, ['order' => $order])->call('closeReviewedPayment', $payment->id)->assertHasNoErrors();

    expect($payment->fresh()->status)->toBe('failed')->and($order->fresh()->paid_amount)->toBe(0);
});

it('lets staff approve a manual Send Money payment', function () {
    settings()->set('payments.manual_accounts', 'bKash: 01700000000');
    settings()->set('payments.manual_enabled', true);
    $order = awaitingOrder();
    $payment = app(PaymentService::class)->start($order, 'manual', 'full')['payment'];
    app(PaymentService::class)->submitManual($payment, 'ABC123XYZ', '01812345678');

    Livewire::actingAs(staff(Role::Moderator))->test(Show::class, ['order' => $order])->assertForbidden();

    Livewire::actingAs(staff(Role::Sales))->test(Show::class, ['order' => $order])
        ->set('approveTrxId', 'abc123xyz')
        ->call('approvePayment', $payment->id)
        ->assertHasNoErrors();

    expect($payment->fresh()->status)->toBe('paid')
        ->and($order->fresh()->payment_status)->toBe('paid');
});

it('refunds and lowers the paid amount', function () {
    $order = awaitingOrder();
    $payment = app(PaymentService::class)->start($order, 'mock')['payment'];
    MockGateway::decide($payment->attempt_id, true);
    app(PaymentService::class)->process($payment, null, 'reconcile');

    app(PaymentService::class)->refund($payment->fresh(), 30000, 'Damaged item', staff(Role::Admin));

    expect($order->fresh()->paid_amount)->toBe($order->total - 30000)
        ->and($order->fresh()->payment_status)->toBe('partial');
    expect(fn () => app(PaymentService::class)->refund($payment->fresh(), $order->total, 'Too much', staff(Role::Admin)))->toThrow(PaymentException::class);
});

it('cancels orders whose online payment never arrived and returns the stock', function () {
    $order = awaitingOrder();
    expect($this->product->fresh()->stock)->toBe(9);
    $this->travel(25)->hours();

    $this->artisan('ecom:reconcile-payments')->assertSuccessful();

    expect($order->fresh()->status)->toBe(OrderStatus::Cancelled)
        ->and($this->product->fresh()->stock)->toBe(10);
});

it('asks risky customers for an advance delivery charge', function () {
    settings()->set('fraud.bands', [['min' => 0, 'action' => 'allow'], ['min' => 45, 'action' => 'advance_delivery']]);
    Livewire::test(ProductPurchase::class, ['productId' => $this->product->id])->call('addToCart');

    Livewire::test(Checkout::class)
        ->set('name', 'Risky Buyer')->set('phone', '01712345671')->set('address', 'House 1, Road 1')
        ->set('districtId', $this->dhakaId)
        ->call('placeOrder')
        ->assertRedirectContains('/pay');

    $order = Order::query()->firstOrFail();
    expect($order->status)->toBe(OrderStatus::PaymentPending)->and($order->risk_decision)->toBe('advance_delivery');

    // The payment page asks for the delivery charge only.
    $payment = app(PaymentService::class)->start($order, 'mock', 'advance_delivery')['payment'];
    expect($payment->amount)->toBe($order->delivery_charge);
});

it('never offers the demo gateway in production', function () {
    config(['ecom.mode' => 'production']);

    expect(app(PaymentManager::class)->drivers())->not->toHaveKey('mock')
        ->and(app(PaymentManager::class)->hasAdvanceMethod())->toBeFalse();
});

it('restricts payment settings to permitted staff and hides secrets', function () {
    enableBkash();
    $this->actingAs(staff(Role::Manager))->get(adminUrl('settings/payments'))->assertForbidden();
    $this->actingAs(staff(Role::Admin))->get(adminUrl('settings/payments'))->assertOk()->assertDontSee('value="as"', false);
});
