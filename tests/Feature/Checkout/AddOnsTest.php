<?php

use App\Domain\Access\Role;
use App\Domain\Cart\CartService;
use App\Domain\Cart\OrderAgain;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\CheckoutException;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Checkout\Models\OrderQuestion;
use App\Domain\Checkout\OrderQuestions;
use App\Domain\Counter\CashDrawer;
use App\Domain\Orders\Models\Order;
use App\Domain\Promotions\Models\Promotion;
use App\Domain\Settings\SettingsRepository;
use App\Domain\Shipping\Models\District;
use App\Livewire\Admin\Counter\Sell;
use App\Livewire\Admin\OrderQuestions\Index;
use App\Livewire\Admin\Orders\Create;
use App\Livewire\Admin\Orders\Edit;
use App\Livewire\Storefront\ProductPurchase;
use Database\Seeders\LocationSeeder;
use Illuminate\Support\Str;
use Livewire\Livewire;

/* | Add-ons: choices of a product question that cost extra. The server adds the price, on every way of ordering. */

beforeEach(function () {
    $this->seed(LocationSeeder::class);
    $this->admin = staff(Role::SuperAdmin);
    $this->district = (int) District::query()->where('name', 'Dhaka')->value('id');
    $this->pizza = Product::query()->create(['type' => 'simple', 'name' => 'Pizza', 'slug' => 'pizza', 'price' => 50000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $this->pizza->forceFill(['stock' => 50])->save();
    $this->tops = OrderQuestion::query()->create(['place' => 'product', 'label' => 'Toppings', 'kind' => 'multi', 'choices' => ['Cheese', 'Olives', 'No onion'], 'prices' => ['Cheese' => 5000, 'Olives' => 3000], 'max_choices' => 2]);
    $this->size = OrderQuestion::query()->create(['place' => 'product', 'label' => 'Size', 'kind' => 'choice', 'choices' => ['Small', 'Large'], 'prices' => ['Large' => 20000]]);
    app(OrderQuestions::class)->forget();
    $this->place = fn (array $answers, int $n = 1, ?int $by = null): Order => app(PlaceOrder::class)->handle(new OrderRequest(
        checkoutToken: (string) Str::uuid(), items: [['product_id' => $this->pizza->id, 'variant_id' => null, 'quantity' => $n, 'answers' => $answers]],
        name: 'Rahim', phone: '01712345678', address: 'House 1', districtId: $this->district, thanaId: null, createdBy: $by,
    ))->fresh('items');
});

it('adds what was chosen to the price of each unit and keeps it on the order', function () {
    $order = ($this->place)([$this->tops->id => ['Olives', 'Cheese'], $this->size->id => 'Large'], 2);
    $item = $order->items[0];
    expect($item->unit_price)->toBe(78000)->and($order->subtotal)->toBe(156000)
        ->and($item->answers[0]['answer'])->toBe('Cheese (+৳50), Olives (+৳30)')->and($item->answers[1]['answer'])->toBe('Large (+৳200)');

    // Another price later changes new orders only.
    $this->tops->update(['prices' => ['Cheese' => 9000]]);
    app(OrderQuestions::class)->forget();
    expect($order->fresh('items')->items[0]->unit_price)->toBe(78000)->and(($this->place)([$this->tops->id => ['Cheese']])->subtotal)->toBe(59000);
});

it('refuses what is not offered and more than allowed, from shoppers and staff', function (mixed $bad) {
    expect(fn () => ($this->place)([$this->tops->id => $bad]))->toThrow(CheckoutException::class)
        ->and(fn () => ($this->place)([$this->tops->id => $bad], 1, $this->admin->id))->toThrow(CheckoutException::class);
})->with([[['Gold']], [['Cheese', 'Olives', 'No onion']], [[['x']]], [[9 => true]], 'Gold']);

it('asks for at least one when it must be answered', function () {
    $this->tops->update(['is_required' => true]);
    app(OrderQuestions::class)->forget();
    expect(fn () => ($this->place)([]))->toThrow(CheckoutException::class)
        ->and(fn () => ($this->place)([$this->tops->id => [0 => false]]))->toThrow(CheckoutException::class)
        ->and(($this->place)([$this->tops->id => ['No onion']])->subtotal)->toBe(50000);
});

it('shows the new price on the product page and keeps two kinds apart in the cart', function () {
    $this->get('/products/pizza')->assertOk()->assertSee('Cheese (+৳50)');
    Livewire::test(ProductPurchase::class, ['productId' => $this->pizza->id])->assertViewHas('price', 50000)
        ->set('answers.'.$this->tops->id.'.0', true)->assertViewHas('price', 55000)->call('addToCart')->assertHasNoErrors()
        ->set('answers.'.$this->tops->id.'.0', false)->assertViewHas('price', 50000)->call('addToCart')->call('addToCart')
        ->set('answers.'.$this->tops->id, [0 => true, 1 => true, 2 => true])->call('addToCart')->assertHasErrors('answers.'.$this->tops->id);
    $lines = app(CartService::class)->lines();
    expect($lines->pluck('quantity')->all())->toBe([1, 2])->and($lines->pluck('unitPrice')->all())->toBe([55000, 50000]);
});

it('gives offers on the product, not on its add-ons', function () {
    Promotion::query()->create(['name' => '10% off two', 'type' => 'quantity_tier', 'is_active' => true, 'rule' => ['product_ids' => [], 'tiers' => [['min_qty' => 2, 'percent_bp' => 1000]]]]);
    $order = app(PlaceOrder::class)->handle(new OrderRequest(checkoutToken: (string) Str::uuid(), items: [
        ['product_id' => $this->pizza->id, 'variant_id' => null, 'quantity' => 1, 'answers' => [$this->tops->id => ['Cheese']]],
        ['product_id' => $this->pizza->id, 'variant_id' => null, 'quantity' => 1, 'answers' => []],
    ], name: 'Rahim', phone: '01712345678', address: 'House 1', districtId: $this->district, thanaId: null));
    expect($order->subtotal)->toBe(105000)->and($order->discount_amount)->toBe(10000);
});

it('orders the same add-ons again at today\'s price', function () {
    $order = ($this->place)([$this->tops->id => ['Cheese'], $this->size->id => 'Large']);
    $this->tops->update(['prices' => ['Cheese' => 6000]]);
    app(OrderQuestions::class)->forget();
    expect(app(OrderAgain::class)->fill($order))->toBe(['added' => 1, 'left_out' => []])
        ->and(app(CartService::class)->lines()->sole()->unitPrice)->toBe(76000);
});

it('works on staff orders, when editing and at the counter', function () {
    Livewire::actingAs($this->admin)->test(Create::class)->call('addItem', $this->pizza->id)->set('items.0.answers.'.$this->tops->id.'.0', true)->assertSee('৳550')
        ->set('name', 'Rahim')->set('phone', '01712345678')->set('address', 'House 1')->set('districtId', $this->district)->call('save')->assertHasNoErrors();
    $order = Order::query()->with('items')->sole();
    expect($order->items[0]->unit_price)->toBe(55000);

    // Staff change the product's price on a new line: the add-ons still come on top.
    Livewire::test(Edit::class, ['order' => $order])->call('addItem', $this->pizza->id)->set('items.1.answers.'.$this->tops->id.'.1', true)
        ->set('items.1.price', '400')->assertSee('৳430')->call('save')->assertHasNoErrors()->assertSet('error', null);
    expect($order->items()->orderBy('id')->pluck('unit_price')->all())->toBe([55000, 43000])->and($order->fresh()->subtotal)->toBe(98000);

    app(SettingsRepository::class)->set('modules.counter', true);
    app(CashDrawer::class)->open($this->admin, 0);
    Livewire::test(Sell::class)->call('addItem', $this->pizza->id)->set('items.0.answers.'.$this->tops->id.'.0', true)
        ->call('addItem', $this->pizza->id)->assertCount('items', 2)->assertViewHas('total', 105000)->call('sell')->assertHasNoErrors()->assertSet('error', null);
    expect(Order::query()->where('source', Order::COUNTER)->sole()->paid_amount)->toBe(105000);
});

it('starts every box unticked, so a second quick tick is not lost', function () {
    $blank = [$this->tops->id => [false, false, false]];
    Livewire::test(ProductPurchase::class, ['productId' => $this->pizza->id])->assertSet('answers', $blank)
        ->call('addToCart')->assertHasNoErrors();
    expect(app(CartService::class)->lines()->sole()->unitPrice)->toBe(50000);

    Livewire::actingAs($this->admin)->test(Create::class)->call('addItem', $this->pizza->id)->assertSet('items.0.answers', $blank);
    // At the counter, nothing ticked is still "nothing chosen": scanning it again adds one to the line.
    app(SettingsRepository::class)->set('modules.counter', true);
    app(CashDrawer::class)->open($this->admin, 0);
    Livewire::test(Sell::class)->call('addItem', $this->pizza->id)->assertSet('items.0.answers', $blank)
        ->call('addItem', $this->pizza->id)->assertCount('items', 1)->assertSet('items.0.quantity', 2);
});

it('reads prices written after the choices in the admin, only on products', function () {
    $page = Livewire::actingAs($this->admin)->test(Index::class)->call('create')->set('label', 'Extras')->set('kind', 'multi')->set('place', 'product')
        ->set('choices', "Egg = 20.50\nSauce=৳১৫\nNo onion\nEgg = 30")->set('maxChoices', '2')->call('save')->assertHasNoErrors();
    $q = OrderQuestion::query()->where('label', 'Extras')->sole();
    expect($q->choices)->toBe(['Egg', 'Sauce', 'No onion'])->and($q->prices)->toBe(['Egg' => 3000, 'Sauce' => 1500])->and($q->max_choices)->toBe(2);
    $page->call('edit', $q->id)->assertSet('choices', "Egg = 30\nSauce = 15\nNo onion")
        ->set('place', 'order')->set('choices', "A = 5\nB")->call('save');
    expect($q->fresh()->prices)->toBeNull()->and($q->fresh()->choices)->toBe(['A = 5', 'B']);
});

it('tells agents what add-ons cost', function () {
    $this->getJson('/agent/v1/products/pizza')->assertOk()->assertJsonPath('questions.0.choice_prices.Cheese', 50)->assertJsonPath('questions.0.choices.2', 'No onion');
});
