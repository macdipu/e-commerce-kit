<?php

use App\Domain\Access\Role;
use App\Domain\Cart\CartService;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Recommendations\FrequentlyBoughtTogether;
use App\Domain\Shipping\Models\District;
use App\Livewire\Admin\Products\Form;
use App\Livewire\Storefront\BoughtTogether;
use Database\Seeders\LocationSeeder;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(LocationSeeder::class);
    $make = function (string $name, int $price, ?int $compare = null) {
        $p = Product::query()->create(['type' => 'simple', 'name' => $name, 'slug' => Str::slug($name), 'price' => $price, 'compare_at_price' => $compare, 'status' => 'active', 'published_at' => now()->subDay()]);
        $p->forceFill(['stock' => 10])->save();

        return $p;
    };
    $this->ghee = $make('Cow Ghee', 194000, 199000);
    $this->oil = $make('Mustard Oil', 68000, 72000);
    $this->rice = $make('Chinigura Rice', 15000);
});

function orderTogether(array $products): void
{
    app(PlaceOrder::class)->handle(new OrderRequest(
        checkoutToken: (string) Str::uuid(),
        items: array_map(fn ($p) => ['product_id' => $p->id, 'variant_id' => null, 'quantity' => 1], $products),
        name: 'Buyer', phone: '01712345678', address: 'House 1, Road 1',
        districtId: District::query()->where('name', 'Dhaka')->value('id'), thanaId: null,
    ));
}

it('shows the products the shop picked, in order', function () {
    $this->ghee->pairedProducts()->sync([$this->rice->id => ['position' => 0], $this->oil->id => ['position' => 1]]);

    expect(app(FrequentlyBoughtTogether::class)->for($this->ghee)->pluck('id')->all())->toBe([$this->rice->id, $this->oil->id]);

    $this->get('/products/cow-ghee')->assertOk()
        ->assertSee('Frequently bought together')->assertSee('Chinigura Rice')->assertSee('Mustard Oil');
});

it('suggests products from real orders only after enough shared orders', function () {
    orderTogether([$this->ghee, $this->oil]);
    expect(app(FrequentlyBoughtTogether::class)->for($this->ghee))->toBeEmpty();

    FrequentlyBoughtTogether::forget($this->ghee->id);
    orderTogether([$this->ghee, $this->oil]);
    expect(app(FrequentlyBoughtTogether::class)->for($this->ghee)->pluck('id')->all())->toBe([$this->oil->id]);
});

it('hides the box when there is nothing to suggest or a suggestion is sold out', function () {
    $this->get('/products/cow-ghee')->assertOk()->assertDontSee('Frequently bought together');

    $this->ghee->pairedProducts()->sync([$this->oil->id]);
    $this->oil->forceFill(['stock' => 0])->save();
    FrequentlyBoughtTogether::forget($this->ghee->id);

    $this->get('/products/cow-ghee')->assertOk()->assertDontSee('Frequently bought together');
});

it('adds this product and only the ticked suggestions it offered', function () {
    $this->ghee->pairedProducts()->sync([$this->oil->id]);

    Livewire::test(BoughtTogether::class, ['productId' => $this->ghee->id])
        ->call('add', [$this->oil->id, $this->rice->id]) // rice was not offered: ignored
        ->assertDispatched('cart-updated');

    $lines = app(CartService::class)->lines();
    expect($lines->pluck('product.id')->sort()->values()->all())->toBe(collect([$this->ghee->id, $this->oil->id])->sort()->values()->all());
});

it('adds nothing when no suggestion is ticked', function () {
    $this->ghee->pairedProducts()->sync([$this->oil->id]);

    Livewire::test(BoughtTogether::class, ['productId' => $this->ghee->id])->call('add', [])->assertNotDispatched('cart-updated');

    expect(app(CartService::class)->count())->toBe(0);
});

it('lets staff pick the products in the product form', function () {
    $this->actingAs(staff(Role::Admin));

    Livewire::test(Form::class, ['product' => $this->ghee->fresh()])
        ->assertSet('pairedIds', ['', '', ''])
        ->set('pairedIds', [(string) $this->oil->id, '', (string) $this->rice->id])
        ->call('save')->assertHasNoErrors();

    expect($this->ghee->pairedProducts()->pluck('products.id')->all())->toBe([$this->oil->id, $this->rice->id]);
});
