<?php

use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderSource;
use App\Domain\Shipping\Models\District;
use App\Livewire\Admin\Settings\Website;
use Database\Seeders\LocationSeeder;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(LocationSeeder::class);
    $this->product = Product::query()->create(['type' => 'simple', 'name' => 'Sundarban Honey', 'slug' => 'sundarban-honey', 'sku' => 'HNY-1', 'price' => 50000, 'short_description' => '<p>Pure honey</p>', 'status' => 'active', 'published_at' => now()->subDay()]);
    $this->product->forceFill(['stock' => 20])->save();
    $this->dhakaId = District::query()->where('name', 'Dhaka')->value('id');
});

function agentOrder(array $extra = [], array $headers = []): TestResponse
{
    return test()->withHeaders($headers)->postJson('/agent/v1/orders', array_replace_recursive([
        'items' => [['product' => 'sundarban-honey', 'quantity' => 2]],
        'customer' => ['name' => 'Rahim Uddin', 'phone' => '01712345678', 'address' => 'House 1, Road 1, Dhanmondi', 'district_id' => test()->dhakaId],
        'customer_confirmed' => true,
        'agent' => ['name' => 'Claude'],
    ], $extra));
}

it('lets an agent search the catalogue and read one product with server prices', function () {
    Product::query()->create(['type' => 'simple', 'name' => 'Hidden', 'slug' => 'hidden', 'price' => 100, 'status' => 'draft']);

    $this->getJson('/agent/v1/products?q=honey')->assertOk()
        ->assertJsonPath('products.0.product', 'sundarban-honey')
        ->assertJsonPath('products.0.price', 500)
        ->assertJsonPath('products.0.currency', 'BDT')
        ->assertJsonPath('products.0.in_stock', true);
    $this->getJson('/agent/v1/products')->assertOk()->assertJsonMissing(['product' => 'hidden']);
    $this->getJson('/agent/v1/products/sundarban-honey')->assertOk()->assertJsonPath('summary', 'Pure honey');
    $this->getJson('/agent/v1/products/hidden')->assertNotFound();
    $this->getJson('/agent/v1')->assertOk()->assertJsonPath('currency', 'BDT');
    $this->getJson('/agent/v1/areas')->assertOk()->assertJsonFragment(['name' => 'Dhaka']);
});

it('gives a quote with the delivery charge and saves nothing', function () {
    $this->postJson('/agent/v1/quote', ['items' => [['product' => 'sundarban-honey', 'quantity' => 2]], 'district_id' => $this->dhakaId])
        ->assertOk()->assertJsonPath('subtotal', 1000)->assertJsonStructure(['delivery_charge', 'total', 'items']);

    $this->postJson('/agent/v1/quote', ['items' => [['product' => 'nope']]])->assertStatus(422);
    expect(Order::query()->count())->toBe(0);
});

it('places a cash on delivery order marked as from an AI agent, priced by the server', function () {
    $response = agentOrder(['items' => [['product' => 'sundarban-honey', 'quantity' => 2, 'price' => 1]], 'total' => 1])->assertCreated()
        ->assertJsonPath('status', 'placed')->assertJsonPath('subtotal', 1000);

    $order = Order::query()->sole();
    expect($response->json('order_number'))->toBe($order->order_number)
        ->and($order->source)->toBe('agent')
        ->and($order->payment_method)->toBe('cod')
        ->and((int) $order->subtotal)->toBe(100000)
        ->and($order->tracking_context['agent'])->toBe(['name' => 'Claude', 'via' => 'api']);

    $source = OrderSource::of($order);
    expect($source['key'])->toBe('agent')->and($source['label'])->toBe('AI agent · Claude');

    $this->actingAs(staff(Role::Admin))->get(adminUrl('orders'))->assertOk()->assertSee('AI agent · Claude');
});

it('never orders twice for the same idempotency key', function () {
    $first = agentOrder([], ['Idempotency-Key' => 'gift-42'])->assertCreated();
    $again = agentOrder([], ['Idempotency-Key' => 'gift-42'])->assertOk()->assertJsonPath('repeated', true);

    expect($again->json('order_number'))->toBe($first->json('order_number'))->and(Order::query()->count())->toBe(1);
});

it('refuses an order the person did not approve, a bad phone, an unknown district and a missing option', function () {
    agentOrder(['customer_confirmed' => false])->assertStatus(422)->assertJsonPath('error', 'invalid_order');
    agentOrder(['customer' => ['phone' => '12345']])->assertStatus(422);
    agentOrder(['customer' => ['district_id' => 999999]])->assertStatus(422);

    $shirt = Product::query()->create(['type' => 'variable', 'name' => 'Shirt', 'slug' => 'shirt', 'price' => 80000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $variant = ProductVariant::query()->create(['product_id' => $shirt->id, 'title' => 'Large', 'sku' => 'SH-L', 'price' => 80000, 'is_active' => true]);
    $variant->forceFill(['stock' => 3])->save();
    agentOrder(['items' => [['product' => 'shirt']]])->assertStatus(422)->assertJsonPath('error', 'invalid_items');

    expect(Order::query()->count())->toBe(0);
});

it('sends the person to the website for a pre-order, which needs an advance payment', function () {
    $this->product->update(['preorder_mode' => 'preorder', 'preorder_advance_percent' => 50]);

    expect($this->getJson('/agent/v1/products/sundarban-honey')->assertOk()->json('preorder'))->toContain('50% is paid in advance');
    $quote = $this->postJson('/agent/v1/quote', ['items' => [['product' => 'sundarban-honey']], 'district_id' => $this->dhakaId])->assertOk();
    expect($quote->json('payment'))->toContain('50% of the total is paid in advance')->not->toContain('Cash on delivery');
    agentOrder()->assertStatus(409)->assertJsonPath('error', 'payment_required');
    expect(Order::query()->count())->toBe(0);
});

it('does not order more than the stock', function () {
    agentOrder(['items' => [['product' => 'sundarban-honey', 'quantity' => 21]]])->assertStatus(422);
    expect(Order::query()->count())->toBe(0);
});

it('asks for the SMS code when the fraud check wants the phone verified, then places the order', function () {
    settings()->set('fraud.bands', [['min' => 0, 'action' => 'otp']]);

    $pending = agentOrder([], ['Idempotency-Key' => 'k1'])->assertStatus(202)->assertJsonPath('status', 'verification_required');
    expect(Order::query()->count())->toBe(0);

    $this->postJson('/agent/v1/orders/verify', ['phone' => '01712345678', 'code' => '000000'])->assertStatus(422);
    $this->postJson('/agent/v1/orders/verify', ['phone' => '01712345678', 'code' => $pending->json('demo_code')])->assertOk();
    agentOrder([], ['Idempotency-Key' => 'k1'])->assertCreated();
});

it('speaks MCP: lists tools and places an order through place_order', function () {
    $this->postJson('/agent/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => ['protocolVersion' => '2025-06-18']])
        ->assertOk()->assertJsonPath('result.protocolVersion', '2025-06-18');
    $this->postJson('/agent/mcp', ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'])->assertStatus(202);

    $tools = $this->postJson('/agent/mcp', ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list'])->assertOk()->json('result.tools');
    expect(array_column($tools, 'name'))->toContain('search_products', 'get_quote', 'place_order');

    $call = $this->postJson('/agent/mcp', ['jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/call', 'params' => ['name' => 'place_order', 'arguments' => [
        'items' => [['product' => 'sundarban-honey']],
        'customer' => ['name' => 'Karim', 'phone' => '01812345678', 'address' => 'Road 5, Mirpur', 'district_id' => $this->dhakaId],
        'customer_confirmed' => true, 'agent' => ['name' => 'ChatGPT'], 'idempotency_key' => 'abc',
    ]]])->assertOk()->assertJsonPath('result.isError', false);

    expect(Order::query()->sole()->tracking_context['agent'])->toBe(['name' => 'ChatGPT', 'via' => 'mcp']);
    $this->postJson('/agent/mcp', ['jsonrpc' => '2.0', 'id' => 4, 'method' => 'tools/call', 'params' => ['name' => 'nope']])->assertJsonPath('error.code', -32602);
});

it('describes the API for programs', function () {
    $doc = $this->getJson('/agent/v1/openapi.json')->assertOk()->json();
    expect($doc['openapi'])->toBe('3.1.0')->and($doc['paths'])->toHaveKeys(['/agent/v1/products', '/agent/v1/orders', '/agent/v1/quote']);
});

it('closes the agent door when the owner switches it off', function () {
    settings()->set('agents.orders_enabled', false);
    agentOrder()->assertStatus(403);
    $this->getJson('/agent/v1/products')->assertOk();

    settings()->set('agents.enabled', false);
    $this->getJson('/agent/v1/products')->assertNotFound();
    $this->postJson('/agent/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertNotFound();
    expect(Order::query()->count())->toBe(0);
});

it('writes robots.txt for AI: assistants welcome, training crawlers follow the owner switch', function () {
    config(['hellosquare.mode' => 'production']);

    $this->get('/robots.txt')->assertOk()->assertSee('ai-train=yes')->assertDontSee('GPTBot')->assertSee('Disallow: /checkout');

    settings()->set('seo.allow_ai_training', false);
    $body = $this->get('/robots.txt')->assertOk()->getContent();
    expect($body)->toContain('ai-train=no')->toContain("User-agent: GPTBot\nUser-agent: ClaudeBot")
        ->not->toContain('OAI-SearchBot')->not->toContain('Claude-SearchBot');
});

it('serves llms.txt and a Markdown copy of a product, and hides both from search-hidden shops', function () {
    $this->get('/llms.txt')->assertNotFound(); // demo mode

    config(['hellosquare.mode' => 'production']);
    $this->get('/llms.txt')->assertOk()->assertHeader('Content-Type', 'text/markdown; charset=UTF-8')
        ->assertSee('# ', false)->assertSee('sundarban-honey.md')->assertSee('/agent/v1/openapi.json')->assertSee('500 BDT');

    $this->get('/products/sundarban-honey.md')->assertOk()
        ->assertSee('# Sundarban Honey', false)->assertSee('Price: 500 BDT')->assertSee('in stock')->assertSee('Pure honey');
    $this->get('/products/nope.md')->assertNotFound();
    $this->get('/products/sundarban-honey')->assertOk()->assertSee('text/markdown', false)->assertSee('BreadcrumbList', false)->assertSee('NewCondition', false);
});

it('lets permitted staff change the AI switches', function () {
    Livewire::actingAs(staff(Role::Admin))->test(Website::class)
        ->set('agentOrders', false)->set('allowAiTraining', false)->set('force', true)
        ->call('save')->assertHasNoErrors();

    expect(settings('agents.orders_enabled'))->toBeFalse()->and(settings('seo.allow_ai_training'))->toBeFalse()->and(settings('agents.enabled'))->toBeTrue();
});
