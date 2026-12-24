<?php

use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Product;
use App\Domain\Customers\Models\Customer;
use App\Domain\Orders\Models\Order;
use App\Domain\Reports\DashboardStats;
use App\Domain\Shipping\Models\Shipment;
use App\Http\Middleware\CountStoreVisit;
use App\Livewire\Admin\Dashboard;
use App\Livewire\Admin\Orders\Index;
use Database\Seeders\Demo\DemoShipmentSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;

// "Today" figures depend on the clock: run every test at midday so
// "an hour ago" never falls on the day before.
beforeEach(fn () => $this->travelTo(now()->setTime(12, 0)));

function dashOrder(string $number, string $status, array $extra = []): Order
{
    $customer = Customer::query()->firstOrCreate(['phone' => '01712345678'], ['name' => 'Rahima Akter']);

    return Order::query()->forceCreate([
        'customer_id' => $customer->id, 'order_number' => $number, 'tracking_key' => Str::random(20),
        'checkout_token' => (string) Str::uuid(), 'status' => $status, 'subtotal' => 150000, 'total' => 150000,
        'shipping_name' => 'Rahima Akter', 'shipping_phone' => '01712345678', 'shipping_address' => 'House 4, Road 2',
        'district_name' => 'Dhaka', 'thana_name' => 'Mirpur', 'placed_at' => now()->subMinutes(30), ...$extra,
    ]);
}

it('shows the owner sales, the to-do list and money', function () {
    dashOrder('HS-NEW1', 'pending');

    Livewire::actingAs(staff(Role::Admin))->test(Dashboard::class)
        ->assertSee('Sales')->assertSee('৳1,500')
        ->assertSee('Sales growth')->assertSee('To confirm by call')
        ->assertSee('Courier performance')->assertSee('Inventory')
        ->assertDontSee('COD with couriers')->assertDontSeeHtml('<div class="card-h">Payments</div>');
});

it('hides money from sales staff but gives them the order to-dos', function () {
    dashOrder('HS-NEW1', 'pending');

    Livewire::actingAs(staff(Role::Sales))->test(Dashboard::class)
        ->assertSee('To confirm by call')->assertSee(route('admin.orders.index', ['status' => 'pending']), false)
        ->assertDontSee('COD with couriers')->assertDontSee('Sales, 30 days')->assertDontSee('Average order')->assertDontSee('Sales growth');
});

it('shows parcels in transit, delivered and returning with their value', function () {
    dashOrder('HS-T1', 'shipped', ['total' => 130000]);
    dashOrder('HS-T2', 'failed_delivery', ['total' => 20000]);
    dashOrder('HS-D1', 'delivered', ['total' => 260000, 'delivered_at' => now()->subHour()]);
    dashOrder('HS-D0', 'delivered', ['total' => 999900, 'delivered_at' => now()->subDays(3)]); // outside "today"
    dashOrder('HS-R1', 'returning', ['total' => 39000, 'shipped_at' => now()->subDays(4)]);

    $rows = collect((new DashboardStats('today'))->parcelMoney())->keyBy('key');
    expect($rows['transit'])->toMatchArray(['count' => 2, 'amount' => 150000])
        ->and($rows['delivered'])->toMatchArray(['count' => 1, 'amount' => 260000])
        ->and($rows['returning'])->toMatchArray(['count' => 1, 'amount' => 39000]);

    Livewire::actingAs(staff(Role::Admin))->test(Dashboard::class)
        ->assertSeeInOrder(['In transit', '2', '৳1,500', 'Delivered', '1', '৳2,600', 'Returning', '1', '৳390']);

    // Sales staff see the counts but not the taka value.
    Livewire::actingAs(staff(Role::Sales))->test(Dashboard::class)
        ->assertSee('data-parcel="transit"', false)->assertDontSee('data-parcel-amount', false);
});

it('shows orders confirmed in the period with their value, instead of a second orders count', function () {
    dashOrder('HS-C1', 'confirmed', ['total' => 120000, 'confirmed_at' => now()->subHour()]);
    dashOrder('HS-C2', 'shipped', ['total' => 80000, 'confirmed_at' => now()->subHours(2)]);
    dashOrder('HS-C0', 'confirmed', ['total' => 50000, 'confirmed_at' => now()->subDays(2)]); // not today
    dashOrder('HS-P1', 'pending');

    Livewire::actingAs(staff(Role::Admin))->test(Dashboard::class)
        ->assertSee('Confirmed today')->assertDontSee('Orders today')
        ->assertSeeInOrder(['data-card="confirmed"', '2', '৳2,000', '2 waiting to ship'], false);
});

it('counts every parcel coming back from a courier, with its value', function () {
    $back = function (string $number, string $status, int $total, $when) {
        $o = dashOrder($number, $status, ['total' => $total, 'shipped_at' => now()->subDays(5)]);
        DB::table('order_status_histories')->insert(['order_id' => $o->id, 'from_status' => 'shipped', 'to_status' => $status, 'created_at' => $when]);
    };
    dashOrder('HS-WAY', 'returning', ['total' => 10000, 'shipped_at' => now()->subDays(3)]); // on the way back now
    $back('HS-RET', 'returned', 20000, now()->subHour());
    $back('HS-PART', 'partial_delivered', 30000, now()->subHours(2));
    $back('HS-CXL', 'cancelled', 40000, now()->subHours(3));
    $back('HS-OLDRET', 'returned', 99900, now()->subDays(3));          // came back before today
    dashOrder('HS-NEVERSENT', 'cancelled', ['total' => 50000, 'cancelled_at' => now()]); // cancelled before shipping

    $row = collect((new DashboardStats('today'))->parcelMoney())->firstWhere('key', 'returning');
    expect($row)->toMatchArray(['count' => 4, 'amount' => 100000]);
});

it('no longer compares the cards with yesterday', function () {
    dashOrder('HS-NEW1', 'pending');

    Livewire::actingAs(staff(Role::Admin))->test(Dashboard::class)
        ->assertDontSee('Same as')->assertDontSee('than yesterday');
});

it('gives moderators their review and question queues instead of orders', function () {
    dashOrder('HS-NEW1', 'pending');

    $product = Product::query()->create(['type' => 'simple', 'name' => 'Honey', 'slug' => 'honey', 'price' => 60000, 'status' => 'active']);
    DB::table('reviews')->insert(['product_id' => $product->id, 'name' => 'Karim', 'rating' => 5, 'body' => 'Good', 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('product_questions')->insert(['product_id' => $product->id, 'customer_id' => Customer::query()->value('id'), 'question' => 'Is it pure?', 'created_at' => now(), 'updated_at' => now()]);

    Livewire::actingAs(staff(Role::Moderator))->test(Dashboard::class)
        ->assertDontSee('To confirm by call')->assertDontSee('Recent orders')
        ->assertSee('Reviews to approve')->assertSee('Unanswered questions');
});

it('ranks risky and long-waiting orders first, and the to-do links filter the orders list', function () {
    dashOrder('HS-FRESH', 'pending', ['placed_at' => now()->subMinutes(5)]);
    dashOrder('HS-OLD', 'pending', ['placed_at' => now()->subHours(5)]);
    dashOrder('HS-RISKY', 'pending', ['placed_at' => now()->subMinutes(40), 'risk_score' => 85]);
    dashOrder('HS-BOOK', 'confirmed', ['confirmed_at' => now()->subHours(2)]);
    dashOrder('HS-DONE', 'delivered', ['delivered_at' => now()]);

    $board = (new DashboardStats)->board()->map(fn ($r) => $r['order']->order_number)->all();
    expect($board[0])->toBe('HS-OLD')
        ->and(array_search('HS-RISKY', $board))->toBeLessThan(array_search('HS-FRESH', $board))
        ->and($board)->not->toContain('HS-DONE');

    expect((new DashboardStats)->boardCounts())->toMatchArray(['all' => 4, 'confirm' => 3, 'book' => 1, 'risky' => 1]);

    // The dashboard to-do links open the Orders list with the same groups.
    Livewire::actingAs(staff(Role::Sales))->test(Index::class)
        ->set('queue', 'book')->assertSee('HS-BOOK')->assertDontSee('HS-OLD')
        ->set('queue', 'risky')->assertSee('HS-RISKY')->assertDontSee('HS-FRESH')
        ->set('queue', 'confirm')->assertSee('HS-OLD')->assertSee('HS-FRESH')->assertDontSee('HS-BOOK')
        ->set('status', 'confirmed')->assertSet('queue', '');
});

it('compares today with yesterday up to the same hour', function () {
    $this->travelTo(now()->setTime(15, 0));
    dashOrder('HS-T1', 'pending', ['placed_at' => now()->subHour()]);
    dashOrder('HS-T2', 'pending', ['placed_at' => now()->subHours(2)]);
    dashOrder('HS-Y1', 'delivered', ['placed_at' => now()->subDay()->subHour()]);
    dashOrder('HS-Y2', 'delivered', ['placed_at' => now()->subDay()->addHours(3)]); // after this hour yesterday: not compared

    $strip = (new DashboardStats('today'))->strip();
    expect($strip['orders'])->toBe([2, 1])->and($strip['sales'])->toBe([300000, 150000]);
});

it('counts each store visitor once a day and skips the admin and bots', function () {
    $this->get('/')->assertOk();
    expect((int) DB::table('daily_visits')->value('visitors'))->toBe(1);

    $this->withCookie(CountStoreVisit::COOKIE, now()->toDateString())->get('/');
    $this->withHeader('User-Agent', 'Googlebot/2.1')->withCookies([])->get('/');
    expect((int) DB::table('daily_visits')->value('visitors'))->toBe(1);

    $this->actingAs(staff(Role::Admin))->get(adminUrl());
    expect((int) DB::table('daily_visits')->sum('visitors'))->toBe(1);
});

it('builds the order mix, pipeline sparklines, sources and weekly sales on the server', function () {
    $this->travelTo(now()->setTime(12, 0));
    dashOrder('HS-P1', 'pending', ['source' => 'web']);
    dashOrder('HS-P2', 'pending', ['source' => 'landing', 'placed_at' => now()->subDays(2)]);
    dashOrder('HS-D1', 'delivered', ['source' => 'phone', 'delivered_at' => now(), 'total' => 200000]);
    dashOrder('HS-C1', 'cancelled', ['source' => 'web']);
    dashOrder('HS-OLD', 'delivered', ['placed_at' => now()->subDays(60), 'delivered_at' => now()->subDays(59)]);

    $stats = new DashboardStats('30d');
    // The donut follows the dashboard Period button.
    expect($stats->orderMix())->toMatchArray(['delivered' => 1, 'progress' => 2, 'closed' => 1, 'total' => 4])
        ->and((new DashboardStats('7d'))->orderMix()['total'])->toBe(4)
        ->and((new DashboardStats('today'))->orderMix())->toMatchArray(['delivered' => 1, 'progress' => 1, 'closed' => 1, 'total' => 3]);

    $pipeline = collect($stats->pipeline())->keyBy('key');
    expect($pipeline)->toHaveCount(5)
        ->and($pipeline['pending']['count'])->toBe(2)
        ->and($pipeline['pending']['spark'])->toHaveCount(7)
        ->and(array_sum($pipeline['pending']['spark']))->toBe(4);

    $sources = collect($stats->sources())->keyBy('key');
    expect($sources['web']['count'])->toBe(2)->and($sources['landing']['count'])->toBe(1)->and($sources['phone']['count'])->toBe(1);

    $weeks = $stats->salesWeeks();
    expect($weeks['this'])->toHaveCount(7)->and($weeks['last'])->toHaveCount(7)
        ->and($weeks['thisTotal'])->toBe(array_sum($weeks['this']));
});

it('ignores a made-up period from the address bar', function () {
    Livewire::actingAs(staff(Role::Admin))->withQueryParams(['period' => 'forever'])
        ->test(Dashboard::class)->assertOk()->assertSet('period', 'today')->assertSee('Order statistics');
});

it('has one time selector: Order statistics follows the Period button', function () {
    Livewire::actingAs(staff(Role::Admin))->test(Dashboard::class)
        ->assertDontSeeHtml('aria-label="Order statistics range"')
        ->set('period', '7d')->assertSee('Order statistics')->assertSeeInOrder(['Order statistics', 'Last 7 days']);
});

it('works out delivery success for the chosen period, not a fixed 30 days', function () {
    $this->travelTo(now()->setTime(12, 0));
    dashOrder('HS-D1', 'delivered', ['delivered_at' => now()->subHour()]);
    dashOrder('HS-D2', 'delivered', ['delivered_at' => now()->subDays(3)]);
    $back = dashOrder('HS-R9', 'returned');
    DB::table('order_status_histories')->insert(['order_id' => $back->id, 'from_status' => 'shipped', 'to_status' => 'returned', 'created_at' => now()->subDays(3)]);

    expect((new DashboardStats('today'))->rates())->toBe(['delivered' => 100.0, 'returned' => 0.0])
        ->and((new DashboardStats('7d'))->rates())->toBe(['delivered' => 66.7, 'returned' => 33.3])
        ->and((new DashboardStats('7d'))->rates(previous: true))->toBe(['delivered' => null, 'returned' => null]);

    Livewire::actingAs(staff(Role::Admin))->test(Dashboard::class)
        ->assertSee('Delivery success today')->assertDontSee('Delivery success (30 days)')
        ->set('period', '7d')->assertSee('66.7%')->assertSee('Returns 33.3%');
});

it('shows courier performance for the chosen period', function () {
    $this->travelTo(now()->setTime(12, 0));
    $book = fn (string $courier, string $status, $when) => Shipment::query()->forceCreate([
        'order_id' => dashOrder('HS-C'.Str::random(6), 'shipped')->id, 'courier' => $courier, 'status' => $status, 'booked_at' => $when,
    ]);
    $book('steadfast', 'delivered', now()->subHour());
    $book('pathao', 'returned', now()->subDays(3));
    $book('carrybee', 'delivered', now()->subDays(20));

    expect(collect((new DashboardStats('today'))->couriers())->pluck('courier')->all())->toBe(['steadfast'])
        ->and(collect((new DashboardStats('7d'))->couriers())->pluck('courier')->sort()->values()->all())->toBe(['pathao', 'steadfast'])
        ->and((new DashboardStats('30d'))->couriers())->toHaveCount(3);

    Livewire::actingAs(staff(Role::Admin))->test(Dashboard::class)
        ->assertSeeInOrder(['Courier performance', 'Today', 'Steadfast', '100% delivered'])->assertDontSeeHtml('<p class="v">Pathao</p>')
        ->set('period', '7d')->assertSeeInOrder(['Courier performance', 'Last 7 days'])->assertSeeHtml('<p class="v">Pathao</p>')->assertSee('0% delivered');
});

it('fills sample courier parcels for sent demo orders, once', function () {
    $sent = dashOrder('HS-S1', 'delivered', ['shipped_at' => now()->subDays(2), 'delivered_at' => now()->subDay()]);
    dashOrder('HS-S2', 'pending');

    $this->seed(DemoShipmentSeeder::class);
    $this->seed(DemoShipmentSeeder::class);

    expect(Shipment::query()->count())->toBe(1)
        ->and(Shipment::query()->first())->order_id->toBe($sent->id)->status->value->toBe('delivered')->cod_amount->toBe(150000);
});

it('switches the sales growth chart between weekly and monthly, ignoring made-up values', function () {
    $this->travelTo(now()->setTime(12, 0));
    dashOrder('HS-M1', 'delivered', ['placed_at' => now()->subDays(20)]);

    $month = (new DashboardStats)->salesSeries(30);
    expect($month['this'])->toHaveCount(30)->and($month['last'])->toHaveCount(30)->and($month['thisTotal'])->toBe(150000)
        ->and((new DashboardStats)->salesWeeks()['thisTotal'])->toBe(0);

    Livewire::actingAs(staff(Role::Admin))->test(Dashboard::class)
        ->set('growth', 'monthly')->assertSet('growth', 'monthly')->assertSee('30 days before')
        ->set('growth', 'yearly-ish')->assertSet('growth', 'weekly')->assertSee('Last week');
});
