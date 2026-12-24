<?php

use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Orders\Models\Order;
use App\Domain\Payments\Gateways\MockGateway;
use App\Domain\Payments\Gateways\PaymentException;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\PaymentService;
use App\Domain\Shipping\Models\District;
use App\Domain\Support\Money;
use Database\Seeders\LocationSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

beforeEach(function () {
    settings()->set('business.currency', 'BDT'); // bKash, SSLCommerz and aamarPay only take taka
    $this->seed(LocationSeeder::class);
    $this->product = Product::query()->create(['type' => 'simple', 'name' => 'Ghee', 'slug' => 'ghee', 'price' => 100000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $this->product->forceFill(['stock' => 10])->save();

    // An order waiting for its online payment.
    $this->newOrder = fn (): Order => app(PlaceOrder::class)->handle(new OrderRequest(
        checkoutToken: (string) Str::uuid(),
        items: [['product_id' => $this->product->id, 'variant_id' => null, 'quantity' => 1]],
        name: 'Pay Customer', phone: '01712345675', address: 'House 1, Road 1',
        districtId: District::query()->where('name', 'Dhaka')->value('id'), thanaId: null,
        awaitingPayment: true,
    ));

    // A payment that was really paid through the demo gateway.
    $this->paidPayment = function (): Payment {
        $payment = app(PaymentService::class)->start(($this->newOrder)(), 'mock')['payment'];
        MockGateway::decide($payment->attempt_id, true);
        app(PaymentService::class)->process($payment, null, 'reconcile');

        return $payment->fresh();
    };
});

/*
| "Reject" is only for manual (Send Money) payments that are still waiting.
*/

it('refuses to reject a gateway payment by hand', function () {
    $order = ($this->newOrder)();
    $payment = app(PaymentService::class)->start($order, 'mock')['payment'];
    $before = $payment->fresh()->status;

    expect(fn () => app(PaymentService::class)->rejectManual($payment, staff(Role::Admin), 'Not found'))
        ->toThrow(PaymentException::class);

    expect($payment->fresh()->status)->toBe($before)
        ->and($payment->fresh()->status)->not->toBe('failed');
    $this->assertDatabaseMissing('audit_logs', ['action' => 'payment.manual_rejected']);
});

it('refuses to reject a payment that is already paid', function () {
    $payment = ($this->paidPayment)();

    expect(fn () => app(PaymentService::class)->rejectManual($payment, staff(Role::Admin), 'Changed my mind'))
        ->toThrow(PaymentException::class);

    expect($payment->fresh()->status)->toBe('paid')
        ->and($payment->order->fresh()->paid_amount)->toBe($payment->amount);
});

it('still rejects a waiting manual payment', function () {
    settings()->set('payments.manual_accounts', 'bKash: 01700000000');
    settings()->set('payments.manual_enabled', true);
    $order = ($this->newOrder)();
    $payment = app(PaymentService::class)->start($order, 'manual', 'full')['payment'];
    app(PaymentService::class)->submitManual($payment, 'ABC123XYZ', '01812345678');
    $staff = staff(Role::Admin);

    app(PaymentService::class)->rejectManual($payment->fresh(), $staff, 'Money not found');

    expect($payment->fresh()->status)->toBe('failed')
        ->and($payment->fresh()->reviewed_by)->toBe($staff->id);
    $this->assertDatabaseHas('audit_logs', ['action' => 'payment.manual_rejected']);
});

/*
| One refund at a time per payment.
*/

it('refuses a refund while another refund for the same payment is running', function () {
    $payment = ($this->paidPayment)();
    $order = $payment->order;
    $paidBefore = $order->fresh()->paid_amount;

    // Another request holds the lock (a second click, a second tab).
    $lock = Cache::lock('refund:'.$payment->id, 120);
    expect($lock->get())->toBeTrue();

    expect(fn () => app(PaymentService::class)->refund($payment, 30000, 'Damaged item', staff(Role::Admin)))
        ->toThrow(PaymentException::class, 'Another refund');

    expect($payment->refunds()->count())->toBe(0)
        ->and($order->fresh()->paid_amount)->toBe($paidBefore);

    // Once the first one is finished, refunds work again.
    $lock->release();
    app(PaymentService::class)->refund($payment->fresh(), 30000, 'Damaged item', staff(Role::Admin));

    expect($payment->refunds()->count())->toBe(1)
        ->and($order->fresh()->paid_amount)->toBe($paidBefore - 30000);
});

it('does not block refunds of another payment', function () {
    $first = ($this->paidPayment)();
    $second = ($this->paidPayment)();

    $lock = Cache::lock('refund:'.$first->id, 120);
    expect($lock->get())->toBeTrue();

    app(PaymentService::class)->refund($second, 10000, 'Other order', staff(Role::Admin));

    expect($second->refunds()->count())->toBe(1);
    $lock->release();
});

it('frees the refund lock after a refund, also after a refused one', function () {
    $payment = ($this->paidPayment)();
    $order = $payment->order;
    $staff = staff(Role::Admin);

    // Refused (more than was paid): the lock must not stay behind.
    expect(fn () => app(PaymentService::class)->refund($payment, $payment->amount + 1, 'Too much', $staff))
        ->toThrow(PaymentException::class);

    app(PaymentService::class)->refund($payment->fresh(), 30000, 'Part one', $staff);
    app(PaymentService::class)->refund($payment->fresh(), 20000, 'Part two', $staff);

    expect($order->fresh()->paid_amount)->toBe($order->total - 50000)
        ->and($order->fresh()->payment_status)->toBe('partial')
        ->and($payment->fresh()->status)->toBe('paid');

    // Together the refunds can never be more than the payment.
    expect(fn () => app(PaymentService::class)->refund($payment->fresh(), $payment->amount, 'Too much', $staff))
        ->toThrow(PaymentException::class);
    expect($payment->refunds()->count())->toBe(2);
});

it('marks the payment refunded when everything is paid back', function () {
    $payment = ($this->paidPayment)();
    $order = $payment->order;

    app(PaymentService::class)->refund($payment, $payment->amount, 'Order returned', staff(Role::Admin));

    expect($payment->fresh()->status)->toBe('refunded')
        ->and($order->fresh()->paid_amount)->toBe(0)
        ->and($order->fresh()->payment_status)->toBe('refunded');
});

/*
| SSLCommerz: a validation answer that does not name our transaction proves nothing.
*/

it('does not treat an SSLCommerz validation without a transaction reference as paid', function () {
    settings()->set('payments.sslcommerz_store_id', 'testbox');
    settings()->set('payments.sslcommerz_store_password', 'qwerty', secret: true);
    settings()->set('payments.sslcommerz_enabled', true);
    $order = ($this->newOrder)();
    Http::fake(function ($request) use ($order) {
        if (str_contains($request->url(), '/gwprocess/')) {
            return Http::response(['status' => 'SUCCESS', 'GatewayPageURL' => 'https://sandbox.sslcommerz.com/pay/x', 'sessionkey' => 'SK1']);
        }

        // VALID, right amount, but no tran_id: it could be someone else's payment.
        return Http::response(['status' => 'VALID', 'amount' => Money::toDecimal($order->total), 'currency' => Money::currency(), 'bank_tran_id' => 'BANK1']);
    });
    $payment = app(PaymentService::class)->start($order, 'sslcommerz')['payment'];

    $this->post(route('payments.return', ['gateway' => 'sslcommerz', 'attempt' => $payment->attempt_id]), ['val_id' => 'VAL-OF-ANOTHER-PAYMENT', 'status' => 'VALID']);

    expect($payment->fresh()->status)->not->toBe('paid')
        ->and($order->fresh()->paid_amount)->toBe(0)
        ->and($order->fresh()->payment_status)->toBe('unpaid');
    Http::assertSent(fn ($r) => str_contains($r->url(), 'val_id=VAL-OF-ANOTHER-PAYMENT'));
});

it('does not treat an SSLCommerz validation with an empty transaction reference as paid', function () {
    settings()->set('payments.sslcommerz_store_id', 'testbox');
    settings()->set('payments.sslcommerz_store_password', 'qwerty', secret: true);
    settings()->set('payments.sslcommerz_enabled', true);
    $order = ($this->newOrder)();
    Http::fake(function ($request) use ($order) {
        if (str_contains($request->url(), '/gwprocess/')) {
            return Http::response(['status' => 'SUCCESS', 'GatewayPageURL' => 'https://sandbox.sslcommerz.com/pay/x', 'sessionkey' => 'SK1']);
        }

        return Http::response(['status' => 'VALIDATED', 'tran_id' => '', 'amount' => Money::toDecimal($order->total), 'currency' => Money::currency()]);
    });
    $payment = app(PaymentService::class)->start($order, 'sslcommerz')['payment'];

    $this->post(route('payments.return', ['gateway' => 'sslcommerz', 'attempt' => $payment->attempt_id]), ['val_id' => 'VAL1']);

    expect($payment->fresh()->status)->not->toBe('paid')
        ->and($order->fresh()->paid_amount)->toBe(0);
});

it('still accepts an SSLCommerz validation that names our transaction', function () {
    settings()->set('payments.sslcommerz_store_id', 'testbox');
    settings()->set('payments.sslcommerz_store_password', 'qwerty', secret: true);
    settings()->set('payments.sslcommerz_enabled', true);
    $order = ($this->newOrder)();
    Http::fake(function ($request) use ($order) {
        if (str_contains($request->url(), '/gwprocess/')) {
            return Http::response(['status' => 'SUCCESS', 'GatewayPageURL' => 'https://sandbox.sslcommerz.com/pay/x', 'sessionkey' => 'SK1']);
        }

        return Http::response(['status' => 'VALID', 'tran_id' => Payment::query()->value('attempt_id'), 'amount' => Money::toDecimal($order->total), 'currency' => Money::currency(), 'bank_tran_id' => 'BANK1']);
    });
    $payment = app(PaymentService::class)->start($order, 'sslcommerz')['payment'];

    $this->post(route('payments.return', ['gateway' => 'sslcommerz', 'attempt' => $payment->attempt_id]), ['val_id' => 'VAL1']);

    expect($payment->fresh()->status)->toBe('paid')
        ->and($order->fresh()->paid_amount)->toBe($order->total);
});
