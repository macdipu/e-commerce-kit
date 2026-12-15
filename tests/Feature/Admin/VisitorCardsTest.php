<?php

use App\Domain\Access\Role;
use App\Domain\Reports\DashboardStats;
use App\Domain\Reports\StoreVisits;
use App\Livewire\Admin\Dashboard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

function visitRow(string $visitor, array $extra = []): void
{
    DB::table('store_visits')->insert(['day' => now()->toDateString(), 'visitor' => $visitor, 'source' => 'organic', 'pages' => 1, 'clicks' => 0, 'seconds' => 0, ...$extra]);
}

it('counts pages per visitor for the day, and remembers an ad visit', function () {
    $first = $this->get('/')->assertOk();
    $cookie = $first->getCookie(StoreVisits::COOKIE)?->getValue();
    expect($cookie)->toMatch('/^'.now()->toDateString().'\.[a-f0-9]{32}$/');

    $this->withCookie(StoreVisits::COOKIE, $cookie)->get('/shop')->assertOk();
    $row = DB::table('store_visits')->sole();
    expect($row->pages)->toBe(2)->and($row->source)->toBe('organic');

    // Same visitor later clicks an ad: the day counts as an ad visit.
    $this->withCookie(StoreVisits::COOKIE, $cookie)->get('/?utm_source=facebook&utm_medium=paid_social')->assertOk();
    $row = DB::table('store_visits')->sole();
    expect($row->pages)->toBe(3)->and($row->source)->toBe('ads');
});

it('skips the admin, bots and yesterday\'s cookie', function () {
    // An old cookie starts a new visitor for today.
    $this->withCookie(StoreVisits::COOKIE, now()->subDay()->toDateString().'.'.str_repeat('a', 32))->get('/')->assertOk();
    expect(DB::table('store_visits')->where('visitor', str_repeat('a', 32))->exists())->toBeFalse()
        ->and(DB::table('store_visits')->count())->toBe(1);

    $this->actingAs(staff(Role::Admin))->get(adminUrl());
    $this->withHeader('User-Agent', 'Googlebot/2.1')->withUnencryptedCookie(StoreVisits::COOKIE, '')->get('/');
    expect(DB::table('store_visits')->count())->toBe(1)->and((int) DB::table('store_visits')->sum('pages'))->toBe(1);
});

it('tells ad links from organic ones', function (string $query, bool $ads) {
    expect(StoreVisits::isFromAds(Request::create('/?'.$query)))->toBe($ads);
})->with([
    ['gclid=abc', true],
    ['ttclid=abc', true],
    ['utm_source=facebook&utm_medium=cpc', true],
    ['utm_medium=facebook-ads', true],
    ['utm_medium=Paid', true],
    ['fbclid=abc', false],                       // Facebook adds this to posts too
    ['utm_source=newsletter&utm_medium=email', false],
    ['', false],
]);

it('adds clicks and time on the page, capped, only to the visitor\'s own row', function () {
    $id = str_repeat('b', 32);
    visitRow($id);
    $cookie = now()->toDateString().'.'.$id;

    $this->post(route('visit.beat'), ['c' => 5, 's' => 5])->assertNoContent(); // no cookie: nothing

    $this->withCookie(StoreVisits::COOKIE, $cookie)->post(route('visit.beat'), ['c' => 4, 's' => 75])->assertNoContent();
    $this->withCookie(StoreVisits::COOKIE, $cookie)->post(route('visit.beat'), ['c' => 99999, 's' => 99999])->assertNoContent();
    $this->withCookie(StoreVisits::COOKIE, $cookie)->post(route('visit.beat'), ['c' => -5, 's' => 'x'])->assertNoContent();

    $row = DB::table('store_visits')->sole();
    expect($row->clicks)->toBe(4 + StoreVisits::MAX_CLICKS)->and($row->seconds)->toBe(75 + StoreVisits::MAX_SECONDS);
});

it('works out the visitor cards for the period', function () {
    $this->travelTo(now()->setTime(15, 0));
    visitRow(str_repeat('1', 32), ['pages' => 4, 'clicks' => 10, 'seconds' => 300]);
    visitRow(str_repeat('2', 32), ['source' => 'ads', 'pages' => 2, 'clicks' => 3, 'seconds' => 60]);
    visitRow(str_repeat('3', 32), ['day' => now()->subDay()->toDateString(), 'pages' => 1]);
    visitRow(str_repeat('4', 32), ['day' => now()->subDays(20)->toDateString()]);

    $t = (new DashboardStats('today'))->traffic();
    expect($t)->toBe(['visitors' => 2, 'ads' => 1, 'organic' => 1, 'seconds' => 180, 'clicks' => 6.5, 'pages' => 3.0])
        ->and((new DashboardStats('7d'))->traffic()['visitors'])->toBe(3)
        ->and((new DashboardStats('30d'))->traffic()['visitors'])->toBe(4);
});

it('shows the visitor cards instead of the order stage cards', function () {
    visitRow(str_repeat('5', 32), ['source' => 'ads', 'pages' => 3, 'seconds' => 134]);

    Livewire::actingAs(staff(Role::Admin))->test(Dashboard::class)
        ->assertSee(['Total visitors', 'Organic visitors', 'Visitors from ads', 'Time spent per visitor', 'Clicks per visitor', 'Page views per visitor', '2m 14s'])
        ->assertDontSeeHtml('aria-label="Order pipeline"')->assertDontSee('vs yesterday');
});

it('deletes visitor rows after 400 days', function () {
    visitRow(str_repeat('6', 32), ['day' => now()->subDays(401)->toDateString()]);
    visitRow(str_repeat('7', 32), ['day' => now()->subDays(399)->toDateString()]);
    $this->artisan('hellosquare:prune')->assertSuccessful();
    expect(DB::table('store_visits')->pluck('visitor')->all())->toBe([str_repeat('7', 32)]);
});
