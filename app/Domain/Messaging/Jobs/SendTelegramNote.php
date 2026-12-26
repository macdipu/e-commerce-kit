<?php

namespace App\Domain\Messaging\Jobs;

use App\Domain\Messaging\Telegram\TelegramBot;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** A short note for the team's Telegram group that is not about an order. */
class SendTelegramNote implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 300];

    /** @param string $html already escaped */
    public function __construct(public string $event, public string $html) {}

    public function handle(TelegramBot $bot): void
    {
        if ($bot->enabled($this->event)) {
            $bot->send($this->html);
        }
    }
}
