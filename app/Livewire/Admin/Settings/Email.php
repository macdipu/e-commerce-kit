<?php

namespace App\Livewire\Admin\Settings;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Messaging\Models\EmailMessage;
use App\Domain\Messaging\OrderEmails;
use App\Domain\Settings\SettingsRepository;
use App\Domain\Settings\SiteSettings;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Throwable;

/** Outgoing email (password resets, staff invitations, order updates to customers) through any SMTP service. Password stored encrypted. */
#[Layout('layouts::admin')]
#[Title('Email sending')]
class Email extends Component
{
    public string $mailer = 'off';

    public string $host = '';

    public string $port = '587';

    public string $encryption = 'tls';

    public string $username = '';

    /** Never filled from the database; empty = keep the saved password. */
    public string $password = '';

    public string $fromAddress = '';

    public string $fromName = '';

    /** Replies to sent emails go here (empty = the From address). */
    public string $replyTo = '';

    /** @var array<string, bool> customer e-mail => on */
    public array $notify = [];

    /** @var array<string, string|null> customer e-mail => the owner's own sentence */
    public array $texts = [];

    public ?string $testResult = null;

    public bool $testOk = false;

    public function mount(SettingsRepository $s): void
    {
        $this->authorize(P::ManageSettings->value);
        $this->mailer = $s->get('mail.mailer') === 'smtp' ? 'smtp' : 'off';
        $this->host = (string) $s->get('mail.host', '');
        $this->port = (string) $s->get('mail.port', '587');
        $this->encryption = (string) $s->get('mail.encryption', 'tls');
        $this->username = (string) $s->get('mail.username', '');
        $this->fromAddress = (string) $s->get('mail.from_address', '');
        $this->fromName = (string) $s->get('mail.from_name', settings('business.name', ''));
        $this->replyTo = (string) $s->get('mail.reply_to', '');
        foreach (array_keys(OrderEmails::EVENTS) as $event) {
            $this->notify[$event] = OrderEmails::isEnabled($event);
            $this->texts[$event] = (string) OrderEmails::ownText($event);
        }
    }

    public function save(SettingsRepository $s, AuditLogger $audit): void
    {
        $this->authorize(P::ManageSettings->value);
        $smtp = $this->mailer === 'smtp';
        $this->validate([
            'mailer' => ['required', Rule::in(['off', 'smtp'])],
            'host' => [$smtp ? 'required' : 'nullable', 'string', 'max:190', 'regex:/^[A-Za-z0-9.-]+$/'],
            'port' => [$smtp ? 'required' : 'nullable', 'integer', 'between:1,65535'],
            'encryption' => ['required', Rule::in(['tls', 'ssl'])],
            'username' => ['nullable', 'string', 'max:190'],
            'password' => ['nullable', 'string', 'max:190'],
            'fromAddress' => [$smtp ? 'required' : 'nullable', 'email', 'max:190'],
            'fromName' => ['nullable', 'string', 'max:100'],
            'replyTo' => ['nullable', 'email', 'max:190'],
            'notify' => ['array'],
            'notify.*' => ['boolean'],
            'texts' => ['array'],
            'texts.*' => ['nullable', 'string', 'max:500'],
        ], ['texts.*' => 'Use up to 500 letters.', 'host.regex' => 'Write only the server name, e.g. smtp.gmail.com']);

        // The saved password is only ever sent to the server it was saved for.
        $oldHost = (string) $s->get('mail.host', '');
        $hostChanged = $oldHost !== '' && trim($this->host) !== $oldHost;
        if ($hostChanged && $this->password === '' && filled($s->get('mail.password'))) {
            $s->forget('mail.password');
            $passwordRemoved = true;
        }

        $s->setMany('mail', [
            'mailer' => $this->mailer,
            'host' => trim($this->host) ?: null,
            'port' => (int) $this->port ?: 587,
            'encryption' => $this->encryption,
            'username' => trim($this->username) ?: null,
            'from_address' => trim($this->fromAddress) ?: null,
            'from_name' => trim($this->fromName) ?: null,
            'reply_to' => trim($this->replyTo) ?: null,
        ] + collect(OrderEmails::EVENTS)->mapWithKeys(fn ($texts, $event) => ['notify_'.$event => (bool) ($this->notify[$event] ?? false)])->all()
            + collect(OrderEmails::EVENTS)->mapWithKeys(fn ($texts, $event) => ['text_'.$event => trim((string) ($this->texts[$event] ?? '')) ?: null])->all());
        if ($this->password !== '') {
            $s->set('mail.password', $this->password, secret: true);
            $this->password = '';
        }
        SiteSettings::apply(app());

        $audit->log('settings.email_updated', null, [], ['mailer' => $this->mailer, 'host' => $this->host, 'customer_emails' => array_keys(array_filter($this->notify))]);
        $this->dispatch('hs-toast', message: empty($passwordRemoved)
            ? 'Email settings saved.'
            : 'Email settings saved. The mail server changed, so the saved password was removed: enter the password for the new server.', error: ! empty($passwordRemoved));
    }

    public function sendTest(): void
    {
        $this->authorize(P::ManageSettings->value);
        $to = (string) auth()->user()->email;
        try {
            Mail::raw('This is a test email from '.settings('business.name', config('app.name')).'. Email sending works.', function ($m) use ($to) {
                $m->to($to)->subject('Test email');
            });
            [$this->testOk, $this->testResult] = [true, config('mail.default') === 'smtp'
                ? 'Sent to '.$to.'. Check the inbox (and spam folder).'
                : 'Email sending is off, so nothing was sent. Choose SMTP and save first.'];
        } catch (Throwable $e) {
            Log::warning('Test email failed', ['error' => $e->getMessage()]);
            [$this->testOk, $this->testResult] = [false, 'Could not send: '.str($e->getMessage())->limit(200)];
        }
    }

    public function render(SettingsRepository $s): View
    {
        return view('livewire.admin.settings.email', [
            'passwordSaved' => filled($s->get('mail.password')),
            'lastFailed' => EmailMessage::query()->where('status', 'failed')->where('created_at', '>=', now()->subDays(7))->latest('id')->first(),
        ]);
    }
}
