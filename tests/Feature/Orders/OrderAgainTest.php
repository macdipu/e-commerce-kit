<?php

use App\Domain\Cart\CartService;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Checkout\Models\OrderQuestion;
use App\Domain\Checkout\OrderQuestions;
use App\Domain\Customers\CustomerAccounts;
use App\Domain\Customers\Models\Customer;
use App\Domain\Orders\Models\Order;
use App\Domain\Shipping\Models\District;
use App\Livewire\Storefront\Account;
use App\Livewire\Storefront\TrackOrder;
use Database\Seeders\LocationSeeder;
use Illuminate\Support\Str;
use Livewire\Livewire;

/* | "Order again" on the tracking page and in the account. */

beforeEach(function () {
    $this->seed(LocationSeeder::class);
    [$this->ghee, $this->oil] = array_map(function (string $name) {
        $p = Product::query()->create(['type' => 'simple', 'name' => $name, 'slug' => Str::slug($name), 'price' => 90000, 'track_stock' => true, 'status' => 'active', 'published_at' => now()->subDay()]);
        $p->forceFill(['stock' => 10])->save();

        return $p;
    }, ['Ghee', 'Oil']);
    $this->place = fn (string $phone = '01712345678', array $answers = []): Order => app(PlaceOrder::class)->handle(new OrderRequest(
        checkoutToken: (string) Str::uuid(),
        items: [['product_id' => $this->ghee->id, 'variant_id' => null, 'quantity' => 3, 'answers' => $answers], ['product_id' => $this->oil->id, 'variant_id' => null, 'quantity' => 1]],
        name: 'Rahima', phone: $phone, address: 'House 4', districtId: District::query()->where('name', 'Dhaka')->value('id'), thanaId: null,
    ))->fresh();
    $this->track = fn (Order $order) => Livewire::withQueryParams(['order' => $order->order_number, 'key' => $order->tracking_key])->test(TrackOrder::class);
    $this->cart = fn (): array => app(CartService::class)->lines()->mapWithKeys(fn ($l) => [$l->product->name => $l->quantity])->all();
});

it('puts the items in the cart at the price of today', function () {
    $order = ($this->place)();
    $this->ghee->update(['price' => 95000]);

    ($this->track)($order)->assertSee(__('Order again'))->call('orderAgain')->assertHasNoErrors()->assertRedirect(route('cart'));

    expect(($this->cart)())->toBe(['Ghee' => 3, 'Oil' => 1])->and(app(CartService::class)->subtotal())->toBe(95000 * 3 + 90000)
        ->and(session('cart_note'))->toBeNull()->and(Order::query()->count())->toBe(1);
});

it('adds what is left and names what is not', function () {
    $order = ($this->place)();
    $this->ghee->forceFill(['stock' => 2])->save();
    $this->oil->update(['status' => 'draft']);

    ($this->track)($order)->call('orderAgain')->assertRedirect(route('cart'));
    expect(($this->cart)())->toBe(['Ghee' => 2])->and(session('cart_note'))->toContain('Ghee')->toContain('Oil');

    // Everything there is is in the cart already.
    ($this->track)($order)->call('orderAgain')->assertHasErrors('again')->assertNoRedirect();
    expect(($this->cart)())->toBe(['Ghee' => 2]);
});

it('keeps the earlier answers, and leaves out a product with a new question', function () {
    $ask = fn (string $label) => OrderQuestion::query()->create(['label' => $label, 'kind' => 'text', 'place' => 'product', 'for_all' => false, 'product_ids' => [$this->ghee->id], 'is_required' => true]);
    $name = $ask('Name to print');
    app(OrderQuestions::class)->forget();
    $order = ($this->place)(answers: [$name->id => 'Tuhin']);

    ($this->track)($order)->call('orderAgain')->assertRedirect(route('cart'));
    expect(app(CartService::class)->lines()->first()->answers[0]['answer'])->toBe('Tuhin');

    app(CartService::class)->clear();
    $ask('Colour');
    app(OrderQuestions::class)->forget();
    ($this->track)($order)->call('orderAgain')->assertRedirect(route('cart'));
    expect(($this->cart)())->toBe(['Oil' => 1]);
});

it('works in the account for own orders only, and not before the order is proved', function () {
    $mine = ($this->place)();
    $other = ($this->place)('01812345678');
    Livewire::test(TrackOrder::class)->call('orderAgain')->assertNoRedirect();
    Livewire::test(Account::class)->call('orderAgain', $mine->id)->assertNoRedirect();
    expect(($this->cart)())->toBe([]);

    app(CustomerAccounts::class)->signIn(Customer::query()->findOrFail($mine->customer_id));
    Livewire::test(Account::class)->call('orderAgain', $other->id)->assertNotFound();
    expect(($this->cart)())->toBe([]);
    Livewire::test(Account::class)->assertSee(__('Order again'))->call('orderAgain', $mine->id)->assertRedirect(route('cart'));
    expect(($this->cart)())->toBe(['Ghee' => 3, 'Oil' => 1]);
});
