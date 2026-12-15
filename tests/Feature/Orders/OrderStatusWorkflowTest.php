<?php

use App\Domain\Access\Role;
use App\Domain\Catalog\Models\InventoryMovement;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderStatusService;
use App\Domain\Shipping\Enums\ShipmentStatus;
use App\Domain\Shipping\Models\District;
use App\Livewire\Admin\Orders\Index;
use App\Livewire\Admin\Orders\Show;
use Database\Seeders\LocationSeeder;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(LocationSeeder::class);
    $this->product = Product::query()->create(['type' => 'simple', 'name' => 'Ghee', 'slug' => 'ghee', 'price' => 90000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $this->product->forceFill(['stock' => 10])->save();
    $this->service = app(OrderStatusService::class);
});

function workflowOrder(Product $product, int $qty = 2): Order
{
    return app(PlaceOrder::class)->handle(new OrderRequest(
        checkoutToken: (string) Str::uuid(),
        items: [['product_id' => $product->id, 'variant_id' => null, 'quantity' => $qty]],
        name: 'Workflow Customer', phone: '01712345670', address: 'Somewhere',
        districtId: District::query()->where('name', 'Dhaka')->value('id'), thanaId: null,
    ));
}

function shipOrder(OrderStatusService $service, Order $order): void
{
    foreach ([OrderStatus::Confirmed, OrderStatus::ReadyToShip, OrderStatus::Shipped] as $s) {
        $service->transition($order, $s);
    }
}

it('lists every status in workflow order with a label and a hint', function () {
    $values = array_map(fn ($s) => $s->value, OrderStatus::cases());
    expect($values)->toBe([
        'pending', 'payment_pending', 'pre_order', 'no_answer', 'on_hold', 'scheduled',
        'confirmed', 'processing', 'ready_to_ship',
        'shipped', 'failed_delivery', 'delivered', 'partial_delivered', 'returning', 'returned',
        'cancelled', 'duplicate', 'fraud',
    ]);
    foreach (OrderStatus::cases() as $s) {
        expect($s->label())->not->toBe('')->and($s->hint())->not->toBe('')->and($s->customerLabel())->not->toBe('');
    }
});

it('puts stock back for duplicate and fraud orders, and counts fraud against the customer', function () {
    $dup = workflowOrder($this->product);
    $this->service->transition($dup, OrderStatus::Duplicate);
    expect($this->product->fresh()->stock)->toBe(10)
        ->and($dup->fresh()->customer->cancelled_count)->toBe(0);

    $fraud = workflowOrder($this->product);
    $this->service->transition($fraud, OrderStatus::Fraud);
    expect($this->product->fresh()->stock)->toBe(10)
        ->and($fraud->fresh()->customer->cancelled_count)->toBe(1);
});

it('needs a follow-up date to schedule, and brings the order back to pending on that date', function () {
    $order = workflowOrder($this->product);

    expect(fn () => $this->service->transition($order, OrderStatus::Scheduled))->toThrow(InvalidArgumentException::class);

    $this->service->transition($order, OrderStatus::Scheduled, followUpAt: now()->addDay());
    expect($order->fresh()->status)->toBe(OrderStatus::Scheduled)->and($order->fresh()->follow_up_at)->not->toBeNull();

    $this->artisan('hellosquare:due-follow-ups')->assertSuccessful();
    expect($order->fresh()->status)->toBe(OrderStatus::Scheduled); // not due yet

    $this->travel(2)->days();
    $this->artisan('hellosquare:due-follow-ups')->assertSuccessful();
    expect($order->fresh()->status)->toBe(OrderStatus::Pending)
        ->and($order->fresh()->follow_up_at)->toBeNull()
        ->and($order->fresh()->history()->reorder()->latest('id')->first()->note)->toContain('follow-up date reached');
});

it('adds a good return back to stock', function () {
    $order = workflowOrder($this->product);
    shipOrder($this->service, $order);
    expect($this->product->fresh()->stock)->toBe(8);

    $this->service->transition($order, OrderStatus::Returned, returnCondition: 'restock');

    expect($this->product->fresh()->stock)->toBe(10)
        ->and($order->fresh()->return_condition)->toBe('restock');
});

it('records a damaged return as a loss without adding stock back', function () {
    $order = workflowOrder($this->product);
    shipOrder($this->service, $order);

    $this->service->transition($order, OrderStatus::Returned, returnCondition: 'damaged');

    expect($this->product->fresh()->stock)->toBe(8)
        ->and($order->fresh()->return_condition)->toBe('damaged')
        ->and(InventoryMovement::query()->where('reason', 'damaged')->sum('change'))->toEqual(-2);

    // Fixing the status afterwards does not take the lost stock a second time.
    $this->service->transition($order, OrderStatus::Delivered, correction: true);
    expect($this->product->fresh()->stock)->toBe(8);
});

it('maps courier returns to "return on the way" and partial deliveries to their own status', function () {
    expect(ShipmentStatus::Returned->orderStatus())->toBe(OrderStatus::Returning)
        ->and(ShipmentStatus::PartialDelivered->orderStatus())->toBe(OrderStatus::PartialDelivered);
});

it('lets staff correct a status outside the usual workflow, and notes it', function () {
    $order = workflowOrder($this->product);
    $this->service->transition($order, OrderStatus::Cancelled);

    expect(fn () => $this->service->transition($order, OrderStatus::Confirmed))->toThrow(InvalidArgumentException::class);

    Livewire::actingAs(staff(Role::Manager))->test(Show::class, ['order' => $order])
        ->set('correctTo', 'confirmed')->call('correctStatus')->assertHasNoErrors();

    expect($order->fresh()->status)->toBe(OrderStatus::Confirmed)
        ->and($this->product->fresh()->stock)->toBe(8)
        ->and($order->fresh()->history()->reorder()->latest('id')->first()->note)->toContain('Status corrected');
});

it('asks good or damaged before marking a return from the order page', function () {
    $order = workflowOrder($this->product);
    shipOrder($this->service, $order);

    $page = Livewire::actingAs(staff(Role::Manager))->test(Show::class, ['order' => $order])
        ->call('changeStatus', 'returned')
        ->assertSet('askStatus', 'returned')
        ->assertSee('How did the returned parcel come back?');
    expect($order->fresh()->status)->toBe(OrderStatus::Shipped);

    $page->set('returnCondition', 'damaged')->call('changeStatus', 'returned')->assertHasNoErrors();
    expect($order->fresh()->status)->toBe(OrderStatus::Returned)
        ->and($order->fresh()->return_condition)->toBe('damaged');
});

it('asks for a date before scheduling from the order page', function () {
    $order = workflowOrder($this->product);

    $page = Livewire::actingAs(staff(Role::Manager))->test(Show::class, ['order' => $order])
        ->call('changeStatus', 'scheduled')->assertSet('askStatus', 'scheduled');

    $page->set('followUpAt', now()->subDay()->format('Y-m-d\TH:i'))->call('changeStatus', 'scheduled')->assertHasErrors('followUpAt');
    $page->set('followUpAt', now()->addDays(3)->format('Y-m-d\TH:i'))->call('changeStatus', 'scheduled')->assertHasNoErrors();

    expect($order->fresh()->status)->toBe(OrderStatus::Scheduled);
});

it('does not bulk-update to statuses that need an answer per order', function () {
    $order = workflowOrder($this->product);

    Livewire::actingAs(staff(Role::Manager))->test(Index::class)
        ->set('selected', [$order->id])->set('bulkStatus', 'scheduled')->call('applyBulkStatus');

    expect($order->fresh()->status)->toBe(OrderStatus::Pending);
});
