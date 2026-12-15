<?php

namespace App\Livewire\Admin\Settings;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Messaging\Telegram\TelegramBot;
use App\Domain\Settings\SettingsRepository;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Throwable;

/** Telegram group alerts for the team: new orders, payments, cancellations. */
#[Layout('layouts::admin')]
#[Title('Telegram alerts')]
class Telegram extends Component
{
    public bool $enabled = false;

    /** Never filled from the database; empty = keep the saved token. */
    public string $token = '';

    public string $chatId = '';

    /** @var array<int, string> ticked checkboxes (keys can have gaps after unticking) */
    public array $events = [];

    /** @var array<string, string> chat id => name, found with "Find my group" */
    public array $chats = [];

    public ?string $result = null;

    public bool $resultOk = false;

    public function mount(SettingsRepository $s): void
    {
        $this->authorize(P::ManageSms->value);
        $this->enabled = (bool) $s->get('telegram.enabled', false);
        $this->chatId = (string) $s->get('telegram.chat_id', '');
        $this->events = array_values((array) $s->get('telegram.events', array_keys(TelegramBot::EVENTS)));
    }

    public function findChats(TelegramBot $bot, SettingsRepository $s): void
    {
        $this->authorize(P::ManageSms->value);
        try {
            $this->chats = $bot->recentChats($this->token !== '' ? trim($this->token) : (string) $s->get('telegram.bot_token'));
            [$this->resultOk, $this->result] = $this->chats
                ? [true, 'Pick your group below.']
                : [false, 'No groups found yet. Add the bot to your group, send any message in the group (e.g. "hi"), then press the button again.'];
        } catch (Throwable $e) {
            [$this->resultOk, $this->result] = [false, $e->getMessage()];
        }
    }

    public function save(SettingsRepository $s, AuditLogger $audit): void
    {
        $this->authorize(P::ManageSms->value);
        $this->token = trim($this->token);
        $hasToken = $this->token !== '' || filled($s->get('telegram.bot_token'));
        $this->validate([
            'token' => ['nullable', 'string', function ($attr, $value, $fail) {
                if ($value !== '' && ! TelegramBot::validToken($value)) {
                    $fail('That does not look like a bot token (it looks like 123456789:ABC…).');
                }
            }],
            'chatId' => [$this->enabled ? 'required' : 'nullable', 'string', 'max:40', 'regex:/^(-?\d{5,20}|@[A-Za-z0-9_]{5,32})$/'],
            'events' => ['array'],
            'events.*' => [Rule::in(array_keys(TelegramBot::EVENTS))],
        ], ['chatId.regex' => 'Use "Find my group" to fill this in.', 'chatId.required' => 'Choose the group that gets the alerts.']);
        if ($this->enabled && ! $hasToken) {
            $this->addError('token', 'Paste the bot token from @BotFather.');

            return;
        }

        if ($this->token !== '') {
            $s->set('telegram.bot_token', $this->token, secret: true);
            $this->token = '';
        }
        $s->setMany('telegram', ['enabled' => $this->enabled, 'chat_id' => $this->chatId ?: null, 'events' => array_values($this->events)]);
        $audit->log('settings.telegram_updated', null, [], ['enabled' => $this->enabled, 'events' => $this->events]);
        $this->dispatch('hs-toast', message: 'Telegram alerts saved.');
    }

    public function sendTest(TelegramBot $bot, SettingsRepository $s): void
    {
        $this->authorize(P::ManageSms->value);
        try {
            $bot->send('✅ <b>'.e(settings('business.name', config('app.name'))).'</b>: Telegram alerts work. New orders will appear here.',
                $this->token !== '' ? trim($this->token) : null, $this->chatId !== '' ? $this->chatId : null);
            [$this->resultOk, $this->result] = [true, 'Test message sent. Check your Telegram group.'];
        } catch (Throwable $e) {
            [$this->resultOk, $this->result] = [false, $e->getMessage()];
        }
    }

    public function render(SettingsRepository $s): View
    {
        return view('livewire.admin.settings.telegram', ['tokenSaved' => filled($s->get('telegram.bot_token')), 'allEvents' => TelegramBot::EVENTS]);
    }
}
