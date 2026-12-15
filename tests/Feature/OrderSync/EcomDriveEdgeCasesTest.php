<?php

use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\OrderSync\Data\RemoteUpdate;
use App\Domain\OrderSync\Models\OrderSyncRecord;
use App\Domain\OrderSync\OrderSync;
use App\Domain\Shipping\Models\District;
use App\Domain\Tracking\Tracking;
use App\Livewire\Admin\Products\Form;
use App\Livewire\Admin\Settings\OrderManagement;
use Database\Seeders\LocationSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;

/*
| Edge cases around connecting, pausing and SKUs. The main flow is in EcomDriveConnectorTest.
*/

function edSettings(bool $enabled = true): void
{
    $s = settings();
    $s->set('order_sync.provider', 'ecomdrive');
    $s->set('ecomdrive.business_id', 'biz_1');
    $s->set('ecomdrive.api_key', 'ecds_'.str_repeat('ab', 32), secret: true);
    $s->set('ecomdrive.webhook_secret', 'ecdw_edge_case_secret_123', secret: true);
    $s->set('order_sync.enabled', $enabled);
}

it('fills in every missing SKU when the update runs, even on a big catalogue', function () {
    $now = now();
    foreach (range(1, 1205) as $i) {
        $rows[] = ['type' => 'simple', 'name' => "P{$i}", 'slug' => "p-{$i}", 'sku' => null, 'price' => 100, 'status' => 'active', 'created_at' => $now, 'updated_at' => $now];
    }
    foreach (array_chunk($rows, 400) as $chunk) {
        DB::table('products')->insert($chunk);
    }

    $migration = require database_path('migrations/2026_12_15_000100_create_order_sync_tables.php');
    (fn () => $this->fillMissingSkus('products', 'P'))->call($migration);

    expect(DB::table('products')->where(fn ($q) => $q->whereNull('sku')->orWhere('sku', ''))->count())->toBe(0)
        ->and(DB::table('products')->distinct()->count('sku'))->toBe(1205);
});

it('refuses a product SKU that a variation already uses, and the other way round', function () {
    $other = Product::query()->create(['type' => 'variable', 'name' => 'Shirt', 'slug' => 'shirt', 'price' => 1000, 'status' => 'active']);
    ProductVariant::query()->create(['product_id' => $other->id, 'title' => 'M', 'price' => 1000, 'sku' => 'SHIRT-M']);
    Product::query()->create(['type' => 'simple', 'name' => 'Cap', 'slug' => 'cap', 'sku' => 'CAP-1', 'price' => 500, 'status' => 'active']);

    Livewire::actingAs(staff(Role::Manager))->test(Form::class)
        ->set('name', 'Ghee')->set('price', '900')->set('stock', '5')->set('status', 'active')
        ->set('sku', 'SHIRT-M')->call('save')->assertHasErrors('sku')
        ->set('sku', 'GHEE-1')->call('save')->assertHasNoErrors();

    Livewire::actingAs(staff(Role::Manager))->test(Form::class)
        ->set('name', 'Polo')->set('type', 'variable')->set('status', 'active')
        ->set('variants', [['id' => null, 'title' => 'L', 'values' => [], 'sku' => 'CAP-1', 'price' => '900', 'compareAtPrice' => '', 'stock' => 3, 'isActive' => true]])
        ->call('save')->assertHasErrors('variants.0.sku');
});

it('ignores a signed webhook whose body is not readable', function () {
    edSettings();
    $body = 'not json';
    $ts = (string) (int) round(microtime(true) * 1000);
    $this->call('POST', '/webhooks/order-sync/ecomdrive', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_ECOMDRIVE_SIGNATURE' => hash_hmac('sha256', $ts.'.'.$body, 'ecdw_edge_case_secret_123'),
        'HTTP_X_ECOMDRIVE_TIMESTAMP' => $ts,
    ], $body)->assertOk()->assertJson(['result' => 'ignored']);
});

it('pauses from the settings page, keeping the keys', function () {
    edSettings();

    Livewire::actingAs(staff(Role::Admin))->test(OrderManagement::class)
        ->assertSet('enabled', true)
        ->set('enabled', false)->call('save')
        ->assertSee('Paused');

    expect(app(OrderSync::class)->enabled())->toBeFalse()
        ->and(settings('ecomdrive.api_key'))->not->toBeNull();
});

it('never puts the saved key or secret into the page', function () {
    edSettings();

    $this->actingAs(staff(Role::Admin))->get(adminUrl('settings/order-management'))
        ->assertOk()
        ->assertDontSee(str_repeat('ab', 32))
        ->assertDontSee('ecdw_edge_case_secret_123')
        ->assertSee('/webhooks/order-sync/ecomdrive');
});

it('does not send anything before the connection works', function () {
    // Keys saved but switched off: no order is queued.
    edSettings(enabled: false);
    expect(app(OrderSync::class)->active())->toBeFalse()
        ->and(app(OrderSync::class)->queueExisting())->toBe(0)
        ->and(OrderSyncRecord::query()->count())->toBe(0);
});

it('offers the demo system only outside a live shop', function () {
    config(['hellosquare.mode' => 'production']);
    app()->detectEnvironment(fn () => 'production');

    Livewire::actingAs(staff(Role::Admin))->test(OrderManagement::class)
        ->set('provider', 'mock')->call('save')->assertHasErrors('provider');
});

it('keeps a status update that cannot be applied visible to staff instead of failing silently', function () {
    $this->seed(LocationSeeder::class);
    $product = Product::query()->create(['type' => 'simple', 'name' => 'Honey', 'slug' => 'honey', 'price' => 50000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $product->forceFill(['stock' => 5])->save();
    $order = app(PlaceOrder::class)->handle(new OrderRequest(
        checkoutToken: (string) Str::uuid(), items: [['product_id' => $product->id, 'variant_id' => null, 'quantity' => 1]],
        name: 'A', phone: '01712345678', address: 'House 1', districtId: District::query()->value('id'), thanaId: null,
    ));
    edSettings();
    $record = OrderSyncRecord::for(OrderSyncRecord::ORDER, $order->id);
    $record->forceFill(['provider' => 'ecomdrive', 'status' => 'sent'])->save();

    // Scheduled needs a follow-up date, so the transition is refused.
    $result = app(OrderSync::class)->apply(new RemoteUpdate(
        deliveryId: 'x', sequence: 1, externalOrderId: $order->id, remoteId: null, approvedId: null, approvedInvoice: null,
        remoteStatus: 'X', remoteStatusLabel: 'X', status: OrderStatus::Scheduled,
    ));

    expect($result)->toBe('failed')
        ->and($record->fresh()->last_error)->toContain('Status not applied');
});

it('keeps ad catalogue ids unchanged when a SKU was made automatically', function () {
    expect(Tracking::itemId(5, 9, 'V-ABCD234'))->toBe('P5-V9')
        ->and(Tracking::itemId(5, null, 'HNY-1'))->toBe('HNY-1');
});
