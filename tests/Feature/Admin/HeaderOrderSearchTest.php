<?php

use App\Domain\Access\Permission as P;
use App\Domain\Access\Role;
use App\Domain\Customers\Models\Customer;
use App\Domain\Orders\Models\Order;
use Illuminate\Support\Str;

function searchOrder(string $number, string $phone = '01712345678', string $name = 'Rahima Akter', int $minutesAgo = 30): Order
{
    $customer = Customer::query()->firstOrCreate(['phone' => $phone], ['name' => $name]);

    return Order::query()->forceCreate([
        'customer_id' => $customer->id, 'order_number' => $number, 'tracking_key' => Str::random(20),
        'checkout_token' => (string) Str::uuid(), 'status' => 'pending', 'subtotal' => 150000, 'total' => 150000,
        'shipping_name' => $name, 'shipping_phone' => $phone, 'shipping_address' => 'House 4, Road 2',
        'district_name' => 'Dhaka', 'thana_name' => 'Mirpur', 'placed_at' => now()->subMinutes($minutesAgo),
    ]);
}

it('shows the 3 newest matches and how many match in all', function () {
    foreach (range(1, 5) as $i) {
        searchOrder('HS-AAA'.$i, minutesAgo: $i * 10);
    }
    searchOrder('HS-ZZZ1', '01811111111', 'Karim Uddin');

    $this->actingAs(staff(Role::Sales))->getJson(route('admin.orders.search', ['q' => '01712345678']))
        ->assertOk()
        ->assertJsonPath('total', 5)
        ->assertJsonCount(3, 'items')
        ->assertJsonPath('items.0.number', 'HS-AAA1') // newest first
        ->assertJsonPath('items.0.total', '৳1,500')
        ->assertJsonPath('items.0.status', 'Pending')
        ->assertJsonPath('items.0.url', route('admin.orders.show', 'HS-AAA1'));
});

it('finds by order number ending and by name, like the Orders list', function () {
    searchOrder('HS-7K3M9Q2X');
    searchOrder('HS-ZZZ1', '01811111111', 'Karim Uddin');

    $sales = staff(Role::Sales);
    $this->actingAs($sales)->getJson(route('admin.orders.search', ['q' => '9q2x']))
        ->assertJsonPath('total', 1)->assertJsonPath('items.0.number', 'HS-7K3M9Q2X');
    $this->actingAs($sales)->getJson(route('admin.orders.search', ['q' => 'karim']))
        ->assertJsonPath('total', 1)->assertJsonPath('items.0.number', 'HS-ZZZ1');
});

it('does not treat % or _ as wildcards', function () {
    searchOrder('HS-AAA1');

    $this->actingAs(staff(Role::Sales))->getJson(route('admin.orders.search', ['q' => '%%']))
        ->assertJsonPath('total', 0)->assertJsonCount(0, 'items');
});

it('needs at least 2 letters', function () {
    searchOrder('HS-AAA1');

    $this->actingAs(staff(Role::Sales))->getJson(route('admin.orders.search', ['q' => 'a']))
        ->assertOk()->assertExactJson(['items' => [], 'total' => 0]);
});

it('masks the phone for staff who may not see full numbers', function () {
    searchOrder('HS-AAA1');
    $clerk = staff();
    $clerk->givePermissionTo(P::ManageOrders->value);

    $phone = $this->actingAs($clerk)->getJson(route('admin.orders.search', ['q' => 'HS-AAA1']))
        ->assertOk()->json('items.0.phone');

    expect($phone)->not->toBe('01712345678');
});

it('is closed to staff without order access and to guests', function () {
    searchOrder('HS-AAA1');

    $this->actingAs(staff(Role::Moderator))->getJson(route('admin.orders.search', ['q' => 'HS-AAA1']))->assertForbidden();
    auth()->logout();
    $this->getJson(route('admin.orders.search', ['q' => 'HS-AAA1']))->assertUnauthorized();
});

it('shows the date with the day of the week in Bengali', function () {
    $this->travelTo('2026-12-14 12:00:00'); // a Monday

    $this->actingAs(staff(Role::Sales))->get(route('admin.orders.index'))
        ->assertOk()->assertSee('14 Dec 2026 - সোমবার');
});

it('greets on the dashboard without the line under it', function () {
    $this->travelTo('2026-12-14 14:00:00');

    $this->actingAs(staff(Role::Admin, ['name' => 'Karim Rahman']))->get(route('admin.dashboard'))
        ->assertOk()->assertSee('Good afternoon, Karim')
        ->assertDontSee('and what needs you')->assertDontSee('Here is what needs you');
});

it('gives phones a "Dashboard" title with the date and weekday', function () {
    $this->travelTo('2026-12-14 14:00:00'); // a Monday

    $this->actingAs(staff(Role::Admin))->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSeeInOrder(['dash-title-m', '>Dashboard</h1>', '14 Dec 2026 - সোমবার'], false);
});

it('puts the live dropdown in the top bar for order staff', function () {
    $this->actingAs(staff(Role::Sales))->get(route('admin.orders.index'))
        ->assertOk()
        ->assertSee('hsOrderSearch', false)
        ->assertSee('Matching orders');
});
