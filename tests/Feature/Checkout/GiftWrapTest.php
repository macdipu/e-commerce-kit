<?php

use App\Domain\Access\Role;
use App\Domain\Cart\CartService;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\CheckoutException;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Orders\Models\Order;
use App\Domain\OrderSync\Drivers\EcomDrive;
use App\Domain\Returns\ReturnedGoods;
use App\Domain\Shipping\Models\District;
use App\Livewire\Admin\Orders\Create;
use App\Livewire\Admin\Orders\Edit;
use App\Livewire\Admin\Settings\Delivery;
use App\Livewire\Storefront\Checkout;
use Database\Seeders\LocationSeeder;
use Illuminate\Support\Str;
use Livewire\Livewire;

/* | Gift wrap: a price per order, a message, and a slip without prices. */

beforeEach(function () {
    $this->seed(LocationSeeder::class);
    $this->ghee = Product::query()->create(['type' => 'simple', 'name' => 'Ghee', 'slug' => 'ghee', 'price' => 98700, 'track_stock' => true, 'status' => 'active', 'published_at' => now()->subDay()]);
    $this->ghee->forceFill(['stock' => 20])->save();
    $this->dhaka = District::query()->where('name', 'Dhaka')->value('id');
    settings()->set('checkout.gift_wrap', true);
    settings()->set('checkout.gift_price', 5000);
    $this->place = fn (bool $gift = true, ?string $message = 'Happy <b>birthday</b>!'): Order => app(PlaceOrder::class)->handle(new OrderRequest(
        checkoutToken: (string) Str::uuid(), items: [['product_id' => $this->ghee->id, 'variant_id' => null, 'quantity' => 2]],
        name: 'Rahima', phone: '01712345678', address: 'House 4', districtId: $this->dhaka, thanaId: null, gift: $gift, giftMessage: $message,
    ))->fresh();
});

it('adds the shop price once at checkout and shows it before ordering', function () {
    app(CartService::class)->add($this->ghee, null, 2);
    Livewire::test(Checkout::class)->assertSee(__('This is a gift, please wrap it'))
        ->set('name', 'Rahima')->set('phone', '01712345675')->set('address', 'Road 1, House 2')->set('districtId', $this->dhaka)
        ->set('gift', true)->set('giftMessage', str_repeat('x', 301))->call('placeOrder')->assertHasErrors('giftMessage')
        ->set('giftMessage', 'Eid Mubarak')->assertSee('৳50')->call('placeOrder')->assertHasNoErrors();

    $order = Order::query()->sole();
    expect($order->is_gift)->toBeTrue()->and($order->gift_charge)->toBe(5000)->and($order->gift_message)->toBe('Eid Mubarak')
        ->and($order->total)->toBe($order->subtotal + $order->delivery_charge + 5000);
});

it('is not offered while it is off, and an order never hides that', function () {
    settings()->set('checkout.gift_wrap', false);
    app(CartService::class)->add($this->ghee, null, 1);
    Livewire::test(Checkout::class)->assertDontSee(__('This is a gift, please wrap it'))->set('gift', true)->assertSet('gift', false);

    expect(fn () => ($this->place)())->toThrow(CheckoutException::class)->and(Order::query()->count())->toBe(0);
});

it('keeps no message without the wrapping, and wraps for free without a price', function () {
    $plain = ($this->place)(false);
    settings()->set('checkout.gift_price', 0);
    $free = ($this->place)();

    expect([$plain->is_gift, $plain->gift_charge, $plain->gift_message])->toBe([false, 0, null])
        ->and([$free->is_gift, $free->gift_charge, $free->gift_message])->toBe([true, 0, 'Happy birthday!']);
});

it('prints a gift slip with the message and items but no price, phone or payment', function () {
    $order = ($this->place)();
    $this->actingAs(staff(Role::Manager));

    $slip = $this->get(route('admin.orders.invoices', ['ids' => $order->id, 'type' => 'gift']))->assertOk()
        ->assertSee('Happy birthday!')->assertSee('Ghee')->assertSee('Rahima')
        ->assertDontSee('Powered by HelloSquare')
        ->assertDontSee('01712345678')->assertDontSee('House 4')->assertDontSee('Cash on delivery');
    $sheet = Str::before(Str::after($slip->getContent(), 'id="pd-sheets"'), '</main>');
    expect($sheet)->not->toContain('৳')->not->toContain('987')->not->toContain('1,974');

    $this->get(route('admin.orders.invoices', ['ids' => $order->id]))->assertOk()->assertSee('Gift wrap')->assertDontSee('Happy birthday!');
    $this->get(route('admin.orders.show', $order))->assertOk()->assertSee('This is a gift: wrap it.')->assertSee('Happy birthday!');
});

it('lets staff add it to a phone order and change it later, at the price it was sold for', function () {
    $by = staff(Role::Admin);
    Livewire::actingAs($by)->test(Create::class)->call('addItem', $this->ghee->id)
        ->set('name', 'Karim')->set('phone', '01812345678')->set('address', 'House 1')->set('districtId', $this->dhaka)
        ->set('gift', true)->set('giftMessage', 'From Dhaka')->call('save')->assertHasNoErrors();
    $order = Order::query()->sole();
    expect($order->gift_charge)->toBe(5000);
    $without = $order->total - 5000;

    settings()->set('checkout.gift_price', 9000);
    settings()->set('checkout.gift_wrap', false);
    Livewire::test(Edit::class, ['order' => $order])->assertSet('gift', true)->set('giftMessage', 'From Sylhet')->call('save')->assertHasNoErrors();
    expect($order->fresh()->total)->toBe($without + 5000)->and($order->fresh()->gift_message)->toBe('From Sylhet');

    Livewire::test(Edit::class, ['order' => $order->fresh()])->set('gift', false)->call('save')->assertHasNoErrors();
    expect($order->fresh()->total)->toBe($without)->and($order->fresh()->gift_message)->toBeNull();

    // Off in the shop now: it cannot be added again, whatever the form sends.
    Livewire::test(Edit::class, ['order' => $order->fresh()])->set('gift', true)->call('save');
    expect($order->fresh()->is_gift)->toBeFalse();
});

it('is not part of what returned goods are worth, and reaches EcomDrive', function () {
    $order = ($this->place)()->load('items');
    $payload = app(EcomDrive::class)->orderPayload($order);

    expect(ReturnedGoods::worth($order, [$order->items[0]->id => 2]))->toBe(98700 * 2)
        ->and(collect($payload['products'])->sum(fn ($p) => $p['price'] * $p['quantity']) + $payload['deliveryCharge'])->toEqual($order->total / 100)
        ->and($payload['note'])->toContain('Happy birthday!');
});

it('is switched on with its price in Settings → Delivery & checkout', function () {
    Livewire::actingAs(staff(Role::SuperAdmin))->test(Delivery::class)->assertSet('giftPrice', '50')
        ->set('giftPrice', 'abc')->call('save')->assertHasErrors('giftPrice')
        ->set('giftPrice', '75.50')->call('save')->assertHasNoErrors();

    expect(settings('checkout.gift_price'))->toBe(7550);
});
