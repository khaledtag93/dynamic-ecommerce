<?php

namespace App\Services\System;

use Illuminate\Mail\Transport\ArrayTransport;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;

/** QAS-only test capture. Never a live delivery transport. */
final class QasMailtrapTransport implements TransportInterface
{
    private const HOST = 'sandbox.smtp.mailtrap.io';
    private const PORT = 2525;
    private const ORIGIN = 'https://v42.tag-marketplace.com';

    private readonly string $configurationFingerprint;

    public function __construct(private readonly TransportInterface $inner)
    {
        $this->configurationFingerprint = self::fingerprint(self::settings());
    }

    public static function create(): self
    {
        [$username, $password] = self::settings();

        // No URL, arbitrary SMTP host, fallback, custom factory or TLS override.
        $smtp = new EsmtpTransport(self::HOST, self::PORT, false);
        $smtp->setAutoTls(true);
        $smtp->setRequireTls(true);
        $smtp->setUsername($username);
        $smtp->setPassword($password);
        $smtp->getStream()->setTimeout(10);

        return new self($smtp);
    }

    public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
    {
        $settings = self::settings();
        if (! hash_equals($this->configurationFingerprint, self::fingerprint($settings))) {
            throw new OutboundDeliveryBlocked;
        }

        // Only one explicitly enrolled synthetic address. Everything else
        // retains the previous request-local array capture (no SMTP, no logs).
        // Check both visible headers and SMTP envelope, including overrides.
        if (! $message instanceof Email) {
            throw new OutboundDeliveryBlocked;
        }
        $envelope ??= Envelope::create($message);
        $recipients = $envelope->getRecipients();
        $to = $message->getTo();
        if (count($recipients) !== 1 || count($to) !== 1
            || $message->getCc() !== [] || $message->getBcc() !== []
            || strtolower($recipients[0]->getAddress()) !== strtolower($to[0]->getAddress())
            || ! in_array(strtolower($to[0]->getAddress()), $settings[2], true)) {
            return (new ArrayTransport)->send($message, $envelope);
        }

        try {
            return $this->inner->send($message, $envelope);
        } catch (\Throwable) {
            // SMTP diagnostics may include message contents or credentials.
            // Never expose or chain them and never fall back to live sending.
            throw new OutboundDeliveryBlocked;
        }
    }

    public function __toString(): string
    {
        return 'qas-mailtrap-capture';
    }

    private static function settings(): array
    {
        if (! app()->environment('staging')
            || config('app.env') !== 'staging'
            || ! in_array(config('app.url'), [self::ORIGIN, self::ORIGIN.'/'], true)
            || config('app.debug') !== false
            || config('outbound.live_email') !== false
            || config('outbound.live_whatsapp') !== false
            || config('outbound.qas_mailtrap.enabled') !== true
            || config('mail.default') !== 'qas_mailtrap') {
            throw new OutboundDeliveryBlocked;
        }

        $username = config('outbound.qas_mailtrap.username');
        $password = config('outbound.qas_mailtrap.password');
        $addresses = config('outbound.qas_mailtrap.recipients');
        if (! is_string($username) || trim($username) === ''
            || ! is_string($password) || trim($password) === ''
            || ! is_string($addresses)) {
            throw new OutboundDeliveryBlocked;
        }

        $recipients = array_map(fn ($address) => strtolower(trim($address)), explode(',', $addresses));
        if (count($recipients) > 2 || count(array_unique($recipients)) !== count($recipients)) {
            throw new OutboundDeliveryBlocked;
        }
        foreach ($recipients as $address) {
            if (! str_ends_with($address, '@example.invalid') || ! filter_var($address, FILTER_VALIDATE_EMAIL)) {
                throw new OutboundDeliveryBlocked;
            }
        }

        return [$username, $password, $recipients];
    }

    private static function fingerprint(#[\SensitiveParameter] array $settings): string
    {
        return hash('sha256', serialize($settings));
    }
}
