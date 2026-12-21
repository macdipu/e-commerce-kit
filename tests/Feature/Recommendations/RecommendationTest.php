<?php

use Anthropic\Client;
use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Recommendations\Ai\AnthropicProvider;
use App\Domain\Recommendations\Ai\LlmProvider;
use App\Domain\Recommendations\Ai\ProviderManager;
use App\Domain\Recommendations\RelatedProducts;
use App\Domain\Recommendations\ShoppingAssistant;
use App\Domain\Shipping\Models\District;
use App\Livewire\Admin\Settings\Ai;
use App\Livewire\Storefront\ShoppingAssistant as AssistantWidget;
use Database\Seeders\LocationSeeder;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

beforeEach(function () {
    $this->seed(LocationSeeder::class);
    $this->honey = Product::query()->create(['type' => 'simple', 'name' => 'Sundarbans Honey', 'slug' => 'honey', 'short_description' => 'Raw honey for breakfast and tea', 'price' => 50000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $this->ghee = Product::query()->create(['type' => 'simple', 'name' => 'Cow Ghee', 'slug' => 'ghee', 'short_description' => 'Pure ghee for cooking', 'price' => 90000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $this->dates = Product::query()->create(['type' => 'simple', 'name' => 'Medjool Dates', 'slug' => 'dates', 'short_description' => 'Soft dates, healthy breakfast snack', 'price' => 95000, 'status' => 'active', 'published_at' => now()->subDay()]);
    foreach ([$this->honey, $this->ghee, $this->dates] as $p) {
        $p->forceFill(['stock' => 10])->save();
    }
});

/** A Claude API stand-in for the SDK (no network). Records the requests it gets. */
class FakeClaudeTransport implements ClientInterface
{
    /** @var list<array<string, mixed>> */
    public array $requests = [];

    public function __construct(private array $reply, private string $stopReason = 'end_turn') {}

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->requests[] = json_decode((string) $request->getBody(), true);

        return new Response(200, ['Content-Type' => 'application/json'], json_encode([
            'id' => 'msg_test', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-5',
            'content' => [['type' => 'text', 'text' => json_encode($this->reply)]],
            'stop_reason' => $this->stopReason, 'stop_sequence' => null,
            'usage' => ['input_tokens' => 500, 'output_tokens' => 80],
        ]));
    }
}

function useClaude(FakeClaudeTransport $transport): void
{
    $client = new Client(apiKey: 'test-key', requestOptions: ['transporter' => $transport, 'maxRetries' => 0]);
    app()->instance(ProviderManager::class, new class($client) extends ProviderManager
    {
        public function __construct(private Client $client) {}

        public function provider(): ?LlmProvider
        {
            return new AnthropicProvider('test-key', AnthropicProvider::DEFAULT_MODEL, $this->client);
        }
    });
}

it('builds related products from real orders, then the same category', function () {
    $cat = Category::query()->create(['name' => 'Sweet', 'slug' => 'sweet', 'is_active' => true]);
    $this->honey->categories()->attach($cat);
    $this->dates->categories()->attach($cat);

    app(PlaceOrder::class)->handle(new OrderRequest(
        checkoutToken: (string) Str::uuid(),
        items: [['product_id' => $this->honey->id, 'variant_id' => null, 'quantity' => 1], ['product_id' => $this->ghee->id, 'variant_id' => null, 'quantity' => 1]],
        name: 'Buyer', phone: '01712345678', address: 'House 1, Road 1',
        districtId: District::query()->where('name', 'Dhaka')->value('id'), thanaId: null,
    ));

    $ids = app(RelatedProducts::class)->for($this->honey)->pluck('id')->all();
    expect($ids)->toBe([$this->ghee->id, $this->dates->id]); // bought together first, then same category
});

it('hides the assistant when no AI provider is set up', function () {
    expect(app(ShoppingAssistant::class)->enabled())->toBeFalse();
    $this->get('/')->assertOk()->assertDontSee('assistant-heading', false);
});

it('asks Claude through the SDK with structured output and only candidate products', function () {
    $transport = new FakeClaudeTransport(['message' => 'Try these for breakfast.', 'products' => [
        ['id' => $this->honey->id, 'reason' => 'Sweet and healthy.'],
        ['id' => 999999, 'reason' => 'Invented product'],          // not offered → dropped
        ['id' => $this->honey->id, 'reason' => 'Duplicate'],        // duplicate → dropped
        ['id' => $this->dates->id, 'reason' => '<b>Soft</b> dates'], // tags stripped
    ]]);
    useClaude($transport);

    $result = app(ShoppingAssistant::class)->ask('healthy breakfast');

    expect($result['ai'])->toBeTrue()
        ->and($result['products']->pluck('id')->all())->toBe([$this->honey->id, $this->dates->id])
        ->and($result['reasons'][$this->dates->id])->toBe('Soft dates')
        ->and($result['message'])->toBe('Try these for breakfast.');

    $sent = $transport->requests[0];
    expect($sent['model'])->toBe('claude-opus-5-5')
        ->and($sent['output_config']['format']['type'])->toBe('json_schema')
        ->and($sent['output_config']['effort'])->toBe('low')
        ->and($sent['messages'][0]['content'])->toContain('id '.$this->honey->id.': Sundarbans Honey')
        // No prices sent. Product ids are taken out first: in a long test run an id can itself contain "500".
        ->and(preg_replace('/\bid \d+:/', '', $sent['messages'][0]['content']))->not->toContain('500');

    // Same question again: answered from cache, no second API call.
    app(ShoppingAssistant::class)->ask('Healthy  breakfast');
    expect($transport->requests)->toHaveCount(1)->and(app(ShoppingAssistant::class)->callsThisMonth())->toBe(1);
});

it('falls back to plain search results when Claude declines', function () {
    $transport = new FakeClaudeTransport(['message' => '', 'products' => []], 'refusal');
    useClaude($transport);

    $result = app(ShoppingAssistant::class)->ask('honey');

    expect($result['ai'])->toBeFalse()->and($result['products']->pluck('id'))->toContain($this->honey->id);
});

it('stops calling the AI after the monthly limit', function () {
    settings()->set('ai.monthly_limit', 1);
    $transport = new FakeClaudeTransport(['message' => 'ok', 'products' => [['id' => $this->honey->id, 'reason' => 'x']]]);
    useClaude($transport);

    app(ShoppingAssistant::class)->ask('honey please');
    $second = app(ShoppingAssistant::class)->ask('something for cooking');

    expect($transport->requests)->toHaveCount(1)->and($second['ai'])->toBeFalse();
});

it('works with an OpenAI-compatible provider and ignores invented ids', function () {
    settings()->set('ai.provider', 'openai_compatible');
    settings()->set('ai.api_key', 'sk-test', secret: true);
    settings()->set('ai.model', 'some-model');
    settings()->set('ai.base_url', 'https://llm.example.com/v1');
    Http::fake(['llm.example.com/*' => Http::response(['choices' => [['message' => ['content' => json_encode([
        'message' => 'Ghee is great for cooking.',
        'products' => [['id' => $this->ghee->id, 'reason' => 'For cooking'], ['id' => 424242, 'reason' => 'fake']],
    ])]]]])]);

    $result = app(ShoppingAssistant::class)->ask('cooking fat');

    expect($result['products']->pluck('id')->all())->toBe([$this->ghee->id]);
    Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Bearer sk-test') && $r['response_format']['type'] === 'json_object');
});

it('runs the demo assistant only in demo mode', function () {
    settings()->set('ai.provider', 'mock');

    Livewire::test(AssistantWidget::class)->set('question', 'honey for tea')->call('ask')
        ->assertSet('asked', true)->assertSee('Sundarbans Honey')->assertSee('Demo assistant');

    config(['hellosquare.mode' => 'production']);
    expect(app(ShoppingAssistant::class)->enabled())->toBeFalse();
});

it('rate limits shoppers', function () {
    settings()->set('ai.provider', 'mock');
    $c = Livewire::test(AssistantWidget::class);
    foreach (range(1, 8) as $i) {
        $c->set('question', 'question number '.$i)->call('ask')->assertHasNoErrors();
    }
    $c->set('question', 'one more question')->call('ask')->assertHasErrors('question');
});

it('stores the API key encrypted and never shows it', function () {
    Livewire::actingAs(staff(Role::Admin))->test(Ai::class)
        ->set('provider', 'anthropic')->set('apiKey', 'sk-ant-secret-value')->call('save')
        ->assertHasNoErrors()->assertSet('apiKey', '')->assertDontSee('sk-ant-secret-value');

    expect(settings('ai.api_key'))->toBe('sk-ant-secret-value')
        ->and(DB::table('settings')->where('group', 'ai')->where('key', 'api_key')->value('value'))->toBeString()->not->toContain('sk-ant-secret-value');

    Livewire::actingAs(staff(Role::Sales))->test(Ai::class)->assertForbidden();
});
