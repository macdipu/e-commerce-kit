<?php

namespace App\Livewire\Admin;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\SignedInDevices;
use App\Domain\Catalog\Services\ImageProcessor;
use App\Domain\Media\UploadRules;
use App\Domain\Settings\SiteSettings;
use App\Domain\Support\Phone;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\ConfirmTwoFactorAuthentication;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Laravel\Fortify\Actions\GenerateNewRecoveryCodes;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/** The signed-in staff member's own profile, photo, language, password, two-step and devices. */
#[Layout('layouts::admin')]
#[Title('My profile')]
class Profile extends Component
{
    use WithFileUploads;

    public string $name = '';

    public string $email = '';

    public string $phone = '';

    public string $locale = 'en';

    /** @var TemporaryUploadedFile|null */
    public $photo = null;

    public string $current_password = '';

    public string $password = '';

    public string $password_confirmation = '';

    /** Changing the sign-in email asks for the password (a borrowed laptop cannot take the account). */
    public string $emailPassword = '';

    /** Password re-entered for two-factor changes. */
    public string $twoFactorPassword = '';

    public string $code = '';

    public bool $showRecoveryCodes = false;

    /** Password re-entered before signing out other devices. */
    public string $devicePassword = '';

    /** Which device is being signed out ("others" = all others); asks for the password first. */
    public ?string $signingOut = null;

    public function mount(): void
    {
        $this->fillFromUser();
    }

    private function fillFromUser(): void
    {
        $user = auth()->user();
        $this->name = $user->name;
        $this->email = $user->email;
        $this->phone = (string) $user->phone;
        $this->locale = is_string($user->locale) && isset(SiteSettings::LOCALES[$user->locale]) ? $user->locale : (string) config('ecom.admin_locale', 'en');
    }

    public function discard(): void
    {
        $this->resetErrorBag();
        $this->fillFromUser();
    }

    public function saveProfile(AuditLogger $audit): void
    {
        $user = auth()->user();
        $this->email = Str::lower(trim($this->email));
        $data = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:190', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:20', fn ($attr, $value, $fail) => filled($value) && ! Phone::isValid((string) $value) ? $fail('Enter a valid phone number.') : null],
            'locale' => ['required', Rule::in(array_keys(SiteSettings::LOCALES))],
        ]);
        // Demo accounts keep their demo address, so they stay blocked on a live shop.
        if ($user->isDemoAccount() && $data['email'] !== $user->email) {
            throw ValidationException::withMessages(['email' => 'The email of a demo account cannot be changed. Create your own employee account instead.']);
        }
        if ($data['email'] !== $user->email) {
            $this->ensureNotThrottled('email');
            $this->validate(['emailPassword' => ['required', 'current_password:web']],
                ['emailPassword.required' => 'Type your password to change your sign-in email.', 'emailPassword.current_password' => 'The password is not correct.']);
        }

        $old = $user->only(['name', 'email', 'phone', 'locale']);
        $oldLocale = $user->locale;
        $user->fill(['name' => $data['name'], 'email' => $data['email'], 'phone' => $data['phone'] ?: null]);
        $user->locale = $data['locale'];
        $user->save();
        $this->reset('emailPassword');
        $audit->log('profile.updated', $user, $old, $user->only(['name', 'email', 'phone', 'locale']));
        session()->flash('status', 'Profile saved.');
        // Reload so a new language applies to the whole page.
        if ($oldLocale !== $data['locale']) {
            $this->redirectRoute('admin.profile', navigate: true);
        }
    }

    /** A new photo is saved as soon as it is chosen. */
    public function updatedPhoto(AuditLogger $audit): void
    {
        $this->validate(['photo' => UploadRules::photo(required: true, minPixels: 64)], UploadRules::messages('photo'), ['photo' => 'photo']);

        $user = auth()->user();
        $old = $user->avatar_path;
        // Re-encoded to a small WebP (no hidden data, a few KB instead of megabytes).
        $stored = app(ImageProcessor::class)->store($this->photo, 'avatars', ['avatar' => 256], 80, disk: 'public');
        $user->forceFill(['avatar_path' => $stored['path']])->save();
        if ($old) {
            Storage::disk('public')->delete($old);
        }
        $this->reset('photo');
        $audit->log('profile.photo_changed', $user);
        $this->dispatch('hs-toast', message: 'Photo updated.');
    }

    public function removePhoto(AuditLogger $audit): void
    {
        $user = auth()->user();
        if ($user->avatar_path) {
            Storage::disk('public')->delete($user->avatar_path);
            $user->forceFill(['avatar_path' => null])->save();
            $audit->log('profile.photo_removed', $user);
        }
        $this->dispatch('hs-toast', message: 'Photo removed.');
    }

    public function changePassword(AuditLogger $audit): void
    {
        $this->ensureNotThrottled('password');
        $this->validate([
            'current_password' => ['required', 'current_password:web'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ]);

        auth()->user()->forceFill(['password' => $this->password])->save();
        // Anyone who knew the old password is signed out everywhere else; this browser stays.
        app(SignedInDevices::class)->signOutOthers(auth()->user(), session()->getId());
        $audit->log('profile.password_changed', auth()->user());
        $this->reset('current_password', 'password', 'password_confirmation');
        $this->dispatch('hs-toast', message: 'Password changed. Other devices were signed out.');
    }

    public function enableTwoFactor(EnableTwoFactorAuthentication $enable): void
    {
        $this->confirmPassword();
        $enable(auth()->user());
        $this->reset('twoFactorPassword');
    }

    public function confirmTwoFactor(ConfirmTwoFactorAuthentication $confirm, AuditLogger $audit): void
    {
        $this->ensureNotThrottled('2fa-confirm');
        $this->validate(['code' => ['required', 'digits:6']]);
        $confirm(auth()->user(), $this->code);
        $this->reset('code');
        $this->showRecoveryCodes = true;
        $audit->log('profile.two_factor_enabled', auth()->user());
    }

    public function regenerateRecoveryCodes(GenerateNewRecoveryCodes $generate): void
    {
        $this->confirmPassword();
        $generate(auth()->user());
        $this->reset('twoFactorPassword');
        $this->showRecoveryCodes = true;
    }

    /** Show the saved recovery codes again (password needed). */
    public function revealRecoveryCodes(): void
    {
        $this->confirmPassword();
        $this->reset('twoFactorPassword');
        $this->showRecoveryCodes = true;
    }

    public function disableTwoFactor(DisableTwoFactorAuthentication $disable, AuditLogger $audit): void
    {
        $this->confirmPassword();
        if (auth()->user()->two_factor_required) {
            throw ValidationException::withMessages(['twoFactorPassword' => 'Your shop requires two-step verification for your account, so it cannot be turned off.']);
        }
        $disable(auth()->user());
        $this->reset('twoFactorPassword');
        $this->showRecoveryCodes = false;
        $audit->log('profile.two_factor_disabled', auth()->user());
    }

    public function askSignOut(string $key): void
    {
        $this->resetErrorBag('devicePassword');
        $this->reset('devicePassword');
        $this->signingOut = $key;
    }

    /** Sign out one device, or every device except this one ($signingOut = "others"). */
    public function signOutDevices(SignedInDevices $devices, AuditLogger $audit): void
    {
        $this->resetErrorBag('devicePassword');
        $this->ensureNotThrottled('devices');
        if (! Hash::check($this->devicePassword, auth()->user()->password)) {
            throw ValidationException::withMessages(['devicePassword' => 'The password is incorrect.']);
        }

        $user = auth()->user();
        $current = session()->getId();
        if ($this->signingOut === 'others') {
            $count = $devices->signOutOthers($user, $current);
            $audit->log('profile.sessions_signed_out', $user, [], ['devices' => $count === 0 && ! $devices->available() ? 'all others' : $count]);
            $message = 'Signed out of every other device.';
        } elseif (is_string($this->signingOut) && $devices->signOut($user, $this->signingOut, $current)) {
            $audit->log('profile.sessions_signed_out', $user, [], ['devices' => 1]);
            $message = 'That device is signed out.';
        } else {
            $message = 'That device was already signed out.';
        }

        $this->reset('devicePassword', 'signingOut');
        $this->dispatch('hs-toast', message: $message);
    }

    private function confirmPassword(): void
    {
        $this->ensureNotThrottled('2fa-password');
        if (! Hash::check($this->twoFactorPassword, auth()->user()->password)) {
            throw ValidationException::withMessages(['twoFactorPassword' => 'The password is incorrect.']);
        }
    }

    private function ensureNotThrottled(string $key): void
    {
        $limiterKey = 'profile:'.$key.':'.auth()->id();
        if (RateLimiter::tooManyAttempts($limiterKey, 5)) {
            throw ValidationException::withMessages(['general' => 'Too many attempts. Please wait a minute and try again.']);
        }
        RateLimiter::hit($limiterKey, 60);
    }

    public function render(): View
    {
        $devices = app(SignedInDevices::class);
        $user = auth()->user()->fresh();

        return view('livewire.admin.profile', [
            'user' => $user,
            'twoFactorPending' => $user->two_factor_secret && ! $user->two_factor_confirmed_at,
            'twoFactorEnabled' => (bool) $user->two_factor_confirmed_at,
            'twoFactorRequired' => (bool) $user->two_factor_required,
            'qrSvg' => $user->two_factor_secret && ! $user->two_factor_confirmed_at ? $user->twoFactorQrCodeSvg() : null,
            'recoveryCodes' => $this->showRecoveryCodes && $user->two_factor_secret ? $user->recoveryCodes() : [],
            'devices' => $devices->for($user, session()->getId()),
            'devicesAvailable' => $devices->available(),
            'locales' => SiteSettings::LOCALES,
        ]);
    }
}
