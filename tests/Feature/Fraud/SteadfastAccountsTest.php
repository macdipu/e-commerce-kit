<?php

use App\Domain\Access\Role;
use App\Domain\Fraud\CourierHistoryService;
use App\Domain\Fraud\Models\CourierHistory;
use App\Domain\Fraud\Models\SteadfastAccount;
use App\Domain\Fraud\Providers\SteadfastAppAccounts;
use App\Domain\Fraud\ProviderUnavailable;
use App\Livewire\Admin\Customers\CourierCheck;
use App\Livewire\Admin\Settings\CourierRecords;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

/** The answer shape of Steadfast's app search, with made-up sample values. */
function steadfastAnswer(array $over = []): array
{
    return array_merge([
        'status' => 1, 'message' => 'Fetched successfully!',
        'delivery_ratio' => 75, 'cancellation_ratio' => 25, 'volume_band' => 'low', 'volume_range' => '4',
        'delivered_count' => null, 'cancelled_count' => null,
        'fraud_reports' => 1, 'fraud_count' => 1, 'fraud_categories' => [], 'fraud_keywords' => [], 'reported_by_you' => false,
        'frauds' => [['name' => 'Name : Sample Customer Address : Sample Thana, Sample District', 'details' => 'sample note: did not answer the phone after the parcel was sent', 'category_labels' => [], 'created_at' => '2026-05-17T16:58:39+06:00']],
        'limit' => 14, 'current' => 5, 'remaining' => 9, 'total_del' => 3,
    ], $over);
}

/**
 * Fake Steadfast: each account signs in with its own token; $search decides the answer per account email.
 *
 * @param  array<string, callable|array>  $search  email => [status, body]
 */
function fakeSteadfast(array $search, array $badPasswords = []): void
{
    Http::fake(function (Request $request) use ($search, $badPasswords) {
        if (str_ends_with($request->url(), '/api/login')) {
            $email = $request['email'];

            return in_array($email, $badPasswords, true)
                ? Http::response(['message' => 'These credentials do not match our records.'], 422)
                : Http::response(['access_token' => 'tok-'.$email]);
        }
        if (str_contains($request->url(), '/api/post/fraud/search')) {
            $email = substr((string) $request->header('Authorization')[0], strlen('Bearer tok-'));
            [$status, $body] = $search[$email] ?? [500, []];

            return Http::response($body, $status);
        }

        return Http::response([], 404);
    });
}

function steadfastAccount(string $email): SteadfastAccount
{
    return SteadfastAccount::query()->create(['email' => $email, 'password' => 'secret-'.$email, 'is_active' => true]);
}

beforeEach(fn () => settings()->set('fraud.mock_courier_enabled', false));

it('reads the delivery record, fraud reports with notes and the daily limit', function () {
    $record = SteadfastAppAccounts::parse(steadfastAnswer());

    expect($record->total)->toBe(4)->and($record->delivered)->toBe(3)->and($record->percent())->toBe(75)
        ->and($record->fraudReports)->toBe(1)
        ->and($record->raw['reports'][0]['note'])->toBe('sample note: did not answer the phone after the parcel was sent')
        ->and($record->raw['reports'][0]['date'])->toBe('2026-05-17')
        ->and($record->raw['estimated'])->toBeTrue();

    expect(SteadfastAppAccounts::parse(steadfastAnswer(['volume_range' => '0', 'delivery_ratio' => 0, 'frauds' => [], 'fraud_count' => 0]))->total)->toBe(0)
        ->and(SteadfastAppAccounts::parse(steadfastAnswer(['delivered_count' => 8, 'cancelled_count' => 2]))->total)->toBe(10);
});

it('moves to the next account when one has used up its checks', function () {
    $first = steadfastAccount('one@shop.test');
    $second = steadfastAccount('two@shop.test');
    fakeSteadfast([
        'one@shop.test' => [429, ['message' => 'limit', 'limit' => 14, 'current' => 14, 'remaining' => 0]],
        'two@shop.test' => [200, steadfastAnswer()],
    ]);

    $result = app(CourierHistoryService::class)->lookup('01812345672');

    expect($result['records']['steadfast']->fraudReports)->toBe(1)
        ->and($first->fresh()->isResting())->toBeTrue()
        ->and($first->fresh()->daily_limit)->toBe(14)
        ->and($second->fresh()->remaining)->toBe(9)
        ->and($second->fresh()->isResting())->toBeFalse();

    // The used-up account is skipped without asking Steadfast again.
    Http::assertSentCount(4); // login one, search one (429), login two, search two
});

it('skips an account for 24 hours once its limit is used up, whatever that limit is', function () {
    $this->freezeSecond();
    $account = steadfastAccount('one@shop.test');
    $other = steadfastAccount('two@shop.test');
    fakeSteadfast([
        'one@shop.test' => [200, steadfastAnswer(['limit' => 10, 'current' => 10, 'remaining' => null])],
        'two@shop.test' => [200, steadfastAnswer(['limit' => 15, 'current' => 3, 'remaining' => 12])],
    ]);
    $service = app(CourierHistoryService::class);

    $service->lookup('01812345672');
    expect($account->fresh()->isResting())->toBeTrue()
        ->and($account->fresh()->exhausted_until->toDateTimeString())->toBe(now()->addDay()->toDateTimeString());

    $service->lookup('01712345675'); // a new number: account one is skipped, account two answers
    expect($other->fresh()->used_today)->toBe(3);

    $this->travel(23)->hours();
    expect(SteadfastAccount::query()->usable()->pluck('email')->all())->toBe(['two@shop.test']);
    $this->travel(1)->hours();
    expect(SteadfastAccount::query()->usable()->pluck('email')->all())->toBe(['one@shop.test', 'two@shop.test']);
});

it('skips an account whose password is wrong and says so on the settings page', function () {
    $bad = steadfastAccount('bad@shop.test');
    steadfastAccount('good@shop.test');
    fakeSteadfast(['good@shop.test' => [200, steadfastAnswer()]], badPasswords: ['bad@shop.test']);

    $result = app(CourierHistoryService::class)->lookup('01812345672');

    expect($result['records'])->toHaveKey('steadfast')
        ->and($bad->fresh()->last_error)->toContain('did not accept');
});

it('uses the official API when every account is used up, and says so when there is none', function () {
    steadfastAccount('one@shop.test')->forceFill(['exhausted_until' => now()->addHours(3)])->save();
    Http::fake(['portal.packzy.com/*' => Http::response(['delivered_count' => 5, 'cancelled_count' => 5])]);

    expect(app(CourierHistoryService::class)->lookup('01812345672')['unavailable'])->toBe(['steadfast']);
    expect(Cache::get('courier-history-paused:steadfast'))->toContain('used their searches');

    Cache::forget('courier-history-paused:steadfast');
    settings()->setMany('fraud', ['steadfast_enabled' => true]);
    settings()->set('couriers.steadfast_api_key', 'k', secret: true);
    settings()->set('couriers.steadfast_secret_key', 's', secret: true);

    $record = app(CourierHistoryService::class)->lookup('01812345672')['records']['steadfast'];
    expect($record->total)->toBe(10);
});

it('shows a saved answer for 10 days without using a check, then deletes it', function () {
    steadfastAccount('one@shop.test');
    fakeSteadfast(['one@shop.test' => [200, steadfastAnswer()]]);
    $service = app(CourierHistoryService::class);

    $service->lookup('01812345672');
    $this->travel(9)->days();
    $again = $service->lookup('01812345672');

    expect($again['saved'])->toBe(['steadfast' => true])
        ->and($again['records']['steadfast']->raw['reports'][0]['note'])->toContain('did not answer the phone');
    Http::assertSentCount(2); // only the first check went to Steadfast

    $this->travel(2)->days();
    $this->artisan('hellosquare:prune')->assertSuccessful();
    expect(CourierHistory::query()->count())->toBe(0);
});

it('lets the owner add several Steadfast accounts, saved encrypted', function () {
    fakeSteadfast([], badPasswords: ['wrong@shop.test']);
    $c = Livewire::actingAs(staff(Role::Admin))->test(CourierRecords::class);

    $c->set('login', 'wrong@shop.test')->set('password', 'nope')->call('addAccount')
        ->assertHasErrors('login');
    expect(SteadfastAccount::query()->count())->toBe(0);

    $c->set('login', 'One@Shop.test')->set('password', 'pass-one')->call('addAccount')->assertHasNoErrors()
        ->set('login', 'two@shop.test')->set('password', 'pass-two')->call('addAccount')->assertHasNoErrors()
        ->assertSee('one@shop.test')->assertSee('two@shop.test');

    expect(SteadfastAccount::query()->pluck('email')->all())->toBe(['one@shop.test', 'two@shop.test'])
        ->and(DB::table('steadfast_accounts')->value('password'))->not->toContain('pass-one')
        ->and(SteadfastAccount::query()->first()->password)->toBe('pass-one');

    $c->set('login', 'two@shop.test')->set('password', 'again')->call('addAccount')->assertHasErrors('login');

    $id = SteadfastAccount::query()->where('email', 'two@shop.test')->value('id');
    $c->call('toggleAccount', 'steadfast', $id)->assertSee('Paused');
    $c->call('removeAccount', 'steadfast', $id);
    expect(SteadfastAccount::query()->count())->toBe(1);
});

it('keeps Steadfast accounts to staff who manage fraud rules', function () {
    $this->actingAs(staff(Role::Sales))->get(adminUrl('settings/courier-records'))->assertForbidden();
    Livewire::actingAs(staff(Role::Sales))->test(CourierRecords::class)->assertForbidden();
});

it('shows several fraud reports newest first, the extra ones behind "Show more"', function () {
    steadfastAccount('one@shop.test');
    $report = fn (string $note, string $date) => ['name' => 'Name : X', 'details' => $note, 'category_labels' => [], 'created_at' => $date.'T10:00:00+06:00'];
    fakeSteadfast(['one@shop.test' => [200, steadfastAnswer(['fraud_count' => 12, 'fraud_reports' => 12, 'frauds' => [
        $report('oldest note', '2026-01-05'), $report('newest note', '2026-06-01'), $report('middle note', '2026-03-10'),
    ]])]]);

    Livewire::actingAs(staff(Role::Sales))->test(CourierCheck::class)
        ->set('phone', '01812345673')->call('check')
        ->assertSee('3 fraud reports')->assertSee('showing 3 of 12')
        ->assertSeeInOrder(['newest note', 'middle note', 'oldest note'])
        ->assertSee('Show 1 more report');
});

it('shows the fraud notes and a warning on the courier check page', function () {
    steadfastAccount('one@shop.test');
    fakeSteadfast(['one@shop.test' => [200, steadfastAnswer(['delivery_ratio' => 100, 'volume_range' => '9'])]]);

    Livewire::actingAs(staff(Role::Sales))->test(CourierCheck::class)
        ->set('phone', '01812345672')->call('check')
        ->assertSee('Be careful')->assertSee('1 fraud report')->assertDontSee('Recommendation:')
        ->assertSee('Delivered 9 · Returned 0 · Total 9')
        ->assertSee('did not answer the phone')->assertSee('17 May 2026');
});

it('says the server is missing its certificate list instead of "not reachable"', function () {
    Http::fake(fn () => throw new ConnectionException('cURL error 60: SSL certificate OpenSSL verify result: unable to get local issuer certificate (20)'));
    $account = SteadfastAccount::create(['email' => 'a@shop.test', 'password' => 'secret12', 'is_active' => true]);

    expect(fn () => (new SteadfastAppAccounts)->testSignIn($account))
        ->toThrow(ProviderUnavailable::class, 'cannot make secure (HTTPS) connections');
});

it('still says "not reachable" for an ordinary connection failure', function () {
    Http::fake(fn () => throw new ConnectionException('cURL error 6: Could not resolve host: packzy.com'));
    $account = SteadfastAccount::create(['email' => 'a@shop.test', 'password' => 'secret12', 'is_active' => true]);

    expect(fn () => (new SteadfastAppAccounts)->testSignIn($account))
        ->toThrow(ProviderUnavailable::class, 'Steadfast is not reachable.');
});

it('shows Steadfast accounts and searches left today on the fraud check page', function () {
    $page = fn () => Livewire::actingAs(staff(Role::Sales))->test(CourierCheck::class);
    $page()->assertDontSee('searches left today'); // no account, no counter

    steadfastAccount('one@shop.test')->forceFill(['daily_limit' => 14, 'used_today' => 5, 'remaining' => 9, 'last_checked_at' => now()])->save();
    steadfastAccount('two@shop.test')->forceFill(['daily_limit' => 10, 'remaining' => 0, 'exhausted_until' => now()->addHours(5), 'last_checked_at' => now()])->save();
    steadfastAccount('three@shop.test')->forceFill(['daily_limit' => 10, 'remaining' => 2, 'last_checked_at' => now()->subDays(2)])->save(); // new day: full limit
    steadfastAccount('off@shop.test')->forceFill(['is_active' => false, 'daily_limit' => 50])->save();

    expect(SteadfastAccount::usageToday())->toBe(['accounts' => 3, 'left' => 19, 'limit' => 34, 'unknown' => 0, 'resting' => 1]);
    $page()->assertSee('3 accounts')->assertSeeText('19 / 34 searches left today');

    steadfastAccount('new@shop.test'); // never used: its limit is not known yet
    $page()->assertSee('4 accounts')->assertSeeText('19+ / 34 searches left today');
});
