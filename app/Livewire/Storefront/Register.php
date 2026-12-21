<?php

namespace App\Livewire\Storefront;

use App\Domain\Customers\CustomerAccounts;
use App\Domain\Customers\Models\Customer;
use App\Domain\Fraud\OtpException;
use App\Domain\Fraud\OtpService;
use App\Domain\Support\Phone;
use App\Domain\Tracking\Tracking;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Create a password account: name, mobile number, optional email, password; then the mobile number
 * is confirmed once by SMS code (so nobody can claim someone else's number and see their orders).
 * A shopper who already ordered with that number keeps their orders: the password is added to them.
 */
class Register extends Component
{
    public string $name = '';

    public string $phone = '';

    public string $email = '';

    public string $password = '';

    public string $code = '';

    #[Locked]
    public string $stage = 'form'; // form | code

    #[Locked]
    public ?string $demoCode = null;

    public function mount(CustomerAccounts $accounts): void
    {
        if ($accounts->current()) {
            $this->redirectRoute('account');
        }
    }

    public function start(OtpService $otp, CustomerAccounts $accounts): void
    {
        abort_unless($accounts->canCreatePasswordAccounts(), 404);
        $this->email = mb_strtolower(trim($this->email));
        $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:190'],
            'password' => ['required', 'string', 'min:8', 'max:100'],
        ], attributes: ['name' => __('name'), 'phone' => __('mobile number'), 'email' => __('email'), 'password' => __('password')]);
        if (! $this->checkFree()) {
            return;
        }
        try {
            $this->demoCode = $otp->send($this->phone, 'register');
        } catch (OtpException $e) {
            $this->addError('phone', $e->getMessage());

            return;
        }
        $this->stage = 'code';
    }

    public function verify(OtpService $otp, CustomerAccounts $accounts): void
    {
        abort_unless($accounts->canCreatePasswordAccounts(), 404);
        $this->validate(['code' => ['required', 'digits:6']], attributes: ['code' => __('code')]);
        if (! $this->checkFree()) {
            $this->stage = 'form';

            return;
        }
        try {
            $otp->verify($this->phone, $this->code, 'register');
        } catch (OtpException $e) {
            $this->addError('code', $e->getMessage());

            return;
        }

        $customer = Customer::query()->firstOrNew(['phone' => Phone::normalize($this->phone)]);
        $customer->name = $customer->name ?: trim($this->name);
        if ($this->email !== '' && ! $customer->email) {
            $customer->email = $this->email;
        }
        $customer->password = $this->password;
        $customer->phone_verified_at = now();
        $customer->save();

        $accounts->signIn($customer);
        Tracking::nextPageEvent('CompleteRegistration', ['method' => 'phone']);
        $this->redirectRoute('account');
    }

    public function back(): void
    {
        $this->reset('code', 'demoCode');
        $this->stage = 'form';
    }

    /** The number (and email) must not already belong to a password or Google account. */
    private function checkFree(): bool
    {
        $phone = Phone::normalize($this->phone);
        if (! $phone) {
            $this->addError('phone', __('Please enter a valid mobile number.'));

            return false;
        }
        $owner = Customer::query()->where('phone', $phone)->first();
        if ($owner && ($owner->password || $owner->google_id)) {
            $this->addError('phone', __('This number already has an account. Please sign in.'));

            return false;
        }
        if ($this->email !== '' && Customer::query()->where('email', $this->email)->whereNotNull('password')->when($owner, fn ($q) => $q->whereKeyNot($owner->id))->exists()) {
            $this->addError('email', __('This email already has an account. Please sign in.'));

            return false;
        }

        return true;
    }

    public function render(CustomerAccounts $accounts): View
    {
        return view('livewire.storefront.register', ['open' => $accounts->canCreatePasswordAccounts(), 'googleOn' => $accounts->googleEnabled()]);
    }
}
