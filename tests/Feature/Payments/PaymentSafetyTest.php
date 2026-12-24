<?php

use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderStatusService;
use App\Domain\Payments\Gateways\MockGateway;
use App\Domain\Payments\Gateways\PaymentException;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\PaymentService;
use App\Domain\Reports\Attention;
use App\Domain\Shipping\Models\District;
use App\Domain\Support\Money;
use App\Livewire\Admin\Orders\Index;
use App\Livewire\Storefront\OrderPayment;
use Database\Seeders\LocationSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;

/*
| Money safety around online payments: a gateway notice that failed once is tried again,
| money taken twice or taken for an order that will not be sent is shown to staff, and
| orders are cancelled for a missing payment by their status, not by the words of a note.
*/

beforeEach(function () {
    settings()->set('business.currency', 'BDT'); // bKash, SSLCommerz and aamarPay only take taka
    $this->seed(LocationSeeder::class);
    $this->product = Product::query()->create(['type' => 'simple', 'name' => 'Ghee', 'slug' => 'ghee', 'price' => 100000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $this->product->forceFill(['stock' => 10])->save();

    $this->newOrder = fn (bool $awaitingPayment = true): Order => app(PlaceOrder::class)->handle(new OrderRequest(
        checkoutToken: (string) Str::uuid(),
        items: [['product_id' => $this->product->id, 'variant_id' => null, 'quantity' => 1]],
        name: 'Pay Customer', phone: '01712345675', address: 'House 1, Road 1',
        districtId: District::query()->where('name', 'Dhaka')->value('id'), thanaId: null,
        awaitingPayment: $awaitingPayment,
    ));

    // Start a demo payment and have the customer pay it.
    $this->pay = function (Order $order): Payment {
        $payment = app(PaymentService::class)->start($order->fresh(), 'mock')['payment'];
        MockGateway::decide($payment->attempt_id, true);

        return app(PaymentService::class)->process($payment, null, 'reconcile');
    };
});

it('PAY-055 tries a gateway notice again when the first try could not confirm the payment', function () {
    settings()->set('payments.sslcommerz_store_id', 'testbox');
    settings()->set('payments.sslcommerz_store_password', 'qwerty', secret: true);
    settings()->set('payments.sslcommerz_enabled', true);
    $order = ($this->newOrder)();
    $validatorUp = false;
    Http::fake(function ($request) use ($order, &$validatorUp) {
        if (str_contains($request->url(), '/gwprocess/')) {
            return Http::response(['status' => 'SUCCESS', 'GatewayPageURL' => 'https://sandbox.sslcommerz.com/pay/x', 'sessionkey' => 'SK1']);
        }
        if (! $validatorUp) {
            return Http::response('Service unavailable', 503);
        }

        return Http::response(['status' => 'VALID', 'tran_id' => Payment::query()->value('attempt_id'), 'amount' => Money::toDecimal($order->total), 'currency' => Money::currency(), 'bank_tran_id' => 'BANK1', 'risk_level' => '0']);
    });
    $payment = app(PaymentService::class)->start($order, 'sslcommerz')['payment'];
    $notice = ['tran_id' => $payment->attempt_id, 'val_id' => 'VAL1', 'status' => 'VALID'];

    // The gateway's checking service is down: nothing can be confirmed yet.
    $this->postJson(route('webhooks.payment.ipn', 'sslcommerz'), $notice);
    expect($payment->fresh()->status)->not->toBe('paid');

    // The gateway sends the very same notice again; this time the check answers.
    $validatorUp = true;
    $this->postJson(route('webhooks.payment.ipn', 'sslcommerz'), $notice)->assertOk();

    expect($payment->fresh()->status)->toBe('paid')
        ->and($order->fresh()->paid_amount)->toBe($order->total);
});

it('PAY-056 still counts a repeated notice for a finished payment only once', function () {
    $order = ($this->newOrder)();
    $payment = ($this->pay)($order);

    app(PaymentService::class)->process($payment->fresh(), null, 'ipn');
    app(PaymentService::class)->process($payment->fresh(), null, 'ipn');

    expect($order->fresh()->paid_amount)->toBe($order->total)
        ->and($order->history()->where('note', 'like', 'Payment received%')->count())->toBe(1);
});

it('PAY-041 shows staff an order that was paid twice, with the amount to give back', function () {
    $order = ($this->newOrder)();
    $service = app(PaymentService::class);
    // Two payment pages opened for the same order (two tabs, or "try again"), both paid.
    $first = $service->start($order, 'mock')['payment'];
    $second = $service->start($order, 'mock')['payment'];
    MockGateway::decide($first->attempt_id, true);
    MockGateway::decide($second->attempt_id, true);
    $service->process($first, null, 'reconcile');
    $service->process($second, null, 'reconcile');

    $order = $order->fresh();
    expect($order->paid_amount)->toBe($order->total * 2) // the money really arrived twice
        ->and($order->refundDue())->toBe($order->total)
        ->and($order->history()->where('note', 'like', '%more than the order total%')->exists())->toBeTrue()
        ->and(Order::query()->owedRefund()->pluck('id')->all())->toBe([$order->id]);
});

it('PAY-049 shows staff a payment that arrives after the order was cancelled', function () {
    $order = ($this->newOrder)();
    $payment = app(PaymentService::class)->start($order, 'mock')['payment'];
    app(OrderStatusService::class)->transition($order, OrderStatus::Cancelled, null, 'Customer changed their mind');

    // The customer still had the payment page open and paid.
    MockGateway::decide($payment->attempt_id, true);
    app(PaymentService::class)->process($payment, null, 'reconcile');

    $order = $order->fresh();
    expect($order->status)->toBe(OrderStatus::Cancelled)
        ->and($order->refundDue())->toBe($order->total)
        ->and($order->history()->where('note', 'like', '%give this money back%')->exists())->toBeTrue();
});

it('PAY-050 asks for a refund when a paid order is cancelled, and stops asking once it is refunded', function () {
    $order = ($this->newOrder)();
    $payment = ($this->pay)($order);
    expect($order->fresh()->refundDue())->toBe(0);

    app(OrderStatusService::class)->transition($order->fresh(), OrderStatus::Cancelled, null, 'Out of stock');
    expect($order->fresh()->refundDue())->toBe($order->total);

    $admin = staff(Role::Admin);
    expect(Attention::for($admin)->counts()['refunds'] ?? 0)->toBe(1);
    Livewire::actingAs($admin)->test(Index::class)->set('queue', 'refund')->assertSee($order->order_number);

    app(PaymentService::class)->refund($payment->fresh(), $order->total, 'Order cancelled', $admin);
    $this->travel(1)->minutes(); // the bell reuses its counts for a few seconds

    expect($order->fresh()->refundDue())->toBe(0)
        ->and(Attention::for($admin)->counts()['refunds'] ?? 0)->toBe(0);
});

it('PAY-051 does not ask for a refund on a normal part payment', function () {
    $order = ($this->newOrder)();
    $payment = app(PaymentService::class)->start($order, 'mock', 'advance_delivery')['payment'];
    MockGateway::decide($payment->attempt_id, true);
    app(PaymentService::class)->process($payment, null, 'reconcile');

    expect($order->fresh()->paid_amount)->toBeGreaterThan(0)
        ->and($order->fresh()->refundDue())->toBe(0)
        ->and(Order::query()->owedRefund()->count())->toBe(0);
});

it('PAY-015 refuses a new payment for an order that is cancelled, a duplicate, fake, or already with the courier', function (OrderStatus $status) {
    $order = ($this->newOrder)();
    $order->forceFill(['status' => $status])->save();

    expect(fn () => app(PaymentService::class)->start($order->fresh(), 'mock'))->toThrow(PaymentException::class);

    Livewire::test(OrderPayment::class, ['orderNumber' => $order->order_number, 'secret' => $order->tracking_key])
        ->call('pay', 'mock')
        ->assertNoRedirect()
        ->assertSet('error', __('This order does not need a payment.'));
    expect(Payment::query()->count())->toBe(0);
})->with([
    'cancelled' => OrderStatus::Cancelled,
    'duplicate' => OrderStatus::Duplicate,
    'fake' => OrderStatus::Fraud,
    'shipped' => OrderStatus::Shipped,
    'delivered' => OrderStatus::Delivered,
    'returned' => OrderStatus::Returned,
]);

it('PAY-067 cancels an unpaid online order whatever its history note says', function () {
    $order = ($this->newOrder)();
    $order->history()->update(['note' => 'Reworded note']);
    $this->travel(25)->hours();

    $this->artisan('ecom:reconcile-payments')->assertSuccessful();

    expect($order->fresh()->status)->toBe(OrderStatus::Cancelled)
        ->and($this->product->fresh()->stock)->toBe(10);
});

it('PAY-068 gives a full waiting time to an old order that staff just moved to waiting for payment', function () {
    $order = ($this->newOrder)(false); // a cash-on-delivery order
    $this->travel(3)->days();
    app(OrderStatusService::class)->transition($order->fresh(), OrderStatus::PaymentPending, staff(Role::Admin), 'Asked for an advance by phone');

    $this->artisan('ecom:reconcile-payments')->assertSuccessful();
    expect($order->fresh()->status)->toBe(OrderStatus::PaymentPending);

    $this->travel(25)->hours();
    $this->artisan('ecom:reconcile-payments')->assertSuccessful();
    expect($order->fresh()->status)->toBe(OrderStatus::Cancelled);
});

it('PAY-069 never cancels an order held for a risk check as if it were unpaid', function () {
    $order = ($this->newOrder)(false);
    $order->forceFill(['status' => OrderStatus::OnHold])->save();
    $this->travel(3)->days();

    $this->artisan('ecom:reconcile-payments')->assertSuccessful();

    expect($order->fresh()->status)->toBe(OrderStatus::OnHold);
});

it('PAY-061 counts a real payment that the gateway confirms after an early "failed" answer', function () {
    $order = ($this->newOrder)();
    $payment = app(PaymentService::class)->start($order, 'mock')['payment'];
    $return = route('payments.return', ['gateway' => 'mock', 'attempt' => $payment->attempt_id]);

    // The return address is opened while the gateway still says "not paid".
    MockGateway::decide($payment->attempt_id, false);
    $this->get($return);
    expect($payment->fresh()->status)->toBe('failed');

    // The customer then really pays on the gateway's page and comes back.
    MockGateway::decide($payment->attempt_id, true);
    $this->get($return)->assertRedirect(route('orders.thanks', ['order' => $order->order_number, 'key' => $order->tracking_key]));

    expect($payment->fresh()->status)->toBe('paid')
        ->and($order->fresh()->paid_amount)->toBe($order->total);
});

it('PAY-062 leaves a failed attempt alone when the gateway still says it was not paid', function () {
    $order = ($this->newOrder)();
    $payment = app(PaymentService::class)->start($order, 'mock')['payment'];
    MockGateway::decide($payment->attempt_id, false);
    $return = route('payments.return', ['gateway' => 'mock', 'attempt' => $payment->attempt_id]);

    $this->get($return);
    $this->get($return);

    expect($payment->fresh()->status)->toBe('failed')
        ->and($order->fresh()->paid_amount)->toBe(0);
});

it('PAY-063 does not close an SSLCommerz payment on a made-up validation id', function () {
    settings()->set('payments.sslcommerz_store_id', 'testbox');
    settings()->set('payments.sslcommerz_store_password', 'qwerty', secret: true);
    settings()->set('payments.sslcommerz_enabled', true);
    $order = ($this->newOrder)();
    Http::fake(function ($request) {
        if (str_contains($request->url(), '/gwprocess/')) {
            return Http::response(['status' => 'SUCCESS', 'GatewayPageURL' => 'https://sandbox.sslcommerz.com/pay/x', 'sessionkey' => 'SK1']);
        }
        if (str_contains($request->url(), 'validationserverAPI')) {
            return Http::response(['status' => 'INVALID_TRANSACTION']);
        }

        return Http::response(['status' => 'PENDING']); // our own transaction: the customer is still paying
    });
    $payment = app(PaymentService::class)->start($order, 'sslcommerz')['payment'];

    $this->post(route('payments.return', ['gateway' => 'sslcommerz', 'attempt' => $payment->attempt_id]), ['val_id' => 'MADE-UP']);

    expect($payment->fresh()->isOpen())->toBeTrue();
});
