<?php

use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderSource;
use App\Domain\Shipping\AreaCheck;
use App\Domain\Shipping\Models\DeliveryZone;
use App\Domain\Shipping\Models\District;
use App\Livewire\Admin\Orders\Index;
use Database\Seeders\LocationSeeder;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(LocationSeeder::class);
    $this->product = Product::query()->create(['type' => 'simple', 'name' => 'Honey', 'slug' => 'honey', 'price' => 60000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $this->product->forceFill(['stock' => 50])->save();
});

function layoutOrder(Product $product, array $extra = []): Order
{
    $order = app(PlaceOrder::class)->handle(new OrderRequest(
        checkoutToken: (string) Str::uuid(),
        items: [['product_id' => $product->id, 'variant_id' => null, 'quantity' => 2]],
        name: 'Layout Customer', phone: '01712345678', address: 'House 1, Road 2',
        districtId: District::query()->where('name', 'Dhaka')->value('id'), thanaId: null,
    ));
    if ($extra) {
        $order->forceFill($extra)->save();
    }

    return $order->fresh();
}

it('shows the same order facts and buttons in every layout, the table by default', function () {
    $order = layoutOrder($this->product);
    $user = staff(Role::Sales);

    $page = Livewire::actingAs($user)->test(Index::class)->assertSet('layout', 'table')->assertSeeHtml('class="tbl ol-t"');

    foreach (array_keys(Index::LAYOUTS) as $layout) {
        $page->set('layout', $layout)
            ->assertSee($order->order_number)
            ->assertSee('Layout Customer')
            ->assertSee('Honey × 2')                         // product photo tooltip with quantity
            ->assertSee('×2')
            ->assertSee('Confirm order')->assertSee('Hold')->assertSee('Cancel order')
            ->assertSee('tel:01712345678', false)
            ->assertSee('House 1, Road 2');
    }
});

it('remembers each staff member\'s layout and ignores a made-up one', function () {
    layoutOrder($this->product);
    $user = staff(Role::Sales);
    $other = staff(Role::Sales);

    Livewire::actingAs($user)->test(Index::class)->set('layout', 'call')->assertSeeHtml('ol-cc');
    expect($user->fresh()->preferences['orders_layout'])->toBe('call');

    // Next visit opens in the saved layout; another staff member still gets the table.
    Livewire::actingAs($user->fresh())->test(Index::class)->assertSet('layout', 'call');
    Livewire::actingAs($other)->test(Index::class)->assertSet('layout', 'table');

    Livewire::actingAs($user->fresh())->test(Index::class)->set('layout', '../../secret')->assertSet('layout', 'table');
    expect($user->fresh()->preferences['orders_layout'])->toBe('call');
});

it('flags an order charged for the wrong delivery area', function () {
    $ok = layoutOrder($this->product);
    $inside = DeliveryZone::query()->where('name', 'Inside Dhaka')->value('id');
    $outside = DeliveryZone::query()->where('name', 'Outside Dhaka')->value('id');
    // A Dhaka address billed at the outside-Dhaka rate (or the other way round) is a mismatch.
    $wrong = layoutOrder($this->product, ['delivery_zone_id' => $ok->delivery_zone_id === $inside ? $outside : $inside]);

    $check = AreaCheck::forOrders(Order::query()->whereKey([$ok->id, $wrong->id])->get());
    expect($check[$ok->id]['ok'])->toBeTrue()
        ->and($check[$wrong->id]['ok'])->toBeFalse();

    Livewire::actingAs(staff(Role::Sales))->test(Index::class)->assertSee('check address');
});

it('names where an order came from: paid ad, organic platform, staff or the website', function () {
    $o = fn (array $attrs) => (new Order)->forceFill($attrs + ['source' => 'web']);

    expect(OrderSource::of($o(['tracking_context' => ['utm' => ['utm_source' => 'facebook', 'utm_medium' => 'paid_social']]])))
        ->toMatchArray(['key' => 'facebook', 'kind' => 'Paid', 'label' => 'Facebook ad'])
        ->and(OrderSource::of($o(['tracking_context' => ['utm' => ['utm_source' => 'ig']]])))
        ->toMatchArray(['key' => 'instagram', 'kind' => 'Organic'])
        ->and(OrderSource::of($o(['tracking_context' => ['utm' => ['gclid' => 'abc']]])))
        ->toMatchArray(['key' => 'google', 'kind' => 'Paid'])
        ->and(OrderSource::of($o(['source' => 'phone']), 'Rahim'))
        ->toMatchArray(['key' => 'staff', 'label' => 'Added by Rahim'])
        ->and(OrderSource::of($o([])))
        ->toMatchArray(['key' => 'web', 'kind' => 'Organic']);
});

it('puts a pending order on hold from the list', function () {
    $order = layoutOrder($this->product);

    Livewire::actingAs(staff(Role::Sales))->test(Index::class)
        ->call('quickAction', $order->id, OrderStatus::OnHold->value)->assertDispatched('hs-toast');

    expect($order->fresh()->status)->toBe(OrderStatus::OnHold);
});
