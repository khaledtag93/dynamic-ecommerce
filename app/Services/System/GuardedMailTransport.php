<?php

namespace App\Services\System;

use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\RawMessage;

/** Check again at send time, including previously resolved worker mailers. */
final class GuardedMailTransport implements TransportInterface
{
    public function __construct(private readonly TransportInterface $inner)
    {
    }

    public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
    {
        if (! app(OutboundDeliveryPolicy::class)->allows('email')) {
            throw new OutboundDeliveryBlocked;
        }

        return $this->inner->send($message, $envelope);
    }

    public function __toString(): string
    {
        return 'outbound-guarded';
    }
}
