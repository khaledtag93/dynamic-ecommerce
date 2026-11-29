<?php

namespace App\Services\System;

/** Deployment-owned policy, independent of admin/website settings. No IO. */
final class OutboundDeliveryPolicy
{
    public const BLOCKED = 'blocked_by_outbound_policy';

    public const LIVE_MAIL_TRANSPORTS = [
        'smtp', 'sendmail', 'ses', 'ses-v2', 'postmark', 'mailgun',
        'resend', 'cloudflare', 'failover', 'roundrobin',
    ];

    public function allows(string $channel): bool
    {
        return in_array($channel, ['email', 'whatsapp'], true)
            && app()->environment('production')
            && config('app.env') === 'production'
            && config('outbound.live_'.$channel) === true;
    }

    public function allowsDelivery(string $channel): bool
    {
        if (in_array($channel, ['database', 'in_app'], true)) {
            return true;
        }

        if (! $this->allows($channel)) {
            return false;
        }

        if ($channel === 'email') {
            // A local array capture is not a live delivery. The guarded
            // manager independently validates resolved URL/composite configs.
            $name = config('mail.default');
            $transport = config('mail.driver') ?: (is_string($name)
                ? config('mail.mailers.'.$name.'.transport')
                : null);

            return is_string($transport)
                && in_array($transport, self::LIVE_MAIL_TRANSPORTS, true);
        }

        return true;
    }
}
