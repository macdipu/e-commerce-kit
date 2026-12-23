<?php

use App\Domain\Access\Role;
use App\Domain\Resources\Area;
use App\Domain\Resources\ServerProbe;
use App\Domain\Resources\UsageMeter;
use App\Domain\Resources\UsageReport;
use App\Livewire\Admin\System\Resources;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

const PHONE_BROWSER = ['HTTP_USER_AGENT' => 'Mozilla/5.0 (Linux; Android 14) Chrome/140 Mobile'];

function usageRow(string $slot, string $area, array $values): void
{
    DB::table('resource_usage')->insert(['slot' => $slot, 'area' => $area] + $values + ['requests' => 1, 'total_ms' => 100]);
}

/** A server that is doing fine unless told otherwise. */
function fakeServer(array $values = []): void
{
    test()->mock(ServerProbe::class, function ($mock) use ($values) {
        $mock->shouldReceive('sample')->andReturn($values + ['load' => .2, 'cores' => 2, 'memory_used_mb' => 500, 'memory_total_mb' => 2000, 'disk_used_mb' => 5000, 'disk_total_mb' => 40000, 'queue_waiting' => 0]);
        $mock->shouldReceive('storage')->andReturn(['measured_at' => now()->toIso8601String(), 'parts' => ['Photos and videos' => 3 * 1073741824, 'Log files' => 1048576]]);
    });
}

it('RES-001 counts requests per part of the shop, each person once, bots and staff apart', function () {
    $this->withServerVariables(PHONE_BROWSER);
    $this->get('/')->assertOk();
    $this->get('/shop')->assertOk();
    $this->withServerVariables(['HTTP_USER_AGENT' => 'Googlebot/2.1'])->get('/')->assertOk();
    $this->withServerVariables(PHONE_BROWSER)->actingAs(staff(Role::Admin))->get(adminUrl())->assertOk();

    $rows = DB::table('resource_usage')->selectRaw('area, sum(requests) requests, sum(visitors) visitors, sum(queries) queries')->groupBy('area')->get()->keyBy('area');
    expect((int) $rows['home']->requests)->toBe(1)->and((int) $rows['catalog']->requests)->toBe(1)
        ->and((int) $rows['bots']->requests)->toBe(1)->and((int) $rows['admin']->requests)->toBe(1)
        ->and((int) $rows->sum('visitors'))->toBe(1)
        ->and((int) $rows['home']->queries)->toBeGreaterThan(0);

    // Nothing that says who it was.
    expect(json_encode(DB::table('resource_visitors')->get()))->not->toContain('127.0.0.1');
});

it('RES-003 survives odd page calls and unknown paths', function () {
    $this->withServerVariables(PHONE_BROWSER)->post('/nothing-here', ['components' => [['snapshot' => ['a' => 'b']]]], ['X-Livewire' => '1']);
    expect((int) DB::table('resource_usage')->sum('requests'))->toBe(1);
});

it('RES-004 sorts paths into parts of the shop', function (string $path, Area $area) {
    expect(Area::fromPath($path))->toBe($area);
})->with([
    ['', Area::Home], ['products/honey', Area::Catalog], ['category/oil', Area::Catalog], ['landing/offer', Area::Landing],
    ['checkout', Area::Checkout], ['cart', Area::Checkout], ['account', Area::Account], ['webhooks/courier/x', Area::Webhooks], ['pages/about', Area::Other],
]);

it('RES-005 only opens with its own permission', function () {
    fakeServer();
    $this->actingAs(staff(Role::Manager))->get(adminUrl('resources'))->assertForbidden();
    $this->actingAs(staff(Role::Admin))->get(adminUrl('resources'))->assertOk()->assertSee('Resource usage')->assertSee('Nothing to do yet');
});

it('RES-006 says the hosting is enough when pages are quick and nothing is full', function () {
    fakeServer();
    usageRow(now()->subMinutes(20)->startOfHour()->toDateTimeString(), 'catalog', ['requests' => 900, 'total_ms' => 90000, 'cpu_ms' => 60000, 'db_ms' => 20000]);

    Livewire::actingAs(staff(Role::Admin))->test(Resources::class)
        ->assertSee('Your hosting is coping well')->assertSee('Your present hosting is enough')
        ->assertSeeInOrder(['Program code', '67%', 'Database', '22%']);
});

it('RES-007 warns before storage, memory or processor run out', function (array $server, string $title) {
    fakeServer($server);

    Livewire::actingAs(staff(Role::Admin))->test(Resources::class)->assertSee('Your hosting is overloaded')->assertSee($title);
})->with([
    [['disk_used_mb' => 38000], 'Storage is almost full'],
    [['memory_used_mb' => 1900], 'Memory is almost full'],
    [['load' => 2.4], 'The processor is very busy'],
]);

it('RES-008 does not judge a shared server by the load of its neighbours', function () {
    fakeServer(['load' => 40, 'memory_used_mb' => 1990]);

    Livewire::actingAs(staff(Role::Admin))->test(Resources::class)
        ->set('hosting', 'shared')->set('diskLimit', '4')->call('save')->assertHasNoErrors()
        ->assertSee('Your hosting is coping well')->assertDontSee('Processor')->assertSee('of your 4 GB plan')->assertSee('75%');
    $this->assertDatabaseHas('audit_logs', ['action' => 'settings.resources_updated']);
});

it('RES-009 shows when it was busy, how many people came and what they did', function () {
    $this->travelTo(now()->setTime(15, 5));
    fakeServer();
    for ($i = 1; $i <= 30; $i++) {
        usageRow(now()->startOfHour()->subMinutes($i * 10)->toDateTimeString(), 'home', ['requests' => 20, 'visitors' => 3, 'total_ms' => 3000]);
    }
    // 11:00 to 11:20: a campaign.
    foreach (['11:00', '11:10'] as $time) {
        usageRow(now()->toDateString()." $time:00", 'landing', ['requests' => 900, 'visitors' => 210, 'total_ms' => 200000]);
        usageRow(now()->toDateString()." $time:00", 'checkout', ['requests' => 100, 'visitors' => 5, 'total_ms' => 50000]);
    }

    $moments = app(UsageReport::class)->build('day')['moments'];
    expect($moments)->toHaveCount(1)
        ->and($moments[0])->from->format('H:i')->toBe('11:00')->to->format('H:i')->toBe('11:20')
        ->visitors->toBe(218)->requests->toBe(2040)->orders->toBe(0)->state->toBe(UsageReport::FINE)
        ->and($moments[0]['doing'][0]['label'])->toBe('Landing pages');

    Livewire::actingAs(staff(Role::Admin))->test(Resources::class)->assertSee('Up to 218 visitors in ten minutes')->assertSee('Handled well')
        ->set('period', 'week')->assertOk()->set('period', 'month')->assertOk()->set('period', 'nonsense')->assertSet('period', 'day');
});

it('RES-010 marks a rush that made pages slow, and blames waiting for others when that is the reason', function () {
    fakeServer();
    usageRow(UsageMeter::slot(now()->subHours(2))->toDateTimeString(), 'checkout', ['requests' => 100, 'visitors' => 40, 'total_ms' => 400000, 'cpu_ms' => 20000, 'db_ms' => 10000, 'slow' => 60]);

    Livewire::actingAs(staff(Role::Admin))->test(Resources::class)->assertSee('Too much')->assertSee('Pages wait for outside services');
});

it('RES-012 tells one rush from pages that are always slow', function () {
    fakeServer();
    $slot = UsageMeter::slot(now()->subHours(2))->toDateTimeString();
    usageRow($slot, 'landing', ['requests' => 500, 'total_ms' => 900000, 'cpu_ms' => 700000, 'db_ms' => 100000, 'slow' => 200]);

    Livewire::actingAs(staff(Role::Admin))->test(Resources::class)->assertSee('Pages were slow during a rush')->assertDontSee('Pages are often slow');
});

it('RES-011 notes the server from the scheduler and forgets old history', function () {
    $this->artisan('hellosquare:resource-sample')->assertSuccessful();
    expect(DB::table('resource_samples')->count())->toBe(1)->and(app(ServerProbe::class)->storage()['parts'])->toHaveKey('Database (orders, products, customers)');

    usageRow(now()->subDays(60)->toDateTimeString(), 'home', []);
    DB::table('resource_visitors')->insert(['slot' => now()->subDays(2), 'visitor' => str_repeat('a', 16)]);
    $this->artisan('hellosquare:prune')->assertSuccessful();
    expect(DB::table('resource_usage')->count())->toBe(0)->and(DB::table('resource_visitors')->count())->toBe(0);
});
