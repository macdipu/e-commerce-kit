<?php

namespace App\Livewire\Admin\Settings;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Customers\CustomerAccounts;
use App\Domain\Fraud\OtpLimits;
use App\Domain\Settings\SettingsRepository;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Which ways shoppers can sign in: SMS code, password accounts, Google. */
#[Layout('layouts::admin')]
#[Title('Customer sign-in')]
class CustomerSignIn extends Component
{
    public bool $smsCode = true;

    public bool $password = true;

    public bool $google = false;

    public string $googleClientId = '';

    /** Never filled from the database; empty = keep the saved secret. */
    public string $googleClientSecret = '';

    /** SMS code limits (see OtpLimits::DEFAULTS). @var array<string, int|string> */
    public array $limits = [];

    public function mount(SettingsRepository $s): void
    {
        foreach (array_keys(OtpLimits::DEFAULTS) as $key) {
            $this->limits[$key] = OtpLimits::get($key);
        }
        $this->authorize(P::ManageSettings->value);
        $this->smsCode = (bool) $s->get('accounts.sms_code', true);
        $this->password = (bool) $s->get('accounts.password', true);
        $this->google = (bool) $s->get('accounts.google', false);
        $this->googleClientId = (string) $s->get('accounts.google_client_id', '');
    }

    public function save(SettingsRepository $s, AuditLogger $audit): void
    {
        $this->authorize(P::ManageSettings->value);
        $this->googleClientId = trim($this->googleClientId);
        $this->googleClientSecret = trim($this->googleClientSecret);
        $this->validate([
            'googleClientId' => [$this->google ? 'required' : 'nullable', 'string', 'max:200', 'regex:/^[0-9A-Za-z._-]+\.apps\.googleusercontent\.com$/'],
            'googleClientSecret' => ['nullable', 'string', 'max:200'],
        ], [
            'googleClientId.required' => 'Paste the Client ID from Google Cloud to turn on Google sign-in.',
            'googleClientId.regex' => 'A Client ID ends with .apps.googleusercontent.com.',
        ]);
        if ($this->google && $this->googleClientSecret === '' && blank($s->get('accounts.google_client_secret'))) {
            $this->addError('googleClientSecret', 'Paste the Client secret from Google Cloud.');

            return;
        }
        $rules = [];
        foreach (OtpLimits::RANGES as $key => [$min, $max]) {
            $rules['limits.'.$key] = ['required', 'integer', 'min:'.$min, 'max:'.$max];
        }
        $this->validate($rules, ['limits.*.*' => 'Enter a whole number in the allowed range.']);
        if ((int) $this->limits['signin_day'] > (int) $this->limits['all_day']) {
            $this->addError('limits.signin_day', 'Sign-in codes cannot be more than all codes a day.');

            return;
        }
        if (! $this->smsCode && ! $this->password && ! $this->google) {
            $this->addError('smsCode', 'Keep at least one way to sign in switched on (shoppers can always order without an account).');

            return;
        }

        $s->setMany('accounts', [
            'sms_code' => $this->smsCode,
            'password' => $this->password,
            'google' => $this->google,
            'google_client_id' => $this->googleClientId ?: null,
        ]);
        $s->setMany('otp_limits', array_map('intval', $this->limits));
        if ($this->googleClientSecret !== '') {
            $s->set('accounts.google_client_secret', $this->googleClientSecret, secret: true);
            $this->googleClientSecret = '';
        }
        $audit->log('settings.customer_sign_in_updated', null, [], ['sms_code' => $this->smsCode, 'password' => $this->password, 'google' => $this->google, 'otp_limits' => array_map('intval', $this->limits)]);
        $this->dispatch('hs-toast', message: 'Customer sign-in saved.');
    }

    public function useSuggestedLimits(): void
    {
        $this->limits = OtpLimits::DEFAULTS;
        $this->resetErrorBag();
    }

    public function render(SettingsRepository $s, CustomerAccounts $accounts): View
    {
        return view('livewire.admin.settings.customer-sign-in', [
            'smsReady' => $accounts->smsReady(),
            'secretSaved' => filled($s->get('accounts.google_client_secret')),
            'callbackUrl' => route('account.google.callback'),
            'origin' => rtrim((string) config('app.url'), '/'),
            'suggested' => OtpLimits::DEFAULTS,
            'sentToday' => OtpLimits::sentToday(),
            'signInToday' => OtpLimits::sentToday(true),
        ]);
    }
}
