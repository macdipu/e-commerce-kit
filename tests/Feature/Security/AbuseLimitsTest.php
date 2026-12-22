<?php

use App\Domain\Access\Role;
use App\Domain\Cart\Models\Cart;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Customers\CustomerAccounts;
use App\Domain\Customers\Models\Customer;
use App\Domain\Fraud\OtpException;
use App\Domain\Fraud\OtpLimits;
use App\Domain\Fraud\OtpService;
use App\Domain\Orders\Models\Order;
use App\Domain\Payments\Gateways\MockGateway;
use App\Domain\Payments\PaymentService;
use App\Http\Controllers\Admin\LandingVideoController;
use App\Livewire\Storefront\ProductReviews;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Livewire\Livewire;

/*
| Nobody can fill the shop's disk or database, or spend its SMS balance, by repeating a request.
*/

function temporaryUploadUrl(): string
{
    return URL::temporarySignedRoute('livewire.upload-file', now()->addMinutes(5), [], absolute: false);
}

function shopProduct(): Product
{
    $product = Product::query()->create(['type' => 'simple', 'name' => 'Honey', 'slug' => 'honey', 'price' => 50000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $product->forceFill(['stock' => 10])->save();

    return $product;
}

it('S-056 takes no file from a visitor who is not signed in', function () {
    Storage::fake('tmp-for-tests');

    $this->post(temporaryUploadUrl(), ['files' => [UploadedFile::fake()->image('a.jpg', 50, 50)]])->assertForbidden();

    expect(Storage::disk('tmp-for-tests')->allFiles())->toBe([]);
});

it('S-057 lets a signed-in shopper upload a few photos an hour, not hundreds, and few at once', function () {
    Storage::fake('tmp-for-tests');
    $customer = Customer::query()->create(['phone' => '01712345678']);
    $this->actingAs($customer, 'customer');

    $this->post(temporaryUploadUrl(), ['files' => array_fill(0, 6, UploadedFile::fake()->image('a.jpg', 50, 50))])->assertStatus(422);
    $statuses = [];
    for ($i = 0; $i < 25; $i++) {
        $statuses[] = $this->post(temporaryUploadUrl(), ['files' => [UploadedFile::fake()->image('a.jpg', 50, 50)]])->status();
    }

    expect($statuses[0])->toBe(200)->and(end($statuses))->toBe(429);
});

it('S-058 lets staff upload product photos', function () {
    Storage::fake('tmp-for-tests');
    $this->actingAs(staff(Role::Admin));

    $this->post(temporaryUploadUrl(), ['files' => array_fill(0, 8, UploadedFile::fake()->image('a.jpg', 50, 50))])->assertOk();
});

it('S-059 keeps only a few unfinished landing videos per staff member', function () {
    $dir = LandingVideoController::partsDir();
    File::deleteDirectory($dir);
    $this->actingAs(staff(Role::Admin));

    for ($i = 0; $i < 6; $i++) {
        $this->post(route('admin.landing.video'), [
            'upload_id' => md5('video'.$i), 'index' => 0, 'total' => 5,
            'chunk' => UploadedFile::fake()->create('part.bin', 50),
        ])->assertOk();
    }

    expect(count(glob($dir.'/*.part')))->toBeLessThanOrEqual(LandingVideoController::MAX_UNFINISHED);
    File::deleteDirectory($dir);
});

it('S-074 refuses an oversized webhook and does not store notices for unknown payments', function () {
    $this->postJson('/webhooks/payments/sslcommerz/ipn', ['tran_id' => 'X', 'junk' => str_repeat('a', 400_000)])->assertStatus(413);
    $this->post('/webhooks/payments/sslcommerz/ipn', ['tran_id' => 'NOBODY', 'val_id' => '1'])->assertOk();

    expect(DB::table('payment_events')->count())->toBe(0);
});

it('S-085 counts every SMS code request even when many arrive at the same moment', function () {
    $sent = 0;
    // Another request slips in between the check and the count, over and over.
    RateLimiter::shouldReceive('tooManyAttempts')->andReturn(false);
    RateLimiter::shouldReceive('availableIn')->andReturn(600);
    $hits = [];
    RateLimiter::shouldReceive('hit')->andReturnUsing(function (string $key) use (&$hits) {
        return $hits[$key] = ($hits[$key] ?? 0) + 1;
    });
    for ($i = 0; $i < OtpLimits::PER_PHONE_10_MIN + 2; $i++) {
        try {
            app(OtpService::class)->send('01712345678', 'account');
            $sent++;
        } catch (OtpException) {
        }
    }

    expect($sent)->toBe(OtpLimits::PER_PHONE_10_MIN);
});

it('S-086 limits how fast one connection can call page components', function () {
    $url = Livewire::getUpdateUri();
    RateLimiter::increment('livewire-calls:127.0.0.1', 60, 100_000);

    $this->postJson($url, ['components' => []])->assertStatus(429);
});

it('S-087 deletes expired carts, and keeps current ones', function () {
    $old = Cart::query()->create(['token' => Str::random(40), 'expires_at' => now()->subDays(2)]);
    $new = Cart::query()->create(['token' => Str::random(40), 'expires_at' => now()->addDays(20)]);

    $this->artisan('hellosquare:prune')->assertSuccessful();

    expect(Cart::query()->find($old->id))->toBeNull()->and(Cart::query()->find($new->id))->not->toBeNull();
});

it('REV-012 asks a shopper without a mobile number to add one before reviewing', function () {
    $product = shopProduct();
    $customer = new Customer;
    $customer->forceFill(['google_id' => 'g-1', 'name' => 'Google Shopper'])->save();
    $this->actingAs($customer->fresh(), 'customer');
    expect(app(CustomerAccounts::class)->current()?->phone)->toBeNull();

    Livewire::test(ProductReviews::class, ['productId' => $product->id])
        ->set('body', 'Really good honey, thank you.')->call('submit')->assertHasErrors('body');
});

it('PAY-077 shows an order as paid after the extra of a double payment is given back', function () {
    $product = shopProduct();
    $order = app(PlaceOrder::class)->handle(new OrderRequest(
        checkoutToken: (string) Str::uuid(), items: [['product_id' => $product->id, 'variant_id' => null, 'quantity' => 1]],
        name: 'Pay Twice', phone: '01712345675', address: 'House 1, Road 1', districtId: null, thanaId: null, awaitingPayment: true,
    ));
    $service = app(PaymentService::class);
    $payments = [$service->start($order->fresh(), 'mock')['payment'], $service->start($order->fresh(), 'mock')['payment']];
    foreach ($payments as $payment) {
        MockGateway::decide($payment->attempt_id, true);
        $service->process($payment, null, 'reconcile');
    }
    $order = Order::query()->findOrFail($order->id);
    expect($order->paid_amount)->toBe($order->total * 2);

    $service->refund($payments[1]->fresh(), $order->total, 'Paid twice', staff(Role::SuperAdmin));

    expect($order->fresh()->paid_amount)->toBe($order->total)->and($order->fresh()->payment_status)->toBe('paid');
});
