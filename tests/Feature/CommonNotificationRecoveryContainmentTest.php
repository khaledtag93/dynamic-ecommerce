<?php

namespace Tests\Feature;

use App\Contracts\Services\WhatsAppServiceInterface;
use App\Models\AdminActivityLog;
use App\Models\NotificationAutomationRule as Rule;
use App\Models\NotificationDispatchLog as Dispatch;
use App\Models\Order;
use App\Models\User;
use App\Services\Commerce\NotificationActionSafetyService;
use App\Services\Commerce\NotificationAutomationService;
use App\Services\Commerce\OrderNotificationService;
use App\Services\Commerce\OrderNotificationOccurrence;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Mockery;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class CommonNotificationRecoveryContainmentTest extends TestCase
{
    private static bool $migrated = false;
    private bool $ready = false;

    protected function setUp(): void
    {
        parent::setUp();
        if (! app()->environment('testing') || getenv('GITHUB_ACTIONS') !== 'true') {
            $this->markTestSkipped('Requires disposable GitHub Actions MySQL.');
        }
        $this->assertSame('mysql', config('database.default'));
        $this->assertSame('127.0.0.1', config('database.connections.mysql.host'));
        $this->assertSame('dynamic_test', config('database.connections.mysql.database'));
        $this->assertSame('array', config('mail.default'));
        $this->assertSame(0, DB::transactionLevel());
        if (! self::$migrated) {
            $this->assertSame(0, Artisan::call('migrate:fresh', ['--force' => true]));
            self::$migrated = true;
        }
        RefreshDatabaseState::$migrated = false;
        $this->ready = true;
        Http::preventStrayRequests();
        Mail::fake();
        Notification::fake();
        Queue::fake();
    }

    protected function tearDown(): void
    {
        if ($this->ready) {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            RefreshDatabaseState::$migrated = false;
        }
        parent::tearDown();
    }

    public function test_all_common_retry_statuses_and_recovery_metadata_are_denied_without_writes(): void
    {
        $order = $this->order();
        $service = app(OrderNotificationService::class);
        $guard = app(NotificationActionSafetyService::class);
        $automation = app(NotificationAutomationService::class);
        $this->rule(Rule::ACTION_RETRY_SAME_CHANNEL, 'failed');
        $this->rule(Rule::ACTION_FALLBACK_CHANNEL, 'failed');
        $this->rule(Rule::ACTION_NOTIFY_ADMIN_EMAIL, 'failed');
        foreach (['pending', 'sent', 'failed', 'skipped'] as $status) {
            foreach ([[], ['outcome' => 'unknown'], ['test_send' => true], ['duplicate_guard' => true]] as $meta) {
                $log = $this->log($order, $status, $meta);
                $before = $log->fresh()->getRawOriginal();
                $this->assertFalse($guard->inspectDispatchRetry($log)['allowed']);
                $this->assertFalse($service->retryDispatchLog($log)['ok']);
                $automation->executeForDispatch($log, true);
                $automation->executeForDispatch($log, false);
                $this->assertSame($before, $log->fresh()->getRawOriginal());
            }
        }
        $count = Dispatch::count();
        foreach (['force_retry', 'automation_run', 'operator_retry', 'retry_of_id', 'test_send'] as $flag) {
            $service->dispatch(OrderNotificationService::EVENT_STATUS_UPDATED, $order, [
                'channels' => ['database', 'email', 'whatsapp'], 'meta' => [$flag => true],
            ], OrderNotificationOccurrence::status((int) $order->id, Order::STATUS_PENDING, Order::STATUS_PROCESSING));
        }
        $this->assertSame($count, Dispatch::count());
        Mail::assertNothingOutgoing();
        Notification::assertNothingSent();
        Queue::assertNothingPushed();
    }

    public function test_initial_dispatch_preserves_in_app_and_classifies_guarded_and_unknown_outcomes(): void
    {
        $user = User::factory()->create();
        $order = $this->order(['user_id' => $user->id, 'customer_email' => $user->email])->fresh(['user']);
        $service = app(OrderNotificationService::class);
        $service->dispatch(OrderNotificationService::EVENT_STATUS_UPDATED, $order, [
            'channels' => ['database', 'email', 'whatsapp'], 'message' => 'Synthetic',
        ], OrderNotificationOccurrence::status((int) $order->id, Order::STATUS_PENDING, Order::STATUS_PROCESSING));
        $logs = Dispatch::where('order_id', $order->id)->get()->keyBy('channel');
        $this->assertSame('in_app_recorded', $logs['database']->meta['outcome']);
        foreach (['email', 'whatsapp'] as $channel) {
            $this->assertSame('policy_blocked', $logs[$channel]->meta['outcome']);
            $this->assertNull($logs[$channel]->sent_at);
        }
        Notification::assertSentTo($user, \App\Notifications\OrderStatusChangedNotification::class);
        Mail::assertNothingOutgoing();
        Queue::assertNothingPushed();

        // Test-only synthetically permitted policy. Every outbound leaf is
        // intercepted. MailFake returns null, so no transport acceptance.
        $this->app->instance('env', 'production');
        config(['app.env' => 'production', 'outbound.live_email' => true,
            'outbound.live_whatsapp' => true, 'mail.default' => 'smtp']);
        $wa = Mockery::mock(WhatsAppServiceInterface::class);
        $wa->shouldNotReceive('queueOrderStatusUpdate');
        $this->app->instance(WhatsAppServiceInterface::class, $wa);
        $second = $this->order(['user_id' => $user->id, 'customer_email' => $user->email])->fresh(['user']);
        app(OrderNotificationService::class)->dispatch(OrderNotificationService::EVENT_STATUS_UPDATED, $second, [
            'channels' => ['email', 'whatsapp'],
        ], OrderNotificationOccurrence::status((int) $second->id, Order::STATUS_PENDING, Order::STATUS_PROCESSING));
        $logs = Dispatch::where('order_id', $second->id)->get()->keyBy('channel');
        $this->assertSame('unknown', $logs['email']->meta['outcome']);
        $this->assertSame('recipient_denied', $logs['whatsapp']->meta['outcome']);
        $this->assertSame('pending', $logs['email']->status);
        $this->assertSame('skipped', $logs['whatsapp']->status);
        $this->assertSame(\App\Services\Commerce\WhatsAppRecipientPolicy::DENIED, $logs['whatsapp']->error_message);
        $this->assertNull($logs['whatsapp']->recipient);
        foreach ($logs as $log) {
            $this->assertNull($log->sent_at);
        }
        Mail::assertSent(\App\Mail\OrderUpdateMail::class, 1);
        Queue::assertNothingPushed();
    }

    public function test_scanner_marks_review_once_and_original_late_completion_is_preserved(): void
    {
        $order = $this->order();
        $token = bin2hex(random_bytes(32));
        $occurrence = OrderNotificationOccurrence::status((int) $order->id, Order::STATUS_PENDING, Order::STATUS_PROCESSING);
        $log = $this->log($order, 'pending', ['outcome_version' => 1, 'outcome' => 'in_flight',
            'occurrence_version' => 1, 'occurrence_key' => $occurrence->key, 'attempt_token' => $token]);
        $this->rule(Rule::ACTION_RETRY_SAME_CHANNEL, Rule::TRIGGER_PENDING_STALE);
        $this->rule(Rule::ACTION_CREATE_ACTIVITY, Rule::TRIGGER_PENDING_STALE);
        $automation = app(NotificationAutomationService::class);
        $result = $automation->scanStalePending(true, 100);
        $this->assertGreaterThanOrEqual(1, $result['reviewed']);
        $this->assertSame(0, $result['recovered']);
        $current = $log->fresh();
        $this->assertSame('pending', $current->status);
        $this->assertNotNull($current->meta['stale_review_at']);
        $this->assertSame(1, $this->activities($log));
        $automation->scanStalePending(false, 100);
        $automation->executeForDispatch($log, true, Rule::TRIGGER_PENDING_STALE);
        $this->assertSame(1, $this->activities($log));
        $this->assertSame(1, Dispatch::where('order_id', $order->id)->count());

        $method = new \ReflectionMethod(OrderNotificationService::class, 'markDispatchSent');
        $method->invoke(app(OrderNotificationService::class), $log, $token);
        $current = $log->fresh();
        $this->assertSame('sent', $current->status);
        $this->assertSame('transport_accepted', $current->meta['outcome']);
        $this->assertNotNull($current->meta['stale_review_at']);
        $automation->executeForDispatch($log, true, Rule::TRIGGER_PENDING_STALE);
        $this->assertSame('sent', $log->fresh()->status);
        Mail::assertNothingOutgoing();
    }

    public function test_real_mysql_row_lock_serializes_independent_review_workers_and_late_sent(): void
    {
        $order = $this->order();
        $log = $this->log($order, 'pending');
        $rule = $this->rule(Rule::ACTION_CREATE_ACTIVITY, Rule::TRIGGER_PENDING_STALE);
        $workers = [];
        try {
            DB::beginTransaction();
            Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            foreach ([true, false] as $manual) {
                $worker = $this->worker($log, $manual);
                $workers[] = $worker;
                $worker->start();
                $this->assertTrue($worker->waitUntil(fn ($type, $output) => str_contains($output, 'READY')));
            }
            usleep(200000);
            foreach ($workers as $worker) {
                $this->assertTrue($worker->isRunning());
                $this->assertStringNotContainsString('DONE', $worker->getOutput());
            }
            DB::commit();
            foreach ($workers as $worker) {
                $this->assertSame(0, $worker->wait(), $worker->getErrorOutput());
                $this->assertStringContainsString('DONE', $worker->getOutput());
            }
            $this->assertSame(1, $this->activities($log, $rule->id));
            $this->assertSame('pending', $log->fresh()->status);

            $other = $this->log($order, 'pending');
            DB::beginTransaction();
            Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $worker = $this->worker($other, true);
            $workers[] = $worker;
            $worker->start();
            $this->assertTrue($worker->waitUntil(fn ($type, $output) => str_contains($output, 'READY')));
            usleep(200000);
            $this->assertTrue($worker->isRunning());
            $other->update(['status' => 'sent', 'sent_at' => now()]);
            DB::commit();
            $this->assertSame(0, $worker->wait(), $worker->getErrorOutput());
            $this->assertSame('sent', $other->fresh()->status);
            $this->assertNull(data_get($other->fresh()->meta, 'stale_review_at'));
            $this->assertSame(0, $this->activities($other));
        } finally {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            foreach ($workers as $worker) {
                if ($worker->isRunning()) {
                    $worker->stop();
                }
            }
        }
    }

    public function test_feedback_is_localized_and_does_not_claim_delivery(): void
    {
        $log = new Dispatch(['status' => 'sent', 'meta' => ['outcome_version' => 1, 'outcome' => 'transport_accepted']]);
        app()->setLocale('en');
        $english = $log->outcomeLabel();
        $this->assertStringContainsString('not delivery confirmation', $english);
        app()->setLocale('ar');
        $this->assertNotSame($english, $log->outcomeLabel());
        $this->assertNotSame('Notification resend is paused for safety. Review the original attempt.',
            app(OrderNotificationService::class)->retryDispatchLog($log)['message']);
    }

    private function worker(Dispatch $log, bool $manual): Process
    {
        $code = <<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!app()->environment('testing') || getenv('GITHUB_ACTIONS') !== 'true'
    || config('database.default') !== 'mysql'
    || config('database.connections.mysql.host') !== '127.0.0.1'
    || config('database.connections.mysql.database') !== 'dynamic_test'
    || config('mail.default') !== 'array') { exit(91); }
Illuminate\Support\Facades\Http::preventStrayRequests();
Illuminate\Support\Facades\Mail::fake();
Illuminate\Support\Facades\Queue::fake();
Illuminate\Support\Facades\Notification::fake();
$log = App\Models\NotificationDispatchLog::findOrFail((int) $argv[1]);
echo "READY\n";
app(App\Services\Commerce\NotificationAutomationService::class)->executeForDispatch($log, $argv[2] === '1', 'pending_stale');
Illuminate\Support\Facades\Mail::assertNothingOutgoing();
Illuminate\Support\Facades\Queue::assertNothingPushed();
echo "DONE\n";
PHP;
        return new Process([PHP_BINARY, '-r', $code, (string) $log->id, $manual ? '1' : '0'], base_path(), [
            'APP_ENV' => 'testing', 'MAIL_MAILER' => 'array', 'QUEUE_CONNECTION' => 'sync',
            'OUTBOUND_LIVE_EMAIL' => 'false', 'OUTBOUND_LIVE_WHATSAPP' => 'false',
        ], null, 20);
    }

    private function order(array $extra = []): Order
    {
        return Order::create(array_merge([
            'order_number' => 'B1-'.Str::random(12), 'customer_name' => 'Synthetic',
            'status' => Order::STATUS_PROCESSING,
            'customer_email' => 'review@example.test', 'customer_phone' => '01000000000',
            'shipping_address_line_1' => 'Test street', 'shipping_city' => 'Cairo', 'shipping_country' => 'Egypt',
        ], $extra));
    }

    private function log(Order $order, string $status, array $meta = []): Dispatch
    {
        return Dispatch::create(['order_id' => $order->id, 'event' => OrderNotificationService::EVENT_STATUS_UPDATED,
            'channel' => 'email', 'status' => $status, 'title' => 'Synthetic', 'message' => 'Synthetic',
            'attempted_at' => now()->subHours(2), 'meta' => $meta]);
    }

    private function rule(string $action, string $trigger): Rule
    {
        return Rule::create(['name' => 'B1-'.Str::random(12), 'trigger_status' => $trigger,
            'action_type' => $action, 'target_channel' => 'email', 'source_channel' => 'email',
            'is_active' => true, 'max_attempts' => 3, 'delay_minutes' => 0,
            'meta' => ['cooldown_minutes' => 0, 'rate_limit_max_runs' => 20, 'daily_limit' => 100]]);
    }

    private function activities(Dispatch $log, ?int $rule = null): int
    {
        return AdminActivityLog::where('type', 'notification_escalation')
            ->where('meta->notification_dispatch_log_id', $log->id)
            ->when($rule, fn ($q) => $q->where('meta->automation_rule_id', $rule))->count();
    }
}
