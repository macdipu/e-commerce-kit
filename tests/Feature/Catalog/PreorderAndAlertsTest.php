<?php

use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductAlert;
use App\Domain\Catalog\Services\InventoryService;
use App\Domain\Catalog\Services\ProductAlerts;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\CheckoutException;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Landing\Models\LandingPage;
use App\Domain\Messaging\Models\SmsMessage;
use App\Domain\Orders\Models\Order;
use App\Domain\Payments\PaymentService;
use App\Domain\Shipping\Models\District;
use App\Livewire\Admin\Products\Form;
use App\Livewire\Storefront\LandingOrder;
use App\Livewire\Storefront\OrderPayment;
use App\Livewire\Storefront\ProductPurchase;
use Database\Seeders\LocationSeeder;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(fn () => $this->seed(LocationSeeder::class));

function catalogProduct(int $stock = 0, array $attrs = []): Product
{
    $p = Product::query()->create(array_merge(['type' => 'simple', 'name' => 'Winter Jacket', 'slug' => 'jacket-'.strtolower(Str::random(5)), 'price' => 200000, 'status' => 'active', 'published_at' => now()->subDay()], $attrs));
    $p->forceFill(['stock' => $stock])->save();

    return $p;
}

function preorderRequest(array $items, array $overrides = []): OrderRequest
{
    return new OrderRequest(...array_merge([
        'checkoutToken' => (string) Str::uuid(),
        'items' => $items,
        'name' => 'Ayesha Rahman',
        'phone' => '01712345678',
        'address' => 'House 1, Road 2',
        'districtId' => null,
        'thanaId' => null,
    ], $overrides));
}

it('takes a pre-order with no stock, asks for the advance, and releases the order once paid', function () {
    $product = catalogProduct(0, ['preorder_mode' => 'preorder', 'preorder_advance_percent' => 50]);

    $order = app(PlaceOrder::class)->handle(preorderRequest([['product_id' => $product->id, 'variant_id' => null, 'quantity' => 2]]));

    expect($order->is_preorder)->toBeTrue()->and($order->advance_percent)->toBe(50)
        ->and($order->status->value)->toBe('payment_pending')
        ->and($product->fresh()->stock)->toBe(-2)       // two units owed
        ->and(OrderPayment::purposeFor($order))->toBe('preorder')
        ->and(app(PaymentService::class)->amountFor($order, 'preorder'))->toBe((int) ceil($order->total / 2 / 100) * 100);

    $payment = app(PaymentService::class)->start($order, 'mock', 'preorder')['payment'];
    $this->post(route('payments.mock.decide', $payment->attempt_id), ['result' => 'pay']);
    $this->get(route('payments.return', ['gateway' => 'mock', 'attempt' => $payment->attempt_id]));

    expect($order->fresh()->status->value)->toBe('pre_order')->and($order->fresh()->payment_status)->toBe('partial');
});

it('asks for the full amount when the pre-order is 100% or paid online', function () {
    $product = catalogProduct(0, ['preorder_mode' => 'preorder', 'preorder_advance_percent' => 100]);
    $order = app(PlaceOrder::class)->handle(preorderRequest([['product_id' => $product->id, 'variant_id' => null, 'quantity' => 1]]));
    expect(OrderPayment::purposeFor($order))->toBe('full');
});

it('refuses a pre-order when the shop cannot take any advance payment', function () {
    settings()->set('payments.mock_enabled', false);
    $product = catalogProduct(0, ['preorder_mode' => 'preorder']);

    expect(fn () => app(PlaceOrder::class)->handle(preorderRequest([['product_id' => $product->id, 'variant_id' => null, 'quantity' => 1]])))
        ->toThrow(CheckoutException::class, 'Pre-orders need an advance payment');
});

it('does not sell a coming-soon product, and takes waitlist sign-ups instead', function () {
    $product = catalogProduct(5, ['preorder_mode' => 'waitlist', 'preorder_note' => 'Arrives in January']);

    Livewire::test(ProductPurchase::class, ['productId' => $product->id])
        ->assertSee('Coming soon')->assertSee('Arrives in January')->assertSee('Join the pre-order waitlist')->assertDontSee('Buy now')
        ->set('alertName', 'Rahim')->set('alertPhone', '+8801712345678')->call('joinAlert')
        ->assertHasNoErrors()->assertSee('You are on the waitlist');

    expect(fn () => app(PlaceOrder::class)->handle(preorderRequest([['product_id' => $product->id, 'variant_id' => null, 'quantity' => 1]])))
        ->toThrow(CheckoutException::class);
    $alert = ProductAlert::query()->sole();
    expect($alert->kind)->toBe('preorder_waitlist')->and($alert->phone)->toBe('01712345678')->and($alert->name)->toBe('Rahim');
});

it('texts the waitlist once when the owner opens the pre-order', function () {
    $product = catalogProduct(0, ['preorder_mode' => 'waitlist']);
    ProductAlert::query()->create(['product_id' => $product->id, 'kind' => 'preorder_waitlist', 'phone' => '01712345678']);

    Livewire::actingAs(staff(Role::Admin))->test(Form::class, ['product' => $product->fresh()])
        ->set('preorderMode', 'preorder')->set('preorderAdvancePercent', 50)->call('save')->assertHasNoErrors();

    expect(SmsMessage::query()->where('event', 'preorder_open')->sole()->body)->toContain('Winter Jacket')->toContain($product->url())
        ->and(ProductAlert::query()->sole()->notified_at)->not->toBeNull();

    // Saving again sends nothing more.
    Livewire::actingAs(staff(Role::Admin))->test(Form::class, ['product' => $product->fresh()])->call('save');
    expect(SmsMessage::query()->where('event', 'preorder_open')->count())->toBe(1);
});

it('lets shoppers ask for an SMS when out of stock and sends it when stock is added', function () {
    $product = catalogProduct(0);

    Livewire::test(ProductPurchase::class, ['productId' => $product->id])
        ->assertSee('Tell me when it is back')
        ->set('alertPhone', '01812345678')->call('joinAlert')->assertSee('Done!');
    Livewire::test(ProductPurchase::class, ['productId' => $product->id])
        ->set('alertPhone', '01812345678')->call('joinAlert'); // same number again: still one sign-up
    expect(ProductAlert::query()->count())->toBe(1);

    app(InventoryService::class)->adjust($product, null, 5, 'restock');

    expect(SmsMessage::query()->where('event', 'back_in_stock')->sole()->phone)->toBe('01812345678')
        ->and(ProductAlert::query()->sole()->notified_at)->not->toBeNull();

    // A later restock does not text again.
    app(InventoryService::class)->adjust($product, null, -5, 'correction');
    app(InventoryService::class)->adjust($product, null, 3, 'restock');
    expect(SmsMessage::query()->where('event', 'back_in_stock')->count())->toBe(1);
});

it('runs a landing page as a waitlist, then as a pre-order page with its own advance', function () {
    $product = catalogProduct(0);
    $page = LandingPage::query()->create(['title' => 'Jacket launch', 'slug' => 'jacket-launch', 'status' => 'active', 'settings' => ['preorder_mode' => 'waitlist']]);
    $page->products()->create(['product_id' => $product->id, 'default_quantity' => 1, 'is_preselected' => true]);

    Livewire::test(LandingOrder::class, ['pageId' => $page->id])
        ->assertSee('Join the pre-order waitlist')
        ->set('phone', '01912345678')->call('joinWaitlist')->assertSee('You are on the waitlist');
    expect(ProductAlert::query()->sole()->landing_page_id)->toBe($page->id);

    $page->forceFill(['settings' => ['preorder_mode' => 'preorder', 'preorder_advance_percent' => 100]])->save();
    app(ProductAlerts::class)->notifyLanding($page);
    expect(SmsMessage::query()->where('event', 'preorder_open')->sole()->body)->toContain($page->url());

    Livewire::test(LandingOrder::class, ['pageId' => $page->id])
        ->assertSee('Pre-order now')->assertDontSee('Add to cart and keep shopping')
        ->set('name', 'Karim Uddin')->set('phone', '01912345678')->set('address', 'House 5, Road 9')
        ->set('districtId', District::query()->value('id'))
        ->call('placeOrder')->assertHasNoErrors();

    $order = Order::query()->sole();
    expect($order->is_preorder)->toBeTrue()->and($order->advance_percent)->toBe(100)->and($product->fresh()->stock)->toBe(-1);
});

it('pre-fills the WhatsApp order message with the shop, product, price, SKU and link', function () {
    settings()->set('business.whatsapp', '01712345678');
    settings()->set('business.site_name', 'Kurre Kurre');
    $product = catalogProduct(5, ['sku' => 'A000009', 'price' => 250000]);

    $text = "Hello! Kurre Kurre, I'm interested in:\nProduct: Winter Jacket\nPrice: 2500\nSKU: A000009\nProduct URL: ".$product->url();
    Livewire::test(ProductPurchase::class, ['productId' => $product->id])
        ->assertSeeHtml('https://wa.me/8801712345678?text='.rawurlencode($text));
});
