<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Payment;
use App\Services\Commerce\OrderActionService;
use App\Services\Commerce\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CodPaymentStatePolicyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Notification::fake();
    }

    public function test_uncollected_cod_remains_unpaid_after_repeated_sync(): void
    {
        foreach ([Payment::STATUS_PENDING, Payment::STATUS_AUTHORIZED] as $status) {
            $order = $this->order();
            $payment = app(PaymentService::class)->createForOrder($order);
            $this->assertSame(Payment::STATUS_PENDING, $payment->status);
            $payment->update(['status' => $status]);
            for ($i = 0; $i < 2; $i++) {
                app(PaymentService::class)->syncOrderPaymentStatus($order->fresh());
                $this->assertSame(Order::PAYMENT_STATUS_UNPAID, $order->fresh()->payment_status);
                $this->assertSame($status, $payment->fresh()->status);
                $this->assertNull($payment->fresh()->paid_at);
            }
        }
    }

    public function test_cancellation_closes_uncollected_cod_without_fabricating_failure_or_capture(): void
    {
        foreach ([Payment::STATUS_PENDING, Payment::STATUS_AUTHORIZED] as $status) {
            // Include a legacy PENDING snapshot, without a bulk historical rewrite.
            $order = $this->order(Order::PAYMENT_STATUS_PENDING);
            $payment = $this->payment($order, $status);
            $payment->update(['meta' => ['existing_evidence' => 'retain']]);
            $cancelled = app(OrderActionService::class)->cancel($order, 'Synthetic D04 cancellation');
            $this->assertSame(Order::STATUS_CANCELLED, $cancelled->status);
            $this->assertSame(Order::DELIVERY_STATUS_CANCELLED, $cancelled->delivery_status);
            $this->assertSame(Order::PAYMENT_STATUS_UNPAID, $cancelled->payment_status);
            $this->assertSame(Payment::STATUS_FAILED, $payment->fresh()->status);
            $this->assertTrue($payment->fresh()->isCodCancellationClosure());
            $this->assertSame('retain', data_get($payment->fresh()->meta, 'existing_evidence'));
            $this->assertNull($payment->fresh()->paid_at);
            $this->assertSame('100.00', $payment->fresh()->amount);
            $this->assertSame('EGP', $payment->fresh()->currency);
            $this->assertSame('0.00', $cancelled->refund_total);
            $snapshot = $payment->fresh()->getAttributes();
            app(OrderActionService::class)->cancel($cancelled, 'Repeated cancellation');
            app(PaymentService::class)->syncOrderPaymentStatus($cancelled);
            app(PaymentService::class)->syncOrderPaymentStatus($cancelled->fresh());
            $this->assertSame(Order::PAYMENT_STATUS_UNPAID, $cancelled->fresh()->payment_status);
            $this->assertSame($snapshot, $payment->fresh()->getAttributes());
            $this->assertSame(1, $cancelled->payments()->count());
            try {
                app(PaymentService::class)->updateStatus($payment->fresh(), Payment::STATUS_PAID);
                $this->fail('Cancelled COD must not be manually collected.');
            } catch (ValidationException) {
                $this->assertNull($payment->fresh()->paid_at);
            }
        }
    }

    public function test_real_collection_failure_survives_cancellation_and_sync(): void
    {
        $order = $this->order();
        $payment = $this->payment($order, Payment::STATUS_PENDING);
        app(PaymentService::class)->updateStatus($payment, Payment::STATUS_FAILED);
        $this->assertSame(Order::PAYMENT_STATUS_FAILED, $order->fresh()->payment_status);
        $failed = $payment->fresh()->getAttributes();
        app(OrderActionService::class)->cancel($order->fresh(), 'Cancelled after real failure');
        app(PaymentService::class)->syncOrderPaymentStatus($order->fresh());
        $this->assertSame(Order::PAYMENT_STATUS_FAILED, $order->fresh()->payment_status);
        $this->assertSame($failed, $payment->fresh()->getAttributes());
    }

    public function test_closed_cod_is_not_in_failure_or_attention_queues_but_real_failure_is(): void
    {
        $cancelled = $this->order();
        $closed = $this->payment($cancelled, Payment::STATUS_PENDING);
        app(OrderActionService::class)->cancel($cancelled, 'No collection attempted');
        $failed = $this->payment($this->order(), Payment::STATUS_FAILED);
        $pending = $this->payment($this->order(), Payment::STATUS_PENDING);
        $owner = $this->createSuperAdmin();

        $this->actingAs($owner)->get(route('admin.payments.index', ['queue' => 'failed']))
            ->assertOk()
            ->assertViewHas('queueStats', fn ($stats) => $stats['failed'] === 1)
            ->assertViewHas('payments', fn ($rows) => $rows->getCollection()->pluck('id')->all() === [$failed->id]);
        $this->get(route('admin.payments.index', ['queue' => 'attention']))
            ->assertOk()
            ->assertViewHas('queueStats', fn ($stats) => $stats['attention'] === 2)
            ->assertViewHas('payments', fn ($rows) => $rows->getCollection()->contains('id', $pending->id)
                && $rows->getCollection()->contains('id', $failed->id)
                && ! $rows->getCollection()->contains('id', $closed->id));
        $this->get(route('admin.payments.index'))->assertOk()
            ->assertViewHas('stats', fn ($stats) => $stats['pending'] === 1
                && $stats['captured_by_currency']->isEmpty());
        $this->assertSame(__('Cancelled'), $closed->fresh()->status_label);
        $this->get(route('admin.dashboard'))->assertOk()
            ->assertViewHas('failedPaymentsCount', 1);
        $this->get(route('admin.payments.index', ['status' => Payment::STATUS_FAILED]))
            ->assertOk()
            ->assertViewHas('payments', fn ($rows) => $rows->getCollection()->pluck('id')->all() === [$failed->id]);
        $this->withHeader('X-Live-List', '1')->get(route('admin.payments.index', ['queue' => 'failed']))
            ->assertOk()
            ->assertViewHas('payments', fn ($rows) => $rows->getCollection()->pluck('id')->all() === [$failed->id]);
    }

    public function test_cancellation_does_not_hide_existing_failure_or_unclassified_history(): void
    {
        $order = $this->order();
        $failed = $this->payment($order, Payment::STATUS_FAILED);
        $open = $this->payment($order, Payment::STATUS_PENDING);
        app(OrderActionService::class)->cancel($order, 'Close only the open ledger');
        app(PaymentService::class)->syncOrderPaymentStatus($order->fresh());
        $this->assertSame(Order::PAYMENT_STATUS_FAILED, $order->fresh()->payment_status);
        $this->assertFalse($failed->fresh()->isCodCancellationClosure());
        $this->assertTrue($open->fresh()->isCodCancellationClosure());

        $historical = $this->order(Order::PAYMENT_STATUS_FAILED);
        $historical->update(['status' => Order::STATUS_CANCELLED]);
        $unclassified = $this->payment($historical, Payment::STATUS_FAILED);
        $this->assertFalse($unclassified->isCodCancellationClosure());
        $this->assertSame(__('Failed'), $unclassified->status_label);
        $this->assertEqualsCanonicalizing([$failed->id, $unclassified->id], Payment::query()->genuineFailures()->pluck('id')->all());
    }

    public function test_confirmed_capture_refund_and_non_cod_sync_are_preserved(): void
    {
        $service = app(PaymentService::class);
        $order = $this->order();
        $payment = $this->payment($order, Payment::STATUS_PENDING);
        $service->updateStatus($payment, Payment::STATUS_PAID);
        $this->assertSame(Order::PAYMENT_STATUS_PAID, $order->fresh()->payment_status);
        $this->assertNotNull($payment->fresh()->paid_at);
        $order->refunds()->create(['amount' => '40.00', 'reason' => 'Synthetic refund ledger', 'processed_at' => now()]);
        $service->syncOrderPaymentStatus($order->fresh());
        $this->assertSame(Order::PAYMENT_STATUS_PARTIALLY_REFUNDED, $order->fresh()->payment_status);
        $this->assertSame('40.00', $order->fresh()->refund_total);
        $this->assertSame('100.00', $payment->fresh()->amount);

        foreach ([Order::PAYMENT_METHOD_BANK_TRANSFER, Order::PAYMENT_METHOD_ONLINE] as $method) {
            $other = $this->order(Order::PAYMENT_STATUS_PENDING, $method);
            $ledger = $this->payment($other, Payment::STATUS_PENDING);
            $service->syncOrderPaymentStatus($other);
            $this->assertSame(Order::PAYMENT_STATUS_PENDING, $other->fresh()->payment_status);
            app(OrderActionService::class)->cancel($other->fresh(), 'Synthetic control');
            $service->syncOrderPaymentStatus($other->fresh());
            $this->assertSame(Order::PAYMENT_STATUS_FAILED, $other->fresh()->payment_status);
            $this->assertSame(Payment::STATUS_FAILED, $ledger->fresh()->status);
        }
    }

    private function order(string $status = Order::PAYMENT_STATUS_UNPAID, string $method = Order::PAYMENT_METHOD_COD): Order
    {
        return Order::create([
            'order_number' => 'D04-'.Str::uuid(),
            'status' => Order::STATUS_PENDING,
            'payment_status' => $status,
            'payment_method' => $method,
            'delivery_status' => Order::DELIVERY_STATUS_PENDING,
            'delivery_method' => Order::DELIVERY_METHOD_STANDARD,
            'currency' => 'EGP',
            'subtotal' => '100.00',
            'grand_total' => '100.00',
            'refund_total' => '0.00',
            'customer_name' => 'D04 Synthetic',
            'customer_email' => 'd04@example.test',
            'customer_phone' => '01000000000',
            'shipping_address_line_1' => 'Synthetic Street',
            'shipping_city' => 'Cairo',
        ]);
    }

    private function payment(Order $order, string $status): Payment
    {
        return Payment::create([
            'order_id' => $order->id,
            'method' => $order->payment_method,
            'status' => $status,
            'transaction_reference' => 'D04-'.Str::uuid(),
            'amount' => $order->grand_total,
            'currency' => $order->currency,
            'failed_at' => $status === Payment::STATUS_FAILED ? now() : null,
        ]);
    }
}
