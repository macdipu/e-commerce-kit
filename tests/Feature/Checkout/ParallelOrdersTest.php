<?php

use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\CheckoutException;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Customers\Models\Customer;
use App\Domain\Orders\Models\Order;
use App\Domain\Shipping\Models\District;
use Database\Seeders\LocationSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
| Orders placed in the same second. (Real parallel processes cannot run inside one test transaction;
| these tests keep the rules that make parallel orders wait for each other in place.)
*/

beforeEach(function () {
    $this->seed(LocationSeeder::class);
    $this->products = collect(['b', 'a'])->map(function (string $slug) {
        $p = Product::query()->create(['type' => 'simple', 'name' => $slug, 'slug' => $slug, 'price' => 100000, 'status' => 'active', 'published_at' => now()->subDay()]);
        $p->forceFill(['stock' => 10])->save();

        return $p;
    });
    $this->request = fn () => new OrderRequest(
        checkoutToken: (string) Str::uuid(),
        items: $this->products->reverse()->map(fn ($p) => ['product_id' => $p->id, 'variant_id' => null, 'quantity' => 1])->values()->all(),
        name: 'Parallel', phone: '01700000000', address: 'House 1, Road 1',
        districtId: District::query()->where('name', 'Dhaka')->value('id'), thanaId: null,
    );
});

it('PAR-001 locks the products first and in one fixed order when an order is placed', function () {
    $locks = [];
    $writesBefore = false;
    DB::listen(function ($q) use (&$locks, &$writesBefore) {
        if (str_contains($q->sql, 'for update')) {
            $locks[] = $q->sql;
        } elseif ($locks === [] && preg_match('/^(insert|update|delete)/i', $q->sql)) {
            $writesBefore = true;
        }
    });
    app(PlaceOrder::class)->handle(($this->request)());

    expect($writesBefore)->toBeFalse()
        ->and($locks[0])->toContain('`products`')->toContain('order by `id` asc');
});

it('PAR-002 reads what other orders just saved once it has its turn', function () {
    expect(DB::selectOne('select @@transaction_isolation as level')->level ?? null)->toBe('READ-COMMITTED');
})->skip(fn () => ! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true));

it('PAR-003 asks the shopper to press again when the database is too busy, and saves nothing', function () {
    DB::listen(function ($q) {
        if (str_starts_with($q->sql, 'insert into `orders`')) {
            throw new PDOException('Deadlock found when trying to get lock; try restarting transaction');
        }
    });

    expect(fn () => app(PlaceOrder::class)->handle(($this->request)()))->toThrow(CheckoutException::class, 'very busy');
    expect(Order::query()->count())->toBe(0)->and($this->products[0]->fresh()->stock)->toBe(10);
});

it('PAR-004 keeps one customer for a new number', function () {
    app(PlaceOrder::class)->handle(($this->request)());
    app(PlaceOrder::class)->handle(($this->request)());

    expect(Customer::query()->count())->toBe(1)->and(Customer::query()->first())->orders_count->toBe(2)->name->toBe('Parallel')
        ->and(Order::query()->count())->toBe(2);
});
