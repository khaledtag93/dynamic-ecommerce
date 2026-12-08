<?php

namespace App\Support;

use App\Models\AdminActivityLog;
use App\Models\NotificationDispatchLog;
use App\Models\Order;
use App\Models\WhatsAppLog;
use App\Services\Commerce\OrderNotificationService;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Read-only, operator-facing projection. Never use to resolve a delivery recipient. */
final class NotificationPrivacy
{
    public const HEADERS = ['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer'];
    public const STATUSES = ['sent', 'failed', 'pending', 'skipped'];
    public const MESSAGE_TYPES = ['order_confirmation', 'order_status_update', 'delivery_update'];
    // Payload is needed only for the legacy test-send flag in outcomeLabel().
    public const DISPATCH_COLUMNS = ['id', 'order_id', 'event', 'channel', 'status', 'recipient',
        'error_message', 'meta', 'payload', 'attempted_at', 'sent_at', 'failed_at', 'created_at', 'updated_at'];
    public const WHATSAPP_COLUMNS = ['id', 'order_id', 'provider', 'message_type', 'status',
        'phone', 'normalized_phone', 'locale', 'attempts', 'error_message', 'meta', 'sent_at', 'failed_at', 'created_at'];
    public const ACTIVITY_COLUMNS = ['id', 'admin_user_id', 'action', 'meta', 'created_at'];
    public const ACTIVITY_TYPES = ['notification_automation', 'notification_retry', 'notification_test_send', 'queue_recovery', 'notification_center', 'notification_template'];
    public const ACTIONS = ['manual_scanner_run', 'scheduled_scanner_run', 'dispatch_log_retry_blocked',
        'dispatch_log_retried', 'dispatch_log_retry_failed', 'whatsapp_log_retry_blocked',
        'whatsapp_log_retried', 'whatsapp_log_retry_failed', 'failed_job_retry_blocked',
        'failed_job_retry_requested', 'notification_test_send', 'run_escalation', 'create_activity',
        'settings_updated', 'template_saved', 'rule_saved', 'test_sent', 'manual_escalation_run', 'activity_created'];
    private const REASONS = ['common_recovery_paused', 'missing_order', 'invalid_status', 'cooldown_active',
        'retry_limit_reached', 'retry_already_active', 'missing_identifier', 'missing_failed_jobs_table',
        'job_not_found', 'whatsapp_retry_allowed', 'queue_retry_allowed', 'guard_triggered', 'unknown_guard'];

    public static function filters(Request $request, bool $whatsapp = false): array
    {
        $choices = ['status' => self::STATUSES];
        $choices += $whatsapp ? ['message_type' => self::MESSAGE_TYPES] : [
            'channel' => array_keys(OrderNotificationService::supportedChannels()),
            'event' => array_keys(OrderNotificationService::eventDefinitions()),
            'preview_event' => array_keys(OrderNotificationService::eventDefinitions()),
            'preview_channel' => ['database', 'email', 'whatsapp'],
            'preview_locale' => ['en', 'ar'],
        ];
        $result = [];
        // Never match legacy free text, even when an exact ID is also supplied.
        $legacy = $request->query->all()['search'] ?? null;
        if ($legacy !== null && $legacy !== '') {
            self::invalid();
        }
        foreach (['log_id', 'order_id', 'page', ...array_keys($choices)] as $key) {
            $value = $request->query->all()[$key] ?? null;
            if ($value === null || $value === '') {
                continue;
            }
            if (! is_string($value) && ! is_int($value)) {
                self::invalid();
            }
            $value = (string) $value;
            if (isset($choices[$key])) {
                if (! in_array($value, $choices[$key], true)) {
                    self::invalid();
                }
                $result[$key] = $value;
            } else {
                if (! preg_match('/\A[1-9][0-9]{0,9}\z/D', $value) || ($key === 'page' && (int) $value > 10000)) {
                    self::invalid();
                }
                $result[$key] = (int) $value;
            }
        }

        // Canonicalize before rendering: the shared language switcher includes
        // fullUrl(), so even ignored or duplicate raw query keys must not survive.
        $canonical = http_build_query($result, '', '&', PHP_QUERY_RFC3986);
        if ((string) $request->server->get('QUERY_STRING', '') !== $canonical) {
            throw new HttpResponseException(redirect()->route($request->route()->getName(), $result)
                ->withHeaders(self::HEADERS));
        }
        return $result;
    }

    private static function invalid(): never
    {
        throw new HttpResponseException(response(__('Invalid notification filters.'), 400, self::HEADERS));
    }

    public static function known(mixed $value, array $allowed): string
    {
        return is_string($value) && in_array($value, $allowed, true) ? $value : 'unknown';
    }

    public static function orderReference(?Order $order): string
    {
        if (! $order) {
            return __('Unknown order');
        }
        $reference = (string) $order->order_number;
        return preg_match('/\A(?:LC-[0-9]{8}-[A-Z0-9]{6}|POS-[0-9]{8}-[0-9]{6}-[A-Z0-9]{4})\z/D', $reference)
            ? $reference : __('Order').' #'.(int) $order->id;
    }

    public static function orderOption(Order $order): object
    {
        return (object) ['id' => (int) $order->id, 'order_number' => self::orderReference($order)];
    }

    public static function recipient(mixed $value, string $channel): string
    {
        if (! is_string($value) || trim($value) === '') {
            return '—';
        }
        if ($channel === 'email') {
            return __('Email hidden');
        }
        if (in_array($channel, ['whatsapp', 'sms'], true) && preg_match('/\A\+?[0-9]{7,15}\z/D', trim($value))) {
            return __('Phone').' ••••'.substr(trim($value), -4);
        }
        return __('Recipient hidden');
    }

    public static function failure(?string $error, string $status): ?string
    {
        if (! $error) {
            return null;
        }
        if ($error === \App\Services\Commerce\WhatsAppRecipientPolicy::DENIED) {
            return __('WhatsApp recipient not authorized; sending paused.');
        }
        if ($error === 'email_recipient_not_authorized') {
            return __('Email recipient not authorized.');
        }
        if ($status === 'skipped') {
            return __('Notification skipped; review required.');
        }
        $source = mb_strtolower($error);
        return match (true) {
            str_contains($source, 'htmlspecialchars'), str_contains($source, 'viewexception') => __('Notification content could not be rendered; review the template.'),
            str_contains($source, 'timeout'), str_contains($source, 'timed out') => __('Provider timeout; review required.'),
            str_contains($source, 'rate limit'), str_contains($source, 'too many requests') => __('Provider rate limit; review required.'),
            str_contains($source, 'recipient'), str_contains($source, 'invalid phone') => __('Recipient details require review.'),
            default => __('Operation requires review.'),
        };
    }

    public static function dispatch(NotificationDispatchLog $log): object
    {
        $channel = self::known($log->channel, array_keys(OrderNotificationService::supportedChannels()));
        $status = self::known($log->status, self::STATUSES);
        return (object) [
            'id' => (int) $log->id, 'order_id' => (int) $log->order_id,
            'order' => $log->order ? self::orderOption($log->order) : null,
            'event' => self::known($log->event, array_keys(OrderNotificationService::eventDefinitions())),
            'channel' => $channel, 'status' => $status, 'outcome' => $log->outcomeLabel(),
            'recipient' => self::recipient($log->recipient, $channel),
            'failure' => self::failure($log->error_message, $status),
            'attempted_at' => $log->attempted_at, 'sent_at' => $log->sent_at,
            'failed_at' => $log->failed_at, 'created_at' => $log->created_at, 'updated_at' => $log->updated_at,
            'rule_count' => count(is_array(data_get($log->meta, 'stale_pending_rules')) ? data_get($log->meta, 'stale_pending_rules') : []),
        ];
    }

    public static function whatsapp(WhatsAppLog $log): object
    {
        $status = self::known($log->status, self::STATUSES);
        return (object) [
            'id' => (int) $log->id, 'order_id' => (int) $log->order_id,
            'order' => $log->order ? self::orderOption($log->order) : null,
            'message_type' => self::known($log->message_type, self::MESSAGE_TYPES),
            'provider' => self::known($log->provider, ['meta', 'log', 'null']),
            'status' => $status, 'locale' => self::known($log->locale, ['ar', 'en']),
            'recipient' => self::recipient($log->normalized_phone ?: $log->phone, 'whatsapp'),
            'attempts' => max(0, (int) $log->attempts),
            'failure' => self::failure($log->error_message, $status),
            'is_test' => data_get($log->meta, 'is_test') === true,
            'is_retry' => data_get($log->meta, 'is_retry') === true,
            'retry_of' => self::nonNegativeInt(data_get($log->meta, 'retry_of_log_id')),
            'sent_at' => $log->sent_at, 'failed_at' => $log->failed_at, 'created_at' => $log->created_at,
        ];
    }

    private static function nonNegativeInt(mixed $value): int
    {
        return (is_int($value) || (is_string($value) && preg_match('/\A[0-9]{1,10}\z/D', $value)))
            ? max(0, (int) $value) : 0;
    }

    public static function activity(AdminActivityLog $row): object
    {
        return (object) [
            'id' => (int) $row->id, 'action' => self::known($row->action, self::ACTIONS),
            'actor' => $row->admin_user_id ? __('Admin').' #'.(int) $row->admin_user_id : __('System'),
            'created_at' => $row->created_at,
            'scanned' => self::nonNegativeInt(data_get($row->meta, 'scanned')),
            'matched' => self::nonNegativeInt(data_get($row->meta, 'matched')),
            'recovered' => self::nonNegativeInt(data_get($row->meta, 'recovered')),
        ];
    }

    public static function job(array $row): array
    {
        return [
            'id' => (int) ($row['id'] ?? 0),
            'uuid' => is_string($row['uuid'] ?? null) && Str::isUuid($row['uuid']) ? $row['uuid'] : null,
            'name' => self::known($row['name'] ?? null, ['SendWhatsAppMessageJob', 'SendOrderNotification', 'Notification', 'SendQueuedNotifications', 'SendQueuedMailable']),
            'queue' => self::known($row['queue'] ?? null, ['default', 'notifications', 'whatsapp', 'emails']),
            'connection' => self::known($row['connection'] ?? null, ['database', 'sync', 'redis', 'sqs', 'beanstalkd']),
            'attempts' => max(0, (int) ($row['attempts'] ?? 0)),
            'available_at' => $row['available_at'] ?? null, 'failed_at' => $row['failed_at'] ?? null,
            'is_notification_related' => ($row['is_notification_related'] ?? false) === true,
            'failure' => self::failure($row['exception'] ?? null, 'failed'),
        ];
    }

    public static function monitoring(array $data): array
    {
        $data = array_intersect_key($data, array_flip([
            'queue', 'runtime', 'channelHealth', 'dispatchTrend', 'whatsAppHealth', 'observability',
            'incidentSummary', 'retryGuardBreakdown', 'providerFailureBreakdown', 'recentIncidents',
            'workerResilience', 'recoveryPlaybook', 'providerTuning', 'releaseChecklist',
            'pendingJobs', 'failedJobs', 'recommendations', 'health', 'next_action',
        ]));
        // Runtime evidence is an intentionally narrow projection, never raw heartbeat context.
        $runtime = $data['runtime'] ?? [];
        $data['runtime'] = ['healthy' => ($runtime['healthy'] ?? false) === true];
        foreach (['scheduler', 'queue'] as $key) {
            $lastSeen = data_get($runtime, $key.'.last_seen_at');
            $data['runtime'][$key] = [
                'healthy' => data_get($runtime, $key.'.healthy') === true,
                'last_seen_at' => is_string($lastSeen) && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/D', $lastSeen) ? $lastSeen : null,
            ];
        }
        foreach (['pendingJobs', 'failedJobs'] as $key) {
            $data[$key] = collect($data[$key] ?? [])->map(self::job(...));
        }
        $data['recoveryPlaybook']['top_failed_jobs'] = collect($data['recoveryPlaybook']['top_failed_jobs'] ?? [])->map(self::job(...));
        $data['recentIncidents'] = collect($data['recentIncidents'] ?? [])->map(fn (array $row) => [
            'title' => __('Incident'), 'meta' => __('Review required'),
            'failure' => self::failure($row['description'] ?? null, 'failed'),
            'tone' => self::known($row['tone'] ?? null, ['danger', 'warning', 'secondary', 'info']),
            'at' => $row['at'] ?? null,
        ]);
        $reasonLabels = array_map(fn ($reason) => Str::headline(str_replace('_', ' ', $reason)), self::REASONS);
        $data['retryGuardBreakdown']['top_reasons'] = collect($data['retryGuardBreakdown']['top_reasons'] ?? [])->map(fn (array $row) => [
            'reason' => self::known($row['reason'] ?? null, $reasonLabels), 'count' => max(0, (int) ($row['count'] ?? 0)),
        ])->all();
        $data['queue']['driver'] = self::known($data['queue']['driver'] ?? null, ['database', 'sync', 'redis', 'sqs', 'beanstalkd']);
        $data['workerResilience']['queue_driver'] = strtoupper(self::known(strtolower((string) ($data['workerResilience']['queue_driver'] ?? '')), ['database', 'sync', 'redis', 'sqs', 'beanstalkd']));
        $data['channelHealth'] = array_intersect_key($data['channelHealth'] ?? [], array_flip(['database', 'email', 'whatsapp', 'sms']));
        return $data;
    }

    public static function previewOrder(): Order
    {
        $order = new Order([
            'order_number' => 'DEMO-1001', 'customer_name' => __('Sample Customer'),
            'customer_email' => 'sample@example.test', 'customer_phone' => '01000000000',
            'status' => Order::STATUS_PROCESSING, 'delivery_status' => Order::DELIVERY_STATUS_PENDING,
            'payment_status' => Order::PAYMENT_STATUS_PENDING, 'payment_method' => Order::PAYMENT_METHOD_COD,
            'grand_total' => 500, 'currency' => 'EGP', 'refund_total' => 25,
            'tracking_number' => 'DEMO-TRACK', 'shipping_provider' => 'Sample',
        ]);
        $order->setRelation('user', null);
        return $order;
    }
}
