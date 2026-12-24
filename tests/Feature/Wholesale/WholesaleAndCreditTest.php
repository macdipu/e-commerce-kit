<?php

use App\Domain\Access\Role;
use App\Domain\Cart\CartLine;
use App\Domain\Cart\CartService;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\CheckoutException;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Counter\CashDrawer;
use App\Domain\Counter\CounterException;
use App\Domain\Counter\CounterReturns;
use App\Domain\Counter\CounterSale;
use App\Domain\Counter\SellAtCounter;
use App\Domain\Credit\CustomerCredit;
use App\Domain\Credit\Models\CustomerPayment;
use App\Domain\Customers\Models\Customer;
use App\Domain\Finance\ProfitReport;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Promotions\Models\Coupon;
use App\Domain\Promotions\PricingEngine;
use App\Domain\Returns\ReturnedGoods;
use App\Domain\Shipping\Models\District;
use App\Domain\Wholesale\Models\CustomerGroup;
use App\Domain\Wholesale\Wholesale;
use App\Livewire\Admin\Counter\Sell;
use App\Livewire\Admin\Credit\Index as Owed;
use App\Livewire\Admin\Credit\Show as Account;
use App\Livewire\Admin\Orders\Create;
use App\Livewire\Admin\Wholesale\Index;
use App\Livewire\Admin\Wholesale\Show;
use App\Livewire\Storefront\Checkout;
use App\Livewire\Storefront\ProductPurchase;
use Carbon\CarbonImmutable;
use Database\Seeders\LocationSeeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Livewire;

/* | Wholesale prices for groups of customers, and buying on account up to a limit. */

beforeEach(function () {
    $this->seed(LocationSeeder::class);
    foreach (['wholesale', 'due', 'counter'] as $module) {
        settings()->set('modules.'.$module, true);
    }
    $this->owner = staff(Role::SuperAdmin);
    $this->tea = Product::query()->create(['type' => 'simple', 'name' => 'Tea', 'slug' => 'tea', 'price' => 20000, 'cost_price' => 10000, 'track_stock' => true, 'status' => 'active', 'published_at' => now()->subDay()]);
    $this->tea->forceFill(['stock' => 500])->save();
    $this->group = CustomerGroup::query()->create(['name' => 'Resellers', 'discount_bp' => 1000]);
    $this->buyer = (new Customer)->forceFill(['phone' => '01712345678', 'name' => 'Karim', 'customer_group_id' => $this->group->id, 'credit_limit' => 1000000]);
    $this->buyer->save();
    $this->signIn = fn () => Auth::guard('customer')->setUser($this->buyer->fresh());
    $this->order = fn (int $n = 1, string $pay = 'cod', ?int $by = null, string $phone = '01712345678', ?string $coupon = null): Order => app(PlaceOrder::class)->handle(new OrderRequest(
        checkoutToken: (string) Str::uuid(), items: [['product_id' => $this->tea->id, 'variant_id' => null, 'quantity' => $n]],
        name: 'Karim', phone: $phone, address: 'House 4', districtId: District::query()->where('name', 'Dhaka')->value('id'), thanaId: null,
        paymentMethod: $pay, createdBy: $by, couponCode: $coupon, deliveryChargeOverride: 0,
    ))->fresh('items');
    $this->sell = fn (int $n, string $method = 'account', ?string $phone = '01712345678'): Order => app(SellAtCounter::class)->handle(new CounterSale(token: (string) Str::uuid(), items: [['product_id' => $this->tea->id, 'variant_id' => null, 'quantity' => $n]], method: $method, phone: $phone), $this->owner)->fresh('items');
});

it('gives group prices only to the signed-in customer, never to a typed number', function () {
    expect(($this->order)()->items[0]->unit_price)->toBe(20000);
    Livewire::test(ProductPurchase::class, ['productId' => $this->tea->id])->assertViewHas('price', 20000);
    ($this->signIn)();
    expect(($this->order)()->items[0]->unit_price)->toBe(18000)->and(Wholesale::onCard($this->tea))->toBe([18000, 18000, 20000]);
    Livewire::test(ProductPurchase::class, ['productId' => $this->tea->id])->assertViewHas('price', 18000)->assertViewHas('compareAt', 20000);
    settings()->set('modules.wholesale', false);
    expect(($this->order)()->items[0]->unit_price)->toBe(20000);
});

it('uses a price per product by quantity, and never charges more than the usual price', function () {
    foreach ([[1, 17000], [10, 15000]] as [$from, $price]) {
        $this->group->prices()->create(['product_id' => $this->tea->id, 'min_quantity' => $from, 'price' => $price]);
    }
    expect(($this->order)(9, by: $this->owner->id)->items[0]->unit_price)->toBe(17000)
        ->and(($this->order)(120, by: $this->owner->id)->items[0]->unit_price)->toBe(15000); // more than 50 for wholesale
    $this->group->prices()->update(['price' => 99000]);
    expect(($this->order)(1, by: $this->owner->id)->items[0]->unit_price)->toBe(20000);
});

it('keeps offers and coupons off wholesale prices', function () {
    Coupon::query()->create(['code' => 'TEN', 'type' => 'percent', 'value' => 1000, 'is_active' => true]);
    $line = fn (?CustomerGroup $g): CartLine => CartService::price($this->tea, null, 1, group: $g);
    $quote = fn (array $lines) => app(PricingEngine::class)->quote(collect($lines), 'TEN');
    expect($quote([$line($this->group)])->couponError)->toContain('wholesale')
        ->and($quote([$line($this->group), $line(null)])->discountTotal)->toBe(2000); // 10% of the ordinary line only
});

it('sells on account within the limit and asks for no money at the door', function () {
    expect(fn () => ($this->order)(1, 'account'))->toThrow(CheckoutException::class); // not signed in
    ($this->signIn)();
    $order = ($this->order)(10, 'account');
    expect([$order->total, $order->amountDue(), $order->owed(), $order->status])->toBe([180000, 0, 180000, OrderStatus::Pending])
        ->and($order->acceptsOnlinePayment())->toBeFalse()
        ->and(fn () => ($this->order)(1, 'account', phone: '01811111111'))->toThrow(CheckoutException::class)
        ->and(fn () => ($this->order)(50, 'account'))->toThrow(CheckoutException::class, 'more than what is left');
    settings()->set('modules.due', false);
    expect(fn () => ($this->order)(1, 'account'))->toThrow(CheckoutException::class);
});

it('offers the account at checkout only to customers who may use it', function () {
    ($this->signIn)();
    app(CartService::class)->add($this->tea, null, 1);
    Livewire::test(Checkout::class)->assertSee('Pay later, on your account');
    $this->buyer->forceFill(['credit_limit' => null])->save();
    ($this->signIn)();
    Livewire::test(Checkout::class)->assertDontSee('Pay later, on your account')->set('paymentMethod', 'account')->call('placeOrder')->assertHasErrors('paymentMethod');
});

it('takes money for the oldest orders first, never too much, and can undo it', function () {
    $a = ($this->order)(1, 'account', $this->owner->id);
    $b = ($this->order)(2, 'account', $this->owner->id);
    $page = Livewire::actingAs($this->owner)->test(Account::class, ['customer' => $this->buyer])
        ->set('amount', '541')->call('take')->assertHasErrors('amount')
        ->set('amount', '200')->set('method', 'bkash')->call('take')->assertHasNoErrors();
    expect([$a->fresh()->payment_status, $b->fresh()->payment_status, $b->fresh()->owed(), CustomerCredit::owed($this->buyer)])->toBe(['paid', 'partial', 34000, 34000]);
    Livewire::test(Owed::class)->assertSee('Karim')->assertViewHas('total', 34000);
    $page->call('undo', CustomerPayment::query()->sole()->id);
    expect([$a->fresh()->payment_status, CustomerCredit::owed($this->buyer)])->toBe(['unpaid', 54000]);
});

it('sells on account at the counter and takes returned goods off the bill', function () {
    app(CashDrawer::class)->open($this->owner, 0);
    expect(fn () => ($this->sell)(1, phone: null))->toThrow(CounterException::class)
        ->and(fn () => ($this->sell)(1, phone: '01811111111'))->toThrow(CounterException::class);
    $sale = ($this->sell)(4); // 4 × 180 = 720
    expect([$sale->paid_amount, $sale->owed(), $sale->payments()->count()])->toBe([0, 72000, 0]);
    app(CustomerCredit::class)->take($this->buyer, 50000, 'cash', null, $this->owner);

    // One back: 180 off the bill, still 40 to pay, so no money goes back.
    $back = app(CounterReturns::class)->handle($sale, [$sale->items[0]->id => 1], 'cash', 'Torn', $this->owner);
    expect([$back->amount, $sale->fresh()->owed()])->toBe([0, 4000]);
    // Another: 180 off, 140 was paid too much.
    $back = app(CounterReturns::class)->handle($sale->fresh('items'), [$sale->items[0]->id => 1], 'cash', 'Torn', $this->owner);
    expect([$back->amount, $sale->fresh()->owed(), $sale->fresh()->paid_amount])->toBe([14000, 0, 36000]);
    $row = app(ProfitReport::class)->orders(CarbonImmutable::now())->sole();
    expect([$row['sales'], $row['goods']])->toBe([36000, 20000]);

    app(CounterReturns::class)->handle($sale->fresh('items'), [$sale->items[0]->id => 2], 'cash', 'All', $this->owner);
    expect([$sale->fresh()->status, $sale->fresh()->paid_amount, CustomerCredit::owed($this->buyer)])->toBe([OrderStatus::Returned, 0, 0]);
});

it('takes goods of a delivered order off what the customer owes', function () {
    $order = ($this->order)(3, 'account', $this->owner->id); // 540
    $order->forceFill(['status' => OrderStatus::Delivered, 'delivered_at' => now()])->save();
    $record = fn (int $n, int $amount) => app(ReturnedGoods::class)->record($order->fresh(), [$order->items[0]->id => $n], [], $amount, false, null, $this->owner);
    expect(fn () => $record(1, 18000))->toThrow(Exception::class); // nothing was paid, so nothing goes back
    $record(1, 0);
    expect($order->fresh()->owed())->toBe(36000);
    $record(2, 0);
    expect([$order->fresh()->status, CustomerCredit::owed($this->buyer)])->toBe([OrderStatus::Returned, 0]);
});

it('shows staff the wholesale price and the account on phone orders and at the counter', function () {
    Livewire::actingAs($this->owner)->test(Create::class)->call('save')->assertHasErrors('items')->call('addItem', $this->tea->id)->assertHasNoErrors('items')->set('phone', '01712345678')
        ->assertSee('Resellers: their wholesale prices are used.')->assertSee('On account ($10,000 left)')
        ->set('phone', '01811111111')->assertDontSee('On account (');
    app(CashDrawer::class)->open($this->owner, 0);
    Livewire::test(Sell::class)->call('addItem', $this->tea->id)->set('phone', '01712345678')->assertViewHas('total', 18000)
        ->set('method', 'account')->call('sell')->assertSet('error', null);
    $sale = Order::query()->where('source', Order::COUNTER)->sole();
    $this->get(route('admin.counter.receipt', ['order' => $sale->order_number]))->assertOk()->assertSee('On account, to pay');
    $this->get(route('admin.orders.show', $sale))->assertOk()->assertSee('On account, owes');
});

it('manages groups, their prices and their customers', function () {
    $other = (new Customer)->forceFill(['phone' => '01911111111', 'name' => 'Lima']);
    $other->save();
    Livewire::actingAs($this->owner)->test(Index::class)->set('name', 'Resellers')->call('add')->assertHasErrors('name')
        ->set('name', 'Shops')->set('percent', '7.5')->call('add')->assertHasNoErrors()->assertRedirect();
    expect(CustomerGroup::query()->where('name', 'Shops')->value('discount_bp'))->toBe(750);
    Livewire::test(Show::class, ['group' => $this->group])->call('choose', $this->tea->id)->set('price', '150')->set('from', '5')->call('savePrice')->assertHasNoErrors()
        ->set('phone', '01911111111')->call('addCustomer')->assertHasNoErrors()->assertSee('Lima')
        ->call('removeCustomer', $this->buyer->id)->call('delete')->assertRedirect(route('admin.wholesale'));
    expect([$other->fresh()->customer_group_id, $this->buyer->fresh()->customer_group_id])->toBe([null, null]);
});
