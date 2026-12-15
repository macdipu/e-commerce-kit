<?php

namespace App\Domain\Messaging\Gateways;

use App\Domain\Messaging\Contracts\SmsGateway;
use App\Domain\Messaging\SmsResult;

/**
 * Mock SMS driver for tests: keeps messages in memory, never sends anything.
 * Bind it with `app()->instance(SmsGateway::class, $mock = new MockSmsGateway)`.
 */
class MockSmsGateway implements SmsGateway
{
    /** @var list<array{phone: string, message: string}> */
    public array $sent = [];

    public function __construct(public bool $configured = true, public bool $accept = true) {}

    public function key(): string
    {
        return 'mock';
    }

    public function isConfigured(): bool
    {
        return $this->configured;
    }

    public function send(string $phone, string $message): SmsResult
    {
        if (! $this->accept) {
            return SmsResult::fail('Rejected by the mock provider');
        }
        $this->sent[] = ['phone' => $phone, 'message' => $message];

        return SmsResult::ok(['driver' => 'mock']);
    }
}
