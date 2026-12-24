<?php

use App\Domain\Access\Permission;
use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderEditor;
use App\Domain\Orders\OrderStatusService;
use App\Domain\Shipping\Models\District;
use App\Livewire\Admin\Orders\Edit;
use App\Livewire\Admin\Orders\Show;
use Database\Seeders\LocationSeeder;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(LocationSeeder::class);
    $this->honey = Product::query()->create(['type' => 'simple', 'name' => 'Honey', 'slug' => 'honey', 'price' => 50000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $this->honey->forceFill(['stock' => 10])->save();
    $this->oil = Product::query()->create(['type' => 'simple', 'name' => 'Oil', 'slug' => 'oil', 'price' => 30000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $this->oil->forceFill(['stock' => 5])->save();
    $this->order = app(PlaceOrder::class)->handle(new OrderRequest(
        checkoutToken: (string) Str::uuid(),
        items: [['product_id' => $this->honey->id, 'variant_id' => null, 'quantity' => 2]],
        name: 'Edit Customer', phone: '01712345679', address: 'Old address',
        districtId: District::query()->where('name', 'Dhaka')->value('id'), thanaId: null,
    ));
});

it('edits products, address and charges with totals and stock worked out on the server', function () {
    // The honey price changes after the order: the order keeps the old price.
    $this->honey->forceFill(['price' => 99900])->save();
    $item = $this->order->items()->first();

    Livewire::actingAs(staff(Role::Sales))->test(Edit::class, ['order' => $this->order])
        ->set('items.0.quantity', 3)
        ->call('addItem', $this->oil->id)
        ->set('items.0.unit_price', 1) // a tampered browser value is ignored
        ->set('address', 'New address, Road 5')
        ->set('deliveryCharge', '100')
        ->set('discount', '50')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('admin.orders.show', $this->order));

    $order = $this->order->fresh();
    expect($order->items()->count())->toBe(2)
        ->and($item->fresh()->quantity)->toBe(3)
        ->and($item->fresh()->unit_price)->toBe(50000)
        ->and($order->subtotal)->toBe(3 * 50000 + 30000)
        ->and($order->discount_amount)->toBe(5000)
        ->and($order->delivery_charge)->toBe(10000)
        ->and($order->total)->toBe(180000 - 5000 + 10000)
        ->and($order->shipping_address)->toBe('New address, Road 5')
        ->and($this->honey->fresh()->stock)->toBe(7)
        ->and($this->oil->fresh()->stock)->toBe(4)
        ->and($order->history()->reorder()->latest('id')->first()->note)->toContain('Order edited');
});

it('removes a product and puts its stock back', function () {
    Livewire::actingAs(staff(Role::Sales))->test(Edit::class, ['order' => $this->order])
        ->call('addItem', $this->oil->id)
        ->call('removeItem', 0)
        ->call('save')->assertHasNoErrors();

    expect($this->order->fresh()->items()->pluck('name')->all())->toBe(['Oil'])
        ->and($this->honey->fresh()->stock)->toBe(10)
        ->and($this->oil->fresh()->stock)->toBe(4);
});

it('refuses more than the stock and changes nothing', function () {
    Livewire::actingAs(staff(Role::Sales))->test(Edit::class, ['order' => $this->order])
        ->set('items.0.quantity', 11)
        ->call('save')
        ->assertSet('error', fn ($e) => str_contains((string) $e, 'Not enough stock'));

    expect($this->order->items()->first()->quantity)->toBe(2)
        ->and($this->honey->fresh()->stock)->toBe(8);
});

it('moves the order to another customer when the phone number changes', function () {
    $old = $this->order->customer;

    Livewire::actingAs(staff(Role::Sales))->test(Edit::class, ['order' => $this->order])
        ->set('phone', '01812345678')->call('save')->assertHasNoErrors();

    $order = $this->order->fresh();
    expect($order->shipping_phone)->toBe('01812345678')
        ->and($order->customer->phone)->toBe('01812345678')
        ->and($order->customer->orders_count)->toBe(1)
        ->and($old->fresh()->orders_count)->toBe(0);
});

it('does not edit orders that are already with the courier', function () {
    $service = app(OrderStatusService::class);
    foreach ([OrderStatus::Confirmed, OrderStatus::ReadyToShip, OrderStatus::Shipped] as $s) {
        $service->transition($this->order, $s);
    }

    Livewire::actingAs(staff(Role::Sales))->test(Edit::class, ['order' => $this->order])
        ->assertSee('cannot be edited')
        ->set('address', 'Changed')->call('save')
        ->assertSet('error', fn ($e) => str_contains((string) $e, 'can no longer be edited'));

    expect($this->order->fresh()->shipping_address)->toBe('Old address');
});

it('needs the edit orders permission', function () {
    $this->actingAs(staff(Role::Support))->get(adminUrl('orders/'.$this->order->order_number.'/edit'))->assertForbidden();
    $this->actingAs(staff(Role::Sales))->get(adminUrl('orders/'.$this->order->order_number.'/edit'))->assertOk();
});

it('gives existing roles that create orders the new permission', function () {
    expect(Role::Sales->defaultPermissions())->toContain(Permission::EditOrders)
        ->and(Role::Support->defaultPermissions())->not->toContain(Permission::EditOrders);
});

it('says why a cancelled order cannot be edited instead of hiding the button silently', function () {
    app(OrderStatusService::class)->transition($this->order, OrderStatus::Cancelled, staff(Role::Admin));

    $this->actingAs(staff(Role::Sales))->get(adminUrl('orders/'.$this->order->order_number))->assertOk()
        ->assertDontSee('Edit order')->assertSee('can no longer be edited');
});

it('edits the order right on the order page, without opening another page', function () {
    $show = Livewire::actingAs(staff(Role::Sales))->test(Show::class, ['order' => $this->order])
        ->assertSee('Edit products')->assertDontSeeLivewire(Edit::class)
        ->call('startEdit')
        ->assertSet('editing', true)->assertSeeLivewire(Edit::class);

    // The editor inside the page saves and tells the order page, instead of going to another page.
    Livewire::actingAs(staff(Role::Sales))->test(Edit::class, ['order' => $this->order, 'inline' => true])
        ->set('items.0.quantity', 3)->set('address', 'New address')->call('save')
        ->assertSet('error', null)->assertNoRedirect()
        ->assertDispatched('order-edit-closed', message: 'Order saved.');

    $show->dispatch('order-edit-closed', message: 'Order saved.')
        ->assertSet('editing', false)->assertSee('Order saved.')->assertSee('New address');
    expect($this->order->fresh()->items->first()->quantity)->toBe(3);
});

it('does not open the editor for staff without the edit permission or on a closed order', function () {
    Livewire::actingAs(staff(Role::Support))->test(Show::class, ['order' => $this->order])
        ->assertDontSee('Edit products')->call('startEdit')->assertForbidden();

    app(OrderStatusService::class)->transition($this->order, OrderStatus::Cancelled, staff(Role::Admin));
    Livewire::actingAs(staff(Role::Sales))->test(Show::class, ['order' => $this->order->fresh()])
        ->call('startEdit')->assertSet('editing', false);
});

it('refuses a wrong phone number or a negative charge', function () {
    Livewire::actingAs(staff(Role::Sales))->test(Edit::class, ['order' => $this->order])
        ->set('phone', '123')->set('deliveryCharge', '-5')->call('save')
        ->assertHasErrors(['phone', 'deliveryCharge']);

    expect($this->order->fresh()->shipping_phone)->toBe('01712345679');
});

it('lets staff with the discount permission change a product price for this order only', function () {
    Livewire::actingAs(staff(Role::Sales))->test(Edit::class, ['order' => $this->order])
        ->assertSee('Price of Honey', false)
        ->set('items.0.price', '450.50')
        ->call('addItem', $this->oil->id)
        ->set('items.1.price', '250')
        ->call('save')
        ->assertHasNoErrors();

    $order = $this->order->fresh();
    $honey = $order->items()->where('name', 'Honey')->first();
    expect($honey->unit_price)->toBe(45050)
        ->and($honey->line_total)->toBe(2 * 45050)
        ->and($order->items()->where('name', 'Oil')->value('unit_price'))->toBe(25000)
        ->and($order->subtotal)->toBe(2 * 45050 + 25000)
        ->and($order->total)->toBe($order->subtotal + $order->delivery_charge)
        ->and($this->honey->fresh()->price)->toBe(50000) // the shop price stays
        ->and($order->history()->reorder()->latest('id')->first()->note)->toContain('৳450.50');
});

it('refuses a price change from staff without the discount permission', function () {
    $user = staff();
    $user->givePermissionTo([Permission::ManageOrders->value, Permission::EditOrders->value]);

    // The box is read-only for them, and a tampered value is ignored.
    Livewire::actingAs($user)->test(Edit::class, ['order' => $this->order])
        ->assertDontSee('Price of Honey', false)
        ->set('items.0.price', '1')
        ->call('save')
        ->assertHasNoErrors();
    expect($this->order->items()->first()->unit_price)->toBe(50000);

    // The order editor itself checks too.
    expect(fn () => app(OrderEditor::class)->update(
        $this->order,
        [['item_id' => $this->order->items()->first()->id, 'product_id' => $this->honey->id, 'variant_id' => null, 'quantity' => 2, 'unit_price' => 100]],
        ['name' => 'Edit Customer', 'phone' => '01712345679', 'address' => 'Old address', 'district_id' => $this->order->district_id, 'thana_id' => null, 'note' => null],
        $this->order->delivery_charge, 0, $user,
    ))->toThrow(InvalidArgumentException::class, 'may not change product prices');
});

it('refuses a wrong price and shows the discount button on the order page', function () {
    Livewire::actingAs(staff(Role::Sales))->test(Edit::class, ['order' => $this->order])
        ->set('items.0.price', '-5')->call('save')->assertHasErrors(['items.0.price']);

    Livewire::actingAs(staff(Role::Sales))->test(Show::class, ['order' => $this->order])->assertSee('Add discount');
});
