<?php

use App\Domain\Access\Role;
use App\Domain\Customers\Models\Customer;
use App\Domain\Fraud\Contracts\CourierHistoryProvider;
use App\Domain\Fraud\CourierHistoryService;
use App\Domain\Fraud\CourierRecord;
use App\Domain\Fraud\CourierSummary;
use App\Domain\Fraud\Models\OtpCode;
use App\Domain\Fraud\OtpException;
use App\Domain\Fraud\OtpLimits;
use App\Domain\Fraud\OtpService;
use App\Domain\Fraud\RiskDecision;
use App\Domain\Fraud\RiskEngine;
use App\Livewire\Admin\Customers\CourierCheck;
use App\Livewire\Admin\Settings\CourierRecords;
use App\Livewire\Admin\Settings\CustomerSignIn;
use App\Livewire\Storefront\Account;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

/** Switch on one merchant-login courier with a test login. */
function useCourier(string $key, string $login = '01811111111'): void
{
    settings()->setMany('fraud', ["{$key}_enabled" => true, "{$key}_login" => $login, 'mock_courier_enabled' => false]);
    settings()->set("fraud.{$key}_password", 'secret', secret: true);
}

it('reads Pathao counts and rating through the merchant login', function () {
    useCourier('pathao', 'shop@example.com');
    Http::fake([
        'merchant.pathao.com/api/v1/login' => Http::response(['access_token' => 'tok-1']),
        'merchant.pathao.com/api/v1/user/success' => Http::response(['data' => ['customer_rating' => 'good_customer', 'customer' => ['successful_delivery' => 9, 'total_delivery' => 10]]]),
    ]);

    $r = app(CourierHistoryService::class)->lookup('01712345678')['records']['pathao'];

    expect($r->total)->toBe(10)->and($r->delivered)->toBe(9)->and($r->percent())->toBe(90)
        ->and($r->label)->toBe('Good customer')->and($r->level)->toBe('good');
    Http::assertSent(fn (Request $req) => str_ends_with($req->url(), '/user/success') && $req->hasHeader('Authorization', 'Bearer tok-1') && $req['phone'] === '01712345678');
});

it('keeps a Pathao fraud rating even when counts are hidden, and it raises the risk score', function () {
    useCourier('pathao', 'shop@example.com');
    Http::fake([
        '*/api/v1/login' => Http::response(['access_token' => 'tok']),
        '*/api/v1/user/success' => Http::response(['data' => ['customer_rating' => 'fraud_customer', 'show_count' => false]]),
    ]);

    $risk = app(RiskEngine::class)->assess('01712345678', 100000, null);

    expect(collect($risk->reasons)->contains(fn ($r) => str_contains($r, 'Pathao: Marked as fraud')))->toBeTrue();
});

/**
 * Fake Pathao sign-in plus customer-success answers: one answer for every phone, or a map of phone => answer.
 *
 * @param  array<string, mixed>  $answers
 */
function fakePathao(array $answers): void
{
    $byPhone = preg_match('/^01\d{9}$/', (string) array_key_first($answers)) === 1;
    Http::fake([
        'merchant.pathao.com/api/v1/login' => Http::response(['access_token' => 'tok']),
        'merchant.pathao.com/api/v1/user/success' => fn (Request $req) => Http::response(['data' => $byPhone ? $answers[$req['phone']] : $answers]),
    ]);
}

it('shows Pathao counts whenever the account gets real numbers, even with show_count false', function () {
    useCourier('pathao', 'shop@example.com');
    fakePathao(['customer_rating' => 'good_customer', 'show_count' => false, 'customer' => ['successful_delivery' => '7', 'total_delivery' => '8']]);

    $r = app(CourierHistoryService::class)->lookup('01712345678')['records']['pathao'];

    expect($r->total)->toBe(8)->and($r->delivered)->toBe(7)->and($r->raw['counts'])->toBe('shown');
});

it('says count not available when Pathao sends 0/0 next to a rating that needs past parcels', function () {
    useCourier('pathao', 'shop@example.com');
    fakePathao(['customer_rating' => 'excellent_customer', 'customer' => ['successful_delivery' => 0, 'total_delivery' => 0]]);

    $r = app(CourierHistoryService::class)->lookup('01712345678')['records']['pathao'];
    expect($r->total)->toBeNull()->and($r->raw['counts'])->toBe('hidden')->and($r->label)->toBe('Excellent customer');

    // The Courier check page (saved answer, no new call) says so and keeps the rating; never "No parcels yet".
    Livewire::actingAs(staff(Role::Sales))->test(CourierCheck::class)
        ->set('phone', '01712345678')->call('check')
        ->assertSeeInOrder(['Pathao', 'Count not available', 'Excellent customer'])
        ->assertDontSee('No parcels yet');
});

it('treats missing Pathao counts as not available, and 0/0 for a new customer as a real zero', function () {
    useCourier('pathao', 'shop@example.com');
    fakePathao([
        '01712345678' => ['customer_rating' => 'regular_customer', 'customer' => []],
        '01712345679' => ['customer_rating' => 'new_customer', 'customer' => ['successful_delivery' => 0, 'total_delivery' => 0]],
    ]);
    expect(app(CourierHistoryService::class)->lookup('01712345678')['records']['pathao']->total)->toBeNull();

    $r = app(CourierHistoryService::class)->lookup('01712345679')['records']['pathao'];
    expect($r->total)->toBe(0)->and($r->raw['counts'])->toBe('shown');
});

it('puts the Pathao count beside its rating in the order list summary', function () {
    useCourier('pathao', 'shop@example.com');
    fakePathao([
        '01712345678' => ['customer_rating' => 'good_customer', 'customer' => ['successful_delivery' => 9, 'total_delivery' => 10]],
        '01712345679' => ['customer_rating' => 'good_customer', 'show_count' => false],
    ]);
    app(CourierHistoryService::class)->lookup('01712345678');

    $s = CourierSummary::forPhones(['01712345678'])['01712345678'];
    expect($s['pathaoCount'])->toBe('9/10')->and($s['pathao'])->toBe('Good customer');
    $this->blade('<x-admin.courier-mini :c="$c" phone="01712345678" />', ['c' => $s])->assertSee('9/10 · Good customer');

    app(CourierHistoryService::class)->lookup('01712345679');
    expect(CourierSummary::forPhones(['01712345679'])['01712345679']['pathaoCount'])->toBeNull();
});

it('tells the owner in Settings whether their Pathao account gets counts', function () {
    useCourier('pathao', 'shop@example.com');
    fakePathao(['customer_rating' => 'good_customer', 'show_count' => false]);
    app(CourierHistoryService::class)->lookup('01712345678');

    Livewire::actingAs(staff(Role::Admin))->test(CourierRecords::class)
        ->assertSee('this account gets only a rating (count not available)');
});

it('reads Carrybee records', function () {
    useCourier('carrybee');
    Http::fake([
        'merchant.carrybee.com/api/auth/csrf' => Http::response(['csrfToken' => 'c1'], 200, ['Set-Cookie' => 'authjs.csrf-token=abc; Path=/']),
        'merchant.carrybee.com/api/auth/callback/login' => Http::response('', 302, ['Set-Cookie' => '__Secure-authjs.session-token=sess; Path=/; Secure']),
        'merchant.carrybee.com/api/auth/session' => Http::response(['accessToken' => 'c-tok', 'user' => ['selectedBusinessId' => 'biz-9']]),
        'api-merchant.carrybee.com/*' => Http::response(['data' => ['name' => '  Salma   Akter ', 'total_order' => 4, 'cancelled_order' => 1, 'fraud_count' => 0]]),
    ]);

    $records = app(CourierHistoryService::class)->lookup('01712345678')['records'];

    expect($records['carrybee']->total)->toBe(4)->and($records['carrybee']->delivered)->toBe(3);
    expect($records['carrybee']->raw['customer_name'])->toBe('Salma Akter');

    // The Courier check page shows that name (from the saved answer, no new courier call).
    Livewire::actingAs(staff(Role::Sales))->test(CourierCheck::class)
        ->set('phone', '01712345678')->call('check')
        ->assertSee('Salma Akter')->assertSee('Name at Carrybee');
    Http::assertSent(fn (Request $req) => str_contains($req->url(), '/businesses/biz-9/customers/%2B8801712345678'));
});

it('saves answers, pauses a failing courier and never blocks the lookup', function () {
    useCourier('pathao', 'shop@example.com');
    Http::fake([
        'merchant.pathao.com/api/v1/login' => Http::response(['message' => 'wrong'], 422),
    ]);
    $service = app(CourierHistoryService::class);

    $first = $service->lookup('01712345678');
    expect($first['records'])->toBe([])->and($first['unavailable'])->toBe(['pathao'])
        ->and($first['reasons']['pathao'])->toContain('did not accept the login');

    $service->lookup('01712345679');
    Http::assertSentCount(1); // paused after the failure: no second sign-in attempt
});

it('has no daily limit of its own and reuses saved answers for free', function () {
    useCourier('pathao', 'shop@example.com');
    Http::fake([
        'merchant.pathao.com/api/v1/login' => Http::response(['access_token' => 't']),
        'merchant.pathao.com/api/v1/user/success' => Http::response(['data' => ['customer_rating' => 'good_customer', 'customer' => ['successful_delivery' => 3, 'total_delivery' => 3]]]),
    ]);
    $service = app(CourierHistoryService::class);

    expect($service->lookup('01712345678')['records'])->toHaveKey('pathao');
    expect($service->lookup('01712345678')['saved'])->toBe(['pathao' => true]); // saved answer, no courier call
    foreach (range(1, 5) as $i) {
        expect($service->lookup('0179999999'.$i)['records'])->toHaveKey('pathao');
    }
    Http::assertSentCount(7); // one sign-in (token cached) + six lookups; the repeat used none
});

/** A courier source for tests: answers with $record, or throws $error. */
function testCourier(string $key, ?CourierRecord $record, ?Throwable $error = null): CourierHistoryProvider
{
    return new class($key, $record, $error) implements CourierHistoryProvider
    {
        public function __construct(private string $k, private ?CourierRecord $r, private ?Throwable $e) {}

        public function key(): string
        {
            return $this->k;
        }

        public function isConfigured(): bool
        {
            return true;
        }

        public function lookup(string $phone): CourierRecord
        {
            if ($this->e) {
                throw $this->e;
            }

            return $this->r;
        }
    };
}

it('keeps working when one courier fails in an unexpected way, and marks only that one as an error', function () {
    $service = Mockery::mock(CourierHistoryService::class)->makePartial();
    $service->shouldReceive('providers')->andReturn([
        testCourier('pathao', null, new RuntimeException('Undefined array key "data"')),
        testCourier('carrybee', CourierRecord::fromCounts(5, 4)),
    ]);
    app()->instance(CourierHistoryService::class, $service);

    Livewire::actingAs(staff(Role::Sales))->test(CourierCheck::class)
        ->set('phone', '01712345679')->call('check')
        ->assertHasNoErrors()
        ->assertSee('Delivered 4 · Returned 1 · Total 5')
        ->assertSeeInOrder(['Carrybee', 'Live', 'Pathao', 'Error', 'Other couriers are not affected'])
        ->assertDontSee('Undefined array key');

    // The failing courier rests for a few minutes instead of being asked again at once.
    expect(Cache::has('courier-history-paused:pathao'))->toBeTrue();
});

it('shows a plain error, not a broken page, when the courier list itself fails', function () {
    $service = Mockery::mock(CourierHistoryService::class)->makePartial();
    $service->shouldReceive('providers')->andThrow(new RuntimeException('bad setting'));
    app()->instance(CourierHistoryService::class, $service);

    Livewire::actingAs(staff(Role::Sales))->test(CourierCheck::class)
        ->assertOk()
        ->set('phone', '01712345679')->call('check')
        ->assertHasErrors('phone')->assertSee('Something went wrong while checking the couriers');
});

it('labels each courier answer as saved or live', function () {
    $service = Mockery::mock(CourierHistoryService::class)->makePartial();
    $service->shouldReceive('providers')->andReturn([testCourier('carrybee', CourierRecord::fromCounts(2, 2))]);
    app()->instance(CourierHistoryService::class, $service);

    $page = Livewire::actingAs(staff(Role::Sales))->test(CourierCheck::class)->set('phone', '01712345670');
    $page->call('check')->assertSee('Live ·')->assertDontSee('Saved ·');
    $page->call('check')->assertSee('Saved ·');
});

it('shows an empty courier table before any number is checked, without asking a courier', function () {
    useCourier('pathao', 'shop@example.com');
    Http::fake();

    Livewire::actingAs(staff(Role::Sales))->test(CourierCheck::class)
        ->assertSee('Waiting for a number')->assertSee('Not checked yet')
        ->assertSeeInOrder(['Record by courier', 'Pathao', 'This shop']);

    Http::assertNothingSent();
});

it('shows a plain verdict on the courier check page', function () {
    Customer::query()->create(['phone' => '01712345671'])->forceFill(['orders_count' => 2, 'delivered_count' => 0, 'returned_count' => 2])->save();

    Livewire::actingAs(staff(Role::Sales))->test(CourierCheck::class)
        ->set('phone', '+8801712345671')->call('check')
        ->assertSet('phone', '01712345671')
        ->assertSee('High risk')->assertSee('Demo courier')->assertSee('2 returned or failed');

    Livewire::actingAs(staff(Role::Sales))->test(CourierCheck::class)
        ->set('phone', '01712345675')->call('check')->assertSee('Good customer')->assertSee('95%');

    Livewire::actingAs(staff(Role::Sales))->test(CourierCheck::class)
        ->set('phone', '123')->call('check')->assertHasErrors('phone')
        // A good number afterwards clears the old error.
        ->set('phone', '01712345675')->call('check')->assertHasNoErrors()->assertDontSee('Enter a valid');
});

it('says "could not check" instead of "no record" when the couriers do not answer', function () {
    // The demo courier pretends to be down for numbers ending in 0.
    Livewire::actingAs(staff(Role::Sales))->test(CourierCheck::class)
        ->set('phone', '01712345670')->call('check')
        ->assertSee('Could not check right now')->assertDontSee('No delivery record found');
});

it('keeps the courier check page and its settings behind permissions', function () {
    $this->actingAs(staff(Role::Moderator))->get(adminUrl('customers/courier-check'))->assertForbidden();
    $this->actingAs(staff(Role::Support))->get(adminUrl('customers/courier-check'))->assertOk();
    $this->actingAs(staff(Role::Support))->get(adminUrl('settings/courier-records'))->assertForbidden();
});

it('adds a courier account from the dropdown after the owner confirms, password kept secret', function () {
    Http::fake(['merchant.pathao.com/api/v1/login' => Http::response(['access_token' => 't'])]);
    $c = Livewire::actingAs(staff(Role::Admin))->test(CourierRecords::class)
        ->set('courier', 'pathao')->set('login', 'Shop@Example.com')->set('password', 'pw-123')
        ->call('addAccount')->assertHasErrors('understood');
    expect(settings('fraud.pathao_login'))->toBeNull();

    $c->set('understood', true)->call('addAccount')->assertHasNoErrors()
        ->assertSee('Signed in to Pathao successfully')->assertSee('shop@example.com')->assertDontSee('pw-123');
    expect(settings('fraud.pathao_enabled'))->toBeTrue()
        ->and(settings('fraud.pathao_login'))->toBe('shop@example.com')
        ->and(settings('fraud.pathao_password'))->toBe('pw-123');

    $c->call('toggleAccount', 'pathao')->assertSee('Paused');
    expect(settings('fraud.pathao_enabled'))->toBeFalse();
    $c->call('removeAccount', 'pathao');
    expect(settings('fraud.pathao_login'))->toBeNull()->and(settings('fraud.pathao_password'))->toBeNull();
});

it('does not save a courier account whose sign-in fails, and shows the Steadfast limit note', function () {
    Http::fake(['merchant.pathao.com/api/v1/login' => Http::response(['message' => 'wrong'], 422)]);
    settings()->set('fraud.merchant_login_understood', true);

    Livewire::actingAs(staff(Role::Admin))->test(CourierRecords::class)
        ->assertSee('daily limit per account')
        ->set('courier', 'pathao')->assertDontSee('daily limit per account')
        ->set('login', 'shop@example.com')->set('password', 'pw')->call('addAccount')->assertHasErrors('login');
    expect(settings('fraud.pathao_login'))->toBeNull();
});

it('limits SMS codes per number per day', function () {
    settings()->set('otp_limits.per_phone_day', 2);
    $otp = app(OtpService::class);
    foreach (range(1, 2) as $i) {
        OtpCode::query()->forceCreate(['phone' => '01712345678', 'purpose' => 'account', 'code_hash' => 'x', 'expires_at' => now()->addMinutes(5)]);
    }

    expect(fn () => $otp->send('01712345678', 'account'))->toThrow(OtpException::class, 'Too many codes were sent to this number today');
    expect($otp->send('01712345679', 'account'))->not->toBeNull();
});

it('stops sign-in codes at the shop-wide daily limit but keeps checkout working', function () {
    settings()->setMany('otp_limits', ['signin_day' => 1, 'all_day' => 5]);
    OtpCode::query()->forceCreate(['phone' => '01712345670', 'purpose' => 'register', 'code_hash' => 'x', 'expires_at' => now()->addMinutes(5)]);

    Livewire::test(Account::class)->set('phone', '01712345678')->call('sendCode')
        ->assertHasErrors('phone')->assertSee('sign in with your password');
    expect(app(OtpService::class)->send('01712345678', 'checkout'))->not->toBeNull();
});

it('holds risky orders for a call instead of a code once all codes for the day are used', function () {
    settings()->setMany('otp_limits', ['signin_day' => 1, 'all_day' => 1]);
    settings()->set('fraud.bands', [['min' => 0, 'action' => 'otp']]);
    OtpCode::query()->forceCreate(['phone' => '01712345670', 'purpose' => 'checkout', 'code_hash' => 'x', 'expires_at' => now()->addMinutes(5)]);

    $risk = app(RiskEngine::class)->assess('01712345675', 1000, null);

    expect($risk->decision)->toBe(RiskDecision::ConfirmCall)
        ->and(collect($risk->reasons)->last())->toContain('SMS code limit');
});

it('lets the owner set SMS code limits with suggested numbers', function () {
    Livewire::actingAs(staff(Role::Admin))->test(CustomerSignIn::class)
        ->assertSet('limits', OtpLimits::DEFAULTS)
        ->set('limits.signin_day', 900)->set('limits.all_day', 500)
        ->call('save')->assertHasErrors('limits.signin_day')
        ->set('limits.signin_day', 50)->set('limits.per_phone_day', 0)->call('save')->assertHasErrors('limits.per_phone_day')
        ->call('useSuggestedLimits')->set('limits.signin_day', 50)->call('save')->assertHasNoErrors();

    expect(OtpLimits::get('signin_day'))->toBe(50)->and(OtpLimits::get('per_phone_day'))->toBe(5);
});

it('offers only Steadfast, Pathao and Carrybee', function () {
    expect(CourierRecords::COURIERS)->toBe(['steadfast', 'pathao', 'carrybee'])
        ->and(array_keys(CourierHistoryService::MERCHANT_LOGIN))->toBe(['pathao', 'carrybee']);
});

it('finds the number in pasted text, and asks which one when there are several', function () {
    Livewire::actingAs(staff(Role::Sales))->test(CourierCheck::class)
        ->call('usePasted', "Rahima\nhouse 16. 1230, Uttara\n01 71234-5675")
        ->assertSet('phone', '01712345675')->assertSee('Good customer')

        ->call('usePasted', 'Rahim 01712345675, his brother +880 1812-345675')
        ->assertSet('found', ['01712345675', '01812345675'])->assertSet('result', null)
        ->call('pick', '01812345675')->assertSet('phone', '01812345675')->assertSet('found', [])

        ->call('usePasted', 'house 16, road 4, 1230')->assertHasErrors('phone');
});

it('shakes the page for a risky number but not for a good one', function () {
    Customer::query()->create(['phone' => '01712345671'])->forceFill(['orders_count' => 2, 'delivered_count' => 0, 'returned_count' => 2])->save();

    Livewire::actingAs(staff(Role::Sales))->test(CourierCheck::class)
        ->set('phone', '01712345671')->call('check')->assertDispatched('fraud-alarm');
    Livewire::actingAs(staff(Role::Sales))->test(CourierCheck::class)
        ->set('phone', '01712345675')->call('check')->assertNotDispatched('fraud-alarm');
});

it('does not say "could not check" when one courier is down but another answered', function () {
    useCourier('pathao', 'shop@example.com');
    useCourier('carrybee');
    Http::fake([
        'merchant.pathao.com/api/v1/login' => Http::response(['access_token' => 't']),
        'merchant.pathao.com/api/v1/user/success' => Http::response(['data' => ['customer_rating' => 'new_customer', 'show_count' => false]]),
        'merchant.carrybee.com/*' => Http::response('', 503),
    ]);

    Livewire::actingAs(staff(Role::Sales))->test(CourierCheck::class)
        ->set('phone', '01712345678')->call('check')
        ->assertSee('No delivery record found')->assertDontSee('Could not check right now')
        ->assertSee('Count not available')->assertSee('No orders yet');
});

it('says when a result comes from cache memory and does a fresh check on request', function () {
    $calls = 0;
    $provider = Mockery::mock(CourierHistoryProvider::class);
    $provider->shouldReceive('key')->andReturn('carrybee');
    $provider->shouldReceive('isConfigured')->andReturn(true);
    $provider->shouldReceive('lookup')->andReturnUsing(function () use (&$calls) {
        $calls++;

        return CourierRecord::fromCounts(2, 2);
    });
    $service = Mockery::mock(CourierHistoryService::class)->makePartial();
    $service->shouldReceive('providers')->andReturn([$provider]);
    app()->instance(CourierHistoryService::class, $service);

    $page = Livewire::actingAs(staff(Role::Sales))->test(CourierCheck::class)->set('phone', '01712345670');
    $page->call('check')->assertSee('New search')->assertDontSee('From cache');
    expect($calls)->toBe(1);

    $page->call('check')->assertSee('From cache')->assertDontSee('New search')->assertSee('Fresh check');
    expect($calls)->toBe(1); // the saved copy, no courier asked

    $page->call('refresh')->assertSee('New search')->assertDontSee('From cache');
    expect($calls)->toBe(2); // asked again, cache skipped
});
