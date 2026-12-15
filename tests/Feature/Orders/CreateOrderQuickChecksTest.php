<?php

use App\Domain\Access\Permission;
use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductImage;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Fraud\Models\CourierHistory;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderEditor;
use App\Domain\Shipping\Models\District;
use App\Livewire\Admin\Orders\Create;
use App\Livewire\Admin\Orders\Edit;
use App\Livewire\Admin\Orders\Index;
use App\Livewire\Admin\Orders\ProductPicker;
use App\Livewire\Admin\Orders\Show;
use Database\Seeders\LocationSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(LocationSeeder::class);
    $this->honey = Product::query()->create(['type' => 'simple', 'name' => 'Sundarban Honey', 'slug' => 'honey', 'sku' => 'HN-1', 'price' => 60000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $this->honey->forceFill(['stock' => 20, 'track_stock' => true])->save();
    ProductImage::query()->create(['product_id' => $this->honey->id, 'path' => 'products/honey.webp', 'sizes' => ['thumb' => 'products/honey-thumb.webp'], 'position' => 0]);
    $this->ghee = Product::query()->create(['type' => 'simple', 'name' => 'Pure Ghee', 'slug' => 'ghee', 'price' => 90000, 'status' => 'active', 'published_at' => now()->subDay()]);
});

function quickOrder(Product $product): Order
{
    return app(PlaceOrder::class)->handle(new OrderRequest(
        checkoutToken: (string) Str::uuid(),
        items: [['product_id' => $product->id, 'variant_id' => null, 'quantity' => 1]],
        name: 'Test Customer', phone: '01712345678', address: 'Somewhere',
        districtId: District::query()->where('name', 'Dhaka')->value('id'), thanaId: null,
    ));
}

function usePathao(int $delivered, int $total): void
{
    settings()->setMany('fraud', ['pathao_enabled' => true, 'pathao_login' => 'shop@example.com', 'mock_courier_enabled' => false]);
    settings()->set('fraud.pathao_password', 'secret', secret: true);
    CourierHistory::query()->delete();
    Http::fake([
        'merchant.pathao.com/api/v1/login' => Http::response(['access_token' => 't']),
        'merchant.pathao.com/api/v1/user/success' => Http::response(['data' => ['customer_rating' => 'good_customer', 'customer' => ['successful_delivery' => $delivered, 'total_delivery' => $total]]]),
    ]);
}

it('finds products by name or SKU with their photo, price and stock, and hands the pick to the order', function () {
    $sales = staff(Role::Sales);

    Livewire::actingAs($sales)->test(ProductPicker::class)
        ->set('search', 'hon')
        ->assertSee('Sundarban Honey')->assertSee('honey-thumb.webp', false)->assertSee('20 left')->assertDontSee('Pure Ghee')
        ->set('search', 'HN-1')->assertSee('Sundarban Honey')
        ->set('search', 'nothing like this')->assertSee('No product matches')
        ->set('search', '')->set('browse', true)->assertSee('Pure Ghee')
        ->call('pick', $this->honey->id)
        ->assertDispatched('order-product-picked', productId: $this->honey->id, variantId: null)
        ->assertSet('search', '')->assertSet('browse', false);

    // The order page adds the line when it hears the pick.
    Livewire::actingAs($sales)->test(Create::class)
        ->dispatch('order-product-picked', productId: $this->honey->id, variantId: null)
        ->assertSet('items.0.product_id', $this->honey->id);
});

it('keeps the product search to staff who may create or edit orders', function () {
    Livewire::actingAs(staff(Role::Moderator))->test(ProductPicker::class)->assertForbidden();
});

it('checks the couriers as soon as a full phone number is typed and shows the record next to it', function () {
    usePathao(9, 10);

    Livewire::actingAs(staff(Role::Sales))->test(Create::class)
        ->assertSee('Fraud check')->assertSee('Type the phone number to see')
        ->set('phone', '0171234')->assertSet('courierCheckedPhone', null)
        ->set('phone', '01712345678')
        ->assertSet('courierCheckedPhone', '01712345678')->assertSet('courierError', null)
        ->assertSee('Low risk')->assertSee('Delivered')->assertSee('of 10 parcels')->assertSee('This shop: new customer')
        ->assertDontSee('Check now');

    expect(CourierHistory::query()->where('phone', '01712345678')->exists())->toBeTrue();

    // Typing the same number again does not ask the couriers again.
    Http::fake(fn () => throw new RuntimeException('asked again'));
    Livewire::actingAs(staff(Role::Sales))->test(Create::class)
        ->set('phone', '01712345678')->assertSee('of 10 parcels');
});

it('says so in the box when the couriers do not answer, and Check now tries again', function () {
    settings()->setMany('fraud', ['pathao_enabled' => true, 'pathao_login' => 'shop@example.com', 'mock_courier_enabled' => false]);
    settings()->set('fraud.pathao_password', 'secret', secret: true);
    CourierHistory::query()->delete();
    Http::fake(['*' => Http::response('', 503)]);

    Livewire::actingAs(staff(Role::Sales))->test(Create::class)
        ->set('phone', '01712345678')
        ->assertSet('courierError', 'The couriers are not answering right now. Try again later.')
        ->assertSee('Check now');
});

it('shows only this shop\'s customer type, and asks no courier, for staff without courier checks', function () {
    usePathao(9, 10);
    $user = staff();
    $user->givePermissionTo(Permission::CreateOrders->value);

    Livewire::actingAs($user)->test(Create::class)
        ->assertSee('Customer type')->assertDontSee('Fraud check')
        ->set('phone', '01712345678')
        ->assertSet('courierCheckedPhone', null)->assertSee('New customer');
    Http::assertNothingSent();

    Livewire::actingAs($user)->test(Create::class)->call('checkCourier')->assertForbidden();
});

it('lets permitted staff give a discount when creating an order, saved and tagged as a staff discount', function () {
    $sales = staff(Role::Sales);
    $district = District::query()->where('name', 'Dhaka')->value('id');

    Livewire::actingAs($sales)->test(Create::class)
        ->call('addItem', $this->honey->id)
        ->set('phone', '01712345678')->set('name', 'Rina')->set('address', 'House 1')->set('districtId', $district)
        ->set('staffDiscount', 'abc')->call('save')->assertHasErrors('staffDiscount')
        ->set('staffDiscount', '5000') // more than the order: capped at the subtotal
        ->call('save')->assertHasNoErrors();

    $order = Order::query()->latest('id')->firstOrFail();
    expect($order->staff_discount)->toBe(60000)->and($order->staff_discount_by)->toBe($sales->id)
        ->and($order->discount_amount)->toBe(60000)->and($order->subtotal - $order->discount_amount)->toBe(0);

    Livewire::actingAs($sales)->test(Index::class)->assertSee('Staff discount');
});

it('refuses a staff discount from staff without the permission, on create and on edit', function () {
    $user = staff();
    $user->givePermissionTo([Permission::CreateOrders->value, Permission::EditOrders->value, Permission::ManageOrders->value]);
    $district = District::query()->where('name', 'Dhaka')->value('id');

    Livewire::actingAs($user)->test(Create::class)
        ->assertDontSee('Staff discount')
        ->call('addItem', $this->honey->id)
        ->set('phone', '01712345678')->set('name', 'Rina')->set('address', 'House 1')->set('districtId', $district)
        ->set('staffDiscount', '100')->call('save')->assertHasErrors('staffDiscount');

    $order = quickOrder($this->honey);
    expect(fn () => app(OrderEditor::class)->update($order,
        [['item_id' => $order->items->first()->id, 'product_id' => $this->honey->id, 'variant_id' => null, 'quantity' => 1]],
        ['name' => 'X', 'phone' => '01712345678', 'address' => 'A', 'district_id' => $district, 'thana_id' => null, 'note' => null],
        $order->delivery_charge, 10000, $user))->toThrow(InvalidArgumentException::class);
});

it('records a discount given while editing as a staff discount, and marks the order as edited', function () {
    $sales = staff(Role::Sales);
    $order = quickOrder($this->honey);
    $district = District::query()->where('name', 'Dhaka')->value('id');

    app(OrderEditor::class)->update($order,
        $order->items->map(fn ($i) => ['item_id' => $i->id, 'product_id' => $i->product_id, 'variant_id' => null, 'quantity' => $i->quantity])->all(),
        ['name' => 'New Name', 'phone' => $order->shipping_phone, 'address' => 'New address', 'district_id' => $district, 'thana_id' => null, 'note' => null],
        $order->delivery_charge, $order->discount_amount + 5000, $sales);

    $order->refresh();
    expect($order->staff_discount)->toBe(5000)->and($order->staff_discount_by)->toBe($sales->id)
        ->and($order->edited_by)->toBe($sales->id)->and($order->edited_at)->not->toBeNull();

    Livewire::actingAs($sales)->test(Index::class)
        ->assertSee('Staff discount')->assertSee('Edited by '.$sales->name);
});

it('shows staff discount and edited tags on the order page after an edit made while confirming', function () {
    $sales = staff(Role::Sales);
    $order = quickOrder($this->honey);

    Livewire::actingAs($sales)->test(Edit::class, ['order' => $order, 'inline' => true])
        ->set('address', 'House 5, Road 2')->set('discount', '50')->call('save')->assertHasNoErrors();

    $order->refresh();
    expect($order->staff_discount)->toBe(5000)->and($order->edited_by)->toBe($sales->id);
    expect($order->history()->pluck('note')->implode(' | '))->toContain('address changed')->toContain('discount');

    Livewire::actingAs($sales)->test(Show::class, ['order' => $order])
        ->assertSee('Staff discount')->assertSee('Edited by '.$sales->name);
});
