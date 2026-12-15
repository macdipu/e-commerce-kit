<?php

namespace App\Livewire\Storefront;

use App\Domain\Customers\CustomerAccounts;
use App\Domain\Customers\Models\Customer;
use App\Domain\Fraud\OtpException;
use App\Domain\Fraud\OtpService;
use App\Domain\Support\Phone;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Forgot password: confirm the mobile number by SMS code, then choose a new password. */
class ForgotPassword extends Component
{
    public string $phone = '';

    public string $code = '';

    public string $password = '';

    #[Locked]
    public string $stage = 'phone'; // phone | code

    #[Locked]
    public ?string $demoCode = null;

    public function sendCode(OtpService $otp, CustomerAccounts $accounts): void
    {
        abort_unless($accounts->canCreatePasswordAccounts(), 404);
        $this->validate(['phone' => ['required', 'string', 'max:20']], attributes: ['phone' => __('mobile number')]);
        if (! Phone::normalize($this->phone)) {
            $this->addError('phone', __('Please enter a valid mobile number.'));

            return;
        }
        try {
            $this->demoCode = $otp->send($this->phone, 'reset');
        } catch (OtpException $e) {
            $this->addError('phone', $e->getMessage());

            return;
        }
        $this->stage = 'code';
    }

    public function saveNewPassword(OtpService $otp, CustomerAccounts $accounts): void
    {
        abort_unless($accounts->canCreatePasswordAccounts(), 404);
        $this->validate(['code' => ['required', 'digits:6'], 'password' => ['required', 'string', 'min:8', 'max:100']],
            attributes: ['code' => __('code'), 'password' => __('new password')]);
        try {
            $otp->verify($this->phone, $this->code, 'reset');
        } catch (OtpException $e) {
            $this->addError('code', $e->getMessage());

            return;
        }
        $customer = Customer::query()->firstOrNew(['phone' => Phone::normalize($this->phone)]);
        $customer->password = $this->password;
        $customer->phone_verified_at = now();
        $customer->setRememberToken(null); // signs out other devices that were "kept signed in"
        $customer->save();

        $accounts->signIn($customer);
        $this->redirectRoute('account');
    }

    public function back(): void
    {
        $this->reset('code', 'demoCode', 'password');
        $this->stage = 'phone';
    }

    public function render(CustomerAccounts $accounts): View
    {
        return view('livewire.storefront.forgot-password', ['open' => $accounts->canCreatePasswordAccounts()]);
    }
}
