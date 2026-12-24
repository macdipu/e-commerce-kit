<?php

namespace App\Livewire\Admin\Settings;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Messaging\AccountList;
use App\Domain\Messaging\Gateways\HttpSmsGateway;
use App\Domain\Messaging\Models\SmsMessage;
use App\Domain\Messaging\SmsProviders;
use App\Domain\Messaging\SmsService;
use App\Domain\Messaging\SmsTemplates;
use App\Domain\Settings\AppMode;
use App\Domain\Settings\SettingsRepository;
use App\Domain\Support\Phone;
use App\Livewire\Admin\Settings\Concerns\HasAccountList;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts::admin')]
#[Title('SMS')]
class Sms extends Component
{
    use HasAccountList, WithPagination;

    /** The owner's own name for the provider. */
    public string $name = '';

    /** Never filled from the database; empty = keep the saved one. Only some providers have a second secret. */
    public string $apiSecret = '';

    /** Demo shops: only write messages to the log. */
    public bool $onlyLog = false;

    public string $apiKey = '';

    public string $senderId = '';

    /** "Other provider": how to talk to it, copied from its API page. */
    public string $customUrl = '';

    public string $customMethod = 'form';

    public string $customFields = '';

    public string $customHeaders = '';

    public string $customSuccess = '';

    public string $language = 'bn';

    /** event => bool */
    public array $toggles = [];

    /** "{event}_{locale}" => text */
    public array $templates = [];

    public string $testPhone = '';

    public ?string $testResult = null;

    public function mount(SettingsRepository $s): void
    {
        $this->authorize(P::ManageSms->value);
        $this->fallback = SmsProviders::fallback();
        $this->onlyLog = app(SmsService::class)->onlyLogs();
        $this->edit((string) (AccountList::sms()->all()[0]['id'] ?? ''));
        $this->language = (string) $s->get('sms.language', 'bn');
        foreach (SmsTemplates::events() as $event => $def) {
            $this->toggles[$event] = SmsTemplates::isEnabled($event);
            foreach (['bn', 'en'] as $locale) {
                $this->templates[$event.'_'.$locale] = SmsTemplates::text($event, $locale);
            }
        }
    }

    private function accounts(): AccountList
    {
        return AccountList::sms();
    }

    private function listPermission(): P
    {
        return P::ManageSms;
    }

    private function showAccount(array $row): void
    {
        $this->name = (string) ($row['name'] ?? '');
        $this->senderId = (string) ($row['sender_id'] ?? '');
        $this->apiKey = $this->apiSecret = '';
        $this->customUrl = (string) ($row['url'] ?? '');
        $this->customMethod = (string) ($row['method'] ?? 'form');
        $this->customFields = (string) ($row['fields'] ?? "to = {phone88}\nmessage = {message}\napi_key = {api_key}\nsender_id = {sender}");
        $this->customHeaders = (string) ($row['headers'] ?? '');
        $this->customSuccess = (string) ($row['success'] ?? '');
        $this->testResult = null;
    }

    public function save(SettingsRepository $s, AuditLogger $audit): void
    {
        $this->authorize(P::ManageSms->value);
        $row = $this->accounts()->find($this->editing);
        // An empty form for a new provider is not a mistake: the owner changed something else on the page.
        $provider = $row !== null || trim($this->customUrl.$this->name.$this->customSuccess.$this->apiKey) !== '';
        $this->validate([
            'fallback' => ['boolean'],
            'onlyLog' => ['boolean'],
            ...($provider ? [
                'name' => ['nullable', 'string', 'max:60'],
                'apiKey' => ['nullable', 'string', 'max:1000'],
                'apiSecret' => ['nullable', 'string', 'max:1000'],
                'senderId' => ['nullable', 'string', 'max:40'],
                'customUrl' => ['required', 'string', 'max:500', fn ($a, $v, $fail) => HttpSmsGateway::isValidUrl(trim((string) $v)) ?: $fail('Enter the full address from the API page. It must start with https://')],
                'customMethod' => ['required', Rule::in(array_keys(HttpSmsGateway::METHODS))],
                'customFields' => ['nullable', 'string', 'max:2000', $this->lines(...)],
                'customHeaders' => ['nullable', 'string', 'max:1000', $this->lines(...)],
                'customSuccess' => ['required', 'string', 'max:200', fn ($a, $v, $fail) => HttpSmsGateway::successTexts((string) $v) !== [] ?: $fail('Copy at least two letters.')],
            ] : []),
            'language' => ['required', Rule::in(['bn', 'en'])],
            'templates.*' => ['required', 'string', 'max:480'],
        ], [
            'templates.*.required' => 'Message text cannot be empty.',
            'customUrl.required' => 'Enter the address from the API page.',
            'customSuccess.required' => 'Copy a few words that are only in the answer to a message that was accepted.',
        ]);
        if ($provider && ! $this->saveProvider($row)) {
            return;
        }

        if (AppMode::isDemo()) {
            $s->set('sms.driver', $this->onlyLog ? 'log' : 'providers');
        }
        $s->set('sms.fallback', $this->fallback);
        $s->set('sms.language', $this->language);
        foreach ($this->toggles as $event => $on) {
            $s->set('sms.notify_'.$event, (bool) $on);
        }
        foreach ($this->templates as $key => $text) {
            $s->set('sms_templates.'.$key, trim($text));
        }

        $audit->log('settings.sms_updated', null, [], ['provider' => $provider ? $this->name : null, 'fallback' => $this->fallback, 'toggles' => $this->toggles]);
        $this->dispatch('hs-toast', message: 'SMS settings saved.');
    }

    /** Validation: every line reads "name = value". */
    private function lines(string $attribute, mixed $value, \Closure $fail): void
    {
        if (HttpSmsGateway::parse((string) $value) === null) {
            $fail('Write one per line, like: name = value');
        }
    }

    /** @param array<string, mixed>|null $row the saved provider, or null for a new one */
    private function saveProvider(?array $row): bool
    {
        $list = $this->accounts();
        if (! $row && $list->isFull()) {
            $this->addError('customUrl', 'You already have '.AccountList::MAX.' providers. Delete one first.');
        }
        $all = $this->customUrl.' '.$this->customFields.' '.$this->customHeaders;
        if (! str_contains($all, '{message}') || preg_match(HttpSmsGateway::PHONE_TAG, $all) !== 1) {
            $this->addError('customFields', 'Use {message} and one of {phone}, {phone88} or {phoneplus}, so the text and the number are sent.');
        }
        if (str_contains($all, '{sender}') && trim($this->senderId) === '') {
            $this->addError('senderId', 'Enter the sender ID, or remove {sender} from the fields.');
        }

        // Saved keys are secrets of the old website: never send them to another one.
        $host = fn (string $url) => strtolower((string) parse_url(trim($url), PHP_URL_HOST));
        $sameSite = $row && $host((string) ($row['url'] ?? '')) === $host($this->customUrl);
        $typed = ['api_key' => trim($this->apiKey), 'api_secret' => trim($this->apiSecret)];
        foreach (['api_key' => ['apiKey', 'Enter the API key of this provider.'], 'api_secret' => ['apiSecret', 'Enter the second secret of this provider.']] as $secret => [$field, $text]) {
            $saved = $sameSite && $list->secret((string) $row['id'], $secret) !== '';
            if (HttpSmsGateway::needs($all, $secret) && $typed[$secret] === '' && ! $saved) {
                $this->addError($field, $text);
            }
        }
        if ($this->getErrorBag()->isNotEmpty()) {
            return false;
        }

        $this->name = trim($this->name) !== '' ? trim($this->name) : $host($this->customUrl);
        $this->editing = $list->put((string) ($row['id'] ?? ''), [
            'name' => $this->name,
            'url' => trim($this->customUrl),
            'method' => $this->customMethod,
            'fields' => trim($this->customFields),
            'headers' => trim($this->customHeaders),
            'success' => trim($this->customSuccess),
            'sender_id' => trim($this->senderId),
        ]);
        foreach ($typed as $secret => $value) {
            if ($value !== '' || ! $sameSite) {
                $list->setSecret($this->editing, $secret, $value !== '' ? $value : null);
            }
        }
        $this->apiKey = $this->apiSecret = '';
        SmsProviders::resume($this->editing);

        return true;
    }

    public function sendTest(SmsService $sms): void
    {
        $this->authorize(P::ManageSms->value);
        $phone = Phone::normalize($this->testPhone);
        if (! $phone) {
            $this->addError('testPhone', 'Enter a valid mobile number.');

            return;
        }
        $row = $this->accounts()->find($this->editing);
        if (! $row && ! $sms->onlyLogs()) {
            $this->testResult = 'Save the provider first.';

            return;
        }
        // Through the provider shown on the page, also when it is off or not the first one.
        $only = $row && ! $sms->onlyLogs() ? SmsProviders::gateway($row) : null;
        $message = $sms->send($phone, 'Test SMS from '.settings('business.name', config('app.name')).' — পরীক্ষামূলক বার্তা।', 'test', only: $only);
        $this->testResult = $message?->status === 'sent'
            ? 'Sent through '.SmsProviders::label($message->provider).'. Check the phone.'
            : 'Not sent: '.($message->error ?? 'unknown error');
    }

    public function retry(int $id, SmsService $sms): void
    {
        $this->authorize(P::ManageSms->value);
        $message = SmsMessage::query()->where('status', 'failed')->findOrFail($id);
        $sms->deliver($message);
    }

    public function render(): View
    {
        $list = $this->accounts();
        $saved = $list->find($this->editing) !== null;

        return view('livewire.admin.settings.sms', [
            'providers' => $this->providers(),
            'methods' => HttpSmsGateway::METHODS,
            'events' => SmsTemplates::events(),
            'apiKeySaved' => $saved && $list->secret($this->editing, 'api_key') !== '',
            'apiSecretSaved' => $saved && $list->secret($this->editing, 'api_secret') !== '',
            'messages' => SmsMessage::query()->latest('id')->paginate(10),
            'demo' => AppMode::isDemo(),
        ]);
    }

    /** @return list<array{id: string, on: bool, label: string, note: string|null, chip: array{0: string, 1: string}}> rows of the list */
    private function providers(): array
    {
        return array_map(fn (array $row) => [
            'id' => (string) $row['id'],
            'on' => (bool) $row['on'],
            'label' => (string) $row['name'],
            'note' => parse_url((string) $row['url'], PHP_URL_HOST) ?: null,
            'chip' => match (true) {
                ! $row['on'] => ['c-draft', 'Off'],
                ! SmsProviders::gateway($row)->isConfigured() => ['c-failed', 'Not complete'],
                SmsProviders::isPaused($row['id']) => ['c-failed', 'Not answering, tried last'],
                default => ['c-active', 'Ready'],
            },
        ], $this->accounts()->all());
    }
}
