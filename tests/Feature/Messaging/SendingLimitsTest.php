<?php

use App\Domain\Access\Models\AuditLog;
use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Fraud\OtpException;
use App\Domain\Fraud\OtpService;
use App\Domain\Messaging\AccountList;
use App\Domain\Messaging\Jobs\SendOrderEmail;
use App\Domain\Messaging\Jobs\SendTelegramNote;
use App\Domain\Messaging\MailAccounts;
use App\Domain\Messaging\Models\EmailMessage;
use App\Domain\Messaging\Models\SmsMessage;
use App\Domain\Messaging\SendingLimits;
use App\Domain\Messaging\SmsParts;
use App\Domain\Messaging\SmsService;
use App\Domain\Messaging\SmsTemplates;
use App\Domain\Orders\Models\Order;
use App\Domain\Reports\Attention;
use App\Domain\Settings\SiteSettings;
use App\Domain\Shipping\Models\District;
use App\Livewire\Admin\Settings\Email;
use App\Livewire\Admin\Settings\Sms;
use Database\Seeders\LocationSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

// Settings → SMS and Settings → Email: limits per day, week and month, and the SMS budget.

beforeEach(function () {
    $this->travelTo('2026-12-16 10:00:00'); // a Wednesday
    settings()->set('sms.limit_reserve', 0);
    settings()->set('mail.limit_reserve', 0);
    $this->sms = fn (string $event = 'order_shipped', string $text = 'Hi') => app(SmsService::class)->send('01712345678', $text, $event);
    $this->okSms = fn () => Http::fake(['*' => Http::response(['status' => 'success'])]);
    $this->used = fn (string $id): int => (int) DB::table('sending_usage')->where('account', $id)->sum('units');

    // Two email accounts; the "servers" write down who was asked.
    $this->log = $log = new ArrayObject;
    $this->down = $down = new ArrayObject;
    Mail::extend('smtp', fn (array $config) => new class($config['host'], $log, $down) extends AbstractTransport
    {
        public function __construct(private string $host, private ArrayObject $log, private ArrayObject $down)
        {
            parent::__construct();
        }

        protected function doSend(SentMessage $message): void
        {
            if (in_array($this->host, (array) $this->down, true)) {
                throw new TransportException('Refused');
            }
            $this->log->append($this->host);
        }

        public function __toString(): string
        {
            return $this->host;
        }
    });
    $this->mailAccounts = function (array $one, array $two = []): array {
        settings()->setMany('mail', ['mailer' => 'smtp', 'from_address' => 'shop@example.com']);
        $ids = [AccountList::mail()->put('', ['host' => 'one', 'port' => 587, 'encryption' => 'tls', ...$one]), AccountList::mail()->put('', ['host' => 'two', 'port' => 587, 'encryption' => 'tls', ...$two])];
        SiteSettings::apply(app());
        MailAccounts::purge();

        return $ids;
    };
    $this->mail = fn () => Mail::raw('Hi', fn ($m) => $m->to('a@example.com')->subject('Hi'));
    $this->order = function (): Order {
        $this->seed(LocationSeeder::class);
        $p = Product::query()->firstOrCreate(['slug' => 'oil'], ['type' => 'simple', 'name' => 'Oil', 'price' => 50000, 'status' => 'active', 'published_at' => now()->subDay()]);
        $p->forceFill(['stock' => 50])->save();

        return app(PlaceOrder::class)->handle(new OrderRequest(
            checkoutToken: (string) Str::uuid(), items: [['product_id' => $p->id, 'variant_id' => null, 'quantity' => 1]],
            name: 'Rahima', phone: '01712345678', address: 'House 1', email: 'buyer@example.com',
            districtId: District::query()->where('name', 'Dhaka')->value('id'), thanaId: null,
        ))->fresh();
    };
});

it('counts long and Bangla texts the way SMS companies charge them', function (string $text, int $parts) {
    expect(SmsParts::count($text))->toBe($parts);
})->with([
    'empty' => ['', 1], '160 letters' => [str_repeat('a', 160), 1], '161 letters' => [str_repeat('a', 161), 2], '307 letters' => [str_repeat('a', 307), 3],
    'brackets count twice' => [str_repeat('[', 81), 2], '70 Bangla' => [str_repeat('অ', 70), 1], '71 Bangla' => [str_repeat('অ', 71), 2],
    'one ৳ makes it Unicode' => [str_repeat('a', 70).'৳', 2], 'an emoji takes two' => [str_repeat('😀', 36), 2],
]);

it('writes money so that an English SMS stays cheap', function () {
    settings()->set('sms.language', 'en');
    $text = SmsTemplates::render('order_shipped', ($this->order)());
    expect($text)->toContain('Tk ')->not->toContain('৳')->and(SmsParts::isPlain($text))->toBeTrue();
    foreach (SmsTemplates::events() as $event => $def) {
        expect(SmsParts::isPlain($def['en']))->toBeTrue($event);
    }
    settings()->set('sms.language', 'bn');
    expect(SmsTemplates::render('order_shipped', ($this->order)()))->toContain('৳');
});

it('uses the next SMS provider when one is full, and the first again in the next day, week and month', function () {
    ($this->okSms)();
    $one = smsProvider(['name' => 'One', 'limit_day' => 2, 'limit_week' => 3, 'limit_month' => 4]);
    $two = smsProvider(['name' => 'Two']);
    $through = fn () => ($this->sms)()->provider;

    expect([$through(), $through(), $through()])->toBe([$one, $one, $two]);
    $this->travelTo('2026-12-17 10:00:00');
    expect([$through(), $through()])->toBe([$one, $two]);       // third of the week
    $this->travelTo('2026-12-19 00:00:01');                      // Saturday: a new week
    expect([$through(), $through()])->toBe([$one, $two]);       // fourth of the month
    $this->travelTo('2027-01-01 00:00:01');
    expect([$through(), $through(), $through()])->toBe([$one, $one, $two]);
});

it('lets the owner choose the first day of the week and of the month', function () {
    ($this->okSms)();
    settings()->set('sms.limit_week_start', 1);
    $id = smsProvider(['limit_week' => 1, 'limit_month' => 3, 'month_day' => 20]);
    $status = fn () => ($this->sms)()->status;
    expect([$status(), $status()])->toBe(['sent', 'limited']);
    $this->travelTo('2026-12-19 10:00:00');
    expect($status())->toBe('limited');
    $this->travelTo('2026-12-21 10:00:00'); // Monday, and after the 20th
    expect([$status(), $status()])->toBe(['sent', 'limited']);
    $row = SendingLimits::sms()->status(AccountList::sms()->find($id));
    expect($row['text'])->toBe('This week 1 of 1 · This month 1 of 3')->and($row['full'])->toBe('Full until 28 Dec');
});

it('stops at the limit too when only the first account may be used', function () {
    ($this->okSms)();
    settings()->set('sms.fallback', false);
    smsProvider(['limit_day' => 1]);
    smsProvider();
    expect([($this->sms)()->status, ($this->sms)()->status])->toBe(['sent', 'limited']);
    Http::assertSentCount(1);
});

it('counts parts, and gives the place back when sending fails', function () {
    $id = smsProvider(['limit_day' => 3]);
    Http::fake(['*' => Http::sequence()->push(['status' => 'error'])->push(['status' => 'success'])->push(['status' => 'success'])]);
    expect(($this->sms)()->status)->toBe('failed')->and(($this->used)($id))->toBe(0);
    expect(($this->sms)(text: str_repeat('অ', 100))->status)->toBe('sent')->and(($this->used)($id))->toBe(2);
    expect(($this->sms)(text: str_repeat('অ', 100))->status)->toBe('limited')->and(($this->sms)()->status)->toBe('sent');
    expect(($this->used)($id))->toBe(3);
});

it('stops all SMS at the monthly budget, also with a provider that has no limit', function () {
    ($this->okSms)();
    settings()->set('sms.budget_month', 100); // ৳1
    smsProvider(['price' => 36, 'limit_day' => 1]);
    smsProvider(['price' => 40]);
    expect(array_map(fn () => ($this->sms)()->status, range(1, 3)))->toBe(['sent', 'sent', 'limited'])
        ->and(SendingLimits::sms()->budget()['used'])->toBe(76);
    $this->travelTo('2027-01-01 08:00:00');
    expect(($this->sms)()->status)->toBe('sent');
});

it('keeps a part for verification codes, and then says that codes cannot be sent', function () {
    ($this->okSms)();
    settings()->set('sms.limit_reserve', 20);
    smsProvider(['limit_day' => 5]);
    expect(array_map(fn () => ($this->sms)()->status, range(1, 5)))->toBe(['sent', 'sent', 'sent', 'sent', 'limited']);
    $sms = app(SmsService::class);
    expect($sms->canSendCodes())->toBeTrue();
    app(OtpService::class)->send('01812345678', 'checkout');
    expect(SmsMessage::query()->latest('id')->first())->event->toBe('otp')->status->toBe('sent')->and($sms->canSendCodes())->toBeFalse();
    expect(fn () => app(OtpService::class)->send('01912345678', 'checkout'))->toThrow(OtpException::class);
});

it('sends order SMS later when the owner wants that, but never an old one or a staff message', function () {
    ($this->okSms)();
    settings()->set('sms.limit_when_full', 'wait');
    settings()->set('sms.notify_order_shipped', true);
    $id = smsProvider(['limit_day' => 1]);
    ($this->sms)();
    $waiting = ($this->sms)();
    expect($waiting->status)->toBe('waiting')->and(($this->sms)('test')->status)->toBe('limited');

    $this->artisan('ecom:send-waiting')->assertSuccessful();
    expect($waiting->fresh()->status)->toBe('waiting');
    $this->travelTo('2026-12-17 00:05:00');
    $this->artisan('ecom:send-waiting')->assertSuccessful();
    expect($waiting->fresh()->status)->toBe('sent')->and(($this->used)($id))->toBe(2);

    $old = ($this->sms)();
    $this->travelTo('2026-12-19 10:00:00');
    $this->artisan('ecom:send-waiting')->assertSuccessful();
    expect($old->fresh()->status)->toBe('limited');
});

it('uses the next email account when one is full, and counts every email', function () {
    [$one, $two] = ($this->mailAccounts)(['limit_day' => 2], ['limit_day' => 1]);
    ($this->mail)();
    ($this->mail)();
    ($this->mail)();
    expect((array) $this->log)->toBe(['one', 'one', 'two'])->and(($this->used)($one))->toBe(2)->and(($this->used)($two))->toBe(1);
    expect(fn () => ($this->mail)())->toThrow(TransportException::class);
    $this->travelTo('2026-12-17 10:00:00');
    MailAccounts::purge(); // a new request; an open mailer passes over an account that refused for a minute
    ($this->mail)();
    expect((array) $this->log)->toBe(['one', 'one', 'two', 'one']);
});

it('counts for the account that really sent the email', function () {
    [$one, $two] = ($this->mailAccounts)(['limit_day' => 5], ['limit_day' => 5]);
    $this->down->append('one');
    ($this->mail)();
    expect((array) $this->log)->toBe(['two'])->and(($this->used)($one))->toBe(0)->and(($this->used)($two))->toBe(1);
});

it('keeps order emails until there is room, and leaves room for password resets', function () {
    settings()->set('mail.notify_order_placed', true);
    settings()->set('mail.limit_reserve', 50);
    ($this->mailAccounts)(['limit_day' => 2]);
    AccountList::mail()->toggle(AccountList::mail()->all()[1]['id']);
    SiteSettings::apply(app());
    MailAccounts::purge();
    ($this->order)();
    ($this->order)();
    expect(EmailMessage::query()->orderBy('id')->pluck('status')->all())->toBe(['sent', 'waiting']);
    ($this->mail)(); // not an order email: may use the rest
    expect((array) $this->log)->toHaveCount(2);

    $this->travelTo('2026-12-17 08:00:00');
    $this->artisan('ecom:send-waiting')->assertSuccessful();
    expect(EmailMessage::query()->pluck('status')->all())->toBe(['sent', 'sent'])->and((array) $this->log)->toHaveCount(3);
});

it('skips order emails when the owner wants that, and gives up on old ones', function () {
    settings()->set('mail.notify_order_placed', true);
    [, $two] = ($this->mailAccounts)(['limit_day' => 1]);
    AccountList::mail()->toggle($two);
    ($this->order)();
    ($this->order)();
    $waiting = EmailMessage::query()->where('status', 'waiting')->sole();
    $this->travelTo('2026-12-18 08:00:00');
    $this->artisan('ecom:send-waiting')->assertSuccessful();
    expect($waiting->fresh()->status)->toBe('limited');

    settings()->set('mail.limit_when_full', 'skip');
    ($this->order)();
    ($this->order)();
    expect(EmailMessage::query()->latest('id')->first()->status)->toBe('limited');
});

it('finds the job of a waiting email again', function () {
    expect(SendOrderEmail::fromKey('order.12.order_placed'))->orderId->toBe(12)->event->toBe('order_placed')->requestId->toBeNull()
        ->and(SendOrderEmail::fromKey('order.12.request_answered.7.approved'))->requestId->toBe(7)->answer->toBe('approved')
        ->and(SendOrderEmail::fromKey('something else'))->toBeNull();
});

it('warns once when a limit is nearly used and once when it is full, in the bell too', function () {
    ($this->okSms)();
    Queue::fake([SendTelegramNote::class]);
    smsProvider(['name' => 'Green <b>', 'limit_day' => 5]);
    $admin = staff(Role::Admin);
    $this->actingAs($admin);
    foreach (range(1, 3) as $i) {
        ($this->sms)();
    }
    Queue::assertNothingPushed();
    expect(SendingLimits::sms()->warnings()['count'])->toBe(0);
    foreach (range(1, 4) as $i) {
        ($this->sms)();
    }
    $notes = Queue::pushed(SendTelegramNote::class)->map(fn ($job) => $job->html)->all();
    expect($notes)->toHaveCount(2)->and($notes[0])->toContain('Almost full', 'Green &lt;b&gt;', '4 of 5', '17 Dec')->and($notes[1])->toContain('Nothing more is sent');
    expect(Attention::for($admin)->counts()['sms_limit'])->toBe(1);
    $this->travelTo('2026-12-17 10:00:00');
    expect(SendingLimits::sms()->warnings()['count'])->toBe(0);
});

it('saves the limits and choices of an SMS provider, and shows what is used', function () {
    ($this->okSms)();
    $id = smsProvider(['url' => 'https://api.bdbulksms.net/api.php']);
    $page = Livewire::actingAs(staff(Role::Admin))->test(Sms::class)
        ->assertSet('limitDay', '')->assertSet('budget', '');
    $page->set('limitDay', '20')->set('limitMonth', '250')->set('price', '0.36')->set('budget', '100')->set('limitWeek', '90')->set('whenFull', 'wait')->set('waitHours', '12')->set('reserve', '30')->set('budgetDay', '5')->call('save')->assertHasNoErrors();
    expect(AccountList::sms()->find($id))->toMatchArray(['limit_day' => 20, 'limit_week' => 90, 'limit_month' => 250, 'price' => 36, 'month_day' => 1])
        ->and(settings('sms.budget_month'))->toBe(10000)->and(settings('sms.budget_month_day'))->toBe(5)
        ->and(settings('sms.limit_when_full'))->toBe('wait')->and(settings('sms.limit_wait_hours'))->toBe(12)->and(settings('sms.limit_reserve'))->toBe(30);
    expect(json_encode(AuditLog::query()->latest('id')->first()->toArray()))->toContain('limit_day', 'budget_month');

    ($this->sms)();
    Livewire::actingAs(staff(Role::Admin))->test(Sms::class)->assertSee('Today 1 of 20')->assertSee('Used ৳0.36 of ৳100')
        ->set('limitDay', '')->set('budget', '')->call('save')->assertHasNoErrors();
    expect(AccountList::sms()->find($id)['limit_day'])->toBeNull()->and(settings('sms.budget_month'))->toBe(0);
});

it('refuses wrong limits, and people without the permission', function () {
    smsProvider();
    Livewire::actingAs(staff(Role::Admin))->test(Sms::class)
        ->set('limitDay', '-1')->set('monthDay', '31')->set('price', '0.305')->set('budget', 'abc')->set('reserve', '100')->set('warnAt', '0')->set('whenFull', 'x')->set('weekStart', '9')->set('waitHours', '999')
        ->call('save')->assertHasErrors(['limitDay', 'monthDay', 'price', 'budget', 'reserve', 'warnAt', 'whenFull', 'weekStart', 'waitHours']);
    Livewire::actingAs(staff(Role::Moderator))->test(Sms::class)->assertForbidden();
    Livewire::actingAs(staff(Role::Moderator))->test(Email::class)->assertForbidden();
});

it('shows the suggested savings before anything is saved', function () {
    settings()->set('sms.language', 'bn');
    settings()->set('sms.notify_order_placed', true);
    $page = Livewire::actingAs(staff(Role::Admin))->test(Sms::class)->call('suggestSavings')
        ->assertSet('language', 'en')->assertSee('Message language: English')->assertSee('Not saved yet');
    expect(settings('sms.language'))->toBe('bn')->and(SmsTemplates::isEnabled('order_placed'))->toBeTrue();
    $page->call('save')->assertHasNoErrors()->assertDontSee('Not saved yet');
    expect(settings('sms.language'))->toBe('en');
    foreach (array_keys(SmsTemplates::events()) as $event) {
        expect(SmsTemplates::isEnabled($event))->toBe(in_array($event, ['order_shipped', 'order_cancelled'], true));
    }
});

it('saves the limits of an email account and shows a full one', function () {
    [$one] = ($this->mailAccounts)([]);
    $page = Livewire::actingAs(staff(Role::SuperAdmin))->test(Email::class)->assertSee('Today 0, no limit')
        ->set('limitDay', '1')->set('limitMonth', '2900')->set('whenFull', 'skip')->call('save')->assertHasNoErrors();
    expect(AccountList::mail()->find($one))->toMatchArray(['limit_day' => 1, 'limit_month' => 2900])->and(settings('mail.limit_when_full'))->toBe('skip');
    $page->call('sendTest')->assertSet('testOk', true)->assertSee('Full until tomorrow')
        ->call('sendTest')->assertSet('testOk', false)->assertSee('sending limit of this account');
});

it('forgets old counts', function () {
    foreach (['2025-01-01', '2026-12-01'] as $day) {
        DB::table('sending_usage')->insert(['channel' => 'sms', 'account' => 'x', 'day' => $day, 'units' => 1]);
    }
    $this->artisan('ecom:prune')->assertSuccessful();
    expect(DB::table('sending_usage')->pluck('day')->all())->toBe(['2026-12-01']);
});
