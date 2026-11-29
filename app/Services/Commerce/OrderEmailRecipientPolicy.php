<?php

namespace App\Services\Commerce;

use App\Models\Order;
use App\Models\User;

/** Current ownership, not historical consent or continuous mailbox control. */
final class OrderEmailRecipientPolicy
{
    public const VERSION = 1;
    public const DENIED = 'email_recipient_not_authorized';

    /** Caller holds current order lock; user lock follows order lock. */
    public function decide(Order $snapshot, Order $current): array
    {
        $denied = ['version' => self::VERSION, 'reason' => self::DENIED, 'recipient' => null];
        if ($snapshot->sales_channel !== Order::SALES_CHANNEL_STOREFRONT
            || $current->sales_channel !== Order::SALES_CHANNEL_STOREFRONT
            || ! $snapshot->user_id || (int) $snapshot->user_id !== (int) $current->user_id
            || ! $snapshot->relationLoaded('user')) {
            return $denied;
        }
        $captured = $snapshot->user;
        $email = trim((string) $snapshot->customer_email);
        if (! $captured || (int) $captured->id !== (int) $snapshot->user_id
            || $captured->role_as !== 0 || ! $captured->email_verified_at
            || ! is_int($captured->email_identity_version)
            || ! filter_var($email, FILTER_VALIDATE_EMAIL)
            || trim((string) $captured->email) !== $email
            || trim((string) $current->customer_email) !== $email) {
            return $denied;
        }
        $owner = User::query()->whereKey($snapshot->user_id)->lockForUpdate()->first();
        if (! $owner || $owner->role_as !== 0 || ! $owner->email_verified_at
            || $owner->email_identity_version !== $captured->email_identity_version
            || ! $owner->email_verified_at->equalTo($captured->email_verified_at)
            || trim((string) $owner->email) !== $email) {
            return $denied;
        }

        return ['version' => self::VERSION, 'reason' => 'authorized',
            'recipient' => $email, 'owner_id' => (int) $owner->id,
            'identity_version' => $owner->email_identity_version];
    }
}
