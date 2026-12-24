<?php

use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Fraud\OtpService;
use App\Domain\Messaging\Jobs\SendOrderSms;
use App\Domain\Messaging\Models\SmsMessage;
use App\Domain\Messaging\SmsService;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\OrderStatusService;
use App\Domain\Shipping\Models\District;
use App\Domain\Shipping\ShipmentService;
use Database\Seeders\LocationSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(LocationSeeder::class);
    $p = Product::query()->create(['type' => 'simple', 'name' => 'Oil', 'slug' => 'oil', 'price' => 50000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $p->forceFill(['stock' => 20])->save();
    $this->place = fn (string $phone = '01712345675') => app(PlaceOrder::class)->handle(new OrderRequest(
        checkoutToken: (string) Str::uuid(), items: [['product_id' => $p->id, 'variant_id' => null, 'quantity' => 1]],
        name: 'Ayesha Rahman', phone: $phone, address: 'House 1', districtId: District::query()->where('name', 'Dhaka')->value('id'), thanaId: null,
    ));
});

it('sends a Bangla SMS when an order is placed', function () {
    $order = ($this->place)();

    $sms = SmsMessage::query()->where('event', 'order_placed')->firstOrFail();
    expect($sms->phone)->toBe('01712345675')
        ->and($sms->body)->toContain('Ayesha')->toContain($order->order_number)->toContain('৳')
        ->and($sms->status)->toBe('sent')
        ->and($sms->dedupe_key)->toBe('order.'.$order->id.'.order_placed');
});

it('sends shipped and delivered messages with courier details, never twice', function () {
    settings()->set('sms.notify_order_delivered', true);
    $order = ($this->place)();
    $status = app(OrderStatusService::class);
    $status->transition($order, OrderStatus::Confirmed);
    app(ShipmentService::class)->book($order->fresh(), 'mock');
    $status->transition($order->fresh(), OrderStatus::Shipped);
    $status->transition($order->fresh(), OrderStatus::FailedDelivery);
    $status->transition($order->fresh(), OrderStatus::Shipped); // shipped again — no second SMS
    $status->transition($order->fresh(), OrderStatus::Delivered);

    expect(SmsMessage::query()->where('event', 'order_shipped')->count())->toBe(1)
        ->and(SmsMessage::query()->where('event', 'order_shipped')->value('body'))->toContain('Mock')
        ->and(SmsMessage::query()->where('event', 'order_delivered')->count())->toBe(1)
        ->and(SmsMessage::query()->where('event', 'order_confirmed')->count())->toBe(1);
});

it('respects per-event switches and custom templates', function () {
    settings()->set('sms.notify_order_placed', false);
    settings()->set('sms.notify_order_cancelled', true);
    settings()->set('sms.language', 'en');
    settings()->set('sms_templates.order_cancelled_en', 'Sorry {name}, order {order} is cancelled.');

    $order = ($this->place)();
    app(OrderStatusService::class)->transition($order, OrderStatus::Cancelled);

    expect(SmsMessage::query()->where('event', 'order_placed')->exists())->toBeFalse()
        ->and(SmsMessage::query()->where('event', 'order_cancelled')->value('body'))->toBe('Sorry Ayesha, order '.$order->order_number.' is cancelled.');
});

it('retries only temporary provider failures', function () {
    settings()->set('sms.driver', 'bulksmsbd');
    settings()->set('sms.bulksmsbd_api_key', 'key', secret: true);
    settings()->set('sms.bulksmsbd_sender_id', 'SENDER');
    settings()->set('sms.notify_order_placed', false); // place quietly, then send manually
    $order = ($this->place)();

    Http::fake(['bulksmsbd.net/*' => Http::sequence()
        ->push(['response_code' => 1005, 'error_message' => 'Internal'])
        ->push(['response_code' => 202, 'success_message' => 'ok'])
        ->push(['response_code' => 1007, 'error_message' => 'Balance'])]);
    settings()->set('sms.notify_order_confirmed', true);

    (new SendOrderSms($order->id, 'order_confirmed'))->handle(app(SmsService::class));
    expect(SmsMessage::query()->where('event', 'order_confirmed')->value('status'))->toBe('failed');

    (new SendOrderSms($order->id, 'order_confirmed'))->handle(app(SmsService::class));
    $msg = SmsMessage::query()->where('event', 'order_confirmed')->first();
    expect($msg->status)->toBe('sent')->and($msg->attempts)->toBe(2);

    // A permanent error (low balance) is not retried.
    (new SendOrderSms($order->id, 'payment_received'))->handle(app(SmsService::class));
    (new SendOrderSms($order->id, 'payment_received'))->handle(app(SmsService::class));
    expect(SmsMessage::query()->where('event', 'payment_received')->value('attempts'))->toBe(1);
});

it('never stores verification codes in the SMS log', function () {
    $code = app(OtpService::class)->send('01712345678', 'checkout');

    expect(SmsMessage::query()->where('event', 'otp')->value('body'))->not->toContain($code)->toContain('••••••');
});

it('restricts SMS settings and never shows the saved API key', function () {
    settings()->set('sms.bulksmsbd_api_key', 'super-secret-key', secret: true);

    $this->actingAs(staff(Role::Sales))->get(adminUrl('settings/sms'))->assertForbidden();
    $this->actingAs(staff(Role::Admin))->get(adminUrl('settings/sms'))->assertOk()->assertDontSee('super-secret-key');
});
