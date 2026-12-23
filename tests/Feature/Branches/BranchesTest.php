<?php

use App\Domain\Access\Role;
use App\Domain\Branches\Branches;
use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\BranchStock;
use App\Domain\Branches\Models\StockTransfer;
use App\Domain\Catalog\Exceptions\InsufficientStock;
use App\Domain\Catalog\Exceptions\StockCountException;
use App\Domain\Catalog\Models\InventoryMovement;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Services\InventoryService;
use App\Domain\Catalog\Services\StockCounting;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Counter\CashDrawer;
use App\Domain\Counter\CounterException;
use App\Domain\Counter\CounterReturns;
use App\Domain\Counter\CounterSale;
use App\Domain\Counter\SellAtCounter;
use App\Domain\Finance\ProfitReport;
use App\Domain\Orders\Models\Order;
use App\Domain\Purchasing\Models\Supplier;
use App\Domain\Purchasing\Purchasing;
use App\Domain\Reports\DashboardStats;
use App\Domain\Shipping\Models\District;
use App\Livewire\Admin\Branches\Index;
use App\Livewire\Admin\Branches\Show;
use App\Livewire\Admin\Branches\Transfer;
use App\Livewire\Admin\Counter\Drawers;
use App\Livewire\Admin\Counter\Sell;
use App\Livewire\Admin\Employees\Form;
use App\Livewire\Admin\Orders\Index as Orders;
use App\Livewire\Admin\Orders\Show as OrderPage;
use App\Livewire\Admin\Products\Index as Products;
use App\Livewire\Admin\StockCounts\Index as Counts;
use Carbon\CarbonImmutable;
use Database\Seeders\LocationSeeder;
use Illuminate\Support\Str;
use Livewire\Livewire;

/* | Branches: the product's own stock is the main branch's (the website sells it); others keep their own numbers. */

beforeEach(function () {
    $this->seed(LocationSeeder::class);
    settings()->set('modules.branches', true);
    settings()->set('modules.counter', true);
    $this->owner = staff(Role::SuperAdmin);
    $this->actingAs($this->owner);
    $this->main = Branches::main();
    $this->shop = Branch::query()->create(['name' => 'Mirpur', 'address' => 'Road 5, Mirpur']);
    $this->oil = Product::query()->create(['type' => 'simple', 'name' => 'Oil', 'slug' => 'oil', 'sku' => 'OIL', 'price' => 10000, 'cost_price' => 6000, 'track_stock' => true, 'status' => 'active', 'published_at' => now()->subDay()]);
    app(InventoryService::class)->adjust($this->oil, null, 10, 'restock');
    app(InventoryService::class)->adjust($this->oil, null, 4, 'restock', branch: $this->shop);
    $this->here = fn (?Branch $b = null): int => Branches::stock($b ?? $this->shop, $this->oil->fresh(), null);
    $this->clerk = staff(Role::Admin);
    $this->clerk->forceFill(['branch_id' => $this->shop->id])->save();
    $this->sell = fn ($by, int $n): Order => app(SellAtCounter::class)->handle(new CounterSale(token: (string) Str::uuid(), items: [['product_id' => $this->oil->id, 'variant_id' => null, 'quantity' => $n]], method: 'cash'), $by)->fresh('items');
});

it('keeps the stock of each branch apart and writes both in the stock history', function () {
    expect([$this->oil->fresh()->stock, ($this->here)()])->toBe([10, 4])
        ->and(InventoryMovement::query()->orderBy('id')->pluck('branch_id')->all())->toBe([null, $this->shop->id])
        ->and(fn () => app(InventoryService::class)->adjust($this->oil, null, -5, 'manual', branch: $this->shop))->toThrow(InsufficientStock::class);
});

it('sells website orders from the main branch only', function () {
    $place = fn (int $n) => app(PlaceOrder::class)->handle(new OrderRequest(
        checkoutToken: (string) Str::uuid(), items: [['product_id' => $this->oil->id, 'variant_id' => null, 'quantity' => $n]],
        name: 'Rahima', phone: '01712345678', address: 'House 4', districtId: District::query()->where('name', 'Dhaka')->value('id'), thanaId: null,
    ));
    expect(fn () => $place(11))->toThrow(Exception::class);
    $place(10);
    expect([$this->oil->fresh()->stock, ($this->here)()])->toBe([0, 4]);
});

it('sells at the counter from the branch of the drawer, and takes returns there', function () {
    app(CashDrawer::class)->open($this->clerk, 0);
    $sale = ($this->sell)($this->clerk, 3);
    expect([$sale->branch_id, $this->oil->fresh()->stock, ($this->here)()])->toBe([$this->shop->id, 10, 1])
        ->and(fn () => ($this->sell)($this->clerk, 2))->toThrow(CounterException::class);
    $this->get(route('admin.counter.receipt', ['order' => $sale->order_number]))->assertOk()->assertSee('Mirpur')->assertSee('Road 5, Mirpur');

    // Brought back to the main branch: the goods are there now.
    app(CashDrawer::class)->open($this->owner, 50000, $this->main);
    app(CounterReturns::class)->handle($sale, [$sale->items[0]->id => 1], 'cash', 'Wrong one', $this->owner);
    expect([$this->oil->fresh()->stock, ($this->here)()])->toBe([11, 1]);

    $rows = app(ProfitReport::class)->orders(CarbonImmutable::now());
    expect($rows->sole()['branch'])->toBe($this->shop->id);
    Livewire::test(Index::class)->assertSee('Mirpur')->assertViewHas('results', fn ($r) => $r[$this->shop->id]['orders'] === 1);
});

it('asks for the branch when someone who works everywhere opens a drawer', function () {
    Livewire::test(Sell::class)->set('openingCash', '0')->call('openDrawer')->assertHasErrors('branchId')
        ->set('branchId', (string) $this->shop->id)->call('openDrawer')->assertHasNoErrors()
        ->call('addItem', $this->oil->id)->assertSee('You sell the stock of Mirpur.')->call('sell')->assertSet('error', null);
    expect(($this->here)())->toBe(3)->and($this->oil->fresh()->stock)->toBe(10);
});

it('moves goods between branches, all or nothing', function () {
    $page = Livewire::test(Transfer::class)->set('to', (string) $this->shop->id)->call('save')->assertSet('error', 'Add at least one product.')
        ->call('addItem', $this->oil->id)->set('lines.0.quantity', 11)->call('save')->assertSet('error', fn ($e) => str_contains($e, 'Only 10'));
    expect([$this->oil->fresh()->stock, ($this->here)(), StockTransfer::query()->count()])->toBe([10, 4, 0]);
    $page->set('lines.0.quantity', 6)->call('save')->assertHasNoErrors()->assertRedirect(route('admin.branches'));
    expect([$this->oil->fresh()->stock, ($this->here)()])->toBe([4, 10])->and(StockTransfer::query()->sole()->items()->sole()->quantity)->toBe(6);
});

it('keeps variations apart in a branch', function () {
    $shirt = Product::query()->create(['type' => 'variable', 'name' => 'Shirt', 'slug' => 'shirt', 'price' => 50000, 'track_stock' => true, 'status' => 'active', 'published_at' => now()->subDay()]);
    [$s, $m] = collect(['S', 'M'])->map(fn ($t) => $shirt->variants()->create(['title' => $t, 'sku' => 'SH-'.$t, 'price' => 50000]))->all();
    app(InventoryService::class)->adjust($shirt, $s, 5, 'restock');
    Livewire::test(Transfer::class)->set('to', (string) $this->shop->id)->call('addItem', $shirt->id, $s->id)->set('lines.0.quantity', 2)->call('save')->assertSet('error', null);
    expect([Branches::stock($this->shop, $shirt, $s->fresh()), Branches::stock($this->shop, $shirt, $m->fresh()), $s->fresh()->stock, $shirt->fresh()->stock])->toBe([2, 0, 3, 3]);
    Livewire::test(Show::class, ['branch' => $this->shop])->assertSee('Shirt')->assertSee('Oil')
        ->call('open', $shirt->id.'-'.$m->id)->set('change', '-1')->call('save')->assertHasErrors('change')->set('change', '7')->call('save')->assertHasNoErrors();
    expect(Branches::stock($this->shop, $shirt, $m->fresh()))->toBe(7)->and($m->fresh()->stock)->toBe(0);
});

it('counts one branch without touching the other', function () {
    $counting = app(StockCounting::class);
    Livewire::test(Counts::class)->call('startNew')->call('start')->assertHasErrors('branchId');
    $count = $counting->start('all', null, null, $this->owner, $this->shop);
    $line = $counting->record($count, $count->items()->sole()->id, 3, $this->owner);
    expect($line->expected)->toBe(4);
    app(InventoryService::class)->adjust($this->oil, null, 1, 'manual'); // by hand, but in the other branch
    $counting->apply($count, $this->owner);
    expect([$this->oil->fresh()->stock, ($this->here)()])->toBe([11, 3]);

    $again = $counting->start('all', null, null, $this->owner, $this->shop);
    $counting->record($again, $again->items()->sole()->id, 9, $this->owner);
    app(InventoryService::class)->adjust($this->oil, null, 1, 'manual', branch: $this->shop);
    expect(fn () => $counting->apply($again, $this->owner))->toThrow(StockCountException::class);
});

it('receives a purchase in a branch and averages the cost over all stock', function () {
    $supplier = Supplier::query()->create(['name' => 'Traders']);
    $buy = app(Purchasing::class);
    $purchase = $buy->save(null, $supplier, [['product_id' => $this->oil->id, 'variant_id' => null, 'quantity' => 14, 'unit_cost' => 8000]], now(), null, null, $this->owner);
    $buy->receive($purchase, [$purchase->items()->sole()->id => 14], null, $this->owner, $this->shop);
    expect([$this->oil->fresh()->stock, ($this->here)(), $this->oil->fresh()->cost_price])->toBe([10, 18, 7000]); // (14 × 60 + 14 × 80) / 28
});

it('shows someone who works in one branch only its orders and stock', function () {
    app(CashDrawer::class)->open($this->owner, 0, $this->main);
    app(CashDrawer::class)->open($this->clerk, 0, $this->main); // asks for the main branch, gets their own
    $theirs = ($this->sell)($this->clerk, 1);
    $other = ($this->sell)($this->owner, 1);
    expect($theirs->branch_id)->toBe($this->shop->id)->and($other->branch_id)->toBeNull();

    $this->actingAs($this->clerk);
    Livewire::test(Orders::class)->assertSee($theirs->order_number)->assertDontSee($other->order_number);
    Livewire::test(OrderPage::class, ['order' => $theirs])->assertOk();
    foreach (['admin.orders.show', 'admin.orders.edit'] as $route) {
        $this->get(route($route, $other))->assertNotFound();
    }
    $this->get(route('admin.counter.receipt', ['order' => $other->order_number]))->assertNotFound();
    $this->getJson(route('admin.orders.search', ['q' => $other->order_number]))->assertDontSee($other->order_number);
    $this->get(route('admin.orders.create'))->assertForbidden();
    expect((new DashboardStats)->recent()->pluck('order_number')->all())->toBe([$theirs->order_number]);
    Livewire::test(Drawers::class)->call('startClose', $other->counter_drawer_id)->assertSet('closingId', null);
    $this->get(route('admin.counter.drawer', $other->counter_drawer_id))->assertNotFound();
    $this->get(route('admin.branches.show', $this->main))->assertNotFound();
    Livewire::test(Products::class)->call('openStock', $this->oil->id)->assertForbidden();
    Livewire::test(Transfer::class)->set('from', (string) $this->main->id)->set('to', (string) $this->shop->id)->call('addItem', $this->oil->id)
        ->call('save')->assertSet('error', 'You can only send goods from your own branch.');
    Livewire::test(Index::class)->call('edit')->assertForbidden();

    settings()->set('modules.branches', false); // switched off: no limits, nothing lost
    $this->get(route('admin.orders.show', $other))->assertOk();
    $this->get(route('admin.branches'))->assertNotFound();
});

it('adds, renames and switches off branches, but never one that is in use', function () {
    $page = Livewire::test(Index::class)->call('edit')->set('name', 'Mirpur')->call('save')->assertHasErrors('name')->set('name', 'Warehouse')->call('save')->assertHasNoErrors();
    $new = Branch::query()->where('name', 'Warehouse')->sole();
    foreach ([$this->main, $this->shop] as $b) {
        $page->call('toggle', $b->id);
        expect($b->fresh()->is_active)->toBeTrue();
    }
    $page->call('toggle', $new->id);
    expect($new->fresh()->is_active)->toBeFalse()->and(BranchStock::query()->count())->toBe(1);
});

it('lets the owner choose the branch of an employee', function () {
    $user = staff(Role::Sales);
    Livewire::test(Form::class, ['user' => $user])->set('branchId', (string) $this->shop->id)->call('save')->assertHasNoErrors();
    expect($user->fresh()->branch_id)->toBe($this->shop->id);
    // Someone of one branch cannot let people see all of them.
    Livewire::actingAs($this->clerk)->test(Form::class, ['user' => $user->fresh()])->set('branchId', '')->call('save')->assertHasErrors('branchId');
});
