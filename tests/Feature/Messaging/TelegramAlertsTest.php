<?php

use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Messaging\Jobs\SendTelegramAlert;
use App\Domain\Messaging\Telegram\TelegramBot;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\OrderStatusService;
use App\Domain\Settings\SettingsRepository;
use App\Domain\Shipping\Models\District;
use App\Livewire\Admin\Settings\Telegram;
use Database\Seeders\LocationSeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;

const TG_TOKEN = '123456789:AAHdqTcvCH1vGWJxfSeofSAs0K5PALDsawQ';

beforeEach(function () {
    $this->seed(LocationSeeder::class);
    $p = Product::query()->create(['type' => 'simple', 'name' => 'Mustard <Oil>', 'slug' => 'oil', 'price' => 50000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $p->forceFill(['stock' => 20])->save();
    $this->place = fn () => app(PlaceOrder::class)->handle(new OrderRequest(
        checkoutToken: (string) Str::uuid(), items: [['product_id' => $p->id, 'variant_id' => null, 'quantity' => 2]],
        name: 'Ayesha & Co', phone: '01712345675', address: 'House 1', districtId: District::query()->where('name', 'Dhaka')->value('id'), thanaId: null,
    ));
    $this->enable = function () {
        $s = app(SettingsRepository::class);
        $s->set('telegram.bot_token', TG_TOKEN, secret: true);
        $s->setMany('telegram', ['enabled' => true, 'chat_id' => '-1001234567890']);
    };
});

it('builds an escaped order message', function () {
    $order = ($this->place)();
    $text = SendTelegramAlert::message($order->load('items'), 'order_placed');

    expect($text)->toContain('New order')->toContain($order->order_number)
        ->toContain('Ayesha &amp; Co')->toContain('Mustard &lt;Oil&gt;')->toContain('2 ×')
        ->not->toContain('<Oil>')->toContain('Open order');
});

it('posts to the group when an order is placed, once', function () {
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => []])]);
    ($this->enable)();

    $order = ($this->place)();
    (new SendTelegramAlert($order->id, 'order_placed'))->handle(app(TelegramBot::class));

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $r) => str_contains($r->url(), '/bot'.TG_TOKEN.'/sendMessage')
        && $r['chat_id'] === '-1001234567890' && str_contains($r['text'], $order->order_number) && $r['parse_mode'] === 'HTML');
});

it('sends nothing while switched off or for unticked events', function () {
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
    ($this->place)();
    Http::assertNothingSent();

    ($this->enable)();
    settings()->set('telegram.events', ['order_placed']);
    $order = ($this->place)();
    app(OrderStatusService::class)->transition($order, OrderStatus::Cancelled);
    Http::assertSentCount(1);
});

it('alerts on cancellations when ticked', function () {
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
    ($this->enable)();
    $order = ($this->place)();
    app(OrderStatusService::class)->transition($order, OrderStatus::Cancelled);

    Http::assertSent(fn (Request $r) => str_contains((string) $r['text'], 'Order cancelled'));
});

it('lets the team find their group and send a test', function () {
    Http::fake([
        'api.telegram.org/*/getUpdates*' => Http::response(['ok' => true, 'result' => [
            ['message' => ['chat' => ['id' => -100555, 'title' => 'Shop team', 'type' => 'supergroup']]],
        ]]),
        'api.telegram.org/*/sendMessage' => Http::response(['ok' => true]),
    ]);

    Livewire::actingAs(staff(Role::SuperAdmin))->test(Telegram::class)
        ->set('token', TG_TOKEN)->call('findChats')
        ->assertSet('chats', ['-100555' => 'Shop team'])
        ->set('chatId', '-100555')->call('sendTest')->assertSet('resultOk', true)
        ->set('enabled', true)->call('save')->assertHasNoErrors()->assertSet('token', '');

    $s = app(SettingsRepository::class);
    expect($s->get('telegram.bot_token'))->toBe(TG_TOKEN)
        ->and($s->get('telegram.chat_id'))->toBe('-100555')
        ->and((bool) $s->get('telegram.enabled'))->toBeTrue();
});

it('rejects a bad token and requires a group when switched on', function () {
    Livewire::actingAs(staff(Role::SuperAdmin))->test(Telegram::class)
        ->set('token', 'nope')->set('enabled', true)->call('save')
        ->assertHasErrors(['token', 'chatId']);
});

it('keeps the page from staff without the permission', function () {
    $this->actingAs(staff(Role::Support))->get(admin_path('settings/telegram'))->assertForbidden();
    $this->actingAs(staff(Role::SuperAdmin))->get(admin_path('settings/telegram'))->assertOk()->assertSee('BotFather');
});
