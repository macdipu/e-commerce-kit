<?php

namespace App\Livewire\Admin\Settings;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Messaging\AccountList;
use App\Domain\Messaging\MailAccounts;
use App\Domain\Messaging\Models\EmailMessage;
use App\Domain\Messaging\OrderEmails;
use App\Domain\Messaging\SendingCompanies;
use App\Domain\Messaging\SendingLimits;
use App\Domain\Settings\SettingsRepository;
use App\Domain\Settings\SiteSettings;
use App\Livewire\Admin\Settings\Concerns\HasAccountList;
use App\Livewire\Admin\Settings\Concerns\HasCompanies;
use App\Livewire\Admin\Settings\Concerns\HasSendingLimits;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Throwable;

/** Outgoing email (password resets, staff invitations, order updates to customers) through any number of SMTP accounts. Passwords stored encrypted. */
#[Layout('layouts::admin')]
#[Title('Email sending')]
class Email extends Component
{
    use HasAccountList, HasCompanies, HasSendingLimits;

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
        $this->fallback = (bool) $s->get('mail.fallback', true);
        $this->edit((string) ($this->accounts()->all()[0]['id'] ?? ''));
        $this->showChoices();
        $this->fromAddress = (string) $s->get('mail.from_address', '');
        $this->fromName = (string) $s->get('mail.from_name', settings('business.name', ''));
        $this->replyTo = (string) $s->get('mail.reply_to', '');
        foreach (array_keys(OrderEmails::EVENTS) as $event) {
            $this->notify[$event] = OrderEmails::isEnabled($event);
            $this->texts[$event] = (string) OrderEmails::ownText($event);
        }
    }

    private function accounts(): AccountList
    {
        return AccountList::mail();
    }

    private function listPermission(): P
    {
        return P::ManageSettings;
    }

    private function listChanged(): void
    {
        SiteSettings::apply(app());
        MailAccounts::purge();
    }

    private function showAccount(array $row): void
    {
        $this->host = (string) ($row['host'] ?? '');
        $this->port = (string) (($row['port'] ?? null) ?: '587');
        $this->encryption = (string) (($row['encryption'] ?? null) ?: 'tls');
        $this->username = (string) ($row['username'] ?? '');
        $this->password = '';
        $this->testResult = null;
        $this->showLimits($row);
        $this->company = $row === [] ? '' : $this->companyOfForm();
    }

    private function companies(): array
    {
        return SendingCompanies::mail();
    }

    private function clearAccount(): void
    {
        $this->host = $this->username = $this->password = '';
        $this->port = '587';
        $this->encryption = 'tls';
        $this->testResult = null;
    }

    private function sendingLimits(): SendingLimits
    {
        return SendingLimits::mail();
    }

    private function accountHost(): string
    {
        return strtolower(trim($this->host));
    }

    public function save(SettingsRepository $s, AuditLogger $audit): void
    {
        $this->authorize(P::ManageSettings->value);
        $smtp = $this->mailer === 'smtp';
        $list = $this->accounts();
        $row = $list->find($this->editing);
        // Empty form of a new account: fine, unless real sending is on and there is no account at all.
        $account = $row !== null || trim($this->host) !== '' || ($smtp && $list->all() === []);
        $this->validate([
            ...$this->limitRules(),
            'mailer' => ['required', Rule::in(['off', 'smtp'])],
            'fallback' => ['boolean'],
            'host' => [$account ? 'required' : 'nullable', 'string', 'max:190', 'regex:/^[A-Za-z0-9.-]+$/'],
            'port' => [$account ? 'required' : 'nullable', 'integer', 'between:1,65535'],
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
        ], [...$this->limitMessages(), 'texts.*' => 'Use up to 500 letters.', 'host.regex' => 'Write only the server name, e.g. smtp.gmail.com']);

        if ($account && ! $row && $list->isFull()) {
            $this->addError('host', 'You already have '.AccountList::MAX.' accounts. Delete one first.');

            return;
        }
        if ($account) {
            // A saved password is only ever sent to the server it was saved for.
            if ($row && trim($this->host) !== (string) $row['host'] && $this->password === '' && $list->secret($row['id'], 'password') !== '') {
                $list->setSecret($row['id'], 'password', null);
                $passwordRemoved = true;
            }
            $this->editing = $list->put((string) ($row['id'] ?? ''), [
                'host' => trim($this->host),
                'port' => (int) $this->port ?: 587,
                'encryption' => $this->encryption,
                'username' => trim($this->username) ?: null,
                ...$this->limitValues(),
            ]);
            if ($this->password !== '') {
                $list->setSecret($this->editing, 'password', $this->password);
                $this->password = '';
            }
            $this->company = $this->companyOfForm();
        }

        $s->setMany('mail', [
            'mailer' => $this->mailer,
            'fallback' => $this->fallback,
            'from_address' => trim($this->fromAddress) ?: null,
            'from_name' => trim($this->fromName) ?: null,
            'reply_to' => trim($this->replyTo) ?: null,
            ...$this->choiceValues(),
        ] + collect(OrderEmails::EVENTS)->mapWithKeys(fn ($texts, $event) => ['notify_'.$event => (bool) ($this->notify[$event] ?? false)])->all()
            + collect(OrderEmails::EVENTS)->mapWithKeys(fn ($texts, $event) => ['text_'.$event => trim((string) ($this->texts[$event] ?? '')) ?: null])->all());
        $this->listChanged();

        $audit->log('settings.email_updated', null, [], ['mailer' => $this->mailer, 'host' => $this->host, 'fallback' => $this->fallback, 'customer_emails' => array_keys(array_filter($this->notify)),
            'account_limits' => $account ? $this->limitValues() : null, 'limits' => $this->choiceValues()]);
        $this->dispatch('hs-toast', message: empty($passwordRemoved)
            ? 'Email settings saved.'
            : 'Email settings saved. The mail server changed, so the saved password was removed: enter the password for the new server.', error: ! empty($passwordRemoved));
    }

    public function sendTest(): void
    {
        $this->authorize(P::ManageSettings->value);
        $to = (string) auth()->user()->email;
        try {
            // Through the account shown on the page, also when it is switched off or not the first one.
            $row = $this->accounts()->find($this->editing);
            $real = settings('mail.mailer') === 'smtp';
            if ($real && ! $row) {
                [$this->testOk, $this->testResult] = [false, 'Save the account first.'];

                return;
            }
            Mail::mailer($real ? MailAccounts::mailer($row['id']) : null)->raw('This is a test email from '.settings('business.name', config('app.name')).'. Email sending works.', function ($m) use ($to) {
                $m->to($to)->subject('Test email');
            });
            [$this->testOk, $this->testResult] = [true, $real
                ? 'Sent to '.$to.' through '.$row['host'].'. Check the inbox (and spam folder).'
                : 'Email sending is off, so nothing was sent. Choose SMTP and save first.'];
        } catch (Throwable $e) {
            Log::warning('Test email failed', ['error' => $e->getMessage()]);
            [$this->testOk, $this->testResult] = [false, 'Could not send: '.str($e->getMessage())->limit(200)];
        }
    }

    public function render(): View
    {
        return view('livewire.admin.settings.email', [
            'passwordSaved' => $this->accounts()->find($this->editing) !== null && $this->accounts()->secret($this->editing, 'password') !== '',
            'accounts' => $this->rows(),
            'companies' => $this->companies(),
            'chosen' => $this->companies()[$this->company] ?? null,
            'waiting' => EmailMessage::query()->where('status', 'waiting')->count(),
            'skipped' => EmailMessage::query()->where('status', 'limited')->where('created_at', '>=', now()->subDays(7))->count(),
            'lastFailed' => EmailMessage::query()->where('status', 'failed')->where('created_at', '>=', now()->subDays(7))->latest('id')->first(),
        ]);
    }

    /** @return list<array{id: string, on: bool, label: string, note: string|null, usage: string, chip: array{0: string, 1: string}}> rows of the list */
    private function rows(): array
    {
        return array_map(fn (array $row) => [
            'usage' => ($status = SendingLimits::mail()->status($row))['text'].($status['full'] && $status['urgent'] ? '. Password resets are still sent.' : ''),
            'id' => (string) $row['id'],
            'on' => (bool) $row['on'],
            'label' => (string) $row['host'],
            'note' => $row['username'] ?? null,
            'chip' => match (true) {
                ! $row['on'] => ['c-draft', 'Off'],
                $status['full'] !== null => ['c-hold', $status['full']],
                default => ['c-active', 'On'],
            },
        ], $this->accounts()->all());
    }
}
