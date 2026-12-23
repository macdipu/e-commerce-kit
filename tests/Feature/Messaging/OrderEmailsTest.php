<?php

use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Messaging\Jobs\SendOrderEmail;
use App\Domain\Messaging\Mail\OrderMail;
use App\Domain\Messaging\Models\EmailMessage;
use App\Domain\Messaging\OrderEmails;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderStatusService;
use App\Domain\Returns\CustomerRequests;
use App\Domain\Returns\Models\CustomerRequest;
use App\Domain\Shipping\Models\District;
use App\Livewire\Admin\Settings\Email;
use Database\Seeders\LocationSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Livewire\Livewire;

/* | E-mails to customers about their order (Settings → Email → Customer emails). */

beforeEach(function () {
    $this->seed(LocationSeeder::class);
    $p = Product::query()->create(['type' => 'simple', 'name' => 'Black Seed Oil', 'slug' => 'oil', 'price' => 50000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $p->forceFill(['stock' => 50])->save();
    $n = 0;
    $this->place = function (?string $email = 'buyer@example.com', string $name = 'Rahima win-prize.example') use ($p, &$n): Order {
        return app(PlaceOrder::class)->handle(new OrderRequest(
            checkoutToken: (string) Str::uuid(), items: [['product_id' => $p->id, 'variant_id' => null, 'quantity' => 2]],
            name: $name, phone: '0171234567'.($n++ % 10), address: 'House 1 secret lane', email: $email,
            districtId: District::query()->where('name', 'Dhaka')->value('id'), thanaId: null,
        ))->fresh();
    };
    $this->on = fn (string ...$events) => array_map(fn ($e) => settings()->set('mail.notify_'.$e, true), $events);
    Mail::fake();
});

it('sends nothing until the owner switches it on', function () {
    ($this->place)();

    Mail::assertNothingSent();
    expect(EmailMessage::query()->count())->toBe(0);
});

it('confirms an order in the shop language, with a private link and nothing the buyer typed', function () {
    config(['hellosquare.shop_locale' => 'bn', 'app.locale' => 'en']); // staff may use the admin in English
    ($this->on)('order_placed');
    $order = ($this->place)();

    Mail::assertSent(OrderMail::class, function (OrderMail $mail) use ($order) {
        $mail->assertHasTo('buyer@example.com');
        $mail->assertSeeInHtml('আমরা আপনার অর্ডার পেয়েছি');
        $mail->assertSeeInHtml($order->tracking_key);
        $mail->assertSeeInHtml('Black Seed Oil');
        $mail->assertSeeInText($order->tracking_key);
        foreach (['win-prize', 'secret lane', $order->shipping_phone] as $typed) {
            $mail->assertDontSeeInHtml($typed);
            $mail->assertDontSeeInText($typed);
        }

        return $mail->locale === 'bn';
    });
    expect(EmailMessage::query()->sole()->status)->toBe('sent');
});

it('needs an address, and never sends the same e-mail twice', function () {
    ($this->on)('order_placed');
    ($this->place)(null);
    Mail::assertNothingSent();

    $order = ($this->place)();
    SendOrderEmail::dispatchSync($order->id, 'order_placed');
    Mail::assertSentCount(1);
});

it('tells about sending, delivery and cancelling', function () {
    ($this->on)('order_shipped', 'order_delivered', 'order_cancelled');
    $status = app(OrderStatusService::class);
    $order = ($this->place)();
    foreach ([OrderStatus::Confirmed, OrderStatus::ReadyToShip, OrderStatus::Shipped, OrderStatus::Delivered] as $step) {
        $status->transition($order, $step);
    }
    $status->transition(($this->place)(), OrderStatus::Cancelled);

    expect(EmailMessage::query()->orderBy('id')->pluck('event')->all())->toBe(['order_shipped', 'order_delivered', 'order_cancelled']);
});

it('sends the answer to a request, and one e-mail for a cancel that was accepted', function () {
    ($this->on)('order_cancelled', 'request_answered');
    $requests = app(CustomerRequests::class);
    $by = staff(Role::Manager);
    $ask = function () use ($requests): CustomerRequest {
        $order = ($this->place)();
        app(OrderStatusService::class)->transition($order, OrderStatus::Confirmed);
        $requests->cancel($order->fresh(), 'Other', null, null);

        return CustomerRequest::query()->latest('id')->first();
    };
    $requests->refuse($ask(), 'It is already packed', $by);
    Mail::assertSent(OrderMail::class, function (OrderMail $m) {
        $m->assertSeeInHtml('It is already packed');

        return true;
    });
    $requests->approve($ask(), null, $by);

    expect(EmailMessage::query()->pluck('event')->all())->toBe(['request_answered', 'request_answered']);
});

it('limits e-mails to one address and for the whole shop', function () {
    ($this->on)('order_placed');
    foreach (range(1, OrderEmails::PLACED_PER_ADDRESS_DAY + 2) as $i) {
        ($this->place)('Victim@example.com');
    }
    Mail::assertSentCount(OrderEmails::PLACED_PER_ADDRESS_DAY);

    settings()->set('mail.daily_limit', OrderEmails::PLACED_PER_ADDRESS_DAY + 1);
    ($this->place)('a@example.com');
    ($this->place)('b@example.com');
    Mail::assertSentCount(OrderEmails::PLACED_PER_ADDRESS_DAY + 1);
});

it('keeps the order when the mail server fails, and can try again', function () {
    ($this->on)('order_placed');
    $fake = Mail::getFacadeRoot();
    Mail::shouldReceive('to')->once()->andThrow(new RuntimeException('550 buyer@example.com refused'));
    $order = ($this->place)();

    $row = EmailMessage::query()->sole();
    expect($order->exists)->toBeTrue()->and($row->status)->toBe('failed')->and($row->error)->not->toContain('buyer@example.com');

    Mail::swap($fake);
    SendOrderEmail::dispatchSync($order->id, 'order_placed');
    Mail::assertSentCount(1);
    expect($row->fresh()->status)->toBe('sent')->and($row->fresh()->attempts)->toBe(2);
});

it('does not write order links to the log while sending is off', function () {
    ($this->on)('order_placed');
    settings()->set('mail.mailer', 'off');
    ($this->place)();

    Mail::assertNothingSent();
});

it('is switched on in Settings → Email, by staff who may change settings', function () {
    Livewire::actingAs(staff(Role::Sales))->test(Email::class)->assertForbidden();
    Livewire::actingAs(staff(Role::SuperAdmin))->test(Email::class)->assertSet('notify.order_placed', false)
        ->set('notify.order_placed', true)->call('save')->assertHasNoErrors();

    expect(OrderEmails::isEnabled('order_placed'))->toBeTrue()->and(OrderEmails::isEnabled('order_shipped'))->toBeFalse();
});
