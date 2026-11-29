<?php

namespace App\Services\Growth\Channels;

use App\Services\System\OutboundDeliveryPolicy;
use App\Services\System\OutboundDeliveryBlocked;
use App\Mail\GrowthCampaignMail;
use App\Models\GrowthDelivery;
use App\Models\User;
use App\Services\Growth\Contracts\GrowthChannelDriver;
use Illuminate\Support\Facades\Mail;

class SmtpEmailGrowthChannel implements GrowthChannelDriver
{
    public function send(GrowthDelivery $delivery, ?User $user, array $payload): array
    {
        $email = $user?->email ?: (string) ($delivery->recipient ?? '');

        if ($email === '') {
            return [
                'status' => 'skipped',
                'recipient' => null,
                'meta' => ['reason' => 'missing_email'],
            ];
        }

        if (! app(OutboundDeliveryPolicy::class)->allowsDelivery('email')) {
            return ['status' => 'skipped', 'recipient' => null, 'meta' => ['reason' => OutboundDeliveryPolicy::BLOCKED]];
        }

        try {
            Mail::to($email)->send(new GrowthCampaignMail($payload));
        } catch (OutboundDeliveryBlocked $e) {
            return ['status' => 'skipped', 'recipient' => null, 'meta' => ['reason' => OutboundDeliveryPolicy::BLOCKED]];
        }

        return [
            'status' => 'sent',
            'recipient' => $email,
            'meta' => ['provider' => 'smtp'],
        ];
    }
}
