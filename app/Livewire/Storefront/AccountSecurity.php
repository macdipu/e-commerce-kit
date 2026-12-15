<?php

namespace App\Livewire\Storefront;

use App\Domain\Customers\CustomerAccounts;
use App\Domain\Customers\CustomerSecurity;
use App\Domain\Customers\Models\Customer;
use App\Domain\Fraud\OtpException;
use App\Domain\Fraud\OtpService;
use App\Domain\Support\Phone;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use InvalidArgumentException;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * "Sign-in & security" on My account: name and email, mobile number, password, Google,
 * other devices and closing the account. Proof is asked for every risky change: the current
 * password, or a code sent by SMS (to the new number when the number changes).
 */
class AccountSecurity extends Component
{
    /** Which part is open: null | details | number | password | close */
    #[Locked]
    public ?string $open = null;

    // details
    public string $name = '';

    public string $email = '';

    // number
    public string $newPhone = '';

    public string $numberCode = '';

    #[Locked]
    public string $numberStage = 'phone'; // phone | code

    // password and close: proof
    public string $currentPassword = '';

    public string $newPassword = '';

    public string $confirmCode = '';

    #[Locked]
    public bool $confirmSent = false;

    public string $closeWord = '';

    #[Locked]
    public ?string $demoCode = null;

    public function mount(CustomerAccounts $accounts): void
    {
        $customer = $accounts->current()?->fresh(); // every column, as stored
        $this->name = (string) $customer?->name;
        $this->email = (string) $customer?->email;
    }

    public function show(string $part): void
    {
        if (! in_array($part, ['details', 'number', 'password', 'close'], true)) {
            return;
        }
        $this->resetErrorBag();
        $this->reset('newPhone', 'numberCode', 'numberStage', 'currentPassword', 'newPassword', 'confirmCode', 'confirmSent', 'closeWord', 'demoCode');
        $this->open = $this->open === $part ? null : $part;
    }

    public function saveDetails(CustomerAccounts $accounts, CustomerSecurity $security): void
    {
        $customer = $this->me($accounts);
        $this->email = mb_strtolower(trim($this->email));
        $this->validate([
            'name' => ['nullable', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:190'],
        ], attributes: ['name' => __('name'), 'email' => __('email')]);
        if ($this->email === '' && $customer->password && ! $customer->phone) {
            $this->addError('email', __('You sign in with this email. Add a mobile number before removing it.'));

            return;
        }
        if ($this->email !== '' && $security->emailTaken($this->email, $customer)) {
            $this->addError('email', __('Another account already uses this email.'));

            return;
        }
        $security->updateProfile($customer, $this->name, $this->email);
        $this->open = null;
        $this->dispatch('account-saved', message: __('Your details are saved.'));
    }

    // ---- Mobile number -------------------------------------------------------------------

    public function sendNumberCode(OtpService $otp, CustomerAccounts $accounts, CustomerSecurity $security): void
    {
        $customer = $this->me($accounts);
        $this->validate(['newPhone' => ['required', 'string', 'max:20']], attributes: ['newPhone' => __('mobile number')]);
        $phone = Phone::normalize($this->newPhone);
        if (! $phone) {
            $this->addError('newPhone', __('Please enter a valid mobile number.'));

            return;
        }
        if ($problem = $security->numberProblem($customer, $phone)) {
            $this->addError('newPhone', $problem);

            return;
        }
        try {
            $this->demoCode = $otp->send($phone, 'number');
        } catch (OtpException $e) {
            $this->addError('newPhone', $e->getMessage());

            return;
        }
        $this->numberStage = 'code';
    }

    public function confirmNumber(OtpService $otp, CustomerAccounts $accounts, CustomerSecurity $security): void
    {
        $customer = $this->me($accounts);
        $this->validate(['numberCode' => ['required', 'digits:6']], attributes: ['numberCode' => __('code')]);
        $phone = (string) Phone::normalize($this->newPhone);
        try {
            $otp->verify($phone, $this->numberCode, 'number');
            $security->moveNumber($customer, $phone, confirmed: true);
        } catch (OtpException|InvalidArgumentException $e) {
            $this->addError('numberCode', $e->getMessage());

            return;
        }
        $security->keepThisBrowser($customer);
        $this->show('number');
        $this->open = null;
        $this->dispatch('account-saved', message: __('Your mobile number is changed. Other devices were signed out.'));
    }

    // ---- Password ------------------------------------------------------------------------

    public function sendConfirmCode(OtpService $otp, CustomerAccounts $accounts): void
    {
        $customer = $this->me($accounts);
        if (! $customer->phone || ! $accounts->smsReady()) {
            return;
        }
        try {
            $this->demoCode = $otp->send($customer->phone, 'confirm');
        } catch (OtpException $e) {
            $this->addError('confirmCode', $e->getMessage());

            return;
        }
        $this->confirmSent = true;
    }

    public function savePassword(OtpService $otp, CustomerAccounts $accounts, CustomerSecurity $security): void
    {
        $customer = $this->me($accounts);
        abort_unless($accounts->passwordEnabled(), 404);
        $this->validate(['newPassword' => ['required', 'string', 'min:8', 'max:100']], attributes: ['newPassword' => __('new password')]);
        if (! $customer->phone && ! $customer->email) {
            $this->addError('newPassword', __('Add your mobile number first: you sign in with it and your password.'));

            return;
        }
        if (! $this->proved($customer, $otp, $accounts)) {
            return;
        }
        $security->setPassword($customer, $this->newPassword);
        $security->keepThisBrowser($customer);
        $this->show('password');
        $this->open = null;
        $this->dispatch('account-saved', message: __('Your password is saved. Other devices were signed out.'));
    }

    // ---- Google, devices, closing --------------------------------------------------------

    public function disconnectGoogle(CustomerAccounts $accounts, CustomerSecurity $security): void
    {
        try {
            $security->disconnectGoogle($this->me($accounts));
        } catch (InvalidArgumentException $e) {
            $this->addError('google', $e->getMessage());

            return;
        }
        $this->dispatch('account-saved', message: __('Google is disconnected.'));
    }

    public function signOutOthers(CustomerAccounts $accounts, CustomerSecurity $security): void
    {
        $security->signOutOthers($this->me($accounts));
        $this->dispatch('account-saved', message: __('You are signed out on every other device.'));
    }

    public function closeAccount(OtpService $otp, CustomerAccounts $accounts, CustomerSecurity $security): void
    {
        $customer = $this->me($accounts);
        if (! $this->proved($customer, $otp, $accounts, allowWord: true)) {
            return;
        }
        $security->close($customer);
        session()->flash('account_error', __('Your account is closed. Thank you for shopping with us.'));
        $this->redirectRoute('account');
    }

    /**
     * Proof that the person at the screen owns the account: the current password if there is one,
     * else an SMS code sent to the account's number, else (Google-only, closing) typing CLOSE.
     */
    private function proved(Customer $customer, OtpService $otp, CustomerAccounts $accounts, bool $allowWord = false): bool
    {
        if ($customer->password) {
            $key = 'customer-proof:'.$customer->id;
            if (RateLimiter::tooManyAttempts($key, 5)) {
                $this->addError('currentPassword', __('Too many tries. Please wait :seconds seconds.', ['seconds' => RateLimiter::availableIn($key)]));

                return false;
            }
            if (! Hash::check($this->currentPassword, (string) $customer->password)) {
                RateLimiter::hit($key, 900);
                $this->addError('currentPassword', __('Your current password is not correct.'));

                return false;
            }
            RateLimiter::clear($key);

            return true;
        }
        if ($customer->phone && $accounts->smsReady()) {
            if (! $this->confirmSent) {
                $this->addError('confirmCode', __('Tap "Send code" first.'));

                return false;
            }
            try {
                $otp->verify($customer->phone, $this->confirmCode, 'confirm');
            } catch (OtpException $e) {
                $this->addError('confirmCode', $e->getMessage());

                return false;
            }

            return true;
        }
        if ($allowWord && mb_strtoupper(trim($this->closeWord)) === 'CLOSE') {
            return true;
        }
        $this->addError($allowWord ? 'closeWord' : 'newPassword', $allowWord
            ? __('Type CLOSE to confirm.')
            : __('We cannot confirm it is you right now. Please contact the shop.'));

        return false;
    }

    private function me(CustomerAccounts $accounts): Customer
    {
        $customer = $accounts->current();
        abort_unless($customer !== null, 403);

        return $customer;
    }

    public function render(CustomerAccounts $accounts, CustomerSecurity $security): View
    {
        $customer = $accounts->current()?->fresh();

        return view('livewire.storefront.account-security', [
            'customer' => $customer,
            'smsReady' => $accounts->smsReady(),
            'passwordOn' => $accounts->passwordEnabled(),
            'googleOn' => $accounts->googleEnabled(),
            'otherWayIn' => $customer ? $security->hasOtherWayIn($customer) : false,
        ]);
    }
}
