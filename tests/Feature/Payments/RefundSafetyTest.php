<?php

use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Payments\Events\RefundIssued;
use App\Domain\Payments\Gateways\PaymentException;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Models\Refund;
use App\Domain\Payments\PaymentService;
use App\Domain\Shipping\Models\District;
use App\Livewire\Admin\Orders\Show;
use Database\Seeders\LocationSeeder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;

/*
| Refunds and bKash notices: the books only change when the money really moved.
*/

beforeEach(function () {
    $this->seed(LocationSeeder::class);
    foreach (['bkash_username' => 'u', 'bkash_password' => 'p', 'bkash_app_key' => 'ak', 'bkash_app_secret' => 'as'] as $k => $v) {
        settings()->set('payments.'.$k, $v, secret: true);
    }
    settings()->set('payments.bkash_enabled', true);
    $product = Product::query()->create(['type' => 'simple', 'name' => 'Ghee', 'slug' => 'ghee', 'price' => 100000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $product->forceFill(['stock' => 10])->save();
    $this->order = app(PlaceOrder::class)->handle(new OrderRequest(
        checkoutToken: (string) Str::uuid(),
        items: [['product_id' => $product->id, 'variant_id' => null, 'quantity' => 1]],
        name: 'Refund Customer', phone: '01712345675', address: 'House 1, Road 1',
        districtId: District::query()->where('name', 'Dhaka')->value('id'), thanaId: null, awaitingPayment: true,
    ));
    $this->payment = tap((new Payment)->forceFill([
        'order_id' => $this->order->id, 'gateway' => 'bkash', 'purpose' => 'full', 'attempt_id' => 'HSREFUND0001',
        'gateway_payment_id' => 'PID1', 'gateway_trx_id' => 'TRX1', 'amount' => $this->order->total, 'currency' => \App\Domain\Support\Money::currency(), 'status' => 'paid', 'expires_at' => now()->addDay(),
    ]))->save();
    $this->order->forceFill(['paid_amount' => $this->order->total, 'payment_status' => 'paid'])->save();
    $this->admin = staff(Role::Admin);
    $this->refund = fn (?int $amount = null) => app(PaymentService::class)->refund($this->payment->fresh(), $amount ?? $this->order->total, 'Out of stock', $this->admin);
    $this->token = ['*/auth/grant-token' => Http::response(['id_token' => 'tok', 'expires_in' => 3600])];
});

it('lets a refund be tried again after the bKash login failed', function () {
    Http::fakeSequence('*/auth/grant-token')->push(['statusMessage' => 'Invalid'], 401)->push(['id_token' => 'tok', 'expires_in' => 3600]);
    Http::fake(['*/refund/payment/transaction' => Http::response(['refundTrxId' => 'R1', 'refundTransactionStatus' => 'Completed'])]);

    expect($this->refund)->toThrow(PaymentException::class, 'bKash login failed');
    expect(Refund::query()->value('status'))->toBe('failed')
        ->and($this->order->fresh()->paid_amount)->toBe($this->order->total);

    expect(($this->refund)()->status)->toBe('refunded')
        ->and($this->order->fresh()->paid_amount)->toBe(0);
});

it('does not count a refund that bKash never confirmed', function (Closure $answer) {
    Event::fake([RefundIssued::class]);
    Http::fake($this->token + ['*/refund/payment/transaction' => $answer]);

    expect(($this->refund)()->status)->toBe('processing');

    $order = $this->order->fresh();
    expect($order->paid_amount)->toBe($order->total)->and($order->payment_status)->toBe('paid')
        ->and($this->payment->fresh()->status)->toBe('paid');
    Event::assertNotDispatched(RefundIssued::class);
    expect($this->refund)->toThrow(PaymentException::class, 'still unclear'); // never sent twice by accident
})->with([
    'no answer' => [fn () => throw new ConnectionException('timed out')],
    'gateway timeout' => [fn () => Http::response('<html>504</html>', 504)],
]);

it('takes the money off once staff saw that the unclear refund was sent', function () {
    Event::fake([RefundIssued::class]);
    Http::fake($this->token + ['*/refund/payment/transaction' => fn () => throw new ConnectionException('timed out')]);

    $page = Livewire::actingAs($this->admin)->test(Show::class, ['order' => $this->order])
        ->set('refundAmount', '300')->set('refundReason', 'Damaged')
        ->call('refundPayment', $this->payment->id)
        ->assertHasErrors('payment')->assertSee('Money was sent');
    $page->call('settleRefund', Refund::query()->value('id'), true)->assertDontSee('Money was sent');

    $order = $this->order->fresh();
    expect($order->paid_amount)->toBe($order->total - 30000)->and($order->payment_status)->toBe('partial')
        ->and($this->payment->fresh()->status)->toBe('paid');
    Event::assertDispatchedTimes(RefundIssued::class, 1);

    // A second click changes nothing.
    $page->call('settleRefund', Refund::query()->value('id'), true)->assertHasErrors('payment');
    expect($this->order->fresh()->paid_amount)->toBe($order->total - 30000);
});

it('frees the amount when the unclear refund was not sent', function () {
    Http::fake($this->token + ['*/refund/payment/transaction' => Http::sequence()->push('', 502)->push(['refundTrxId' => 'R1'])]);
    app(PaymentService::class)->settleRefund(($this->refund)(), false, $this->admin);

    expect($this->order->fresh()->paid_amount)->toBe($this->order->total)
        ->and(($this->refund)()->status)->toBe('refunded')
        ->and($this->order->fresh()->paid_amount)->toBe(0);
});

it('settles an old unclear refund that was already taken off the order', function (bool $sent) {
    Event::fake([RefundIssued::class]);
    $refund = tap((new Refund)->forceFill(['payment_id' => $this->payment->id, 'refund_ref' => 'RFOLD', 'amount' => $this->order->total, 'status' => 'processing', 'reason' => 'Old']))->save();
    $this->order->forceFill(['paid_amount' => 0, 'payment_status' => 'refunded'])->save();
    $this->payment->forceFill(['status' => 'refunded'])->save();

    app(PaymentService::class)->settleRefund($refund, $sent, $this->admin);

    expect($this->order->fresh()->paid_amount)->toBe($sent ? 0 : $this->order->total)
        ->and($this->payment->fresh()->status)->toBe($sent ? 'refunded' : 'paid');
    Event::assertNotDispatched(RefundIssued::class);
})->with(['sent' => true, 'not sent' => false]);

it('settles refunds only with the payments permission and only on this order', function () {
    $refund = tap((new Refund)->forceFill(['payment_id' => $this->payment->id, 'refund_ref' => 'RFX', 'amount' => 1000, 'status' => 'processing', 'reason' => 'x']))->save();

    Livewire::actingAs(staff(Role::Sales))->test(Show::class, ['order' => $this->order])->call('settleRefund', $refund->id, true)->assertForbidden();
    expect($refund->fresh()->status)->toBe('processing');
});

// ---- bKash notices (Amazon SNS sends JSON as text/plain) ----------------

it('reads a bKash notice sent as plain text', function () {
    $this->payment->forceFill(['status' => 'pending', 'gateway_trx_id' => null])->save();
    $this->order->forceFill(['paid_amount' => 0, 'payment_status' => 'unpaid'])->save();
    Http::fake($this->token + ['*/query/payment' => Http::response([
        'paymentId' => 'PID1', 'trxId' => 'TRX9', 'transactionStatus' => 'Completed', 'amount' => number_format($this->order->total / 100, 2, '.', ''),
        'currency' => \App\Domain\Support\Money::currency(), 'merchantInvoiceNumber' => 'HSREFUND0001',
    ])]);
    $body = (string) json_encode(['Type' => 'Notification', 'MessageId' => 'm1', 'Message' => json_encode(['merchantInvoiceNumber' => 'HSREFUND0001'])]);
    $send = fn () => $this->call('POST', route('webhooks.payment.ipn', 'bkash'), server: ['CONTENT_TYPE' => 'text/plain; charset=UTF-8'], content: $body);

    $send()->assertOk()->assertJsonMissing(['duplicate' => true]);
    expect($this->payment->fresh()->status)->toBe('paid')
        ->and($this->order->fresh()->paid_amount)->toBe($this->order->total)
        ->and((string) DB::table('payment_events')->value('payload'))->toContain('HSREFUND0001');

    $send()->assertOk()->assertJson(['duplicate' => true]);
    expect($this->order->fresh()->paid_amount)->toBe($this->order->total);
});

it('confirms the notice address only on Amazon’s own address', function (string $url, bool $opened) {
    Http::fake();
    $this->call('POST', route('webhooks.payment.ipn', 'bkash'), server: ['CONTENT_TYPE' => 'text/plain'], content: (string) json_encode(['Type' => 'SubscriptionConfirmation', 'SubscribeURL' => $url]))->assertOk();

    $opened ? Http::assertSentCount(1) : Http::assertNothingSent();
})->with([
    'Amazon' => ['https://sns.ap-southeast-1.amazonaws.com/?Action=ConfirmSubscription&TopicArn=arn:aws:sns:x&Token=abc', true],
    'another site' => ['https://evil.example/?x=1', false],
    'look-alike' => ['https://sns.ap-southeast-1.amazonaws.com.evil.example/?x=1', false],
    'user part' => ['https://sns.ap-southeast-1.amazonaws.com@evil.example/?x=1', false],
    'inside the network' => ['http://127.0.0.1/?x=1', false],
]);
