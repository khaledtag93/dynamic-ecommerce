<?php

namespace App\Services\Commerce;

use App\Services\System\OutboundDeliveryPolicy;
use App\Contracts\Services\WhatsAppServiceInterface;
use App\Models\NotificationAutomationRule;
use App\Models\NotificationDispatchLog;
use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class NotificationAutomationService
{
    public function __construct(
        protected StoreSettingsService $storeSettingsService,
        protected NotificationTemplateService $notificationTemplateService,
        protected AdminActivityLogService $adminActivityLogService,
        protected WhatsAppServiceInterface $whatsAppService,
    ) {
    }

    public function ensureDefaults(): void
    {
        if (! Schema::hasTable('notification_automation_rules')) {
            return;
        }

        foreach ($this->defaultRules() as $rule) {
            NotificationAutomationRule::query()->updateOrCreate(
                ['name' => $rule['name']],
                $rule
            );
        }
    }

    public function dashboard(): array
    {
        if (! Schema::hasTable('notification_automation_rules')) {
            return [
                'total_rules' => 0,
                'active_rules' => 0,
                'escalation_levels' => [],
                'rules' => collect(),
                'recent_escalations' => collect(),
                'triggered_last_24h' => 0,
                'scanner' => $this->scannerDashboard(),
            ];
        }

        $rules = NotificationAutomationRule::query()->orderBy('sort_order')->orderBy('id')->get();
        $recentEscalations = Schema::hasTable('notification_dispatch_logs')
            ? NotificationDispatchLog::query()
                ->with('order:id,order_number,customer_name')
                ->whereNotNull('meta->automation_run')
                ->latest('id')
                ->limit(10)
                ->get()
            : collect();

        $triggeredLast24h = Schema::hasTable('notification_dispatch_logs')
            ? (int) NotificationDispatchLog::query()
                ->whereNotNull('meta->automation_run')
                ->where('created_at', '>=', now()->subDay())
                ->count()
            : 0;

        return [
            'total_rules' => $rules->count(),
            'active_rules' => $rules->where('is_active', true)->count(),
            'escalation_levels' => $rules->groupBy('escalation_level')->map->count()->sortKeys()->all(),
            'rules' => $rules,
            'recent_escalations' => $recentEscalations,
            'triggered_last_24h' => $triggeredLast24h,
            'scanner' => $this->scannerDashboard(),
        ];
    }

    public function saveRule(array $data): NotificationAutomationRule
    {
        $rule = isset($data['rule_id']) && $data['rule_id']
            ? NotificationAutomationRule::query()->findOrFail((int) $data['rule_id'])
            : new NotificationAutomationRule();

        $meta = array_merge((array) ($rule->meta ?? []), [
            'updated_from_admin_center' => true,
            'cooldown_minutes' => max(0, (int) ($data['cooldown_minutes'] ?? 15)),
            'rate_limit_window_minutes' => max(1, (int) ($data['rate_limit_window_minutes'] ?? 60)),
            'rate_limit_max_runs' => max(1, (int) ($data['rate_limit_max_runs'] ?? 3)),
            'daily_limit' => max(1, (int) ($data['daily_limit'] ?? 10)),
        ]);

        $rule->fill([
            'name' => $data['name'],
            'event' => $data['event'] ?: null,
            'trigger_status' => $data['trigger_status'],
            'source_channel' => $data['source_channel'] ?: null,
            'action_type' => $data['action_type'],
            'target_channel' => $data['target_channel'] ?: null,
            'escalation_level' => (int) ($data['escalation_level'] ?? 1),
            'delay_minutes' => (int) ($data['delay_minutes'] ?? 0),
            'max_attempts' => (int) ($data['max_attempts'] ?? 1),
            'admin_email' => $data['admin_email'] ?: null,
            'notes' => $data['notes'] ?: null,
            'is_active' => (bool) ($data['is_active'] ?? false),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'meta' => $meta,
        ]);
        $rule->save();

        return $rule;
    }

    public function executeForDispatch(?NotificationDispatchLog $log, bool $manual = false, ?string $triggerStatus = null): array
    {
        if (! $log?->exists || ! Schema::hasTable('notification_automation_rules')
            || ! Schema::hasTable('notification_dispatch_logs')) {
            return [];
        }

        return DB::transaction(function () use ($log, $manual, $triggerStatus): array {
            // Order lock serializes review activity limits across this order.
            // Recheck the dispatch after acquiring the lock; never use stale
            // route-bound state to decide whether an attempt needs review.
            $order = Order::query()->lockForUpdate()->find($log->order_id);
            $current = NotificationDispatchLog::query()->lockForUpdate()->find($log->id);
            if (! $order || ! $current || (int) $current->order_id !== (int) $order->id
                || data_get($current->meta, 'test_send') || data_get($current->payload, 'test_send')
                || data_get($current->meta, 'duplicate_guard')
                || ($current->channel === 'whatsapp' && $current->error_message === WhatsAppRecipientPolicy::DENIED)
                || $current->error_message === OutboundDeliveryPolicy::BLOCKED) {
                return [];
            }

            $trigger = $triggerStatus ?? $current->status;
            if ($trigger === NotificationAutomationRule::TRIGGER_PENDING_STALE) {
                $delay = $this->staleReviewDelay();
                $reference = $current->attempted_at ?? $current->created_at;
                if ($current->status !== NotificationDispatchLog::STATUS_PENDING
                    || $delay === null || ! $reference || $reference->gt(now()->subMinutes($delay))
                    || data_get($current->meta, 'stale_review_at')) {
                    return [];
                }
            } elseif ($trigger !== $current->status || ! in_array($trigger, [
                NotificationDispatchLog::STATUS_FAILED, NotificationDispatchLog::STATUS_SKIPPED,
            ], true)) {
                return [];
            }

            $meta = (array) $current->meta;
            $reviewed = (array) ($meta['review_activity_rule_ids'] ?? []);
            $rules = NotificationAutomationRule::query()
                ->where('is_active', true)
                ->where(fn ($q) => $q->whereNull('event')->orWhere('event', $current->event))
                ->where('trigger_status', $trigger)
                ->where(fn ($q) => $q->whereNull('source_channel')->orWhere('source_channel', $current->channel))
                ->where('max_attempts', '>=', ((int) ($meta['retry_count'] ?? 0)) + 1)
                ->orderBy('escalation_level')->orderBy('sort_order')->orderBy('id')->get();
            $executed = [];
            foreach ($rules as $rule) {
                $reference = $current->attempted_at ?? $current->created_at;
                if ($reference && $reference->gt(now()->subMinutes(max(0, (int) $rule->delay_minutes)))) {
                    continue;
                }
                if ($rule->action_type !== NotificationAutomationRule::ACTION_CREATE_ACTIVITY) {
                    $result = NotificationDispatchLog::RECOVERY_PAUSED;
                } elseif (in_array($rule->id, $reviewed, true) || ! $this->passesSafetyLimits($rule, $current)) {
                    continue;
                } else {
                    $result = $this->applyRule($rule, $current, $order, $manual);
                    if ($result === 'activity_created') {
                        $reviewed[] = $rule->id;
                    }
                }
                $executed[] = ['rule_id' => $rule->id, 'name' => $rule->name,
                    'action_type' => $rule->action_type, 'result' => $result];
            }

            if ($reviewed !== (array) ($meta['review_activity_rule_ids'] ?? [])) {
                $meta['review_activity_rule_ids'] = $reviewed;
            }
            if ($trigger === NotificationAutomationRule::TRIGGER_PENDING_STALE) {
                $meta['stale_review_at'] = now()->toDateTimeString();
                $executed[] = ['result' => 'needs_review'];
                // Keep pending and its timestamps: the original claimant may
                // still record its actual outcome. No ownership transfer.
            }
            if ($meta !== (array) $current->meta) {
                $current->forceFill(['meta' => $meta])->saveOrFail();
            }

            return $executed;
        });
    }

    private function staleReviewDelay(): ?int
    {
        // Wait until all configured stale-review delays have elapsed so a
        // one-time review marker cannot suppress a later local activity rule.
        $delay = NotificationAutomationRule::query()->where('is_active', true)
            ->where('trigger_status', NotificationAutomationRule::TRIGGER_PENDING_STALE)
            ->max('delay_minutes');

        return $delay === null ? null : max(0, (int) $delay);
    }

    public function scanStalePending(bool $manual = false, int $limit = 100): array
    {
        $summary = ['scanned' => 0, 'matched' => 0, 'recovered' => 0, 'reviewed' => 0, 'logs' => []];
        if (! Schema::hasTable('notification_automation_rules') || ! Schema::hasTable('notification_dispatch_logs')) {
            return $summary;
        }
        $delay = $this->staleReviewDelay();
        if ($delay === null) {
            return $summary;
        }
        $cutoff = now()->subMinutes($delay);
        $logs = NotificationDispatchLog::query()->where('status', NotificationDispatchLog::STATUS_PENDING)
            ->whereNull('meta->stale_review_at')
            ->whereNotNull('order_id')
            ->where(fn ($q) => $q->whereNull('meta->test_send')->orWhere('meta->test_send', false))
            ->where(fn ($q) => $q->whereNull('payload->test_send')->orWhere('payload->test_send', false))
            ->where(fn ($q) => $q->whereNull('meta->duplicate_guard')->orWhere('meta->duplicate_guard', false))
            ->where(fn ($q) => $q->whereNull('error_message')->orWhere('error_message', '!=', OutboundDeliveryPolicy::BLOCKED))
            ->where(fn ($q) => $q->where('attempted_at', '<=', $cutoff)
                ->orWhere(fn ($q) => $q->whereNull('attempted_at')->where('created_at', '<=', $cutoff)))
            ->orderBy('attempted_at')->orderBy('id')->limit(max(1, $limit))->get();

        foreach ($logs as $log) {
            $executed = $this->executeForDispatch($log, $manual, NotificationAutomationRule::TRIGGER_PENDING_STALE);
            $summary['scanned']++;
            $review = in_array('needs_review', array_column($executed, 'result'), true);
            $summary['matched'] += collect($executed)->contains(fn ($item) => isset($item['rule_id'])) ? 1 : 0;
            $summary['reviewed'] += $review ? 1 : 0;
            $summary['logs'][] = ['log_id' => $log->id, 'status' => $review ? 'needs_review' : 'unchanged'];
        }

        return $summary;
    }

    public function scannerDashboard(): array
    {
        if (! Schema::hasTable('notification_dispatch_logs')) {
            return [
                'stale_pending_total' => 0,
                'recovered_last_24h' => 0,
                'last_scan_at' => null,
            ];
        }

        $activePendingStaleRules = NotificationAutomationRule::query()
            ->where('is_active', true)
            ->where('trigger_status', NotificationAutomationRule::TRIGGER_PENDING_STALE)
            ->get();

        $minDelay = $activePendingStaleRules->min('delay_minutes');
        $minDelay = $minDelay === null ? 0 : max(0, (int) $minDelay);

        $stalePendingTotal = $activePendingStaleRules->isEmpty()
            ? 0
            : (int) NotificationDispatchLog::query()
                ->where('status', NotificationDispatchLog::STATUS_PENDING)
                ->where(function ($query) use ($minDelay) {
                    $query->where('attempted_at', '<=', now()->subMinutes($minDelay))
                        ->orWhere(function ($nested) use ($minDelay) {
                            $nested->whereNull('attempted_at')
                                ->where('created_at', '<=', now()->subMinutes($minDelay));
                        });
                })
                ->count();

        $recoveredLast24h = (int) NotificationDispatchLog::query()
            ->where('meta->stale_pending_recovered', true)
            ->where('updated_at', '>=', now()->subDay())
            ->count();

        $lastRecovered = NotificationDispatchLog::query()
            ->where('meta->stale_pending_recovered', true)
            ->latest('updated_at')
            ->first();

        return [
            'stale_pending_total' => $stalePendingTotal,
            'recovered_last_24h' => $recoveredLast24h,
            'last_scan_at' => $lastRecovered?->updated_at?->toDateTimeString(),
        ];
    }

    protected function passesSafetyLimits(NotificationAutomationRule $rule, NotificationDispatchLog $log): bool
    {
        if (! Schema::hasTable('notification_dispatch_logs')) {
            return true;
        }

        $meta = (array) ($rule->meta ?? []);
        $cooldownMinutes = max(0, (int) ($meta['cooldown_minutes'] ?? 15));
        $windowMinutes = max(1, (int) ($meta['rate_limit_window_minutes'] ?? 60));
        $maxRuns = max(1, (int) ($meta['rate_limit_max_runs'] ?? 3));
        $dailyLimit = max(1, (int) ($meta['daily_limit'] ?? 10));

        $base = NotificationDispatchLog::query()
            ->where('order_id', $log->order_id)
            ->where('event', $log->event)
            ->where('meta->automation_rule_id', $rule->id);

        if ($cooldownMinutes > 0 && (clone $base)->where('created_at', '>=', now()->subMinutes($cooldownMinutes))->exists()) {
            return false;
        }

        if ((clone $base)->where('created_at', '>=', now()->subMinutes($windowMinutes))->count() >= $maxRuns) {
            return false;
        }

        if ((clone $base)->where('created_at', '>=', now()->subDay())->count() >= $dailyLimit) {
            return false;
        }

        if (! Schema::hasTable('admin_activity_logs')) {
            return false;
        }
        $activities = \App\Models\AdminActivityLog::query()
            ->where('type', 'notification_escalation')
            ->where('subject_id', $log->order_id)
            ->where('meta->event', $log->event)
            ->where('meta->automation_rule_id', $rule->id);
        if ((clone $activities)->where('meta->notification_dispatch_log_id', $log->id)->exists()) {
            return false; // Also respect pre-B1 local activities.
        }
        if ($cooldownMinutes > 0 && (clone $activities)->where('created_at', '>=', now()->subMinutes($cooldownMinutes))->exists()) {
            return false;
        }

        return (clone $activities)->where('created_at', '>=', now()->subMinutes($windowMinutes))->count()
            + (clone $base)->where('created_at', '>=', now()->subMinutes($windowMinutes))->count() < $maxRuns
            && (clone $activities)->where('created_at', '>=', now()->subDay())->count()
            + (clone $base)->where('created_at', '>=', now()->subDay())->count() < $dailyLimit;
    }

    protected function applyRule(NotificationAutomationRule $rule, NotificationDispatchLog $log, Order $order, bool $manual = false): string
    {
        if ($rule->action_type === NotificationAutomationRule::ACTION_CREATE_ACTIVITY) {
            return $this->createActivity($rule, $log, $order);
        }

        $channel = match ($rule->action_type) {
            NotificationAutomationRule::ACTION_RETRY_SAME_CHANNEL => $log->channel,
            NotificationAutomationRule::ACTION_FALLBACK_CHANNEL => (string) $rule->target_channel,
            NotificationAutomationRule::ACTION_NOTIFY_ADMIN_EMAIL => 'email',
            default => null,
        };
        if ($channel === null) {
            return 'unsupported_action';
        }
        if (in_array($channel, ['email', 'whatsapp'], true) && ! app(OutboundDeliveryPolicy::class)->allowsDelivery($channel)) {
            return OutboundDeliveryPolicy::BLOCKED;
        }

        return NotificationDispatchLog::RECOVERY_PAUSED;
    }

    protected function sendUsingChannel(Order $order, string $event, string $channel, string $message, string $title, NotificationAutomationRule $rule, bool $manual = false): string
    {
        return in_array($channel, ['email', 'whatsapp'], true) && ! app(OutboundDeliveryPolicy::class)->allowsDelivery($channel)
            ? OutboundDeliveryPolicy::BLOCKED : NotificationDispatchLog::RECOVERY_PAUSED;
    }

    protected function notifyAdminEmail(NotificationAutomationRule $rule, NotificationDispatchLog $log, Order $order): string
    {
        return app(OutboundDeliveryPolicy::class)->allowsDelivery('email')
            ? NotificationDispatchLog::RECOVERY_PAUSED : OutboundDeliveryPolicy::BLOCKED;
    }

    protected function createActivity(NotificationAutomationRule $rule, NotificationDispatchLog $log, Order $order): string
    {
        $activity = $this->adminActivityLogService->log(
            'notification_escalation',
            'rule_triggered',
            __('Local notification review activity recorded.'),
            optional(auth()->user())->id,
            $order,
            [
                'notification_dispatch_log_id' => $log->id,
                'automation_rule_id' => $rule->id,
                // Preserve the exact internal matching key for B1 safety limits.
                'event' => $log->event,
                'channel' => \App\Support\NotificationActionFeedback::channel($log->channel),
                'status' => \App\Support\NotificationActionFeedback::status($log->status),
            ]
        );

        return $activity ? 'activity_created' : 'activity_unavailable';
    }

    protected function defaultRules(): array
    {
        return [
            [
                'name' => 'Email fallback after WhatsApp failure',
                'event' => OrderNotificationService::EVENT_STATUS_UPDATED,
                'trigger_status' => NotificationDispatchLog::STATUS_FAILED,
                'source_channel' => 'whatsapp',
                'action_type' => NotificationAutomationRule::ACTION_FALLBACK_CHANNEL,
                'target_channel' => 'email',
                'escalation_level' => 1,
                'delay_minutes' => 0,
                'max_attempts' => 2,
                'admin_email' => null,
                'notes' => 'Fallback to email when WhatsApp fails on order updates.',
                'is_active' => true,
                'sort_order' => 10,
                'meta' => [
                    'cooldown_minutes' => 15,
                    'rate_limit_window_minutes' => 60,
                    'rate_limit_max_runs' => 2,
                    'daily_limit' => 6,
                ],
            ],
            [
                'name' => 'Retry email once after failure',
                'event' => null,
                'trigger_status' => NotificationDispatchLog::STATUS_FAILED,
                'source_channel' => 'email',
                'action_type' => NotificationAutomationRule::ACTION_RETRY_SAME_CHANNEL,
                'target_channel' => null,
                'escalation_level' => 1,
                'delay_minutes' => 0,
                'max_attempts' => 1,
                'admin_email' => null,
                'notes' => 'Run one controlled retry for failed emails.',
                'is_active' => true,
                'sort_order' => 20,
                'meta' => [
                    'cooldown_minutes' => 15,
                    'rate_limit_window_minutes' => 60,
                    'rate_limit_max_runs' => 2,
                    'daily_limit' => 6,
                ],
            ],
            [
                'name' => 'Notify admin on skipped notification',
                'event' => null,
                'trigger_status' => NotificationDispatchLog::STATUS_SKIPPED,
                'source_channel' => null,
                'action_type' => NotificationAutomationRule::ACTION_NOTIFY_ADMIN_EMAIL,
                'target_channel' => null,
                'escalation_level' => 2,
                'delay_minutes' => 0,
                'max_attempts' => 3,
                'admin_email' => config('mail.from.address'),
                'notes' => 'Inform admin when recipient data is missing or channel is skipped.',
                'is_active' => true,
                'sort_order' => 30,
                'meta' => [
                    'cooldown_minutes' => 15,
                    'rate_limit_window_minutes' => 60,
                    'rate_limit_max_runs' => 2,
                    'daily_limit' => 6,
                ],
            ],
            [
                'name' => 'Recover stale pending email notification',
                'event' => null,
                'trigger_status' => NotificationAutomationRule::TRIGGER_PENDING_STALE,
                'source_channel' => 'email',
                'action_type' => NotificationAutomationRule::ACTION_RETRY_SAME_CHANNEL,
                'target_channel' => null,
                'escalation_level' => 2,
                'delay_minutes' => 15,
                'max_attempts' => 1,
                'admin_email' => null,
                'notes' => 'Retry email logs that remained pending past the safe timeout.',
                'is_active' => true,
                'sort_order' => 35,
                'meta' => [
                    'cooldown_minutes' => 15,
                    'rate_limit_window_minutes' => 60,
                    'rate_limit_max_runs' => 2,
                    'daily_limit' => 6,
                ],
            ],
            [
                'name' => 'Create activity for stale pending notifications',
                'event' => null,
                'trigger_status' => NotificationAutomationRule::TRIGGER_PENDING_STALE,
                'source_channel' => null,
                'action_type' => NotificationAutomationRule::ACTION_CREATE_ACTIVITY,
                'target_channel' => null,
                'escalation_level' => 3,
                'delay_minutes' => 20,
                'max_attempts' => 1,
                'admin_email' => null,
                'notes' => 'Create an activity record when a notification stayed pending for too long.',
                'is_active' => true,
                'sort_order' => 38,
                'meta' => [
                    'cooldown_minutes' => 15,
                    'rate_limit_window_minutes' => 60,
                    'rate_limit_max_runs' => 2,
                    'daily_limit' => 6,
                ],
            ],
            [
                'name' => 'Create admin escalation activity for hard failures',
                'event' => null,
                'trigger_status' => NotificationDispatchLog::STATUS_FAILED,
                'source_channel' => null,
                'action_type' => NotificationAutomationRule::ACTION_CREATE_ACTIVITY,
                'target_channel' => null,
                'escalation_level' => 3,
                'delay_minutes' => 0,
                'max_attempts' => 3,
                'admin_email' => null,
                'notes' => 'Write an admin timeline entry for unresolved failures.',
                'is_active' => true,
                'sort_order' => 40,
                'meta' => [
                    'cooldown_minutes' => 15,
                    'rate_limit_window_minutes' => 60,
                    'rate_limit_max_runs' => 2,
                    'daily_limit' => 6,
                ],
            ],
        ];
    }
}
