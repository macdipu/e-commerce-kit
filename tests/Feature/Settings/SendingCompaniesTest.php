<?php

use App\Domain\Access\Role;
use App\Domain\Messaging\AccountList;
use App\Domain\Messaging\Gateways\HttpSmsGateway;
use App\Domain\Messaging\SendingCompanies;
use App\Domain\Messaging\SmsProviders;
use App\Livewire\Admin\Settings\Email;
use App\Livewire\Admin\Settings\Sms;
use App\Support\PublicHost;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

// "Which company?" on Settings → SMS and Settings → Email.

beforeEach(function () {
    Http::preventStrayRequests();
    $this->sms = fn () => Livewire::actingAs(staff(Role::Admin))->test(Sms::class);
    $this->mail = fn () => Livewire::actingAs(staff(Role::SuperAdmin))->test(Email::class);
    app()->instance(PublicHost::class, new class extends PublicHost
    {
        public function ip(string $host): ?string
        {
            return '93.184.215.14';
        }
    });
});

it('starts with only the choice, with Custom last', function () {
    ($this->sms)()->assertSet('company', '')->assertSeeInOrder(['Which company?', 'Green Web', 'Alpha SMS', 'Bulk SMS BD', 'Twilio', 'Custom'])->assertDontSee('API address')
        ->set('company', 'custom')->assertSee('API address')->assertDontSee('Technical details');
    ($this->mail)()->assertSet('company', '')->assertSeeInOrder(['Which company?', 'Brevo', 'Resend', 'SMTP2GO', 'Gmail', 'Zoho Mail', 'Custom'])->assertDontSee('Encryption')
        ->set('company', 'custom')->assertSee('Encryption');
});

it('needs only a key, and sends what the SMS company expects', function (string $company, array $typed, string $answer, string $url, array $data) {
    $page = ($this->sms)()->set('company', $company)->assertSee('Technical details');
    foreach ($typed as $box => $value) {
        $page->set($box, $value);
    }
    $page->call('save')->assertHasNoErrors()->assertSet('company', $company);
    [$row] = AccountList::sms()->all();
    expect($row['name'])->toBe(SendingCompanies::sms()[$company]['label'])->and($row['limit_day'])->toBeNull()->and($row['limit_month'])->toBeNull()->and($row['price'])->toBeNull();

    Http::fake(['*' => Http::sequence()->push($answer)->push('{"error":"refused"}')]);
    $gateway = SmsProviders::gateway($row);
    expect($gateway->isConfigured())->toBeTrue()->and($gateway->send('01712345678', 'Hi')->success)->toBeTrue()->and($gateway->send('01712345678', 'Hi')->success)->toBeFalse();
    Http::assertSent(fn (Request $r) => $r->isForm() && $r->url() === $url && $r->data() == $data);
})->with([
    'Green Web' => ['greenweb', ['apiKey' => 'k'], 'Ok: SMS Sent Successfully To +8801712345678', 'https://api.bdbulksms.net/api.php', ['token' => 'k', 'to' => '+8801712345678', 'message' => 'Hi']],
    'Alpha SMS' => ['alpha', ['apiKey' => 'k'], '{"error":0,"msg":"Request successfully submitted","data":{"request_id":1}}', 'https://api.sms.net.bd/sendsms', ['api_key' => 'k', 'to' => '8801712345678', 'msg' => 'Hi']],
    'Alpha SMS with a sender' => ['alpha', ['apiKey' => 'k', 'senderId' => 'SHOP'], '{"error":0,"msg":"Request successfully submitted"}', 'https://api.sms.net.bd/sendsms', ['api_key' => 'k', 'to' => '8801712345678', 'msg' => 'Hi', 'sender_id' => 'SHOP']],
    'Bulk SMS BD' => ['bulksmsbd', ['apiKey' => 'k', 'senderId' => '8809'], '{"response_code":202,"success_message":"SMS Submitted Successfully"}', 'https://bulksmsbd.net/api/smsapi', ['api_key' => 'k', 'senderid' => '8809', 'number' => '8801712345678', 'message' => 'Hi', 'type' => 'text']],
    'Twilio' => ['twilio', ['apiKey' => 'AC1', 'apiSecret' => 's', 'senderId' => '+15551234567'], '{"sid":"SM1","status":"queued"}', 'https://api.twilio.com/2010-04-01/Accounts/AC1/Messages.json', ['To' => '+8801712345678', 'From' => '+15551234567', 'Body' => 'Hi']],
]);

it('says what is missing', function () {
    ($this->sms)()->set('company', 'twilio')->call('save')->assertHasErrors(['apiKey', 'apiSecret', 'senderId']);
    ($this->sms)()->set('company', 'greenweb')->call('save')->assertHasErrors('apiKey')->assertHasNoErrors('senderId');
    expect(AccountList::sms()->all())->toBe([]);
});

it('takes the sender line of Alpha SMS away again', function () {
    $page = ($this->sms)()->set('company', 'alpha')->set('apiKey', 'k')->set('senderId', 'SHOP')->call('save')->assertHasNoErrors();
    expect(AccountList::sms()->all()[0]['fields'])->toContain('sender_id = {sender}');
    $page->set('senderId', '')->call('save')->assertHasNoErrors();
    expect(AccountList::sms()->all()[0]['fields'])->not->toContain('sender');
});

it('fills in every email service, and shows its plan without setting a limit', function () {
    foreach (SendingCompanies::mail() as $key => $company) {
        $page = ($this->mail)()->call('edit')->set('company', $key)->assertSet('host', $company['hosts'][0])->assertSet('limitDay', '')->assertSet('limitMonth', '');
        $company['plan'] ? $page->assertSee('* '.$company['plan']) : $page->assertDontSee('Plans change');
    }
    ($this->mail)()->set('company', 'resend')->assertDontSee('&amp;quot;', false)->assertSee('Choose “Send with SMTP” below')->assertSet('username', 'resend')->set('password', 're_key')->call('save')->assertHasNoErrors()->assertDontSee('re_key');
    [$row] = AccountList::mail()->all();
    expect($row)->toMatchArray(['host' => 'smtp.resend.com', 'port' => 587, 'username' => 'resend', 'limit_day' => null])
        ->and(AccountList::mail()->secret($row['id'], 'password'))->toBe('re_key');
});

it('never gives a key to another company', function () {
    $page = ($this->sms)()->set('company', 'greenweb')->set('apiKey', 'typed-key')->set('company', 'alpha')->assertSet('apiKey', '')->assertSet('name', 'Alpha SMS')
        ->set('apiKey', 'alpha-key')->call('save')->assertHasNoErrors();
    $page->set('company', 'greenweb')->call('save')->assertHasErrors('apiKey');
    expect(AccountList::sms()->all()[0]['url'])->toBe('https://api.sms.net.bd/sendsms');

    $mail = ($this->mail)()->set('company', 'resend')->set('password', 're_key')->call('save');
    $mail->set('company', 'brevo')->set('username', 'me')->call('save')->assertHasNoErrors();
    [$row] = AccountList::mail()->all();
    expect($row['host'])->toBe('smtp-relay.brevo.com')->and(AccountList::mail()->secret($row['id'], 'password'))->toBe('');
});

it('recognises saved accounts, keeps limits, and treats unknown values as Custom', function () {
    $id = smsProvider(['url' => 'https://api.bdbulksms.net/api.php', 'limit_day' => 7]);
    $other = smsProvider(['name' => 'Mine']);
    ($this->sms)()->assertSet('company', 'greenweb')->set('company', 'alpha')->assertSet('limitDay', '7')
        ->call('edit', $other)->assertSet('company', 'custom')->set('company', 'nonsense')->assertSet('company', 'custom')->assertSet('customUrl', 'https://sms.example.com/send')
        ->call('edit', $id)->assertSet('company', 'greenweb');
});

it('has a correct entry for every SMS company', function (array $company) {
    expect(HttpSmsGateway::isValidUrl($company['fill']['customUrl']))->toBeTrue()
        ->and(HttpSmsGateway::parse($company['fill']['customFields']))->not->toBeNull()
        ->and(str_contains($company['fill']['customFields'], '{sender}'))->toBe($company['sender'] === 'required')
        ->and(HttpSmsGateway::needs(implode(' ', $company['fill']), 'api_secret'))->toBe($company['secret'] !== null);
})->with(fn () => array_map(fn (array $c) => [$c], SendingCompanies::sms()));
