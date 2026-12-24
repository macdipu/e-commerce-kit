<?php

use App\Domain\Access\Role;
use App\Domain\Messaging\AccountList;
use App\Domain\Messaging\MailAccounts;
use App\Domain\Messaging\OrderEmails;
use App\Domain\Settings\SiteSettings;
use App\Livewire\Admin\Settings\Email;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

// Settings → Email: any number of SMTP accounts, tried one after the other.

beforeEach(function () {
    $this->log = $log = new ArrayObject;
    $this->down = $down = new ArrayObject;
    // Stands in for the real mail servers: writes down who was asked, and fails for the hosts in $down.
    Mail::extend('smtp', fn (array $config) => new class($config['host'], $log, $down) extends AbstractTransport
    {
        public function __construct(private string $host, private ArrayObject $log, private ArrayObject $down)
        {
            parent::__construct();
        }

        protected function doSend(SentMessage $message): void
        {
            $this->log->append($this->host);
            if (in_array($this->host, (array) $this->down, true)) {
                throw new TransportException('Daily limit reached at '.$this->host);
            }
        }

        public function __toString(): string
        {
            return $this->host;
        }
    });
    settings()->setMany('mail', ['mailer' => 'smtp', 'from_address' => 'shop@example.com']);
    [$this->one, $this->two, $this->three] = array_map(fn ($name) => AccountList::mail()->put('', ['host' => $name.'.example.com', 'port' => 587, 'encryption' => 'tls']), ['one', 'two', 'three']);
    $this->send = function () {
        SiteSettings::apply(app());
        MailAccounts::purge();
        $this->log->exchangeArray([]);
        Mail::raw('Hi', fn ($m) => $m->to('customer@example.com')->subject('Hi'));

        return (array) $this->log;
    };
});

it('uses the next account when one fails, in the order of the owner', function () {
    expect(($this->send)())->toBe(['one.example.com']);
    AccountList::mail()->move($this->three, -1);
    AccountList::mail()->move($this->three, -1);
    expect(($this->send)())->toBe(['three.example.com']);
    $this->down->exchangeArray(['three.example.com', 'one.example.com']);
    expect(($this->send)())->toBe(['three.example.com', 'one.example.com', 'two.example.com']);

    AccountList::mail()->toggle($this->one);
    expect(($this->send)())->toBe(['three.example.com', 'two.example.com']);

    settings()->set('mail.fallback', false);
    expect(fn () => ($this->send)())->toThrow(TransportException::class, 'Daily limit')->and((array) $this->log)->toBe(['three.example.com']);
});

it('says so when every account failed', function () {
    $this->down->exchangeArray(['one.example.com', 'two.example.com', 'three.example.com']);
    expect(fn () => ($this->send)())->toThrow(TransportException::class)
        ->and(MailAccounts::reason('All transports failed.'))->toContain('Every email account failed');
});

it('keeps the account of a shop that had only one', function () {
    settings()->forget('mail.accounts');
    settings()->set('mail.host', 'old.example.com');
    settings()->set('mail.password', 'old-pass', secret: true);
    expect(OrderEmails::canSend())->toBeTrue()->and(($this->send)())->toBe(['old.example.com'])
        ->and(config('mail.mailers.'.config('mail.default').'.password'))->toBe('old-pass');

    Livewire::actingAs(staff(Role::SuperAdmin))->test(Email::class)->assertSet('host', 'old.example.com')
        ->call('edit')->set('host', 'new.example.com')->set('password', 'fresh-secret')->call('save')->assertHasNoErrors()->assertDontSee('fresh-secret');
    [$old, $new] = AccountList::mail()->all();
    expect($old['host'])->toBe('old.example.com')->and(AccountList::mail()->secret($old['id'], 'password'))->toBe('old-pass')
        ->and(AccountList::mail()->secret($new['id'], 'password'))->toBe('fresh-secret')->and(config('mail.default'))->toBe(MailAccounts::FAILOVER);

    AccountList::mail()->remove($old['id']);
    expect(settings('mail.password'))->toBeNull()->and(array_column(AccountList::mail()->all(), 'host'))->toBe(['new.example.com']);
});

it('keeps each password with its own server', function () {
    AccountList::mail()->setSecret($this->one, 'password', 'pass-one');
    AccountList::mail()->setSecret($this->two, 'password', 'pass-two');

    Livewire::actingAs(staff(Role::SuperAdmin))->test(Email::class)->assertSet('host', 'one.example.com')
        ->call('edit', $this->two)->assertSet('host', 'two.example.com')->assertSet('password', '')->assertDontSee('pass-two')
        ->set('host', 'new.example.com')->call('save')->assertHasNoErrors();
    expect(AccountList::mail()->secret($this->one, 'password'))->toBe('pass-one')->and(AccountList::mail()->secret($this->two, 'password'))->toBe('')
        ->and(array_column(AccountList::mail()->all(), 'host'))->toBe(['one.example.com', 'new.example.com', 'three.example.com']);
});

it('tests the account on the page, and stops when every account is off', function () {
    $page = Livewire::actingAs(staff(Role::SuperAdmin))->test(Email::class)->call('edit', $this->two)->call('toggle', $this->two)
        ->call('sendTest')->assertSet('testOk', true)->assertSee('through two.example.com');
    expect((array) $this->log)->toBe(['two.example.com']);
    $page->call('edit')->call('sendTest')->assertSet('testOk', false);

    $page->call('toggle', $this->one)->call('remove', $this->three)->call('move', $this->two, -1);
    expect(OrderEmails::canSend())->toBeFalse()->and(array_column(AccountList::mail()->all(), 'id'))->toBe([$this->two, $this->one]);
    Livewire::actingAs(staff(Role::Sales))->test(Email::class)->assertForbidden();
});
