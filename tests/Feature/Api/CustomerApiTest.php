<?php

use App\Domain\Access\Role;
use App\Domain\Cart\Models\CartItem;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Customers\CustomerSecurity;
use App\Domain\Customers\Models\Customer;
use App\Domain\Fraud\RiskDecision;
use App\Domain\Fraud\RiskEngine;
use App\Domain\Fraud\RiskResult;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderSource;
use App\Domain\Payments\Models\Payment;
use App\Domain\Promotions\Models\Coupon;
use App\Domain\Shipping\Models\District;
use App\Livewire\Admin\Settings\Website;
use Database\Seeders\LocationSeeder;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use Livewire\Livewire;

/* | The REST API for a customer mobile app (/api/v1, D-071). */

beforeEach(function () {
    $this->seed(LocationSeeder::class);
    settings()->set('customer_api.enabled', true);
    $this->honey = Product::query()->create(['type' => 'simple', 'name' => 'Sundarban Honey', 'slug' => 'sundarban-honey', 'price' => 50000, 'compare_at_price' => 60000, 'cost_price' => 31000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $this->honey->forceFill(['stock' => 20])->save();
    $this->dhaka = (int) District::query()->where('name', 'Dhaka')->value('id');
});

/** One request like a phone sends it: nothing is remembered from the request before. */
function api(string $method, string $path, array $data = [], ?string $token = null, ?string $cart = null, array $headers = []): TestResponse
{
    app('auth')->forgetGuards();
    app()->forgetScopedInstances();
    foreach (Route::getRoutes()->getRoutes() as $route) {
        $route->flushController();
    }

    return test()->flushHeaders()->json($method, '/api/v1'.$path, $data, array_filter(['Authorization' => $token ? 'Bearer '.$token : null, 'X-Cart-Token' => $cart]) + $headers);
}

function apiSignIn(string $phone = '01712345678', ?string $cart = null): string
{
    RateLimiter::clear('otp-phone:'.$phone); // three codes in ten minutes; tests sign in more often
    $code = api('POST', '/auth/code', ['phone' => $phone])->assertOk()->json('demo_code');

    return api('POST', '/auth/code/verify', ['phone' => $phone, 'code' => $code, 'device' => 'Pixel 9'], cart: $cart)->assertOk()->json('token');
}

function apiCart(int $quantity = 2, ?string $token = null): string
{
    return api('POST', '/cart/items', ['product_id' => test()->honey->id, 'quantity' => $quantity], $token)->assertCreated()->json('cart.cart_token');
}

function apiOrder(string $cart, array $with = [], ?string $token = null, ?string $key = null): TestResponse
{
    return api('POST', '/checkout/orders', $with + ['name' => 'Rahim Uddin', 'phone' => '01712345678', 'address' => 'House 1, Road 1, Dhanmondi', 'district_id' => test()->dhaka, 'payment_method' => 'cod'],
        $token, $cart, ['Idempotency-Key' => $key ?? (string) Str::uuid()]);
}

function apiRisk(RiskDecision $decision): void
{
    $mock = Mockery::mock(RiskEngine::class);
    $mock->shouldReceive('assess')->andReturn(new RiskResult(80, $decision, [], []));
    app()->instance(RiskEngine::class, $mock);
}

// ---- The door -----------------------------------------------------------------

it('is closed until the owner opens it, and says so when the shop is closed', function () {
    settings()->set('customer_api.enabled', false);
    api('GET', '/shop')->assertNotFound();
    api('GET', '/products')->assertNotFound();

    Livewire::actingAs(staff(Role::Admin))->test(Website::class)->assertSet('customerApi', false)->set('customerApi', true)->assertSee('/api/v1')->call('save')->assertHasNoErrors();
    api('GET', '/shop')->assertOk()->assertJsonPath('currency', 'BDT')->assertJsonPath('sign_in.code', true)->assertJsonPath('open', true);

    $key = apiOrder(apiCart())->assertCreated()->json('order.key');
    $number = Order::query()->sole()->order_number;
    settings()->set('shop.open', false);
    api('GET', '/products')->assertStatus(503)->assertJsonPath('error', 'shop_closed');
    api('GET', '/shop')->assertOk()->assertJsonPath('open', false);
    api('GET', '/orders/'.$number, headers: ['X-Order-Key' => $key])->assertOk();
});

it('answers in JSON without cookies, also for errors', function () {
    $response = api('GET', '/products/nope')->assertNotFound()->assertHeader('Content-Type', 'application/json');
    expect($response->headers->getCookies())->toBe([]);
    $this->flushHeaders()->post('/api/v1/cart/items', [])->assertStatus(422)->assertJsonValidationErrors('product_id');
    api('GET', '/shop')->assertHeader('Cache-Control', 'no-store, private');
});

// ---- Catalogue ----------------------------------------------------------------

it('lists, searches, filters and sorts what is on sale, and hides the rest', function () {
    $toys = Category::query()->create(['name' => 'Toys', 'slug' => 'toys', 'is_active' => true]);
    $cars = Category::query()->create(['name' => 'Cars', 'slug' => 'cars', 'is_active' => true, 'parent_id' => $toys->id]);
    $car = Product::query()->create(['type' => 'simple', 'name' => 'Red Car', 'slug' => 'red-car', 'price' => 20000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $car->categories()->attach($cars);
    Product::query()->create(['type' => 'simple', 'name' => 'Draft', 'slug' => 'draft', 'price' => 100, 'status' => 'draft']);

    api('GET', '/products?sort=price_asc')->assertOk()->assertJsonPath('paging.total', 2)->assertJsonPath('products.0.slug', 'red-car')
        ->assertJsonPath('products.1.price', ['amount' => 50000, 'text' => '৳500'])->assertJsonPath('products.1.compare_at_price.amount', 60000);
    api('GET', '/products?q=honey')->assertJsonPath('paging.total', 1)->assertJsonPath('products.0.slug', 'sundarban-honey');
    api('GET', '/products?category=toys')->assertJsonPath('paging.total', 1)->assertJsonPath('products.0.slug', 'red-car');
    api('GET', '/products?offers=1')->assertJsonPath('paging.total', 1);
    api('GET', '/products?max=300')->assertJsonPath('paging.total', 1);
    api('GET', '/products?per_page=1&page=2')->assertJsonCount(1, 'products')->assertJsonPath('paging.pages', 2);
    api('GET', '/products?per_page=500')->assertStatus(422);
    api('GET', '/products?category=nope')->assertNotFound();
    api('GET', '/products/draft')->assertNotFound();
    api('GET', '/categories')->assertJsonPath('categories.0.slug', 'toys')->assertJsonPath('categories.0.children.0.slug', 'cars');
    api('GET', '/areas')->assertJsonFragment(['name' => 'Dhaka']);
    api('GET', '/areas?district_id='.$this->dhaka)->assertOk()->assertJsonStructure(['thanas' => [['id', 'name', 'name_bn']]]);
    api('GET', '/products/red-car/reviews')->assertOk()->assertJsonPath('paging.total', 0);
});

it('shows one product with its variations, never the cost price or the exact stock', function () {
    $shirt = Product::query()->create(['type' => 'variable', 'name' => 'Shirt', 'slug' => 'shirt', 'price' => 70000, 'status' => 'active', 'published_at' => now()->subDay()]);
    foreach (['M' => 5, 'L' => 0] as $title => $stock) {
        ProductVariant::query()->create(['product_id' => $shirt->id, 'title' => $title, 'price' => 70000, 'is_active' => true])->forceFill(['stock' => $stock])->save();
    }
    api('GET', '/products/shirt')->assertOk()->assertJsonPath('product.has_options', true)
        ->assertJsonPath('product.variants.0.in_stock', true)->assertJsonPath('product.variants.1.in_stock', false);

    $text = api('GET', '/products/sundarban-honey')->assertOk()->getContent();
    expect($text)->not->toContain('cost')->not->toContain('31000')->not->toContain('"stock"');

    api('POST', '/cart/items', ['product_id' => $shirt->id])->assertStatus(422)->assertJsonPath('error', 'cannot_add');
    api('POST', '/cart/items', ['product_id' => $shirt->id, 'variant_id' => $shirt->variants()->where('title', 'L')->value('id')])->assertStatus(422)->assertJsonPath('error', 'not_enough_stock');
    api('POST', '/cart/items', ['product_id' => $this->honey->id, 'variant_id' => $shirt->variants()->value('id')])->assertStatus(422);
});

// ---- Signing in ---------------------------------------------------------------

it('signs in with an SMS code and keeps only a hash of the token', function () {
    $code = api('POST', '/auth/code', ['phone' => '+8801712345678'])->assertOk()->json('demo_code');
    api('POST', '/auth/code/verify', ['phone' => '01712345678', 'code' => $code === '000000' ? '111111' : '000000'])->assertStatus(422)->assertJsonValidationErrors('code');
    $token = api('POST', '/auth/code/verify', ['phone' => '01712345678', 'code' => $code, 'device' => 'Pixel 9'])->assertOk()->assertJsonPath('customer.phone', '01712345678')->json('token');

    api('GET', '/me', token: $token)->assertOk()->assertJsonPath('customer.phone', '01712345678');
    $saved = PersonalAccessToken::query()->sole();
    expect($saved->name)->toBe('Pixel 9')->and($token)->not->toContain($saved->token)->and($saved->expires_at->isFuture())->toBeTrue();

    api('GET', '/me')->assertUnauthorized()->assertJsonPath('error', 'signed_out');
    api('GET', '/me', token: '1|wrong')->assertUnauthorized();
    api('GET', '/products', token: '1|wrong')->assertUnauthorized(); // the app learns it is signed out on any screen
    $this->travel(401)->days();
    api('GET', '/me', token: $token)->assertUnauthorized();
});

it('makes a password account after the number is confirmed, and signs in with it', function () {
    $new = ['name' => 'Mina', 'phone' => '01812345678', 'email' => 'Mina@Example.com', 'password' => 'secret-pass'];
    $code = api('POST', '/auth/register', $new)->assertOk()->json('demo_code');
    expect(Customer::query()->count())->toBe(0);
    api('POST', '/auth/register/verify', $new + ['code' => $code])->assertCreated()->assertJsonPath('customer.email', 'mina@example.com')->assertJsonPath('customer.has_password', true);
    api('POST', '/auth/register', $new)->assertStatus(422)->assertJsonValidationErrors('phone');

    api('POST', '/auth/password', ['login' => 'mina@example.com', 'password' => 'secret-pass'])->assertOk()->assertJsonStructure(['token']);
    for ($i = 0; $i < 8; $i++) {
        api('POST', '/auth/password', ['login' => '01812345678', 'password' => 'wrong'])->assertStatus(422);
    }
    api('POST', '/auth/password', ['login' => '+8801812345678', 'password' => 'secret-pass'])->assertStatus(429);
});

it('follows the owner\'s sign-in switches', function () {
    settings()->setMany('accounts', ['sms_code' => false, 'password' => false]);
    api('POST', '/auth/code', ['phone' => '01712345678'])->assertForbidden();
    api('POST', '/auth/password', ['login' => 'a', 'password' => 'b'])->assertForbidden();
    api('POST', '/auth/register', [])->assertForbidden();
});

it('signs a phone out when the account is signed out everywhere, and only that phone on sign-out', function () {
    $one = apiSignIn();
    $two = apiSignIn();
    api('POST', '/me/sign-out', token: $one)->assertOk();
    api('GET', '/me', token: $one)->assertUnauthorized();
    api('GET', '/me', token: $two)->assertOk();

    // Staff sign the customer out everywhere (also a new number or password on the website).
    app(CustomerSecurity::class)->signOutEverywhere(Customer::query()->sole());
    api('GET', '/me', token: $two)->assertUnauthorized();

    $three = apiSignIn();
    $four = apiSignIn();
    api('POST', '/me/sign-out-others', token: $three)->assertOk();
    api('GET', '/me', token: $three)->assertOk();
    api('GET', '/me', token: $four)->assertUnauthorized();
});

it('stays signed in on the phone when the customer signs in on the website', function () {
    $token = apiSignIn();
    app('auth')->forgetGuards();
    auth('customer')->login(Customer::query()->sole(), true);
    api('GET', '/me', token: $token)->assertOk();
});

it('changes the password only with proof, and a forgotten one by code', function () {
    $token = apiSignIn();
    $old = apiSignIn();
    api('PUT', '/me/password', ['password' => 'new-secret'], $token)->assertStatus(422)->assertJsonValidationErrors('code');
    $code = api('POST', '/me/code', token: $token)->assertOk()->json('demo_code');
    api('PUT', '/me/password', ['password' => 'new-secret', 'code' => $code], $token)->assertOk();
    api('GET', '/me', token: $token)->assertOk()->assertJsonPath('customer.has_password', true);
    api('GET', '/me', token: $old)->assertUnauthorized();
    api('PUT', '/me/password', ['password' => 'other-secret', 'current_password' => 'guess'], $token)->assertStatus(422)->assertJsonValidationErrors('current_password');

    app('cache')->flush(); // the code limits per number
    $code = api('POST', '/auth/forgot', ['phone' => '01712345678'])->assertOk()->json('demo_code');
    $fresh = api('POST', '/auth/reset', ['phone' => '01712345678', 'code' => $code, 'password' => 'third-secret'])->assertOk()->json('token');
    api('GET', '/me', token: $token)->assertUnauthorized();
    api('GET', '/me', token: $fresh)->assertOk();
    api('POST', '/auth/password', ['login' => '01712345678', 'password' => 'third-secret'])->assertOk();
});

it('edits the profile and closes the account', function () {
    $token = apiSignIn();
    api('PATCH', '/me', ['name' => 'Rahim'], $token)->assertOk()->assertJsonPath('customer.name', 'Rahim');
    api('PATCH', '/me', ['email' => 'r@example.com'], $token)->assertJsonPath('customer.name', 'Rahim')->assertJsonPath('customer.email', 'r@example.com');
    Customer::query()->create(['phone' => '01912345678', 'email' => 'taken@example.com'])->forceFill(['password' => 'secret-pass'])->save();
    api('PATCH', '/me', ['email' => 'taken@example.com'], $token)->assertStatus(422)->assertJsonValidationErrors('email');

    api('DELETE', '/me', token: $token)->assertStatus(422);
    $code = api('POST', '/me/code', token: $token)->json('demo_code');
    api('DELETE', '/me', ['code' => $code], $token)->assertOk();
    api('GET', '/me', token: $token)->assertUnauthorized();
    expect(Customer::query()->where('phone', '01712345678')->exists())->toBeFalse()->and(PersonalAccessToken::query()->count())->toBe(0);
});

it('never lets a staff member\'s or cookie sign-in through', function () {
    $this->actingAs(staff(Role::SuperAdmin))->getJson('/api/v1/me')->assertUnauthorized();
    $customer = Customer::query()->create(['phone' => '01712345678']);
    $this->actingAs($customer, 'customer')->getJson('/api/v1/me')->assertUnauthorized();
    $this->actingAs($customer, 'customer')->getJson('/api/v1/orders')->assertUnauthorized();
});

// ---- Cart ---------------------------------------------------------------------

it('keeps a cart by its token, priced by the server', function () {
    $response = api('POST', '/cart/items', ['product_id' => $this->honey->id, 'quantity' => 2, 'price' => 1])->assertCreated()->assertJsonPath('cart.subtotal.amount', 100000);
    $cart = $response->json('cart.cart_token');
    $item = $response->json('cart.items.0.id');
    api('GET', '/cart', cart: $cart)->assertJsonPath('cart.count', 2);
    api('GET', '/cart')->assertJsonPath('cart.count', 0)->assertJsonPath('cart.cart_token', null);

    api('PATCH', '/cart/items/'.$item, ['quantity' => 21], cart: $cart)->assertStatus(422)->assertJsonPath('available', 20);
    api('POST', '/cart/items', ['product_id' => $this->honey->id, 'quantity' => 19], cart: $cart)->assertStatus(422);
    api('PATCH', '/cart/items/'.$item, ['quantity' => 3], cart: $cart)->assertJsonPath('cart.total.amount', 150000);

    // Someone else's cart line.
    $other = apiCart(1);
    api('PATCH', '/cart/items/'.$item, ['quantity' => 1], cart: $other)->assertNotFound();
    api('DELETE', '/cart/items/'.$item, cart: $other)->assertNotFound();
    expect(CartItem::query()->find($item)->quantity)->toBe(3);

    $this->honey->update(['status' => 'draft']);
    api('GET', '/cart', cart: $cart)->assertJsonPath('cart.items.0.problem', 'unavailable')->assertJsonPath('cart.total.amount', 0);
    api('DELETE', '/cart/items/'.$item, cart: $cart)->assertJsonPath('cart.count', 0);
});

it('gives the cart to the customer who signs in', function () {
    $cart = apiCart();
    apiSignIn(cart: $cart);
    $this->assertDatabaseHas('carts', ['token' => $cart, 'customer_id' => Customer::query()->sole()->id]);
});

// ---- Checkout -----------------------------------------------------------------

it('quotes the total with delivery and coupon, and saves nothing', function () {
    Coupon::query()->create(['code' => 'SAVE10', 'type' => 'percent', 'value' => 1000, 'is_active' => true]);
    $cart = apiCart();
    api('POST', '/checkout/quote', cart: $cart)->assertOk()->assertJsonPath('quote.delivery_charge', null)->assertJsonPath('quote.can_order', true);
    $quote = api('POST', '/checkout/quote', ['district_id' => $this->dhaka, 'coupon' => 'save10'], cart: $cart)->assertOk()->assertJsonPath('quote.coupon.applied', true)->json('quote');
    expect($quote['discount']['amount'])->toBe(10000)->and($quote['delivery_charge']['amount'])->toBeGreaterThan(0)
        ->and($quote['total']['amount'])->toBe(90000 + $quote['delivery_charge']['amount'])->and(array_column($quote['payment_methods'], 'key'))->toContain('cod');

    api('POST', '/checkout/quote', ['coupon' => 'NOPE'], cart: $cart)->assertJsonPath('quote.coupon.applied', false)->assertJsonPath('quote.discount.amount', 0);
    for ($i = 0; $i < 15; $i++) {
        api('POST', '/checkout/quote', ['coupon' => 'GUESS'.$i], cart: $cart);
    }
    api('POST', '/checkout/quote', ['coupon' => 'SAVE10'], cart: $cart)->assertJsonPath('quote.coupon.applied', false);
    expect(Order::query()->count())->toBe(0);
});

it('places a cash on delivery order once, at the server\'s price, marked as from the app', function () {
    $cart = apiCart();
    $key = (string) Str::uuid();
    $first = apiOrder($cart, ['total' => 1, 'delivery_charge' => 0], key: $key)->assertCreated()
        ->assertJsonPath('order.subtotal.amount', 100000)->assertJsonPath('order.status', 'received')->assertJsonPath('order.payment.required', false);
    $order = Order::query()->sole();
    expect($order->source)->toBe('app')->and($order->tracking_context['consent'])->toBeFalse()->and($this->honey->fresh()->stock)->toBe(18)
        ->and($order->total)->toBe($first->json('order.total.amount'))->and($order->delivery_charge)->toBeGreaterThan(0)
        ->and(OrderSource::of($order)['label'])->toBe('Mobile app');

    // The answer was lost on the way and the app tries again.
    apiOrder($cart, key: $key)->assertOk()->assertJsonPath('order.order_number', $order->order_number);
    expect(Order::query()->count())->toBe(1);
    apiOrder($cart)->assertStatus(422)->assertJsonPath('error', 'cart_empty');
    $this->actingAs(staff(Role::Admin))->get(adminUrl('orders'))->assertOk()->assertSee('Mobile app');
});

it('checks what the app sends', function () {
    $cart = apiCart();
    api('POST', '/checkout/orders', cart: $cart)->assertStatus(422)->assertJsonPath('error', 'idempotency_key_needed');
    apiOrder($cart, ['name' => '', 'phone' => '123', 'address' => '', 'district_id' => 999999, 'payment_method' => 'gold'])
        ->assertStatus(422)->assertJsonValidationErrors(['name', 'phone', 'address', 'district_id', 'payment_method']);
    apiOrder($cart, ['phone' => ['x'], 'coupon' => ['y'], 'handover' => ['z']])->assertStatus(422);
    apiOrder($cart, ['handover' => 'pickup'])->assertStatus(422)->assertJsonValidationErrors('handover');
    apiOrder($cart, ['coupon' => 'NOPE'])->assertStatus(422)->assertJsonPath('error', 'coupon_refused');
    settings()->set('checkout.min_order_amount', 200000);
    apiOrder($cart)->assertStatus(422)->assertJsonPath('error', 'below_minimum');
    settings()->set('checkout.min_order_amount', 0);
    $this->honey->forceFill(['stock' => 1])->save();
    apiOrder($cart)->assertStatus(422)->assertJsonPath('error', 'order_refused');
    expect(Order::query()->count())->toBe(0);
});

it('stops too many orders from one number', function () {
    settings()->set('order_limits.per_phone_day', 1);
    apiOrder(apiCart())->assertCreated();
    apiOrder(apiCart())->assertStatus(429)->assertJsonPath('error', 'too_many_orders');
});

it('asks for an SMS code when the fraud check does, and accepts it for this cart only', function () {
    apiRisk(RiskDecision::Otp);
    $cart = apiCart();
    $code = apiOrder($cart)->assertStatus(409)->assertJsonPath('error', 'code_needed')->json('demo_code');
    apiOrder($cart)->assertStatus(409)->assertJsonMissingPath('demo_code'); // no second code: the first one stays good
    api('POST', '/checkout/verify', ['phone' => '01712345678', 'code' => $code === '000000' ? '111111' : '000000'], cart: $cart)->assertStatus(422)->assertJsonPath('error', 'wrong_code');
    api('POST', '/checkout/verify', ['phone' => '01712345678', 'code' => $code], cart: $cart)->assertOk();

    apiOrder(apiCart())->assertStatus(409); // another phone that only knows the number
    apiOrder($cart)->assertCreated();
    expect(Customer::query()->sole()->phone_verified_at)->not->toBeNull();
});

it('refuses cash on delivery when the fraud check does', function () {
    apiRisk(RiskDecision::FullPayment);
    $cart = apiCart();
    apiOrder($cart)->assertStatus(409)->assertJsonPath('error', 'pay_online')->assertJsonPath('payment_methods.0.key', 'mock');
    expect(Order::query()->count())->toBe(0);
    apiOrder($cart, ['payment_method' => 'mock'])->assertCreated()->assertJsonPath('order.payment.required', true);
});

// ---- Paying -------------------------------------------------------------------

it('pays online: only the gateway\'s own answer makes the order paid', function () {
    $order = apiOrder(apiCart(), ['payment_method' => 'mock'])->assertCreated()->assertJsonPath('order.status', 'waiting_for_payment')->json('order');
    $path = '/orders/'.$order['order_number'];
    $mine = ['X-Order-Key' => $order['key']];

    api('POST', $path.'/payments', ['method' => 'mock'])->assertNotFound();
    api('POST', $path.'/payments', ['method' => 'bkash'], headers: $mine)->assertStatus(422);
    $url = api('POST', $path.'/payments', ['method' => 'mock'], headers: $mine)->assertCreated()->assertJsonPath('payment.amount.amount', $order['total']['amount'])->json('payment.url');
    api('GET', $path, headers: $mine)->assertJsonPath('order.payment.status', 'unpaid');

    $this->flushHeaders()->get($url)->assertOk();
    $attempt = Payment::query()->sole()->attempt_id;
    $this->get($this->post('/pay/demo/'.$attempt, ['result' => 'pay'])->assertRedirect()->headers->get('Location'))->assertRedirect();
    api('GET', $path, headers: $mine)->assertJsonPath('order.payment.status', 'paid')->assertJsonPath('order.payment.due.amount', 0)->assertJsonPath('order.payment.methods', []);
    api('POST', $path.'/payments', ['method' => 'mock'], headers: $mine)->assertStatus(422);
});

it('takes a transaction id for money sent by hand, which staff still check', function () {
    settings()->setMany('payments', ['manual_enabled' => true, 'manual_accounts' => 'bKash 01700000000']);
    $order = apiOrder(apiCart(), ['payment_method' => 'manual'])->assertCreated()->json('order');
    $send = fn (array $in) => api('POST', '/orders/'.$order['order_number'].'/payments/manual', $in, headers: ['X-Order-Key' => $order['key']]);
    $send(['transaction_id' => 'x!', 'sender' => '1'])->assertStatus(422)->assertJsonValidationErrors(['transaction_id', 'sender']);
    $send(['transaction_id' => ['x'], 'sender' => ['y']])->assertStatus(422);
    $send(['transaction_id' => 'abc123xyz', 'sender' => '01712345678'])->assertOk()->assertJsonPath('order.payment.status', 'unpaid');
    expect(Payment::query()->sole()->status)->toBe('pending');
});

// ---- Orders and wishlist ------------------------------------------------------

it('shows orders to their own customer or with the key, to nobody else', function () {
    $token = apiSignIn();
    $cart = apiCart(token: $token);
    $number = apiOrder($cart, token: $token)->assertCreated()->json('order.order_number');
    $stranger = apiSignIn('01912345678');

    api('GET', '/orders', token: $token)->assertOk()->assertJsonPath('paging.total', 1)->assertJsonPath('orders.0.order_number', $number);
    api('GET', '/orders', token: $stranger)->assertJsonPath('paging.total', 0);
    api('GET', '/orders/'.$number, token: $token)->assertOk()->assertJsonPath('order.address.district', 'Dhaka');
    foreach (['', '/cancel', '/again', '/payments', '/payments/manual'] as $action) {
        $in = ['reason' => 'Other', 'method' => 'mock', 'transaction_id' => 'abc123xyz', 'sender' => '01712345678'];
        api($action === '' ? 'GET' : 'POST', '/orders/'.$number.$action, $in, $stranger)->assertNotFound();
        api($action === '' ? 'GET' : 'POST', '/orders/'.$number.$action, $in, headers: ['X-Order-Key' => 'wrong'])->assertNotFound();
    }

    // Staff notes and inside words stay inside.
    Order::query()->sole()->forceFill(['status' => OrderStatus::Fraud])->save();
    $text = api('GET', '/orders/'.$number, token: $token)->assertJsonPath('order.status', 'cancelled')->getContent();
    expect(strtolower($text))->not->toContain('fraud')->not->toContain('risk');
});

it('tracks a guest order by number and phone, with a code when the owner wants one', function () {
    $number = apiOrder(apiCart())->json('order.order_number');
    api('POST', '/orders/track', ['order_number' => strtolower($number), 'phone' => '01712345678'])->assertOk()->assertJsonStructure(['order' => ['key', 'items', 'history']]);
    api('POST', '/orders/track', ['order_number' => $number, 'phone' => '01912345678'])->assertNotFound();

    settings()->set('storefront.track_requires_otp', true);
    $code = api('POST', '/orders/track', ['order_number' => $number, 'phone' => '01712345678'])->assertStatus(409)->assertJsonMissingPath('order')->json('demo_code');
    api('POST', '/orders/track', ['order_number' => $number, 'phone' => '01712345678', 'code' => $code])->assertOk()->assertJsonPath('order.order_number', $number);

    settings()->set('storefront.track_requires_otp', false);
    for ($i = 0; $i < 5; $i++) {
        api('POST', '/orders/track', ['order_number' => $number, 'phone' => '01912345678']);
    }
    api('POST', '/orders/track', ['order_number' => $number, 'phone' => '01712345678'])->assertStatus(429);
});

it('cancels an order and puts its items in the cart again', function () {
    $order = apiOrder(apiCart())->json('order');
    $mine = ['X-Order-Key' => $order['key']];
    expect($order['cancel']['at_once'])->toBeTrue();
    api('POST', '/orders/'.$order['order_number'].'/cancel', ['reason' => 'nonsense'], headers: $mine)->assertStatus(422);
    api('POST', '/orders/'.$order['order_number'].'/cancel', ['reason' => $order['cancel']['reasons'][0]['key']], headers: $mine)->assertOk()->assertJsonPath('cancelled', true)->assertJsonPath('order.status', 'cancelled')->assertJsonPath('order.cancel', null);
    expect($this->honey->fresh()->stock)->toBe(20);

    api('POST', '/orders/'.$order['order_number'].'/again', headers: $mine)->assertOk()->assertJsonPath('cart.count', 2)->assertJsonPath('left_out', []);
});

it('keeps the wishlist of a signed-in customer', function () {
    api('GET', '/wishlist')->assertUnauthorized();
    $token = apiSignIn();
    api('PUT', '/wishlist/'.$this->honey->id, token: $token)->assertOk()->assertJsonPath('products.0.slug', 'sundarban-honey');
    api('PUT', '/wishlist/'.$this->honey->id, token: $token)->assertJsonCount(1, 'products');
    api('PUT', '/wishlist/999999', token: $token)->assertNotFound();
    api('DELETE', '/wishlist/'.$this->honey->id, token: $token)->assertJsonCount(0, 'products');
});
