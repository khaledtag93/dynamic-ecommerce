<?php

namespace App\Services\Commerce;

use App\Services\System\OutboundDeliveryPolicy;
use App\Services\System\OutboundDeliveryBlocked;
use App\Contracts\Services\WhatsAppServiceInterface;
use App\Mail\OrderUpdateMail;
use App\Models\NotificationDispatchLog;
use App\Models\Order;
use App\Models\WhatsAppLog;
use App\Notifications\DeliveryStatusUpdatedNotification;
use App\Notifications\OrderStatusChangedNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Throwable;

class OrderNotificationService
{
    public const EVENT_STATUS_UPDATED = 'order_status_updated';
    public const EVENT_CANCELLED = 'order_cancelled';
    public const EVENT_DELIVERY_UPDATED = 'delivery_status_updated';
    public const EVENT_REFUND_RECORDED = 'refund_recorded';

    public function __construct(
        protected WhatsAppServiceInterface $whatsAppService,
        protected StoreSettingsService $storeSettingsService,
        protected NotificationTemplateService $notificationTemplateService,
        protected NotificationAutomationService $notificationAutomationService,
    ) {
    }

    /**
     * @return array<string,array{label:string,description:string}>
     */
    public static function supportedChannels(): array
    {
        return [
            'database' => [
                'label' => __('In-app / database'),
                'description' => __('Stores notification records inside the application notification inbox.'),
            ],
            'email' => [
                'label' => __('Email'),
                'description' => __('Uses the configured Laravel mail driver to email the customer.'),
            ],
            'whatsapp' => [
                'label' => __('WhatsApp'),
                'description' => __('Uses the production WhatsApp channel and templates for customer updates.'),
            ],
            'sms' => [
                'label' => __('SMS (ready later)'),
                'description' => __('Reserved for a future SMS provider without changing the event engine structure.'),
            ],
        ];
    }

    /**
     * @return array<string,array{label:string,description:string}>
     */
    public static function eventDefinitions(): array
    {
        return [
            self::EVENT_STATUS_UPDATED => [
                'label' => __('Order status updated'),
                'description' => __('Triggered when the order moves between pending, processing, completed, and similar states.'),
            ],
            self::EVENT_CANCELLED => [
                'label' => __('Order cancelled'),
                'description' => __('Triggered when an order is cancelled and stock is restored.'),
            ],
            self::EVENT_DELIVERY_UPDATED => [
                'label' => __('Delivery status updated'),
                'description' => __('Triggered when the delivery progress changes such as preparing or delivered.'),
            ],
            self::EVENT_REFUND_RECORDED => [
                'label' => __('Refund recorded'),
                'description' => __('Triggered after a refund entry updates payment status and refund totals.'),
            ],
        ];
    }

    public function notifyStatusUpdated(Order $order, ?string $message = null, ?OrderNotificationOccurrence $occurrence = null): void
    {
        $message ??= __('Order :order is now :status.', [
            'order' => $order->order_number,
            'status' => $order->status_label,
        ]);

        $this->dispatch(self::EVENT_STATUS_UPDATED, $order, [
            'title' => __('Order update'),
            'message' => $message,
        ], $occurrence);
    }

    public function notifyCancelled(Order $order, ?string $message = null, ?OrderNotificationOccurrence $occurrence = null): void
    {
        $message ??= __('Your order :order was cancelled.', [
            'order' => $order->order_number,
        ]);

        $this->dispatch(self::EVENT_CANCELLED, $order, [
            'title' => __('Order cancelled'),
            'message' => $message,
        ], $occurrence);
    }

    public function notifyDeliveryUpdated(Order $order, ?string $message = null, ?OrderNotificationOccurrence $occurrence = null): void
    {
        $message ??= __('Delivery for order :order is now :status.', [
            'order' => $order->order_number,
            'status' => $order->delivery_status_label,
        ]);

        $this->dispatch(self::EVENT_DELIVERY_UPDATED, $order, [
            'title' => __('Delivery update'),
            'message' => $message,
        ], $occurrence);
    }

    public function notifyRefundRecorded(Order $order, ?string $message = null, ?OrderNotificationOccurrence $occurrence = null): void
    {
        $message ??= __('A refund was recorded on your order :order.', [
            'order' => $order->order_number,
        ]);

        $this->dispatch(self::EVENT_REFUND_RECORDED, $order, [
            'title' => __('Refund update'),
            'message' => $message,
        ], $occurrence);
    }

    /**
     * @param  array{title?:string,message?:string,channels?:array<int,string>,meta?:array<string,mixed>}  $payload
     */
    public function dispatch(string $event, Order $order, array $payload = [], ?OrderNotificationOccurrence $occurrence = null): void
    {
        if (! $occurrence?->matches($event, $order) || DB::transactionLevel() !== 0) {
            return; // Never issue an unkeyed or uncommitted common attempt.
        }
        $channels = $payload['channels'] ?? $this->channelsForEvent($event);
        // Recovery must never be disguised as an initial dispatch.
        foreach (['force_retry', 'automation_run', 'operator_retry', 'retry_of_id', 'test_send'] as $flag) {
            if (! empty($payload['meta'][$flag])) {
                return;
            }
        }
        $message = (string) ($payload['message'] ?? '');
        $title = (string) ($payload['title'] ?? '');
        $meta = (array) ($payload['meta'] ?? []);
        $preferredLocale = isset($payload['locale']) ? (string) $payload['locale'] : null;

        foreach ($channels as $channel) {
            if ($channel === 'whatsapp' && ! WhatsAppRecipientPolicy::allows()) {
                // Same B2 claim ownership and occurrence key, without rendering private data.
                $this->claimDispatch($event, $channel, $order, '', '', [], $occurrence);
                continue;
            }
            $rendered = $this->notificationTemplateService->renderForOrder($order, $event, $channel, $preferredLocale, [
                'custom_message' => $message,
            ]);

            $channelTitle = $title !== '' ? $title : (string) ($rendered['title'] ?? __('Order update'));
            $channelMessage = $message !== '' ? $message : (string) ($rendered['body'] ?? '');

            $logMeta = array_merge($meta, [
                'locale' => $rendered['locale'] ?? $preferredLocale,
                'template_id' => $rendered['template']?->id,
            ]);

            $claim = $this->claimDispatch($event, $channel, $order, $channelTitle, $channelMessage, $logMeta, $occurrence);
            if ($claim === null) {
                continue;
            }
            [$log, $attemptToken] = $claim;
            if ($channel === 'email' && $log->status === NotificationDispatchLog::STATUS_SKIPPED) {
                continue; // Privacy denial is terminal; no automation or fallback.
            }

            // Policy blocks are terminal for this attempt; do not trigger an
            // automatic retry/fallback. Preserve missing-recipient semantics.
            if (in_array($channel, ['email', 'whatsapp'], true)
                && filled($log->recipient)
                && ! app(OutboundDeliveryPolicy::class)->allowsDelivery($channel)) {
                $this->markDispatchSkipped($log, OutboundDeliveryPolicy::BLOCKED, $attemptToken);

                continue;
            }

            try {
                $result = match ($channel) {
                    'database' => $this->sendDatabase($event, $order, $channelMessage),
                    'email' => $this->sendEmail($event, $order, (string) ($rendered['subject'] ?: $channelTitle), $channelMessage, $log, $attemptToken),
                    'whatsapp' => $this->sendWhatsApp($event, $order),
                    default => 'skipped',
                };

                if ($channel === 'email' && $result === OrderEmailRecipientPolicy::DENIED) {
                    $this->recordOutcome($log, NotificationDispatchLog::STATUS_SKIPPED, 'recipient_denied', $attemptToken, [
                        'recipient' => null, 'title' => __('Email recipient not authorized.'),
                        'message' => '', 'error_message' => OrderEmailRecipientPolicy::DENIED, 'failed_at' => now(),
                    ]);
                    continue;
                }

                if ($result === 'skipped' || $result === false) {
                    $this->markDispatchSkipped($log, __('Recipient is missing or the channel is reserved for later.'), $attemptToken);

                    if ($log) {
                        $this->notificationAutomationService->executeForDispatch($log);
                    }

                    continue;
                }

                if ($channel === 'whatsapp') {
                    $this->recordOutcome($log, NotificationDispatchLog::STATUS_PENDING, 'dispatch_requested', $attemptToken);
                    continue;
                }
                if ($channel === 'email' && $result !== 'transport_accepted') {
                    $this->recordOutcome($log, NotificationDispatchLog::STATUS_PENDING, 'unknown', $attemptToken);
                    continue;
                }

                $this->markDispatchSent($log, $attemptToken, [
                    'provider' => $channel === 'whatsapp' ? 'whatsapp' : $channel,
                ]);
            } catch (OutboundDeliveryBlocked $e) {
                $this->markDispatchSkipped($log, OutboundDeliveryPolicy::BLOCKED, $attemptToken);
            } catch (Throwable $e) {
                $this->markDispatchFailed($log, $channel === 'email' ? 'email_attempt_failed' : $e->getMessage(), $attemptToken);

                if ($log) {
                    $this->notificationAutomationService->executeForDispatch($log);
                }

                Log::warning('Order notification channel failed.', [
                    'event' => $event,
                    'channel' => $channel,
                    'order_id' => $order->id,
                    'order_number' => $order->order_number,
                    'error' => $channel === 'email' ? $e::class : $e->getMessage(),
                ]);
            }
        }
    }

    public function retryDispatchLog(NotificationDispatchLog $log): array
    {
        return [
            'ok' => false,
            'message' => __('Notification resend is paused for safety. Review the original attempt.'),
            'reason_code' => NotificationDispatchLog::RECOVERY_PAUSED,
        ];
    }

    protected function sendDatabase(string $event, Order $order, string $message): bool
    {
        if (! $order->user) {
            return false;
        }

        match ($event) {
            self::EVENT_DELIVERY_UPDATED => $order->user->notify(new DeliveryStatusUpdatedNotification($order)),
            default => $order->user->notify(new OrderStatusChangedNotification($order, $message)),
        };

        return true;
    }

    protected function sendEmail(string $event, Order $order, string $title, string $message, ?NotificationDispatchLog $claim = null, ?string $attemptToken = null): bool|string
    {
        if (! $claim || ! $attemptToken || ! $claim->recipient || DB::transactionLevel() !== 0) {
            return false;
        }
        if (! app(OutboundDeliveryPolicy::class)->allowsDelivery('email')) {
            throw new OutboundDeliveryBlocked;
        }

        // A second short authorization transaction; no network under locks.
        try {
            $authorized = DB::transaction(function () use ($order, $event, $claim, $attemptToken): bool {
                $current = Order::query()->whereKey($order->id)->lockForUpdate()->first();
                if (! $current) {
                    return false;
                }
                $decision = app(OrderEmailRecipientPolicy::class)->decide($order, $current);
                $log = NotificationDispatchLog::query()->lockForUpdate()->find($claim->id);

                return $decision['reason'] === 'authorized' && $log
                    && $log->order_id === $claim->order_id && (int) $log->order_id === (int) $order->id
                    && $log->event === $event && $log->channel === 'email'
                    && $log->status === NotificationDispatchLog::STATUS_PENDING
                    && data_get($log->meta, 'outcome_version') === 1
                    && data_get($log->meta, 'outcome') === 'in_flight'
                    && ! data_get($log->meta, 'test_send') && ! data_get($log->payload, 'test_send')
                    && data_get($log->meta, 'occurrence_version') === OrderNotificationOccurrence::VERSION
                    && data_get($log->meta, 'occurrence_key') === data_get($claim->meta, 'occurrence_key')
                    && is_string(data_get($log->meta, 'attempt_token'))
                    && hash_equals(data_get($log->meta, 'attempt_token'), $attemptToken)
                    && data_get($log->meta, 'recipient_decision.version') === OrderEmailRecipientPolicy::VERSION
                    && data_get($log->meta, 'recipient_decision.reason') === 'authorized'
                    && data_get($log->meta, 'recipient_decision.owner_id') === $decision['owner_id']
                    && data_get($log->meta, 'recipient_decision.identity_version') === $decision['identity_version']
                    && $log->recipient === $claim->recipient && $claim->recipient === $decision['recipient'];
            });
        } catch (Throwable) {
            return OrderEmailRecipientPolicy::DENIED;
        }
        if (! $authorized) {
            return OrderEmailRecipientPolicy::DENIED;
        }

        // Authorization-at-check, not revocation after transport handoff.
        $sent = Mail::to($claim->recipient)->send(new OrderUpdateMail($order, $event, $title, $message));

        return $sent instanceof \Illuminate\Mail\SentMessage ? 'transport_accepted' : 'unknown';
    }

    protected function sendWhatsApp(string $event, Order $order): bool
    {
        if (! WhatsAppRecipientPolicy::allows()) {
            return false;
        }
        if (blank($order->customer_phone) && blank($order->user?->phone ?? null)) {
            return false;
        }

        if (! app(OutboundDeliveryPolicy::class)->allows('whatsapp')) {
            throw new OutboundDeliveryBlocked;
        }

        if (! in_array($event, [self::EVENT_STATUS_UPDATED, self::EVENT_CANCELLED, self::EVENT_DELIVERY_UPDATED], true)) {
            return false;
        }

        match ($event) {
            self::EVENT_STATUS_UPDATED,
            self::EVENT_CANCELLED => $this->whatsAppService->queueOrderStatusUpdate($order),
            self::EVENT_DELIVERY_UPDATED => $this->whatsAppService->queueDeliveryUpdate($order),
            default => null,
        };

        return true;
    }

    /**
     * @return array<int,string>
     */
    protected function channelsForEvent(string $event): array
    {
        $defaults = (array) config('commerce_notifications.default_channels', ['database', 'email']);
        $events = (array) config('commerce_notifications.events', []);
        $configuredChannels = array_values(array_unique((array) ($events[$event] ?? $defaults)));

        return array_values(array_filter($configuredChannels, fn (string $channel) => $this->isChannelEnabledForEvent($event, $channel)));
    }

    protected function isChannelEnabledForEvent(string $event, string $channel): bool
    {
        $settings = $this->storeSettingsService->all();

        if (($settings['notification_center_enabled'] ?? '1') !== '1') {
            return false;
        }

        if (($settings['notification_channel_'.$channel.'_enabled'] ?? '0') !== '1') {
            return false;
        }

        if (($settings['notification_event_'.$event.'_'.$channel] ?? '0') !== '1') {
            return false;
        }

        if ($channel === 'whatsapp') {
            if (($settings['whatsapp_enabled'] ?? '0') !== '1') {
                return false;
            }

            $featureKey = match ($event) {
                self::EVENT_STATUS_UPDATED, self::EVENT_CANCELLED => 'whatsapp_feature_order_status_update',
                self::EVENT_DELIVERY_UPDATED => 'whatsapp_feature_delivery_update',
                default => null,
            };

            if ($featureKey && ($settings[$featureKey] ?? '0') !== '1') {
                return false;
            }
        }

        if ($channel === 'sms') {
            return false;
        }

        return true;
    }

    /**
     * @return array{NotificationDispatchLog, string}|null
     */
    protected function claimDispatch(string $event, string $channel, Order $order, string $title, string $message, array $meta, OrderNotificationOccurrence $occurrence): ?array
    {
        if (DB::transactionLevel() !== 0 || ! $occurrence->matches($event, $order)
            || ! Schema::hasTable('notification_dispatch_logs')) {
            return null;
        }

        $recipient = in_array($channel, ['email', 'whatsapp'], true) ? null : $this->resolveRecipient($channel, $order);
        $provider = $channel === 'whatsapp' && ! WhatsAppRecipientPolicy::allows() ? 'meta' : $this->resolveProvider($channel);
        $token = bin2hex(random_bytes(32));
        try {
            return DB::transaction(function () use ($event, $channel, $order, $title, $message, $meta, $occurrence, $recipient, $provider, $token): ?array {
                // All cooperating claim writers serialize on the order first.
                // Locking reads avoid a stale REPEATABLE READ snapshot.
                $locked = Order::query()->whereKey($occurrence->orderId)->lockForUpdate()->first();
                if (! $locked || ($occurrence->refundId !== null
                    && ! $locked->refunds()->whereKey($occurrence->refundId)->lockForUpdate()->first())) {
                    return null;
                }
                $existing = NotificationDispatchLog::query()
                    ->where('order_id', $occurrence->orderId)->where('event', $event)->where('channel', $channel)
                    ->where('meta->occurrence_version', OrderNotificationOccurrence::VERSION)
                    ->where('meta->occurrence_key', $occurrence->key)
                    ->lockForUpdate()->first();
                if ($existing) {
                    return null; // Never hand the existing token to a duplicate.
                }

                $decision = $channel === 'email' ? app(OrderEmailRecipientPolicy::class)->decide($order, $locked) : null;
                $waDenied = $channel === 'whatsapp' && ! WhatsAppRecipientPolicy::allows();
                if ($waDenied) {
                    $decision = ['version' => 1, 'reason' => WhatsAppRecipientPolicy::reason(), 'recipient' => null];
                }
                $denied = $decision !== null && $decision['reason'] !== 'authorized';
                $denialReason = $waDenied ? $decision['reason'] : OrderEmailRecipientPolicy::DENIED;
                if ($decision !== null) {
                    $recipient = $decision['recipient'];
                    unset($decision['recipient']);
                }
                $log = NotificationDispatchLog::query()->create([
                    'order_id' => $order->id,
                    'user_id' => $denied ? null : $order->user_id,
                    'event' => $event,
                    'channel' => $channel,
                    'status' => $denied ? NotificationDispatchLog::STATUS_SKIPPED : NotificationDispatchLog::STATUS_PENDING,
                    'title' => $waDenied ? WhatsAppRecipientPolicy::feedback() : ($denied ? __('Email recipient not authorized.') : $title),
                    'message' => $denied ? '' : $message,
                    'error_message' => $denied ? $denialReason : null,
                    'failed_at' => $denied ? now() : null,
                    'recipient' => $recipient,
                    'provider' => $provider,
                    'payload' => $waDenied ? null : [
                        'order_number' => $order->order_number,
                        'status' => $order->status,
                        'delivery_status' => $order->delivery_status,
                    ],
                    'attempted_at' => now(),
                    'meta' => [
                        'locale' => $meta['locale'] ?? null,
                        'template_id' => $meta['template_id'] ?? null,
                        'occurrence_version' => OrderNotificationOccurrence::VERSION,
                        'occurrence_key' => $occurrence->key,
                        'attempt_token' => $token,
                        'outcome_version' => 1,
                        'outcome' => $denied ? ($waDenied && $denialReason === OutboundDeliveryPolicy::BLOCKED ? 'policy_blocked' : 'recipient_denied') : 'in_flight',
                        ...($decision !== null ? ['recipient_decision' => $decision] : []),
                    ],
                ]);
                if (! $log->exists || ! $log->getKey()) {
                    throw new \RuntimeException('Notification claim was not persisted.');
                }

                return [$log, $token];
            });
        } catch (Throwable $e) {
            Log::warning('Notification claim failed.', [
                'order_id' => $occurrence->orderId, 'event' => $event,
                'channel' => $channel, 'exception_type' => $e::class,
            ]);

            return null;
        }
    }

    protected function markDispatchSent(NotificationDispatchLog $log, string $attemptToken, array $data = []): void
    {
        $this->recordOutcome($log, NotificationDispatchLog::STATUS_SENT,
            $log->channel === 'database' ? 'in_app_recorded' : 'transport_accepted', $attemptToken, [
                'provider' => $data['provider'] ?? $log->provider,
                'response_payload' => $data['response_payload'] ?? $log->response_payload,
                'sent_at' => now(),
            ]);
    }

    protected function markDispatchFailed(NotificationDispatchLog $log, string $error, string $attemptToken): void
    {
        $this->recordOutcome($log, NotificationDispatchLog::STATUS_FAILED, 'unknown', $attemptToken, [
            'error_message' => $error,
            'failed_at' => now(),
        ]);
    }

    protected function markDispatchSkipped(NotificationDispatchLog $log, string $reason, string $attemptToken): void
    {
        $this->recordOutcome($log, NotificationDispatchLog::STATUS_SKIPPED,
            $reason === OutboundDeliveryPolicy::BLOCKED ? 'policy_blocked' : 'not_sent_skipped', $attemptToken, [
                'error_message' => $reason,
                'failed_at' => now(),
            ]);
    }

    private function recordOutcome(NotificationDispatchLog $log, string $status, string $outcome, string $attemptToken, array $attributes = []): void
    {
        DB::transaction(function () use ($log, $status, $outcome, $attemptToken, $attributes): void {
            // Log-only lock; never acquire the order lock after this.
            $current = NotificationDispatchLog::query()->lockForUpdate()->find($log->getKey());
            if (! $current || $current->status !== NotificationDispatchLog::STATUS_PENDING
                || data_get($current->meta, 'outcome') !== 'in_flight'
                || data_get($current->meta, 'outcome_version') !== 1
                || data_get($current->meta, 'occurrence_version') !== OrderNotificationOccurrence::VERSION
                || ! is_string(data_get($current->meta, 'occurrence_key'))
                || data_get($current->meta, 'occurrence_key') !== data_get($log->meta, 'occurrence_key')
                || ! is_string(data_get($current->meta, 'attempt_token'))
                || ! hash_equals(data_get($current->meta, 'attempt_token'), $attemptToken)
                || $current->order_id !== $log->order_id || $current->event !== $log->event
                || $current->channel !== $log->channel || data_get($current->meta, 'test_send')
                || data_get($current->payload, 'test_send')) {
                return;
            }
            $meta = array_merge((array) $current->meta, [
                'outcome_version' => 1,
                'outcome' => $outcome,
            ]);
            if ($outcome === 'recipient_denied') {
                $meta['recipient_decision']['reason'] = OrderEmailRecipientPolicy::DENIED;
            }
            if (! $current->forceFill(array_merge($attributes, ['status' => $status, 'meta' => $meta]))->saveOrFail()) {
                throw new \RuntimeException('Notification outcome was not persisted.');
            }
            $log->setRawAttributes($current->getAttributes(), true);
        });
    }

    protected function resolveRecipient(string $channel, Order $order): ?string
    {
        return match ($channel) {
            'email' => null, // Only the locked recipient decision may resolve email.
            'whatsapp' => null, // No trusted phone recipient proof.
            'database' => $order->user?->email,
            default => null,
        };
    }

    protected function resolveProvider(string $channel): ?string
    {
        return match ($channel) {
            'email' => config('mail.default'),
            'whatsapp' => $this->storeSettingsService->all()['whatsapp_default_provider'] ?? 'whatsapp',
            'database' => 'database',
            default => null,
        };
    }
}
