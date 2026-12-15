<?php

use App\Domain\Access\Models\AuditLog;
use App\Domain\Access\Permission;
use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Shipping\Models\District;
use App\Livewire\Admin\Orders\Index;
use App\Models\User;
use Database\Seeders\LocationSeeder;
use Illuminate\Support\Str;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(LocationSeeder::class);
    $this->product = Product::query()->create(['type' => 'simple', 'name' => 'Honey', 'slug' => 'honey', 'price' => 60000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $this->product->forceFill(['stock' => 50])->save();
});

if (! function_exists('downloadedCsv')) {
    function downloadedCsv(Testable $component): string
    {
        return (string) base64_decode((string) data_get($component->effects, 'download.content'));
    }
}

if (! function_exists('staffWith')) {
    /** Staff with exactly these permissions (no built-in role). */
    function staffWith(Permission ...$permissions): User
    {
        $user = staff();
        $user->givePermissionTo(array_map(fn ($p) => $p->value, $permissions));

        return $user;
    }
}

function listOrder(Product $product, int $qty = 1, string $phone = '01712345678', array $extra = []): Order
{
    $order = app(PlaceOrder::class)->handle(new OrderRequest(
        checkoutToken: (string) Str::uuid(),
        items: [['product_id' => $product->id, 'variant_id' => null, 'quantity' => $qty]],
        name: 'List Customer', phone: $phone, address: 'House 1, Road 2',
        districtId: District::query()->where('name', 'Dhaka')->value('id'), thanaId: null,
    ));
    if ($extra) {
        $order->forceFill($extra)->save();
    }

    return $order->fresh();
}

it('shows status tabs with counts and filters by status and high fraud risk from the address bar', function () {
    $calm = listOrder($this->product);
    $risky = listOrder($this->product, extra: ['risk_score' => 95]);
    $done = listOrder($this->product, extra: ['status' => 'delivered', 'risk_score' => 95]);

    Livewire::actingAs(staff(Role::Sales))->test(Index::class)
        ->assertSee('All orders')->assertSee('Pending')->assertSee('Incomplete')->assertDontSee('Incomplete checkouts')
        // Order: Pending, Incomplete, On hold, Confirmed, Ready to ship, Shipped, Delivered, Cancelled, Failed delivery, Returned (last).
        ->assertSeeInOrder(['>Pending <', '>Incomplete <', '>On hold <', '>Confirmed <', '>Ready to ship <', '>Shipped <', '>Delivered <', '>Cancelled <', '>Failed delivery <', '>Returned <'], false)
        // Processing is retired: no tab unless an old order still has it.
        ->assertDontSee('>Processing <', false);

    // ?risk=high: open orders at or above the risky score only (delivered ones are done).
    Livewire::actingAs(staff(Role::Sales))->withQueryParams(['risk' => 'high'])->test(Index::class)
        ->assertSee($risky->order_number)->assertDontSee($calm->order_number)->assertDontSee($done->order_number);

    Livewire::actingAs(staff(Role::Sales))->withQueryParams(['status' => 'delivered'])->test(Index::class)
        ->assertSee($done->order_number)->assertDontSee($calm->order_number);
});

it('filters by date range and sorts by order total', function () {
    $old = listOrder($this->product, extra: ['placed_at' => now()->subDays(10)]);
    $small = listOrder($this->product, 1);
    $big = listOrder($this->product, 5);

    Livewire::actingAs(staff(Role::Sales))->test(Index::class)
        ->set('range', 'today')->assertSee($small->order_number)->assertDontSee($old->order_number)
        ->set('range', '30d')->assertSee($old->order_number)
        ->set('range', 'custom')->set('from', now()->subDays(11)->toDateString())->set('to', now()->subDays(9)->toDateString())
        ->assertSee($old->order_number)->assertDontSee($small->order_number)
        ->set('from', 'not-a-date')->set('to', '')->assertSee($small->order_number);

    $html = Livewire::actingAs(staff(Role::Sales))->test(Index::class)->set('sort', 'total_high')->html();
    expect(strpos($html, $big->order_number))->toBeLessThan(strpos($html, $small->order_number));

    $html = Livewire::actingAs(staff(Role::Sales))->test(Index::class)->set('sort', 'total_low')->html();
    expect(strpos($html, $small->order_number))->toBeLessThan(strpos($html, $big->order_number));
});

it('moves an order to its next step from the list through the status workflow', function () {
    $order = listOrder($this->product);

    Livewire::actingAs(staff(Role::Sales))->test(Index::class)
        ->assertSee('Confirm order')
        ->call('quickAction', $order->id, 'confirmed')->assertDispatched('hs-toast');

    expect($order->fresh()->status)->toBe(OrderStatus::Confirmed)
        ->and($order->history()->where('to_status', 'confirmed')->exists())->toBeTrue();
});

it('refuses a list move the row does not offer', function () {
    $order = listOrder($this->product);

    // Pending cannot jump to delivered from the list, even if the browser asks.
    Livewire::actingAs(staff(Role::Sales))->test(Index::class)
        ->call('quickAction', $order->id, 'delivered')->assertDispatched('hs-toast', error: true);
    Livewire::actingAs(staff(Role::Sales))->test(Index::class)
        ->call('quickAction', $order->id, 'nonsense')->assertDispatched('hs-toast', error: true);

    expect($order->fresh()->status)->toBe(OrderStatus::Pending);
});

it('keeps list status buttons behind the update-status permission', function () {
    $order = listOrder($this->product);

    Livewire::actingAs(staffWith(Permission::ManageOrders))->test(Index::class)
        ->call('quickAction', $order->id, 'confirmed')->assertForbidden();

    expect($order->fresh()->status)->toBe(OrderStatus::Pending);
});

it('exports the filtered orders as CSV only for staff allowed to, and records it', function () {
    listOrder($this->product, 2, '01712345678');
    listOrder($this->product, 1, '01898765432', ['status' => 'delivered']);

    Livewire::actingAs(staff(Role::Sales))->test(Index::class)
        ->assertDontSee('Export orders')->call('export')->assertForbidden();

    $full = Livewire::actingAs(staff(Role::Manager))->test(Index::class)
        ->assertSee('Export orders')->set('status', 'pending')->call('export')->assertFileDownloaded();
    $csv = downloadedCsv($full);
    expect($csv)->toContain('01712345678')->toContain('Honey x2')->not->toContain('01898765432');

    $log = AuditLog::query()->where('action', 'orders.exported')->latest('id')->first();
    expect($log)->not->toBeNull()
        ->and($log->new_values)->toMatchArray(['count' => 1, 'phones' => 'full'])
        ->and($log->new_values['filters'])->toMatchArray(['status' => 'pending']);

    // Without the phone permission the numbers are masked in the file too.
    $masked = Livewire::actingAs(staffWith(Permission::ManageOrders, Permission::ExportOrders))->test(Index::class)->call('export');
    expect(downloadedCsv($masked))->toContain('List Customer')->not->toContain('01712345678');
});

it('moves a confirmed order straight to Ready to ship (no Processing step)', function () {
    expect(OrderStatus::Confirmed->transitions())->toContain(OrderStatus::ReadyToShip)->not->toContain(OrderStatus::Processing)
        ->and(OrderStatus::ReadyToShip->transitions())->not->toContain(OrderStatus::Processing)
        ->and(OrderStatus::Shipped->transitions())->toContain(OrderStatus::Cancelled);

    $next = collect(Index::nextActions(OrderStatus::Confirmed))->pluck('to')->filter()->all();
    expect($next)->toContain(OrderStatus::ReadyToShip->value)->not->toContain(OrderStatus::Processing->value);
});

it('gives every order an Open button in every layout, for staff with or without status rights', function () {
    $pending = listOrder($this->product);
    $delivered = listOrder($this->product, 1, '01811223344', ['status' => OrderStatus::Delivered]);

    foreach ([staff(Role::Manager), staffWith(Permission::ManageOrders)] as $user) {
        foreach (array_keys(Index::LAYOUTS) as $layout) {
            $page = Livewire::actingAs($user)->test(Index::class)->call('setLayout', $layout);
            foreach ([$pending, $delivered] as $order) {
                $page->assertSeeHtml('aria-label="Open order #'.$order->order_number.'"')
                    ->assertSeeHtml('href="'.route('admin.orders.show', $order).'"');
            }
            $page->assertDontSee('View order');
        }
    }
});
