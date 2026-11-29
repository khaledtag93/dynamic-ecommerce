<?php

namespace Tests\Feature;

use App\Contracts\Services\WhatsAppServiceInterface;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\DeliveryStatusUpdatedNotification;
use App\Services\Commerce\DeliveryService;
use App\Services\Commerce\OrderActionService;
use App\Services\Commerce\OrderNotificationService;
use App\Services\Commerce\OrderNotificationOccurrence;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class OrderCommittedNotificationTest extends TestCase
{
    // Intentionally no RefreshDatabase transaction wrapper: callbacks must
    // cross a real root commit and be visible to a second MySQL connection.
    private static bool $migrated = false;
    private bool $ready = false;
    private array $calls = [];
    private ?string $failMethod = null;

    protected function setUp(): void
    {
        parent::setUp();

        if (! app()->environment('testing') || getenv('GITHUB_ACTIONS') !== 'true') {
            $this->markTestSkipped('Requires the disposable GitHub Actions MySQL service.');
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

        config(['database.connections.r23_observer' => config('database.connections.mysql')]);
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
            DB::purge('r23_observer');
            RefreshDatabaseState::$migrated = false;
        }
        parent::tearDown();
    }

    public function test_status_waits_for_root_commit_and_retains_event_snapshot_and_locale(): void
    {
        $service = $this->recordingService();
        $owner = User::factory()->create();
        $order = $this->order(['user_id' => $owner->id]);

        DB::beginTransaction();
        app()->setLocale('ar');
        $result = $service->updateStatus($order, Order::STATUS_PROCESSING);
        $this->assertSame([], $this->calls, 'No notification before outermost commit.');
        $this->assertSame(Order::STATUS_PENDING, $this->observer($order)->status);

        // Mutating the returned model must not mutate an already captured event.
        $result->status = Order::STATUS_CANCELLED;
        $result->customer_email = 'mutated@example.test';
        $result->user->email = 'mutated-owner@example.test';
        app()->setLocale('en');
        $service->updateStatus($order, Order::STATUS_PROCESSING);
        $this->assertSame([], $this->calls);
        DB::commit();

        $this->assertSame(['notifyStatusUpdated', 'notifyDeliveryUpdated'], array_column($this->calls, 'method'));
        $this->assertSame(["order:{$order->id}:status:pending:processing",
            "order:{$order->id}:delivery:status:pending:processing:pending:preparing"], array_column($this->calls, 'key'));
        foreach ($this->calls as $call) {
            $this->assertSame(0, $call['level']);
            $this->assertSame(Order::STATUS_PROCESSING, $call['status']);
            $this->assertSame(Order::DELIVERY_STATUS_PREPARING, $call['delivery']);
            $this->assertSame(Order::STATUS_PROCESSING, $call['committed_status']);
            $this->assertSame('ar', $call['locale']);
            $this->assertSame($order->customer_email, $call['email']);
            $this->assertSame($owner->email, $call['owner_email']);
        }
        $this->assertSame('en', app()->getLocale());
        $service->updateStatus($order, Order::STATUS_PROCESSING);
        $this->assertCount(2, $this->calls);
        Mail::assertNothingOutgoing();
        Queue::assertNothingPushed();
    }

    public function test_root_and_nested_savepoint_rollback_discard_callbacks(): void
    {
        $service = $this->recordingService();
        $order = $this->order();

        DB::beginTransaction();
        $service->updateStatus($order, Order::STATUS_PROCESSING);
        $this->assertSame([], $this->calls);
        DB::rollBack();
        $this->assertSame(Order::STATUS_PENDING, $order->fresh()->status);
        $this->assertSame([], $this->calls);

        DB::transaction(function () use ($service, $order): void {
            try {
                DB::transaction(function () use ($service, $order): void {
                    $service->updateStatus($order, Order::STATUS_PROCESSING);
                    throw new RuntimeException('synthetic savepoint rollback');
                });
                $this->fail('Expected inner rollback.');
            } catch (RuntimeException $exception) {
                $this->assertSame('synthetic savepoint rollback', $exception->getMessage());
            }
            $this->assertSame(Order::STATUS_PENDING, $order->fresh()->status);
            $this->assertSame([], $this->calls);
        });
        $this->assertSame([], $this->calls);
        $this->assertSame(Order::STATUS_PENDING, $this->observer($order)->status);

        $service->updateStatus($order, Order::STATUS_PROCESSING);
        $this->assertCount(2, $this->calls);
    }

    public function test_cancel_and_refund_rollback_commit_and_business_replay(): void
    {
        $service = $this->recordingService();
        $cancelled = $this->order();
        $refunded = $this->order(['payment_status' => Order::PAYMENT_STATUS_PAID]);
        $payment = $this->payment($refunded, Payment::STATUS_PAID);
        $key = (string) Str::uuid();

        DB::beginTransaction();
        $service->cancel($cancelled, 'Synthetic cancellation');
        $service->refund($refunded, 20, 'Synthetic refund', null, null, null, $key);
        $this->assertSame([], $this->calls);
        DB::rollBack();
        $this->assertSame([], $this->calls);
        $this->assertSame(Order::STATUS_PENDING, $cancelled->fresh()->status);
        $this->assertSame('0.00', $refunded->fresh()->refund_total);
        $this->assertSame(0, $refunded->refunds()->count());

        DB::transaction(function () use ($service, $cancelled, $refunded, $key): void {
            $service->cancel($cancelled, 'Synthetic cancellation');
            $service->cancel($cancelled, 'Repeated cancellation');
            $first = $service->refund($refunded, 20, 'Synthetic refund', null, null, null, $key);
            $replay = $service->refund($refunded, '20.00', 'Synthetic refund', null, null, null, $key);
            $this->assertTrue($first['created']);
            $this->assertFalse($replay['created']);
            $this->assertSame($first['refund']->id, $replay['refund']->id);
            $this->assertSame([], $this->calls);
        });

        $this->assertSame(['notifyCancelled', 'notifyDeliveryUpdated', 'notifyRefundRecorded'], array_column($this->calls, 'method'));
        $this->assertSame(["order:{$cancelled->id}:cancelled",
            "order:{$cancelled->id}:delivery:cancelled:pending:cancelled",
            "order:{$refunded->id}:refund:".$refunded->refunds()->sole()->id], array_column($this->calls, 'key'));
        $this->assertSame([0, 0, 0], array_column($this->calls, 'level'));
        $this->assertSame(Order::STATUS_CANCELLED, $this->calls[0]['committed_status']);
        $this->assertSame(Order::DELIVERY_STATUS_CANCELLED, $this->calls[1]['delivery']);
        $this->assertSame('20.00', $this->calls[2]['refund']);
        $this->assertSame('20.00', $this->calls[2]['committed_refund']);
        $this->assertSame(1, $refunded->refunds()->count());
        $this->assertSame(Payment::STATUS_PAID, $payment->fresh()->status);
    }

    public function test_mysql_deadlock_error_retry_discards_first_attempt_callbacks(): void
    {
        $service = $this->recordingService();
        $order = $this->order();
        $attempts = 0;

        DB::transaction(function () use ($service, $order, &$attempts): void {
            $attempts++;
            $service->updateStatus($order, Order::STATUS_PROCESSING);
            $this->assertSame([], $this->calls);
            if ($attempts === 1) {
                // Inject MySQL's deadlock SQLSTATE/error through PDO. This
                // exercises Laravel's actual retry/rollback path, not a
                // claim of a naturally occurring competing-lock deadlock.
                DB::unprepared("SIGNAL SQLSTATE '40001' SET MYSQL_ERRNO = 1213, MESSAGE_TEXT = 'Deadlock found when trying to get lock; try restarting transaction'");
            }
        }, 2);

        $this->assertSame(2, $attempts);
        $this->assertSame(['notifyStatusUpdated', 'notifyDeliveryUpdated'], array_column($this->calls, 'method'));
        $this->assertSame([0, 0], array_column($this->calls, 'level'));
        $this->assertSame(Order::STATUS_PROCESSING, $this->observer($order)->status);
    }

    public function test_post_commit_failure_does_not_fail_order_or_suppress_next_callback(): void
    {
        $service = $this->recordingService();
        $order = $this->order();
        $this->failMethod = 'notifyStatusUpdated';
        Log::spy();

        $result = $service->updateStatus($order, Order::STATUS_PROCESSING);

        $this->assertSame(Order::STATUS_PROCESSING, $result->status);
        $this->assertSame(Order::STATUS_PROCESSING, $this->observer($order)->status);
        $this->assertSame(['notifyStatusUpdated', 'notifyDeliveryUpdated'], array_column($this->calls, 'method'));
        $this->assertSame([0, 0], array_column($this->calls, 'level'));
        Log::shouldHaveReceived('error')->once()->with('Committed order notification failed.', [
            'order_id' => $order->id,
            'notification' => 'notifyStatusUpdated',
            'exception_type' => RuntimeException::class,
        ]);
        $service->updateStatus($order, Order::STATUS_PROCESSING);
        $this->assertCount(2, $this->calls);
    }

    public function test_delivery_completion_preserves_nested_common_dispatch_and_independent_notifications(): void
    {
        $service = $this->recordingService();
        $customer = User::factory()->create();
        $admin = User::factory()->create(['role_as' => 1]);
        $order = $this->order([
            'user_id' => $customer->id,
            'status' => Order::STATUS_PROCESSING,
            'delivery_status' => Order::DELIVERY_STATUS_OUT_FOR_DELIVERY,
            'shipped_at' => now()->subHour(),
        ]);
        $payment = $this->payment($order, Payment::STATUS_PENDING);
        $whatsApp = Mockery::mock(WhatsAppServiceInterface::class);
        $whatsApp->shouldReceive('queueDeliveryUpdate')->once()->andReturnUsing(function (Order $delivered): void {
            $this->assertSame(0, DB::transactionLevel());
            $this->assertSame(Order::STATUS_COMPLETED, $this->observer($delivered)->status);
        });

        $result = (new DeliveryService($whatsApp, $service))->update($order, [
            'delivery_status' => Order::DELIVERY_STATUS_DELIVERED,
        ]);

        $this->assertTrue($result['status_changed']);
        $this->assertSame(Order::STATUS_COMPLETED, $result['order']->status);
        $this->assertSame(Payment::STATUS_PAID, $payment->fresh()->status);
        $this->assertSame(['notifyStatusUpdated'], array_column($this->calls, 'method'));
        $this->assertSame([0], array_column($this->calls, 'level'));
        $this->assertSame(Order::STATUS_COMPLETED, $this->calls[0]['committed_status']);
        Notification::assertSentToTimes($customer, DeliveryStatusUpdatedNotification::class, 1);
        Notification::assertSentToTimes($admin, DeliveryStatusUpdatedNotification::class, 1);
        Mail::assertNothingOutgoing();
        Queue::assertNothingPushed();
    }

    private function recordingService(): OrderActionService
    {
        $notifications = Mockery::mock(OrderNotificationService::class);
        foreach (['notifyStatusUpdated', 'notifyDeliveryUpdated', 'notifyCancelled', 'notifyRefundRecorded'] as $method) {
            $notifications->shouldReceive($method)->andReturnUsing(function (Order $order, ?string $message = null, ?OrderNotificationOccurrence $occurrence = null) use ($method): void {
                $committed = $this->observer($order);
                $this->assertNotNull($occurrence);
                $this->assertTrue($occurrence->matches($occurrence->event, $order));
                $this->calls[] = [
                    'key' => $occurrence->key,
                    'refund_id' => $occurrence->refundId,
                    'method' => $method,
                    'level' => DB::transactionLevel(),
                    'status' => $order->status,
                    'delivery' => $order->delivery_status,
                    'refund' => $order->refund_total,
                    'committed_status' => $committed->status,
                    'committed_refund' => (string) $committed->refund_total,
                    'locale' => app()->getLocale(),
                    'email' => $order->customer_email,
                    'owner_email' => $order->user?->email,
                ];
                if ($this->failMethod === $method) {
                    throw new RuntimeException('Synthetic notification failure with private details');
                }
            });
        }
        $this->app->instance(OrderNotificationService::class, $notifications);

        return app(OrderActionService::class);
    }

    private function observer(Order $order): object
    {
        return DB::connection('r23_observer')->table('orders')->where('id', $order->id)->first();
    }

    private function order(array $overrides = []): Order
    {
        return Order::query()->create(array_merge([
            'order_number' => 'COMMIT-'.Str::upper(Str::random(12)),
            'status' => Order::STATUS_PENDING,
            'payment_status' => Order::PAYMENT_STATUS_UNPAID,
            'payment_method' => Order::PAYMENT_METHOD_COD,
            'delivery_status' => Order::DELIVERY_STATUS_PENDING,
            'delivery_method' => Order::DELIVERY_METHOD_STANDARD,
            'currency' => 'EGP',
            'subtotal' => 100,
            'discount_total' => 0,
            'shipping_total' => 0,
            'tax_total' => 0,
            'grand_total' => 100,
            'refund_total' => 0,
            'customer_name' => 'Synthetic Customer',
            'customer_email' => 'committed@example.test',
            'customer_phone' => '01000000000',
            'shipping_address_line_1' => 'Synthetic street',
            'shipping_city' => 'Cairo',
            'shipping_country' => 'Egypt',
            'billing_same_as_shipping' => true,
            'placed_at' => now(),
        ], $overrides));
    }

    private function payment(Order $order, string $status): Payment
    {
        return $order->payments()->create([
            'method' => $order->payment_method,
            'provider' => 'test',
            'status' => $status,
            'transaction_reference' => 'COMMIT-PAY-'.Str::upper(Str::random(12)),
            'amount' => $order->grand_total,
            'currency' => $order->currency,
            'paid_at' => $status === Payment::STATUS_PAID ? now() : null,
        ]);
    }
}
