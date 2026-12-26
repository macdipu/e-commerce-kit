<?php

namespace App\Domain\Messaging\Telegram;

use App\Domain\Settings\SettingsRepository;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Staff alerts in a Telegram group (Settings → Telegram alerts). The shop owner makes
 * their own bot with @BotFather and adds it to their team's group; nothing is shared
 * with E-Commerce Kit. The token is stored encrypted and only used on the server.
 */
class TelegramBot
{
    public const EVENTS = [
        'order_placed' => 'New order',
        'payment_received' => 'Online payment received',
        'order_cancelled' => 'Order cancelled',
        'order_returned' => 'Order returned / delivery failed',
        'sending_limit' => 'Email or SMS limit almost or fully used',
    ];

    public function __construct(private SettingsRepository $settings) {}

    public function enabled(string $event): bool
    {
        return (bool) $this->settings->get('telegram.enabled', false)
            && filled($this->settings->get('telegram.bot_token'))
            && filled($this->settings->get('telegram.chat_id'))
            && in_array($event, (array) $this->settings->get('telegram.events', array_keys(self::EVENTS)), true);
    }

    /** Send to the saved group (or the given token/chat while testing). */
    public function send(string $html, ?string $token = null, ?string $chatId = null): void
    {
        $token ??= (string) $this->settings->get('telegram.bot_token');
        $chatId ??= (string) $this->settings->get('telegram.chat_id');
        if (! self::validToken($token) || $chatId === '') {
            throw new RuntimeException('Telegram bot token or group is not set.');
        }

        $response = $this->call($token, fn () => Http::timeout(15)->connectTimeout(5)->asForm()->post('https://api.telegram.org/bot'.$token.'/sendMessage', [
            'chat_id' => $chatId,
            'text' => $html,
            'parse_mode' => 'HTML',
            'disable_web_page_preview' => 'true',
        ]));
        if (! $response->successful() || ! $response->json('ok')) {
            throw new RuntimeException('Telegram said: '.($response->json('description') ?: 'HTTP '.$response->status()));
        }
    }

    /**
     * Groups and chats the bot has seen recently, so owners can pick one instead of hunting for an id.
     *
     * @return array<string, string> chat id => title
     */
    public function recentChats(string $token): array
    {
        if (! self::validToken($token)) {
            throw new RuntimeException('That does not look like a bot token (it looks like 123456789:ABC…).');
        }
        $response = $this->call($token, fn () => Http::timeout(15)->get('https://api.telegram.org/bot'.$token.'/getUpdates', ['allowed_updates' => '["message","my_chat_member"]']));
        if (! $response->successful() || ! $response->json('ok')) {
            throw new RuntimeException('Telegram said: '.($response->json('description') ?: 'HTTP '.$response->status()));
        }
        $chats = [];
        foreach ((array) $response->json('result') as $update) {
            $chat = $update['message']['chat'] ?? $update['my_chat_member']['chat'] ?? null;
            if (is_array($chat) && isset($chat['id'])) {
                $chats[(string) $chat['id']] = (string) ($chat['title'] ?? trim(($chat['first_name'] ?? '').' '.($chat['last_name'] ?? '')) ?: $chat['id']);
            }
        }

        return $chats;
    }

    /**
     * Telegram puts the bot token in the web address, and network errors quote that
     * address. Errors are rewritten here so the token never reaches a log, the
     * failed-jobs table or the screen.
     *
     * @param  callable(): Response  $request
     */
    private function call(string $token, callable $request): Response
    {
        try {
            return $request();
        } catch (ConnectionException) {
            throw new RuntimeException('Could not reach Telegram. Check the internet connection and try again.');
        } catch (Throwable $e) {
            throw new RuntimeException(str_replace($token, '***', $e->getMessage()));
        }
    }

    public static function validToken(string $token): bool
    {
        return (bool) preg_match('/^\d{5,15}:[A-Za-z0-9_-]{30,64}$/', $token);
    }
}
