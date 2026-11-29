<?php

namespace App\Services\Commerce;

use App\Services\System\OutboundDeliveryPolicy;

/** Temporary containment: there is no trusted phone ownership/consent proof. */
final class WhatsAppRecipientPolicy
{
    public const DENIED = 'whatsapp_recipient_not_authorized';

    public static function allows(): bool
    {
        return false; // Not configurable. Reopening requires a separately approved proof design.
    }

    public static function reason(): string
    {
        return app(OutboundDeliveryPolicy::class)->allows('whatsapp')
            ? self::DENIED : OutboundDeliveryPolicy::BLOCKED;
    }

    public static function feedback(): string
    {
        return self::reason() === OutboundDeliveryPolicy::BLOCKED
            ? __('Outbound delivery blocked by policy.')
            : __('WhatsApp recipient not authorized; sending paused.');
    }
}
