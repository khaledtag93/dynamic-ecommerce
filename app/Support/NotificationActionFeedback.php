<?php

namespace App\Support;

use App\Models\NotificationAutomationRule;
use App\Models\NotificationDispatchLog;
use App\Models\WhatsAppLog;
use App\Services\Commerce\OrderNotificationService;
use App\Services\System\OutboundDeliveryPolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Privacy boundary for admin action responses, never an execution or authorization policy. */
final class NotificationActionFeedback
{
    private const TARGETS = [
        'admin.settings.notifications.update' => 'admin.settings.notifications',
        'admin.settings.notifications.templates.save' => 'admin.settings.notifications.templates',
        'admin.settings.notifications.test-send' => 'admin.settings.notifications.templates',
        'admin.settings.notifications.automation-rules.save' => 'admin.settings.notifications.automation',
        'admin.settings.notifications.run-scanner' => 'admin.settings.notifications.automation',
        'admin.settings.notifications.retry-failed-job' => 'admin.settings.notifications.diagnostics',
        'admin.settings.notifications.run-escalation' => 'admin.settings.notifications.logs',
        'admin.settings.notifications.retry-log' => 'admin.settings.notifications.logs',
        'admin.settings.notifications.retry-whatsapp-log' => 'admin.settings.notifications.logs',
        'admin.settings.whatsapp.update' => 'admin.settings.whatsapp',
        'admin.settings.whatsapp.retry' => 'admin.settings.whatsapp',
        'admin.settings.whatsapp.send-order-event' => 'admin.settings.whatsapp',
        'admin.settings.whatsapp.test-send' => 'admin.settings.whatsapp',
        'admin.settings.whatsapp.order-resend' => 'admin.settings.whatsapp',
    ];

    private const GUARDS = [
        'common_recovery_paused' => 'Notification resend is paused for safety. Review the original attempt.',
        'missing_order' => 'The related order is missing, so this WhatsApp log cannot be retried safely.',
        'invalid_status' => 'Only failed or skipped WhatsApp logs can be retried safely.',
        'cooldown_active' => 'A WhatsApp retry was already requested very recently for this log.',
        'retry_limit_reached' => 'This WhatsApp log already reached the safe retry limit for manual retries.',
        'retry_already_active' => 'A newer WhatsApp attempt is already active for this order event.',
        'missing_identifier' => 'Missing failed queue job identifier.',
        'missing_failed_jobs_table' => 'The failed jobs table is not available.',
        'job_not_found' => 'The selected failed queue job no longer exists.',
        'whatsapp_retry_allowed' => 'WhatsApp retry permitted by the safety guard.',
        'queue_retry_allowed' => 'Queue retry permitted by the safety guard.',
    ];

    public static function applies(Request $request): bool
    {
        return in_array($request->method(), ['POST', 'PUT'], true)
            && isset(self::TARGETS[$request->route()?->getName()]);
    }

    public static function redirect(Request $request): RedirectResponse
    {
        return redirect()->route(self::TARGETS[$request->route()->getName()])
            ->withInput([])->withHeaders(NotificationPrivacy::HEADERS);
    }

    public static function response(string $kind, string $message): RedirectResponse
    {
        return self::redirect(request())->with($kind, $message);
    }

    public static function validationErrors(ValidationException $exception): array
    {
        // Only keys from the server's existing rules; never copy error text or input.
        $keys = array_intersect_key($exception->errors(), $exception->validator->getRules());
        $errors = [];
        foreach (array_keys($keys) as $key) {
            $errors[$key] = [__('Please check the :field field.', ['field' => $key])];
        }
        return $errors;
    }

    public static function reason(array $inspection): string
    {
        return NotificationPrivacy::known($inspection['reason_code'] ?? null, array_keys(self::GUARDS));
    }

    public static function guardMessage(array $inspection): string
    {
        return __(self::GUARDS[self::reason($inspection)] ?? 'Action blocked by a safety guard; review required.');
    }

    public static function number(mixed $value): ?int
    {
        return is_int($value) && $value >= 0 ? $value
            : (is_string($value) && preg_match('/\A(?:0|[1-9][0-9]{0,9})\z/D', $value) ? (int) $value : null);
    }

    public static function identifier(mixed $value): array
    {
        if (is_string($value) && Str::isUuid($value)) {
            return ['uuid' => $value];
        }
        $id = self::number($value);
        return $id !== null && $id > 0 ? ['id' => $id] : [];
    }

    public static function inspection(array $inspection): array
    {
        $job = is_array($inspection['job'] ?? null) ? $inspection['job'] : [];
        return [
            'allowed' => ($inspection['allowed'] ?? false) === true,
            'reason_code' => self::reason($inspection),
            'job' => array_merge(self::identifier($job['id'] ?? null), self::identifier($job['uuid'] ?? null)),
        ];
    }

    public static function queueResult(array $result): array
    {
        return [
            'ok' => ($result['ok'] ?? false) === true,
            'exit_code' => is_int($result['exit_code'] ?? null) ? $result['exit_code'] : null,
            'identifier' => self::identifier($result['identifier'] ?? null),
        ];
    }

    public static function event(mixed $value): string
    {
        return NotificationPrivacy::known($value, array_keys(OrderNotificationService::eventDefinitions()));
    }

    public static function channel(mixed $value): string
    {
        return NotificationPrivacy::known($value, array_keys(OrderNotificationService::supportedChannels()));
    }

    public static function status(mixed $value): string
    {
        return NotificationPrivacy::known($value, NotificationPrivacy::STATUSES);
    }

    public static function messageType(mixed $value): string
    {
        return NotificationPrivacy::known($value, NotificationPrivacy::MESSAGE_TYPES);
    }

    public static function actionType(mixed $value): string
    {
        return NotificationPrivacy::known($value, [
            NotificationAutomationRule::ACTION_RETRY_SAME_CHANNEL,
            NotificationAutomationRule::ACTION_FALLBACK_CHANNEL,
            NotificationAutomationRule::ACTION_NOTIFY_ADMIN_EMAIL,
            NotificationAutomationRule::ACTION_CREATE_ACTIVITY,
        ]);
    }

    public static function scanner(array $result): array
    {
        $safe = [];
        foreach (['scanned', 'matched', 'reviewed', 'recovered'] as $key) {
            $safe[$key] = self::number($result[$key] ?? null) ?? 0;
        }
        $safe['logs'] = [];
        foreach (array_slice(is_array($result['logs'] ?? null) ? $result['logs'] : [], 0, 100) as $row) {
            if (is_array($row) && ($id = self::number($row['log_id'] ?? null)) > 0) {
                $safe['logs'][] = ['log_id' => $id, 'status' => NotificationPrivacy::known($row['status'] ?? null, ['needs_review', 'unchanged'])];
            }
        }
        return $safe;
    }

    public static function rules(array $results): array
    {
        $safe = [];
        foreach (array_slice($results, 0, 100) as $row) {
            if (! is_array($row)) {
                continue;
            }
            $safe[] = [
                'rule_id' => self::number($row['rule_id'] ?? null),
                'action_type' => self::actionType($row['action_type'] ?? null),
                'result' => NotificationPrivacy::known($row['result'] ?? null, [
                    NotificationDispatchLog::RECOVERY_PAUSED, 'activity_created', 'activity_unavailable', 'needs_review',
                ]),
            ];
        }
        return $safe;
    }

    public static function whatsappFailure(?WhatsAppLog $log): string
    {
        if (in_array($log?->status, [WhatsAppLog::STATUS_FAILED, WhatsAppLog::STATUS_SKIPPED], true)
            && $log?->error_message === OutboundDeliveryPolicy::BLOCKED) {
            return __('Outbound delivery blocked by policy.');
        }
        if ($log?->status === WhatsAppLog::STATUS_SKIPPED && $log?->error_message === \App\Services\Commerce\WhatsAppRecipientPolicy::DENIED) {
            return __('WhatsApp recipient not authorized; sending paused.');
        }
        return match ($log?->status) {
            WhatsAppLog::STATUS_FAILED, WhatsAppLog::STATUS_SKIPPED => __('WhatsApp attempt requires review.'),
            default => __('Outcome unconfirmed; review required.'),
        };
    }

    public static function testFailure(string $channel, Throwable $error): string
    {
        if ($channel === 'email') {
            return __('Real-order email test sends are paused for privacy.');
        }
        if ($error->getMessage() === OutboundDeliveryPolicy::BLOCKED) {
            return __('Outbound delivery blocked by policy.');
        }
        if ($channel === 'whatsapp' && $error->getMessage() === \App\Services\Commerce\WhatsAppRecipientPolicy::DENIED) {
            return __('WhatsApp recipient not authorized; sending paused.');
        }
        foreach ([
            'The selected order has no linked customer account for in-app testing.',
            'WhatsApp test send is not available for this event yet.',
            'Test send is not available for this channel.',
        ] as $known) {
            if ($error->getMessage() === __($known)) {
                return __($known);
            }
        }
        return __('Outcome unconfirmed; review required.');
    }

    public static function whatsappRecorded(): string
    {
        return __('WhatsApp attempt recorded; recipient delivery is not confirmed.');
    }
}
