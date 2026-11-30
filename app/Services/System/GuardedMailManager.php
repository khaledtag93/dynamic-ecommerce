<?php

namespace App\Services\System;

use Illuminate\Mail\MailManager;
use Illuminate\Mail\Transport\ArrayTransport;

/** Guard default, named, on-demand and composite Laravel transports. */
final class GuardedMailManager extends MailManager
{
    public function createSymfonyTransport(array $config)
    {
        $transport = $config['transport'] ?? $this->app['config']['mail.driver'];

        if ($transport === 'array' && empty($config['url'])) {
            // Never let a custom creator replace the known in-memory capture.
            return new ArrayTransport;
        }

        if ($transport === 'qas_mailtrap') {
            if (array_diff_key($config, ['transport' => true, 'name' => true]) !== []
                || ($config['name'] ?? 'qas_mailtrap') !== 'qas_mailtrap') {
                throw new OutboundDeliveryBlocked;
            }

            return QasMailtrapTransport::create();
        }

        if (! app(OutboundDeliveryPolicy::class)->allows('email')) {
            throw new OutboundDeliveryBlocked;
        }

        $this->assertLiveTransport($config);

        return new GuardedMailTransport(parent::createSymfonyTransport($config));
    }

    protected function get($name)
    {
        $mailer = parent::get($name);
        $config = $this->getConfig($name);
        $transport = $config['transport'] ?? $this->app['config']['mail.driver'];

        // Do not report an old cached array capture as a newly configured
        // live mailer (or reuse a live mailer as a local capture).
        if (($transport === 'array') !== ($mailer->getSymfonyTransport() instanceof ArrayTransport)) {
            throw new OutboundDeliveryBlocked;
        }

        if (($transport === 'qas_mailtrap') !== ($mailer->getSymfonyTransport() instanceof QasMailtrapTransport)) {
            throw new OutboundDeliveryBlocked;
        }

        return $mailer;
    }

    private function assertLiveTransport(array $config, array $ancestors = []): void
    {
        $transport = $config['transport'] ?? $this->app['config']['mail.driver'];

        if (! is_string($transport) || ! in_array($transport, OutboundDeliveryPolicy::LIVE_MAIL_TRANSPORTS, true)) {
            throw new OutboundDeliveryBlocked;
        }

        if (! in_array($transport, ['failover', 'roundrobin'], true)) {
            return;
        }

        // No silent fallback to log/array (which would look like live success).
        $children = $config['mailers'] ?? null;
        if (! is_array($children) || $children === [] || count($ancestors) >= 16) {
            throw new OutboundDeliveryBlocked;
        }

        foreach ($children as $name) {
            if (! is_string($name) || $name === '' || in_array($name, $ancestors, true)) {
                throw new OutboundDeliveryBlocked;
            }

            $child = $this->getConfig($name);
            if (! is_array($child)) {
                throw new OutboundDeliveryBlocked;
            }

            $this->assertLiveTransport($child, [...$ancestors, $name]);
        }
    }
}
