<?php

namespace App\Domain\Messaging;

use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\RawMessage;
use Throwable;

/** One email account of the shop. Counts every email, also staff password resets, and refuses when the account is full, so the next one is used. */
final class LimitedTransport implements TransportInterface
{
    public function __construct(private readonly TransportInterface $inner, private readonly string $account) {}

    public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
    {
        $row = AccountList::mail()->find($this->account);
        if ($row === null) {
            return $this->inner->send($message, $envelope);
        }
        $limits = SendingLimits::mail();
        $envelope ??= Envelope::create($message);
        $place = $limits->take($row, max(1, count($envelope->getRecipients())), urgent: ! MailAccounts::sendingOrdinary())
            ?? throw new TransportException(MailAccounts::FULL);
        try {
            return $this->inner->send($message, $envelope);
        } catch (Throwable $e) {
            $limits->giveBack($place);

            throw $e;
        }
    }

    public function __toString(): string
    {
        return (string) $this->inner;
    }
}
