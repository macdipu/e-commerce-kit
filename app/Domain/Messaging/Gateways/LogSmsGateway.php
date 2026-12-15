<?php

namespace App\Domain\Messaging\Gateways;

use App\Domain\Messaging\Contracts\SmsGateway;
use App\Domain\Messaging\SmsResult;
use App\Domain\Settings\AppMode;
use Illuminate\Support\Facades\Log;

/**
 * Demo / development SMS driver: writes messages to the log instead of
 * sending them. Refused in production mode (D-009).
 */
class LogSmsGateway implements SmsGateway
{
    public function key(): string
    {
        return 'log';
    }

    public function isConfigured(): bool
    {
        return AppMode::isDemo();
    }

    public function send(string $phone, string $message): SmsResult
    {
        AppMode::assertDemo('The demo SMS driver');
        Log::channel(config('logging.default'))->info('[demo SMS] to '.$phone.': '.$message);

        return SmsResult::ok(['driver' => 'log']);
    }
}
