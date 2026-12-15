<?php

use App\Domain\Access\Permission;
use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Shipping\Models\District;
use App\Livewire\Admin\Orders\Create;
use App\Models\User;
use Database\Seeders\LocationSeeder;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(LocationSeeder::class);
    $this->product = Product::query()->create(['type' => 'simple', 'name' => 'Honey', 'slug' => 'honey', 'price' => 60000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $this->product->forceFill(['stock' => 20])->save();
});

if (! function_exists('staffWith')) {
    /** Staff with exactly these permissions (no built-in role). */
    function staffWith(Permission ...$permissions): User
    {
        $user = staff();
        $user->givePermissionTo(array_map(fn ($p) => $p->value, $permissions));

        return $user;
    }
}

function pageOrder(Product $product): Order
{
    return app(PlaceOrder::class)->handle(new OrderRequest(
        checkoutToken: (string) Str::uuid(),
        items: [['product_id' => $product->id, 'variant_id' => null, 'quantity' => 2]],
        name: 'Page Customer', phone: '01712345678', address: 'House 9',
        districtId: District::query()->where('name', 'Dhaka')->value('id'), thanaId: null,
    ));
}

it('shows the order page with basic details, a label button and the activity timeline', function () {
    $order = pageOrder($this->product);

    $this->actingAs(staff(Role::Sales))->get(adminUrl('orders/'.$order->order_number))->assertOk()
        ->assertSee('Basic details')->assertSee('Activity')->assertSee('Order placed')
        ->assertSee('Waiting for confirmation call')
        ->assertSee(route('admin.orders.invoices', ['ids' => $order->id, 'type' => 'label']));
});

it('prints the invoice with the shop invoice settings and the HelloSquare credit, and a shipping label', function () {
    $order = pageOrder($this->product);
    settings()->setMany('business', ['name' => 'Test Shop', 'invoice_name' => 'Test Shop Ltd', 'bin' => '000123456-0101', 'invoice_footer' => 'Exchange within 3 days.']);

    $this->actingAs(staff(Role::Sales))->get(route('admin.orders.invoices', ['ids' => $order->id]))->assertOk()
        ->assertSee('Test Shop Ltd')->assertSee('BIN: 000123456-0101')->assertSee('Exchange within 3 days.')
        ->assertSee('Powered by HelloSquare')->assertSee($order->order_number);

    $this->actingAs(staff(Role::Sales))->get(route('admin.orders.invoices', ['ids' => $order->id, 'type' => 'label']))->assertOk()
        ->assertSee($order->order_number)->assertSee('Page Customer');
});

it('creates a phone order already confirmed when the staff member may confirm orders', function () {
    Livewire::actingAs(staff(Role::Sales))->test(Create::class)
        ->call('addItem', $this->product->id)
        ->set('name', 'Phone Buyer')->set('phone', '01912345678')->set('email', 'buyer@example.com')
        ->set('address', 'Road 3')->set('districtId', District::query()->where('name', 'Sylhet')->value('id'))
        ->set('markConfirmed', true)
        ->call('save')->assertHasNoErrors();

    $order = Order::query()->firstOrFail();
    expect($order->status)->toBe(OrderStatus::Confirmed)
        ->and($order->customer_email)->toBe('buyer@example.com')
        ->and($order->total)->toBe($order->subtotal - $order->discount_amount + $order->delivery_charge);
});

it('leaves the new order pending when the staff member may not change statuses', function () {
    Livewire::actingAs(staffWith(Permission::ManageOrders, Permission::CreateOrders))->test(Create::class)
        ->call('addItem', $this->product->id)
        ->set('name', 'Phone Buyer')->set('phone', '01912345678')
        ->set('address', 'Road 3')->set('districtId', District::query()->where('name', 'Sylhet')->value('id'))
        ->set('markConfirmed', true)
        ->call('save')->assertHasNoErrors();

    expect(Order::query()->firstOrFail()->status)->toBe(OrderStatus::Pending);
});

it('rejects a bad email on a new order', function () {
    Livewire::actingAs(staff(Role::Sales))->test(Create::class)
        ->call('addItem', $this->product->id)
        ->set('name', 'Phone Buyer')->set('phone', '01912345678')->set('email', 'not-an-email')
        ->set('address', 'Road 3')->set('districtId', District::query()->where('name', 'Sylhet')->value('id'))
        ->call('save')->assertHasErrors('email');

    expect(Order::query()->count())->toBe(0);
});
