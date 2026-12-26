<?php

namespace App\Livewire\Admin\Settings;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Messaging\AccountList;
use App\Domain\Messaging\Gateways\HttpSmsGateway;
use App\Domain\Messaging\Models\SmsMessage;
use App\Domain\Messaging\SendingCompanies;
use App\Domain\Messaging\SendingLimits;
use App\Domain\Messaging\SmsProviders;
use App\Domain\Messaging\SmsService;
use App\Domain\Messaging\SmsTemplates;
use App\Domain\Settings\AppMode;
use App\Domain\Settings\SettingsRepository;
use App\Domain\Support\Money;
use App\Domain\Support\Phone;
use App\Livewire\Admin\Settings\Concerns\HasAccountList;
use App\Livewire\Admin\Settings\Concerns\HasCompanies;
use App\Livewire\Admin\Settings\Concerns\HasSendingLimits;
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
    /** The boxes of a provider whose fields are not known yet. */
    private const NEW_FIELDS = "to = {phone88}\nmessage = {message}\napi_key = {api_key}\nsender_id = {sender}";

    use HasAccountList, HasCompanies, HasSendingLimits, WithPagination;

    /** The only messages left on by "Suggested savings": the two a customer cannot do without. */
    private const SAVING_EVENTS = ['order_shipped', 'order_cancelled'];

    /** @var list<string> what "Suggested savings" changed on the page, not saved yet */
    public array $savings = [];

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
        $this->showChoices();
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
        $this->customFields = (string) ($row['fields'] ?? self::NEW_FIELDS);
        $this->customHeaders = (string) ($row['headers'] ?? '');
        $this->customSuccess = (string) ($row['success'] ?? '');
        $this->testResult = null;
        $this->showLimits($row);
        $this->company = $row === [] ? '' : $this->companyOfForm();
    }

    private function companies(): array
    {
        return SendingCompanies::sms();
    }

    private function clearAccount(): void
    {
        // A name the owner chose stays.
        if (in_array($this->name, array_column($this->companies(), 'label'), true) || $this->name === '') {
            $this->name = (string) ($this->companies()[$this->company]['label'] ?? '');
        }
        $this->apiKey = $this->apiSecret = $this->customUrl = $this->customHeaders = $this->customSuccess = '';
        $this->customMethod = 'form';
        $this->customFields = self::NEW_FIELDS;
        $this->testResult = null;
    }

    /** The company takes a sender ID, but does not need one: its line is in the fields only when the box is filled. */
    private function fitSender(): void
    {
        $company = $this->companies()[$this->companyOfForm()] ?? [];
        if (($company['sender'] ?? '') !== 'optional') {
            return;
        }
        $line = $company['sender_field'].' = {sender}';
        if (trim($this->senderId) === '') {
            $this->customFields = trim((string) preg_replace('/^\s*'.$company['sender_field'].'\s*=\s*\{sender\}\s*$/m', '', $this->customFields));
        } elseif (! str_contains($this->customFields, '{sender}')) {
            $this->customFields = trim($this->customFields)."\n".$line;
        }
    }

    private function sendingLimits(): SendingLimits
    {
        return SendingLimits::sms();
    }

    private function accountHost(): string
    {
        return strtolower((string) parse_url(trim($this->customUrl), PHP_URL_HOST));
    }

    /** Fills in the cheapest choices and lists them. Nothing is saved until the owner presses Save. */
    public function suggestSavings(): void
    {
        $this->authorize(P::ManageSms->value);
        $changes = [];
        if ($this->language !== 'en') {
            $this->language = 'en';
            $changes[] = 'Message language: English. One SMS then holds 160 letters instead of 70.';
        }
        foreach (SmsTemplates::events() as $event => $def) {
            $on = in_array($event, self::SAVING_EVENTS, true);
            if ((bool) ($this->toggles[$event] ?? false) !== $on) {
                $this->toggles[$event] = $on;
                $changes[] = $def['label'].': '.($on ? 'on' : 'off');
            }
        }
        $this->savings = $changes ?: ['Nothing to change: you already use the cheapest choices.'];
    }

    public function save(SettingsRepository $s, AuditLogger $audit): void
    {
        $this->authorize(P::ManageSms->value);
        $row = $this->accounts()->find($this->editing);
        // An empty form for a new provider is not a mistake: the owner changed something else on the page.
        $provider = $row !== null || trim($this->customUrl.$this->name.$this->customSuccess.$this->apiKey) !== '';
        $this->validate([
            ...$this->limitRules(),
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
            ...$this->limitMessages(),
            'templates.*.required' => 'Message text cannot be empty.',
            'customUrl.required' => 'Enter the address from the API page.',
            'customSuccess.required' => 'Copy a few words that are only in the answer to a message that was accepted.',
        ]);
        if ($provider && ! $this->saveProvider($row)) {
            return;
        }
        if ($provider) {
            $this->company = $this->companyOfForm();
        }

        if (AppMode::isDemo()) {
            $s->set('sms.driver', $this->onlyLog ? 'log' : 'providers');
        }
        $s->setMany('sms', $choices = [...$this->choiceValues(), 'budget_month' => Money::toPoisha($this->budget), 'budget_month_day' => (int) $this->budgetDay]);
        $this->savings = [];
        $s->set('sms.fallback', $this->fallback);
        $s->set('sms.language', $this->language);
        foreach ($this->toggles as $event => $on) {
            $s->set('sms.notify_'.$event, (bool) $on);
        }
        foreach ($this->templates as $key => $text) {
            $s->set('sms_templates.'.$key, trim($text));
        }

        $audit->log('settings.sms_updated', null, [], ['provider' => $provider ? $this->name : null, 'fallback' => $this->fallback, 'language' => $this->language, 'toggles' => $this->toggles,
            'account_limits' => $provider ? $this->limitValues() : null, 'limits' => $choices]);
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
        $this->fitSender();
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
            ...$this->limitValues(),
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
            'companies' => $this->companies(),
            'chosen' => $this->companies()[$this->company] ?? null,
            'budgetNow' => SendingLimits::sms()->budget(),
            'noPrice' => $this->withoutPrice(),
            'parts' => $this->parts(),
            'messages' => SmsMessage::query()->latest('id')->paginate(10),
            'demo' => AppMode::isDemo(),
        ]);
    }

    /** @return array<string, int> "{event}_{locale}" => about how many SMS the text is charged as */
    private function parts(): array
    {
        return collect($this->templates)->map(fn (mixed $text, string $key) => SmsTemplates::usualParts((string) $text, str_ends_with($key, '_en') ? 'en' : 'bn'))->all();
    }

    /** @return list<string> providers in use whose price is missing, so the budget cannot count them */
    private function withoutPrice(): array
    {
        return array_values(array_map(fn (array $row) => (string) $row['name'], array_filter($this->accounts()->all(), fn (array $row) => $row['on'] && empty($row['price']))));
    }

    /** @return list<array{id: string, on: bool, label: string, note: string|null, usage: string, chip: array{0: string, 1: string}}> rows of the list */
    private function providers(): array
    {
        return array_map(fn (array $row) => [
            'usage' => ($status = SendingLimits::sms()->status($row))['text'].($status['full'] && $status['urgent'] ? '. Codes are still sent.' : ''),
            'id' => (string) $row['id'],
            'on' => (bool) $row['on'],
            'label' => (string) $row['name'],
            'note' => parse_url((string) $row['url'], PHP_URL_HOST) ?: null,
            'chip' => match (true) {
                ! $row['on'] => ['c-draft', 'Off'],
                ! SmsProviders::gateway($row)->isConfigured() => ['c-failed', 'Not complete'],
                SmsProviders::isPaused($row['id']) => ['c-failed', 'Not answering, tried last'],
                $status['full'] !== null => ['c-hold', $status['full']],
                default => ['c-active', 'Ready'],
            },
        ], $this->accounts()->all());
    }
}
