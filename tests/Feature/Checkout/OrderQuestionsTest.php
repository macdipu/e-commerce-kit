<?php

use App\Domain\Access\Permission as P;
use App\Domain\Access\Role;
use App\Domain\Cart\CartService;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\CheckoutException;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Checkout\Models\OrderQuestion;
use App\Domain\Checkout\OrderQuestions;
use App\Domain\Landing\Models\LandingPage;
use App\Domain\Orders\Models\Order;
use App\Domain\Printing\PrintableOrder;
use App\Domain\Shipping\Models\District;
use App\Livewire\Admin\OrderQuestions\Index;
use App\Livewire\Admin\Orders\Create;
use App\Livewire\Admin\Orders\Edit;
use App\Livewire\Storefront\Checkout;
use App\Livewire\Storefront\LandingOrder;
use App\Livewire\Storefront\ProductPurchase;
use Database\Seeders\LocationSeeder;
use Illuminate\Support\Str;
use Livewire\Livewire;

/* | The shop's own questions: at checkout and on products, on every way of ordering. */

beforeEach(function () {
    $this->seed(LocationSeeder::class);
    $this->admin = staff(Role::SuperAdmin);
    $this->district = (int) District::query()->where('name', 'Dhaka')->value('id');
    $this->toy = Product::query()->create(['type' => 'simple', 'name' => 'Toy Car', 'slug' => 'toy-car', 'price' => 50000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $this->toy->forceFill(['stock' => 20])->save();
    $this->ask = function (array $data): OrderQuestion {
        $q = OrderQuestion::query()->create($data + ['kind' => 'text', 'is_required' => true]);
        app(OrderQuestions::class)->forget();

        return $q;
    };
    $this->place = fn (array $items, array $extra = []): Order => app(PlaceOrder::class)->handle(new OrderRequest(...($extra + [
        'checkoutToken' => (string) Str::uuid(), 'items' => $items, 'name' => 'Rahim', 'phone' => '01712345678',
        'address' => 'House 1, Road 2', 'districtId' => $this->district, 'thanaId' => null,
    ])));
    $this->item = fn (array $answers = []): array => ['product_id' => $this->toy->id, 'variant_id' => null, 'quantity' => 1, 'answers' => $answers];
});

it('copies the answers onto the order, so later changes never touch it', function () {
    $name = ($this->ask)(['place' => 'product', 'label' => 'Name to print']);
    $gift = ($this->ask)(['place' => 'order', 'label' => 'Gift?', 'kind' => 'yesno']);
    $day = ($this->ask)(['place' => 'order', 'label' => 'Birthday', 'kind' => 'date', 'is_required' => false]);
    $order = ($this->place)([($this->item)([$name->id => ' Tuli ', 999 => 'not a question'])], ['answers' => [$gift->id => 'yes', $day->id => '2020-05-09']]);
    $name->update(['label' => 'Changed']);
    $gift->delete();

    $order = $order->fresh('items');
    // toEqual: MySQL gives JSON keys back in its own order, MariaDB keeps ours.
    expect($order->items[0]->answers)->toEqual([['id' => $name->id, 'question' => 'Name to print', 'answer' => 'Tuli']])
        ->and(OrderQuestions::text($order->answers))->toBe('Gift?: Yes; Birthday: 09 May 2020')->and($order->total)->toBeGreaterThan(0);

    $print = PrintableOrder::fromOrder($order, true);
    expect($print->items[0]['variant'])->toBe('Name to print: Tuli')->and($print->note)->toContain('Gift?: Yes');
    $this->actingAs($this->admin)->get(adminUrl('orders/'.$order->order_number))->assertOk()->assertSee('Tuli')->assertSee('09 May 2020');
    $this->get(route('orders.thanks', ['order' => $order->order_number, 'key' => $order->tracking_key]))->assertOk()->assertSee('Tuli');
});

it('refuses missing and made-up answers from shoppers on the server', function (string $kind, ?array $choices, string $bad) {
    $q = ($this->ask)(['place' => 'product', 'label' => 'Wrap', 'kind' => $kind, 'choices' => $choices]);
    expect(fn () => ($this->place)([($this->item)()]))->toThrow(CheckoutException::class)
        ->and(fn () => ($this->place)([($this->item)([$q->id => $bad])]))->toThrow(CheckoutException::class)
        ->and(fn () => ($this->place)([($this->item)([$q->id => ['array']])]))->toThrow(CheckoutException::class)
        ->and(Order::query()->count())->toBe(0);
    // Staff may leave it empty, but not make up a choice.
    expect(fn () => ($this->place)([($this->item)([$q->id => $bad])], ['createdBy' => $this->admin->id]))->toThrow(CheckoutException::class)
        ->and(($this->place)([($this->item)()], ['createdBy' => $this->admin->id])->items()->sole()->answers)->toBeNull();
})->with([['choice', ['Red', 'Blue'], 'Gold'], ['yesno', null, 'maybe'], ['date', null, '31-12-2026'], ['text', null, str_repeat('a', 121)]]);

it('asks only on the chosen categories, sub-categories and products', function () {
    $main = Category::query()->create(['name' => 'Toys', 'slug' => 'toys']);
    $sub = Category::query()->create(['name' => 'Cars', 'slug' => 'cars', 'parent_id' => $main->id]);
    $other = Product::query()->create(['type' => 'simple', 'name' => 'Pen', 'slug' => 'pen', 'price' => 1000, 'status' => 'active']);
    $this->toy->categories()->attach($sub);
    $q = ($this->ask)(['place' => 'product', 'label' => 'A', 'for_all' => false, 'category_ids' => [$main->id]]);
    $all = app(OrderQuestions::class);
    expect($all->forProduct($this->toy))->toHaveCount(1)->and($all->forProduct($other))->toHaveCount(0);

    // A deleted category must not turn it into a question on everything.
    $q->update(['category_ids' => [99999], 'product_ids' => [$other->id]]);
    $all->forget();
    expect($all->forProduct($this->toy->fresh()))->toHaveCount(0)->and($all->forProduct($other))->toHaveCount(1);
    $q->update(['is_active' => false]);
    $all->forget();
    expect($all->forProduct($other))->toHaveCount(0);
});

it('keeps two names as two cart lines through to the order', function () {
    $q = ($this->ask)(['place' => 'product', 'label' => 'Name to print']);
    ($this->ask)(['place' => 'order', 'label' => 'Delivery time', 'kind' => 'choice', 'choices' => ['Morning', 'Evening']]);
    $time = OrderQuestion::query()->where('place', 'order')->sole();
    $this->get('/products/toy-car')->assertOk()->assertSee('Name to print');
    $this->postJson('/cart/quick-add', ['product' => $this->toy->id])->assertOk()->assertJsonPath('redirect', $this->toy->url());

    $box = Livewire::test(ProductPurchase::class, ['productId' => $this->toy->id])
        ->call('addToCart')->assertHasErrors('answers.'.$q->id)->assertSet('added', false)
        ->set('answers.'.$q->id, 'Tuli')->call('addToCart')->assertHasNoErrors()->assertSet('added', true)
        ->call('addToCart')->set('answers.'.$q->id, 'Rafi')->call('addToCart');
    $lines = app(CartService::class)->lines();
    expect($lines->pluck('quantity')->all())->toBe([2, 1])->and($lines[1]->answers[0]['answer'])->toBe('Rafi');
    $box->assertSee('Add to cart');

    Livewire::test(Checkout::class)->assertSee('Rafi')->assertSee('Delivery time')
        ->set('name', 'Rahim')->set('phone', '01712345678')->set('address', 'House 1, Road 2')->set('districtId', $this->district)
        ->call('placeOrder')->assertHasErrors('orderAnswers.'.$time->id)
        ->set('orderAnswers.'.$time->id, 'Evening')->call('placeOrder')->assertHasNoErrors();
    $order = Order::query()->sole();
    expect($order->items->map(fn ($i) => $i->answers[0]['answer'].$i->quantity)->all())->toBe(['Tuli2', 'Rafi1'])
        ->and($order->answers[0]['answer'])->toBe('Evening')->and($this->toy->fresh()->stock)->toBe(17);
});

it('asks on landing pages and through the agent API', function () {
    $q = ($this->ask)(['place' => 'product', 'label' => 'Name to print']);
    $gift = ($this->ask)(['place' => 'order', 'label' => 'Gift?', 'kind' => 'yesno']);
    $page = LandingPage::query()->create(['title' => 'Offer', 'slug' => 'offer', 'status' => 'published']);
    $offer = $page->products()->create(['product_id' => $this->toy->id, 'is_preselected' => true, 'default_quantity' => 1, 'position' => 0]);
    Livewire::test(LandingOrder::class, ['pageId' => $page->id])->assertSee('Name to print')->assertSee('Gift?')
        ->set('name', 'Rahim')->set('phone', '01712345678')->set('address', 'House 1, Road 2')->set('districtId', $this->district)
        ->call('placeOrder')->assertHasErrors(['itemAnswers.'.$offer->id.'.'.$q->id, 'orderAnswers.'.$gift->id])
        ->set('itemAnswers.'.$offer->id.'.'.$q->id, 'Tuli')->set('orderAnswers.'.$gift->id, 'no')->call('placeOrder')->assertHasNoErrors();
    expect(Order::query()->sole()->items[0]->answers[0]['answer'])->toBe('Tuli');

    $this->getJson('/agent/v1/products/toy-car')->assertOk()->assertJsonPath('questions.0.id', $q->id);
    $this->getJson('/agent/v1')->assertOk()->assertJsonPath('order_questions.0.question', 'Gift?');
    $body = ['items' => [['product' => 'toy-car', 'quantity' => 1]], 'customer' => ['name' => 'Karim', 'phone' => '01812345678', 'address' => 'House 1, Road 1', 'district_id' => $this->district], 'customer_confirmed' => true];
    $this->postJson('/agent/v1/orders', $body)->assertStatus(422)->assertJsonPath('error', 'answers_needed');
    $body['items'][0]['answers'] = [$q->id => 'Rafi'];
    $this->postJson('/agent/v1/orders', $body + ['answers' => [$gift->id => 'yes']])->assertCreated();
    expect(Order::query()->latest('id')->first()->items[0]->answers[0]['answer'])->toBe('Rafi');
});

it('lets staff fill in and correct answers', function () {
    $q = ($this->ask)(['place' => 'product', 'label' => 'Name to print']);
    ($this->ask)(['place' => 'order', 'label' => 'Gift message']);
    $msg = OrderQuestion::query()->where('place', 'order')->sole();
    Livewire::actingAs($this->admin)->test(Create::class)
        ->call('addItem', $this->toy->id)->call('addItem', $this->toy->id)->assertCount('items', 2)->assertSee('Name to print')
        ->set('items.0.answers.'.$q->id, 'Tuly')->set('orderAnswers.'.$msg->id, 'Happy birthday')
        ->set('name', 'Rahim')->set('phone', '01712345678')->set('address', 'House 1')->set('districtId', $this->district)
        ->call('save')->assertHasNoErrors();
    $order = Order::query()->with('items')->sole();

    Livewire::actingAs($this->admin)->test(Edit::class, ['order' => $order])->assertSee('Name to print')->assertSet('orderAnswers.0', 'Happy birthday')
        ->set('items.0.answers.0', 'Tuli')->set('orderAnswers.0', '')->call('save')->assertHasNoErrors()->assertSet('error', null);
    $order = $order->fresh('items');
    expect($order->items[0]->answers[0]['answer'])->toBe('Tuli')->and($order->items[1]->answers)->toBeNull()->and($order->answers)->toBeNull()
        ->and($order->history()->get()->last()->note)->toContain('Tuli')->toContain('answers changed');
});

it('manages questions in the admin with permission', function () {
    $this->actingAs(staff())->get(adminUrl('settings/order-questions'))->assertForbidden();
    $this->actingAs($this->admin)->get(adminUrl('settings/order-questions'))->assertOk()->assertSee('No questions yet');
    $page = Livewire::actingAs($this->admin)->test(Index::class)->call('create')
        ->set('label', 'Wrap colour')->set('kind', 'choice')->set('choices', "Red\n\n Red \n")->call('save')->assertHasErrors('choices')
        ->set('choices', "Red\nBlue")->set('place', 'product')->set('scope', 'some')->call('save')->assertHasErrors('scope')
        ->set('productSearch', 'Toy')->assertSee('+ Toy Car')->call('addProduct', $this->toy->id)->call('save')->assertHasNoErrors()->assertSee('1 product');
    $q = OrderQuestion::query()->sole();
    expect($q->choices)->toBe(['Red', 'Blue'])->and($q->product_ids)->toBe([$this->toy->id])->and($q->for_all)->toBeFalse();
    $page->call('create')->set('label', 'Second')->call('save');
    $page->call('move', $q->id, 1)->call('edit', $q->id)->assertSet('choices', "Red\nBlue")->call('delete');
    expect(OrderQuestion::query()->pluck('label')->all())->toBe(['Second']);
    $viewer = staff();
    $viewer->givePermissionTo(P::ManageSettings->value);
    $page = Livewire::actingAs($viewer)->test(Index::class);
    $viewer->revokePermissionTo(P::ManageSettings->value);
    $page->call('create')->assertForbidden();
});
