<?php

namespace App\Livewire\Admin\Settings;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Messaging\Gateways\BulkSmsBdGateway;
use App\Domain\Messaging\Models\SmsMessage;
use App\Domain\Messaging\SmsService;
use App\Domain\Messaging\SmsTemplates;
use App\Domain\Settings\AppMode;
use App\Domain\Settings\SettingsRepository;
use App\Domain\Support\Phone;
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
    use WithPagination;

    public string $driver = 'bulksmsbd';

    public string $apiKey = '';

    public string $senderId = '';

    public string $language = 'bn';

    /** event => bool */
    public array $toggles = [];

    /** "{event}_{locale}" => text */
    public array $templates = [];

    public string $testPhone = '';

    public ?string $testResult = null;

    public ?string $balance = null;

    public function mount(SettingsRepository $s): void
    {
        $this->authorize(P::ManageSms->value);
        $this->driver = (string) $s->get('sms.driver', AppMode::isDemo() ? 'log' : 'bulksmsbd');
        $this->senderId = (string) $s->get('sms.bulksmsbd_sender_id', '');
        $this->language = (string) $s->get('sms.language', 'bn');
        foreach (SmsTemplates::events() as $event => $def) {
            $this->toggles[$event] = SmsTemplates::isEnabled($event);
            foreach (['bn', 'en'] as $locale) {
                $this->templates[$event.'_'.$locale] = SmsTemplates::text($event, $locale);
            }
        }
    }

    public function save(SettingsRepository $s, AuditLogger $audit): void
    {
        $this->authorize(P::ManageSms->value);
        $this->validate([
            'driver' => ['required', Rule::in(AppMode::isDemo() ? ['log', 'bulksmsbd'] : ['bulksmsbd'])],
            'apiKey' => ['nullable', 'string', 'max:255'],
            'senderId' => ['nullable', 'string', 'max:20'],
            'language' => ['required', Rule::in(['bn', 'en'])],
            'templates.*' => ['required', 'string', 'max:480'],
        ], ['templates.*.required' => 'Message text cannot be empty.']);

        $s->set('sms.driver', $this->driver);
        $s->set('sms.language', $this->language);
        if (! $s->isOverriddenByEnv('sms.bulksmsbd_sender_id')) {
            $s->set('sms.bulksmsbd_sender_id', trim($this->senderId) ?: null);
        }
        if (trim($this->apiKey) !== '' && ! $s->isOverriddenByEnv('sms.bulksmsbd_api_key')) {
            $s->set('sms.bulksmsbd_api_key', trim($this->apiKey), secret: true);
            $this->apiKey = '';
        }
        foreach ($this->toggles as $event => $on) {
            $s->set('sms.notify_'.$event, (bool) $on);
        }
        foreach ($this->templates as $key => $text) {
            $s->set('sms_templates.'.$key, trim($text));
        }

        $audit->log('settings.sms_updated', null, [], ['driver' => $this->driver, 'toggles' => $this->toggles]);
        $this->dispatch('hs-toast', message: 'SMS settings saved.');
    }

    public function sendTest(SmsService $sms): void
    {
        $this->authorize(P::ManageSms->value);
        $phone = Phone::normalize($this->testPhone);
        if (! $phone) {
            $this->addError('testPhone', 'Enter a valid mobile number.');

            return;
        }
        $message = $sms->send($phone, 'Test SMS from '.settings('business.name', config('app.name')).' — পরীক্ষামূলক বার্তা।', 'test');
        $this->testResult = $message?->status === 'sent'
            ? 'Sent through '.$message->provider.'. Check the phone.'
            : 'Not sent: '.($message->error ?? 'unknown error');
    }

    public function checkBalance(SmsService $sms): void
    {
        $this->authorize(P::ManageSms->value);
        $gateway = $sms->gateway();
        $value = $gateway instanceof BulkSmsBdGateway ? $gateway->balance() : null;
        $this->balance = $value === null ? 'Not available (check the API key)' : '৳'.number_format($value, 2);
    }

    public function retry(int $id, SmsService $sms): void
    {
        $this->authorize(P::ManageSms->value);
        $message = SmsMessage::query()->where('status', 'failed')->findOrFail($id);
        $sms->deliver($message);
    }

    public function render(): View
    {
        return view('livewire.admin.settings.sms', [
            'events' => SmsTemplates::events(),
            'apiKeySaved' => filled(settings('sms.bulksmsbd_api_key')),
            'apiKeyEnv' => settings()->isOverriddenByEnv('sms.bulksmsbd_api_key'),
            'messages' => SmsMessage::query()->latest('id')->paginate(10),
            'demo' => AppMode::isDemo(),
            'available' => app(SmsService::class)->isAvailable(),
        ]);
    }
}
