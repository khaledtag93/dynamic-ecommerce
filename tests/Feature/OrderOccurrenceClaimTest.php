<?php

namespace Tests\Feature;

use App\Models\NotificationDispatchLog as Dispatch;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Commerce\OrderActionService;
use App\Services\Commerce\OrderNotificationOccurrence as Occurrence;
use App\Services\Commerce\OrderNotificationService as Dispatcher;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use ReflectionMethod;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class OrderOccurrenceClaimTest extends TestCase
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
        config(['database.connections.r23_claim_observer' => config('database.connections.mysql')]);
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
            DB::purge('r23_claim_observer');
            RefreshDatabaseState::$migrated = false;
        }
        parent::tearDown();
    }

    public function test_distinct_persisted_refunds_claim_separately_and_replay_does_not_claim(): void
    {
        $service = $this->recordingDispatcher();
        $order = $this->order(['payment_status' => Order::PAYMENT_STATUS_PAID]);
        $order->payments()->create([
            'method' => $order->payment_method, 'provider' => 'test',
            'status' => Payment::STATUS_PAID, 'transaction_reference' => 'CLAIM-'.Str::random(12),
            'amount' => 100, 'currency' => 'EGP', 'paid_at' => now(),
        ]);
        $actions = app(OrderActionService::class);
        $key = (string) Str::uuid();
        DB::beginTransaction();
        $rolled = $actions->refund($order, 10, 'Synthetic', null, null, null, (string) Str::uuid());
        $this->assertTrue($rolled['created']);
        $this->assertSame([], $service->calls);
        DB::rollBack();
        $this->assertSame(0, $order->refunds()->count());
        $this->assertSame(0, $this->logs($order)->count());

        DB::beginTransaction();
        $first = $actions->refund($order, 20, 'Synthetic', null, null, null, $key);
        $second = $actions->refund($order, 20, 'Synthetic', null, null, null, (string) Str::uuid());
        $replay = $actions->refund($order, 20, 'Synthetic', null, null, null, $key);
        $this->assertFalse($replay['created']);
        $this->assertSame($first['refund']->id, $replay['refund']->id);
        $this->assertSame([], $service->calls);
        DB::commit();

        $this->assertCount(2, $service->calls);
        $this->assertSame(['20.00', '40.00'], array_column($service->calls, 'refund_total'));
        $logs = $this->logs($order)->orderBy('id')->get();
        $this->assertCount(2, $logs);
        $this->assertSame([
            "order:{$order->id}:refund:".$first['refund']->id,
            "order:{$order->id}:refund:".$second['refund']->id,
        ], $logs->map(fn (Dispatch $log) => $log->meta['occurrence_key'])->all());
        $this->assertNotSame($logs[0]->meta['attempt_token'], $logs[1]->meta['attempt_token']);
        $this->assertSame(['sent', 'sent'], $logs->pluck('status')->all());
        Mail::assertNothingOutgoing();
        Queue::assertNothingPushed();
    }

    public function test_status_and_associated_delivery_snapshots_survive_later_committed_state(): void
    {
        $service = $this->recordingDispatcher();
        $order = $this->order();
        $order->payments()->create([
            'method' => $order->payment_method, 'provider' => 'test',
            'status' => Payment::STATUS_PENDING, 'transaction_reference' => 'CLAIM-'.Str::random(12),
            'amount' => 100, 'currency' => 'EGP',
        ]);
        $actions = app(OrderActionService::class);
        DB::beginTransaction();
        $actions->updateStatus($order, Order::STATUS_PROCESSING);
        $actions->updateStatus($order, Order::STATUS_PROCESSING);
        $actions->updateStatus($order, Order::STATUS_COMPLETED);
        $this->assertSame([], $service->calls);
        DB::commit();
        $this->assertSame(['processing', 'processing', 'completed', 'completed'], array_column($service->calls, 'status'));
        $this->assertSame(['preparing', 'preparing', 'delivered', 'delivered'], array_column($service->calls, 'delivery'));
        $this->assertSame(4, $this->logs($order)->count());
        $this->assertSame('completed', $order->fresh()->status);
    }

    public function test_terminal_and_pending_claims_never_reopen_for_locale_template_or_age(): void
    {
        $service = $this->recordingDispatcher();
        $owner = \App\Models\User::factory()->create();
        $order = $this->order(['status' => 'processing', 'user_id' => $owner->id,
            'customer_email' => $owner->email])->fresh(['user']);
        $occurrence = Occurrence::status((int) $order->id, 'pending', 'processing');
        $service->dispatch($occurrence->event, $order, ['channels' => ['database']], $occurrence);
        $log = $this->logs($order)->sole();
        $this->assertCount(1, $service->calls);
        // Fixtures simulate already persisted outcomes; no production history.
        foreach ([
            ['sent', 'in_app_recorded'], ['skipped', 'policy_blocked'],
            ['failed', 'unknown'], ['pending', 'unknown'],
            ['pending', 'dispatch_requested'], ['pending', 'in_flight'],
        ] as [$status, $outcome]) {
            $log->forceFill(['status' => $status, 'created_at' => now()->subDays(3),
                'meta' => array_merge($log->meta, ['outcome' => $outcome, 'locale' => 'en', 'template_id' => 10])])->save();
            $before = $log->fresh()->getRawOriginal();
            $service->dispatch($occurrence->event, $order, [
                'channels' => ['database'], 'locale' => 'ar',
                'meta' => ['template_id' => 99, 'attempt_token' => 'caller-forged'],
            ], $occurrence);
            $this->assertCount(1, $service->calls);
            $this->assertSame($before, $log->fresh()->getRawOriginal());
        }
        $this->assertSame(1, $this->logs($order)->count());
        // Different channel is a separate claim, with the guard still active.
        $service->dispatch($occurrence->event, $order, ['channels' => ['email']], $occurrence);
        $this->assertSame(2, $this->logs($order)->count());
        $this->assertSame('policy_blocked', $this->logs($order)->where('channel', 'email')->sole()->meta['outcome']);
        Mail::assertNothingOutgoing();
    }

    public function test_invalid_identity_open_transaction_missing_order_and_claim_failure_do_not_invoke_channels(): void
    {
        $service = $this->recordingDispatcher();
        $order = $this->order(['status' => 'processing']);
        $occurrence = Occurrence::status((int) $order->id, 'pending', 'processing');
        $payload = ['channels' => ['database', 'email', 'whatsapp']];
        $service->dispatch($occurrence->event, $order, $payload);
        $service->dispatch(Dispatcher::EVENT_CANCELLED, $order, $payload, $occurrence);
        $service->dispatch($occurrence->event, $order, $payload, Occurrence::status((int) $order->id + 100000, 'pending', 'processing'));
        DB::beginTransaction();
        $service->dispatch($occurrence->event, $order, $payload, $occurrence);
        DB::rollBack();
        $missing = clone $order;
        $missing->id = 99999999;
        $service->dispatch($occurrence->event, $missing, $payload, Occurrence::status((int) $missing->id, 'pending', 'processing'));
        $service->dispatch(Dispatcher::EVENT_REFUND_RECORDED, $order, $payload, Occurrence::refund((int) $order->id, 99999999, 'processing'));
        // Inject an insert failure without changing the CI schema.
        Dispatch::creating(function (Dispatch $log) use ($order): void {
            if ((int) $log->order_id === (int) $order->id) {
                throw new \RuntimeException('Synthetic claim insert failure.');
            }
        });
        $service->dispatch($occurrence->event, $order, $payload, $occurrence);
        $this->assertSame(0, DB::transactionLevel());
        // Simulate an unavailable log table, retaining other schema checks.
        $schema = \Illuminate\Support\Facades\Schema::getFacadeRoot();
        \Illuminate\Support\Facades\Schema::shouldReceive('hasTable')->andReturnUsing(
            fn ($table) => $table === 'notification_dispatch_logs' ? false : $schema->hasTable($table)
        );
        $service->dispatch($occurrence->event, $order, $payload, $occurrence);
        $this->assertSame([], $service->calls);
        $this->assertSame(0, $this->logs($order)->count());
        Mail::assertNothingOutgoing();
        Queue::assertNothingPushed();
    }

    public function test_attempt_token_and_scanner_metadata_control_outcome_updates(): void
    {
        $service = $this->recordingDispatcher();
        $order = $this->order(['status' => 'processing']);
        $occurrence = Occurrence::status((int) $order->id, 'pending', 'processing');
        $claim = new ReflectionMethod(Dispatcher::class, 'claimDispatch');
        [$log, $token] = $claim->invoke($service, $occurrence->event, 'database', $order, 'Synthetic', 'Synthetic', [], $occurrence);
        $this->assertNull($claim->invoke($service, $occurrence->event, 'database', $order, 'Synthetic', 'Synthetic', [], $occurrence));
        $finish = new ReflectionMethod(Dispatcher::class, 'markDispatchSent');
        $before = $log->fresh()->getRawOriginal();
        $finish->invoke($service, $log, 'wrong-token');
        $this->assertSame($before, $log->fresh()->getRawOriginal());
        $log->fresh()->update(['attempted_at' => now()->subHours(2)]);
        \App\Models\NotificationAutomationRule::create([
            'name' => 'Synthetic claim review', 'event' => $occurrence->event,
            'trigger_status' => 'pending_stale', 'source_channel' => 'database',
            'action_type' => 'create_activity', 'is_active' => true, 'max_attempts' => 3,
            'delay_minutes' => 0,
        ]);
        app(\App\Services\Commerce\NotificationAutomationService::class)
            ->executeForDispatch($log, true, 'pending_stale');
        $this->assertNotNull($log->fresh()->meta['stale_review_at'] ?? null);
        $finish->invoke($service, $log, $token);
        $current = $log->fresh();
        $this->assertSame('sent', $current->status);
        $this->assertNotNull($current->meta['stale_review_at']);
        $final = $current->getRawOriginal();
        $finish->invoke($service, $log, $token);
        $this->assertSame($final, $log->fresh()->getRawOriginal());

        $legacy = Dispatch::create(['order_id' => $order->id, 'event' => $occurrence->event,
            'channel' => 'database', 'status' => 'pending', 'meta' => ['outcome' => 'in_flight']]);
        $old = $legacy->fresh()->getRawOriginal();
        $finish->invoke($service, $legacy, $token);
        $this->assertSame($old, $legacy->fresh()->getRawOriginal());
        foreach (['unknown', 'dispatch_requested'] as $outcome) {
            $other = $this->order(['status' => 'processing']);
            $identity = Occurrence::status((int) $other->id, 'pending', 'processing');
            [$attempt, $ownerToken] = $claim->invoke($service, $identity->event, 'database', $other, 'Synthetic', 'Synthetic', [], $identity);
            (new ReflectionMethod(Dispatcher::class, 'recordOutcome'))->invoke(
                $service, $attempt, 'pending', $outcome, $ownerToken);
            $settled = $attempt->fresh()->getRawOriginal();
            $finish->invoke($service, $attempt, $ownerToken);
            $this->assertSame($settled, $attempt->fresh()->getRawOriginal());
        }
        $this->assertFalse($service->retryDispatchLog($log)['ok']);
        $this->assertSame([], $service->calls);
    }

    public function test_real_mysql_workers_serialize_claim_and_invoke_one_fake_leaf_after_commit(): void
    {
        $order = $this->order(['status' => 'processing']);
        $workers = [];
        try {
            DB::beginTransaction();
            Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            foreach (['en', 'ar'] as $locale) {
                $worker = $this->worker($order, $locale);
                $workers[] = $worker;
                $worker->start();
                $this->assertTrue($worker->waitUntil(fn ($type, $output) => str_contains($output, 'READY')));
            }
            usleep(200000);
            foreach ($workers as $worker) {
                $this->assertTrue($worker->isRunning());
                $this->assertStringNotContainsString('DONE', $worker->getOutput());
            }
            $this->assertSame(0, DB::connection('r23_claim_observer')->table('notification_dispatch_logs')->where('order_id', $order->id)->count());
            DB::commit();
            $leafCalls = 0;
            foreach ($workers as $worker) {
                $this->assertSame(0, $worker->wait(), $worker->getErrorOutput());
                $this->assertStringContainsString('DONE', $worker->getOutput());
                $leafCalls += substr_count($worker->getOutput(), 'FAKE_LEAF');
            }
            $this->assertSame(1, $leafCalls);
            $log = $this->logs($order)->sole();
            $this->assertSame('sent', $log->status);
            $this->assertSame('in_app_recorded', $log->meta['outcome']);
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

    public function test_real_mysql_workers_claim_one_terminal_whatsapp_denial_without_enqueue(): void
    {
        $order = $this->order(['status' => 'processing']);
        $workers = [];
        try {
            DB::beginTransaction();
            Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            foreach (['en', 'ar'] as $locale) {
                $worker = $this->worker($order, $locale, 'whatsapp');
                $workers[] = $worker;
                $worker->start();
                $this->assertTrue($worker->waitUntil(fn ($type, $output) => str_contains($output, 'READY')));
            }
            usleep(200000);
            foreach ($workers as $worker) {
                $this->assertTrue($worker->isRunning());
                $this->assertStringNotContainsString('DONE', $worker->getOutput());
            }
            $this->assertSame(0, DB::connection('r23_claim_observer')->table('notification_dispatch_logs')->where('order_id', $order->id)->count());
            DB::commit();
            foreach ($workers as $worker) {
                $this->assertSame(0, $worker->wait(), $worker->getErrorOutput());
                $this->assertStringContainsString('DONE', $worker->getOutput());
                $this->assertStringNotContainsString('FAKE_LEAF', $worker->getOutput());
            }
            $log = $this->logs($order)->sole();
            $this->assertSame('skipped', $log->status);
            $this->assertSame('recipient_denied', $log->meta['outcome']);
            $this->assertSame(\App\Services\Commerce\WhatsAppRecipientPolicy::DENIED, $log->error_message);
            $this->assertNull($log->recipient);
            $this->assertNull($log->user_id);
            $this->assertNull($log->payload);
            $this->assertNull($log->sent_at);
            $this->assertSame('', $log->message);
            $this->assertSame(64, strlen($log->meta['attempt_token']));
            $before = $log->fresh()->getRawOriginal();
            $this->assertSame([], app(\App\Services\Commerce\NotificationAutomationService::class)->executeForDispatch($log, true));
            $this->assertSame($before, $log->fresh()->getRawOriginal());
            $this->assertSame(0, \App\Models\WhatsAppLog::where('order_id', $order->id)->count());
            Queue::assertNothingPushed();
            Mail::assertNothingOutgoing();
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

    public function test_original_token_completion_wins_against_waiting_mysql_scanner(): void
    {
        $service = $this->recordingDispatcher();
        $order = $this->order(['status' => 'processing']);
        $occurrence = Occurrence::status((int) $order->id, 'pending', 'processing');
        [$log, $token] = (new ReflectionMethod(Dispatcher::class, 'claimDispatch'))
            ->invoke($service, $occurrence->event, 'database', $order, 'Synthetic', 'Synthetic', [], $occurrence);
        $log->update(['attempted_at' => now()->subHours(2)]);
        \App\Models\NotificationAutomationRule::create([
            'name' => 'Concurrent review', 'event' => $occurrence->event, 'trigger_status' => 'pending_stale',
            'source_channel' => 'database', 'action_type' => 'create_activity', 'is_active' => true,
            'max_attempts' => 3, 'delay_minutes' => 0,
        ]);
        $worker = null;
        try {
            DB::beginTransaction();
            Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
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
$result = app(App\Services\Commerce\NotificationAutomationService::class)->executeForDispatch($log, true, 'pending_stale');
if ($result !== []) { exit(92); }
Illuminate\Support\Facades\Mail::assertNothingOutgoing();
Illuminate\Support\Facades\Queue::assertNothingPushed();
echo "DONE\n";
PHP;
            $worker = new Process([PHP_BINARY, '-r', $code, (string) $log->id], base_path(), [
                'APP_ENV' => 'testing', 'MAIL_MAILER' => 'array', 'QUEUE_CONNECTION' => 'sync',
                'OUTBOUND_LIVE_EMAIL' => 'false', 'OUTBOUND_LIVE_WHATSAPP' => 'false',
            ], null, 30);
            $worker->start();
            $this->assertTrue($worker->waitUntil(fn ($type, $output) => str_contains($output, 'READY')));
            usleep(200000);
            $this->assertTrue($worker->isRunning());
            $this->assertStringNotContainsString('DONE', $worker->getOutput());
            (new ReflectionMethod(Dispatcher::class, 'markDispatchSent'))->invoke($service, $log, $token);
            DB::commit();
            $this->assertSame(0, $worker->wait(), $worker->getErrorOutput());
            $this->assertStringContainsString('DONE', $worker->getOutput());
            $current = $log->fresh();
            $this->assertSame('sent', $current->status);
            $this->assertSame('in_app_recorded', $current->meta['outcome']);
            $this->assertNull(data_get($current->meta, 'stale_review_at'));
            $this->assertSame(0, \App\Models\AdminActivityLog::where('meta->notification_dispatch_log_id', $log->id)->count());
            Mail::assertNothingOutgoing();
            Queue::assertNothingPushed();
        } finally {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            if ($worker?->isRunning()) {
                $worker->stop();
            }
        }
    }

    private function recordingDispatcher(): OccurrenceRecordingDispatcher
    {
        $service = app(OccurrenceRecordingDispatcher::class);
        $this->app->instance(Dispatcher::class, $service);

        return $service;
    }

    private function logs(Order $order)
    {
        return Dispatch::query()->where('order_id', $order->id);
    }

    private function order(array $overrides = []): Order
    {
        return Order::create(array_merge([
            'order_number' => 'CLAIM-'.Str::random(12), 'status' => 'pending',
            'delivery_status' => 'pending', 'payment_status' => 'unpaid',
            'payment_method' => Order::PAYMENT_METHOD_COD, 'delivery_method' => Order::DELIVERY_METHOD_STANDARD,
            'currency' => 'EGP', 'subtotal' => 100, 'grand_total' => 100, 'refund_total' => 0,
            'customer_name' => 'Synthetic', 'customer_email' => 'claim@example.test',
            'customer_phone' => '01000000000', 'shipping_address_line_1' => 'Synthetic',
            'shipping_city' => 'Cairo', 'shipping_country' => 'Egypt', 'placed_at' => now(),
        ], $overrides));
    }

    private function worker(Order $order, string $locale, string $channel = 'database'): Process
    {
        $code = <<<'PHP'
require 'vendor/autoload.php';
require_once 'tests/Feature/OrderOccurrenceClaimTest.php';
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
config(['database.connections.r23_claim_observer' => config('database.connections.mysql')]);
$order = App\Models\Order::findOrFail((int) $argv[1]);
$occurrence = App\Services\Commerce\OrderNotificationOccurrence::status((int) $order->id, 'pending', 'processing');
$service = app(Tests\Feature\OccurrenceRecordingDispatcher::class);
app()->setLocale($argv[2]);
if ($argv[3] === 'whatsapp') {
    $app->instance('env', 'production');
    config(['app.env'=>'production', 'outbound.live_whatsapp'=>true]);
    $wa = Mockery::mock(App\Contracts\Services\WhatsAppServiceInterface::class);
    $wa->shouldNotReceive('queueOrderStatusUpdate');
    $app->instance(App\Contracts\Services\WhatsAppServiceInterface::class, $wa);
    $service = app(Tests\Feature\OccurrenceRecordingDispatcher::class);
}
echo "READY\n";
$service->dispatch($occurrence->event, $order, ['channels'=>[$argv[3]], 'locale'=>$argv[2]], $occurrence);
if ($argv[3] === 'whatsapp') { Mockery::close(); }
foreach ($service->calls as $call) { echo "FAKE_LEAF\n"; }
Illuminate\Support\Facades\Mail::assertNothingOutgoing();
Illuminate\Support\Facades\Queue::assertNothingPushed();
echo "DONE\n";
PHP;
        return new Process([PHP_BINARY, '-r', $code, (string) $order->id, $locale, $channel], base_path(), [
            'APP_ENV' => 'testing', 'MAIL_MAILER' => 'array', 'QUEUE_CONNECTION' => 'sync',
            'OUTBOUND_LIVE_EMAIL' => 'false', 'OUTBOUND_LIVE_WHATSAPP' => 'false',
        ], null, 30);
    }
}

/** Real common dispatcher; only the in-app channel leaf is intercepted. */
class OccurrenceRecordingDispatcher extends Dispatcher
{
    public array $calls = [];

    protected function channelsForEvent(string $event): array
    {
        return ['database'];
    }

    protected function sendDatabase(string $event, Order $order, string $message): bool
    {
        if (DB::transactionLevel() !== 0) {
            throw new \RuntimeException('Claim did not release its transaction.');
        }
        $observer = DB::connection('r23_claim_observer');
        $observer->transaction(function () use ($observer, $order, $event): void {
            // Must be able to acquire order lock and observe the committed row
            // on a separate connection before invoking the fake leaf.
            $observer->table('orders')->where('id', $order->id)->lockForUpdate()->first();
            if (! $observer->table('notification_dispatch_logs')->where('order_id', $order->id)
                ->where('event', $event)->where('channel', 'database')->where('status', 'pending')->exists()) {
                throw new \RuntimeException('Missing committed claim.');
            }
        });
        $this->calls[] = ['status' => $order->status, 'delivery' => $order->delivery_status,
            'refund_total' => $order->refund_total];

        return true;
    }
}
