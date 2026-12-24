<?php

use App\Domain\Access\Role;
use App\Domain\Messaging\AccountList;
use App\Domain\Messaging\Gateways\HttpSmsGateway;
use App\Domain\Messaging\Models\SmsMessage;
use App\Domain\Messaging\SmsProviders;
use App\Domain\Messaging\SmsService;
use App\Livewire\Admin\Settings\Sms;
use App\Support\PublicHost;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

// Settings → SMS: the owner's own list of providers. No company is built in.

beforeEach(function () {
    Http::preventStrayRequests();
    $this->send = fn (string $text = 'Hi', string $event = 'test', ?string $log = null) => app(SmsService::class)->send('01712345678', $text, $event, logBody: $log);
    $this->page = fn () => Livewire::actingAs(staff(Role::Admin))->test(Sms::class);
});

it('sends as a form, as JSON or in the address', function () {
    Http::fake(['sms.example.com/*' => Http::response(['status' => 'success'])]);
    $text = 'আপনার order & {api_key}'; // a tag inside a message stays text

    $id = smsProvider(['fields' => "to = {phone88}\ntext = {message}\nkey = {api_key}\nfrom = {sender}\ntype = {type}"]);
    expect(($this->send)($text)->status)->toBe('sent');
    Http::assertSent(fn (Request $r) => $r->isForm() && $r->data() === ['to' => '8801712345678', 'text' => $text, 'key' => 'provider-key', 'from' => 'SHOP', 'type' => 'unicode']);

    AccountList::sms()->put($id, ['method' => 'json', 'fields' => "messages.0.to = {phone}\nmessages.0.text = {message}", 'headers' => 'Authorization = Bearer {api_key}']);
    expect(($this->send)($text)->status)->toBe('sent');
    Http::assertSent(fn (Request $r) => $r->isJson() && $r->hasHeader('Authorization', 'Bearer provider-key') && $r->data() === ['messages' => [['to' => '01712345678', 'text' => $text]]]);

    AccountList::sms()->put($id, ['method' => 'get', 'url' => 'https://sms.example.com/{api_key}/send?type=plain', 'headers' => '', 'fields' => "to = {phone}\ntext = {message}"]);
    expect(($this->send)($text)->status)->toBe('sent');
    Http::assertSent(fn (Request $r) => $r->method() === 'GET' && $r->url() === 'https://sms.example.com/provider-key/send?type=plain&to=01712345678&text='.rawurlencode($text));
});

it('works with the sign-in style of global providers: account and secret, +880 numbers, several good answers', function () {
    smsProvider([
        'url' => 'https://sms.example.com/Accounts/{api_key}/Messages.json', 'fields' => "To = {phoneplus}\nFrom = {sender}\nBody = {message}",
        'headers' => 'Authorization = Basic {basic_auth}', 'success' => '"status": "queued" | "status": "accepted"',
    ], 'AC123', 'token456');
    $basic = base64_encode('AC123:token456');
    Http::fake(['sms.example.com/*' => Http::sequence()->push(['status' => 'accepted', 'echo' => $basic.' token456'], 201)->push(['status' => 'failed'], 201)]);

    $sent = ($this->send)();
    expect($sent->status)->toBe('sent')->and(json_encode($sent->provider_response))->not->toContain('token456')->not->toContain($basic);
    expect(($this->send)()->status)->toBe('failed');
    Http::assertSent(fn (Request $r) => $r->url() === 'https://sms.example.com/Accounts/AC123/Messages.json' && $r->hasHeader('Authorization', 'Basic '.$basic) && $r['To'] === '+8801712345678');
});

it('counts a message as sent only when the answer holds the success text, and hides secrets in the log', function () {
    smsProvider();
    Http::fake(['sms.example.com/*' => Http::sequence()
        ->push('{ "Status": "Success", "code": "482913" }')
        ->push(['status' => 'error', 'reason' => 'Low balance for provider-key', 'text' => 'Code 482913'])      // HTTP 200, but refused
        ->push(['status' => 'success'], 401)
        ->push('down', 500)
        ->push(['error' => 'refused', 'echo' => '"status":"success"'])]);
    $send = fn (string $text = 'Code 482913') => ($this->send)($text, 'otp', 'Code ••••••');

    $ok = $send();
    expect($ok->status)->toBe('sent')->and(json_encode($ok->provider_response))->not->toContain('482913');
    $refused = $send();
    expect($refused->status)->toBe('failed')->and($refused->error)->toContain('Low balance')->not->toContain('provider-key')->not->toContain('482913');
    expect($send()->status)->toBe('failed')->and($send()->error)->toBe('Provider HTTP 500');
    // The words of the message itself never count.
    expect($send('"status":"success"')->status)->toBe('failed');
});

it('never calls an address inside the server or its network', function () {
    Http::fake();
    smsProvider(['url' => 'https://internal.example.com/send']);
    expect(($this->send)()->error)->toContain('public website');
    foreach (['http://sms.example.com/send', 'https://localhost/send', 'https://user@sms.example.com/', 'https://{api_key}.example.com/', 'https://sms.example.com:8443/', 'https://sms.example.com@127.0.0.1/'] as $url) {
        expect(HttpSmsGateway::isValidUrl($url))->toBeFalse($url);
    }
    Http::assertNothingSent();

    $real = new PublicHost;
    expect($real->ip('127.0.0.1'))->toBeNull()->and($real->ip('10.0.0.5'))->toBeNull()->and($real->ip('169.254.169.254'))->toBeNull()->and($real->ip('8.8.8.8'))->toBe('8.8.8.8');
});

it('uses the next provider when one fails, in the order of the owner', function () {
    $one = smsProvider(['name' => 'One', 'url' => 'https://one.example.com/']);
    $two = smsProvider(['name' => 'Two', 'url' => 'https://two.example.com/']);
    $order = fn () => array_map(fn ($g) => $g->key(), app(SmsService::class)->gateways());
    $no = ['status' => 'error', 'reason' => 'Low balance'];
    Http::fake([
        'one.example.com/*' => Http::sequence()->push('down', 503)->push($no)->push($no),
        'two.example.com/*' => Http::sequence()->push(['status' => 'success'])->push(['status' => 'success'])->push($no),
    ]);

    // 1. One is down: Two sends it, and the log says so.
    $first = ($this->send)();
    expect($first->status)->toBe('sent')->and($first->provider)->toBe($two)->and($first->error)->toBeNull()
        ->and($first->provider_response['failed_before'])->toBe([$one => 'Provider HTTP 503']);
    ($this->page)()->assertSee('after One failed');
    // 2. While One is paused, the working one goes first.
    expect($order())->toBe([$two, $one]);
    $this->travel(6)->minutes();
    expect($order())->toBe([$one, $two]);
    // 3. A refusal also moves on, but does not pause.
    expect(($this->send)()->provider)->toBe($two)->and(SmsProviders::isPaused($one))->toBeFalse();
    // 4. Both refuse: one failed message that names both.
    $both = ($this->send)();
    expect($both->status)->toBe('failed')->and($both->error)->toContain('One: ')->toContain('Two: ');
    Http::assertSentCount(6);
});

it('stays with one provider when the owner switched the next one off', function () {
    $one = smsProvider(['url' => 'https://one.example.com/']);
    $two = smsProvider(['url' => 'https://two.example.com/']);
    settings()->set('sms.fallback', false);
    Http::fake(['one.example.com/*' => Http::response('down', 503), 'two.example.com/*' => Http::response(['status' => 'success'])]);

    expect(($this->send)()->status)->toBe('failed');
    Http::assertSentCount(1);

    // A provider without its key is skipped; without any provider nothing is sent.
    AccountList::sms()->setSecret($one, 'api_key', null);
    expect(($this->send)()->provider)->toBe($two);
    AccountList::sms()->toggle($one);
    AccountList::sms()->toggle($two);
    expect(app(SmsService::class)->isAvailable())->toBeFalse()->and(($this->send)()->error)->toContain('No SMS provider');
    Http::assertSentCount(2);
});

it('adds, moves, switches and deletes providers', function () {
    $page = ($this->page)()->assertSee('No provider yet')->assertSee('New SMS provider')
        ->set('onlyLog', false)->call('save')->assertHasNoErrors(); // an empty form is not a mistake
    expect(AccountList::sms()->all())->toBe([]);

    $page->set('customUrl', 'https://sms.example.com/send')->set('customSuccess', 'success')->set('apiKey', 'key-one')->set('apiSecret', 'secret-one')->set('senderId', 'SHOP')
        ->call('save')->assertHasNoErrors()->assertSet('apiKey', '')->assertSet('apiSecret', '')->assertDontSee('key-one')->assertDontSee('secret-one')->assertSee('sms.example.com')
        ->call('edit')->assertSet('customUrl', '')->assertSet('editing', '')
        ->set('name', 'Second')->set('customUrl', 'https://two.example.com/send')->set('customSuccess', 'ok')->set('customFields', "to = {phone}\ntext = {message}")->call('save')->assertHasNoErrors();
    [$one, $two] = array_column(AccountList::sms()->all(), 'id');
    expect(AccountList::sms()->secret($one, 'api_key'))->toBe('key-one')->and(app(SmsService::class)->isAvailable())->toBeTrue()
        ->and(json_encode(settings('sms.providers')))->not->toContain('key-one');

    $page->call('move', $two, -1)->call('move', $two, -1)->call('move', 'unknown', 1)->call('toggle', $one)->call('toggle', 'unknown');
    expect(array_column(AccountList::sms()->all(), 'on', 'id'))->toBe([$two => true, $one => false]);

    $page->call('edit', $one)->call('remove', $one)->assertSet('editing', $two)->assertDontSee('sms.example.com');
    expect(array_column(AccountList::sms()->all(), 'id'))->toBe([$two])->and(AccountList::sms()->secret($one, 'api_key'))->toBe('');
    Livewire::actingAs(staff(Role::Sales))->test(Sms::class)->assertForbidden();
});

it('checks the form before saving', function () {
    ($this->page)()->set('customUrl', 'http://sms.example.com')->set('customFields', 'no equals sign')->call('save')
        ->assertHasErrors(['customUrl', 'customFields', 'customSuccess'])
        ->set('customUrl', 'https://sms.example.com/send')->set('customSuccess', 'success')->set('customFields', 'key = {basic_auth}')->call('save')
        ->assertHasErrors(['customFields', 'apiKey', 'apiSecret'])
        ->set('customFields', "to = {phone}\ntext = {message}\nfrom = {sender}")->call('save')->assertHasErrors('senderId');
    expect(AccountList::sms()->all())->toBe([]);
});

it('never sends a saved key to another website', function () {
    $id = smsProvider(secret: 'old-secret');
    $page = ($this->page)()->set('customUrl', 'https://sms.example.com/v2/send')->call('save')->assertHasNoErrors()
        ->set('customUrl', 'https://other.example.net/send')->call('save')->assertHasErrors('apiKey');
    expect(AccountList::sms()->find($id)['url'])->toBe('https://sms.example.com/v2/send')->and(AccountList::sms()->secret($id, 'api_key'))->toBe('provider-key');

    $page->set('customFields', "to = {phone}\ntext = {message}")->call('save')->assertHasNoErrors();
    expect(AccountList::sms()->secret($id, 'api_key'))->toBe('')->and(AccountList::sms()->secret($id, 'api_secret'))->toBe('');
});

it('tests the provider on the page, and retries through the ones that are on now', function () {
    smsProvider(['url' => 'https://one.example.com/']);
    $two = smsProvider();
    AccountList::sms()->toggle($two);
    Http::fake(['sms.example.com/*' => Http::response(['status' => 'success']), 'one.example.com/*' => Http::response(['status' => 'error'])]);

    $page = ($this->page)()->call('edit', $two)->set('testPhone', '01712345678')->call('sendTest')->assertHasNoErrors()->assertSee('Sent through');
    expect(SmsMessage::query()->sole()->provider)->toBe($two);
    $page->call('edit')->call('sendTest')->assertSee('Save the provider first');

    $failed = ($this->send)();
    expect($failed->status)->toBe('failed');
    AccountList::sms()->toggle($two);
    $page->call('retry', $failed->id);
    expect($failed->fresh()->status)->toBe('sent')->and($failed->fresh()->provider)->toBe($two);
});
