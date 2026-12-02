<?php

namespace App\Services\Commerce;

use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\ReturnRequest;
use App\Services\Analytics\AnalyticsTracker;
use App\Services\Growth\GrowthAttributionService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class OrderActionService
{
    protected RefundAllocationService $refundAllocationService;

    public function __construct(
        protected OrderNotificationService $orderNotificationService,
        protected InventoryService $inventoryService,
        protected StockReservationService $stockReservationService,
        protected CouponService $couponService,
        protected AnalyticsTracker $analyticsTracker,
        protected ProfitService $profitService,
        protected PaymentService $paymentService,
        protected GrowthAttributionService $growthAttributionService,
        ?RefundAllocationService $refundAllocationService = null,
    ) {
        $this->refundAllocationService = $refundAllocationService ?? app(RefundAllocationService::class);
    }

    public function cancel(Order $order, ?string $reason = null, ?int $actorId = null): Order
    {
        return DB::transaction(function () use ($order, $reason, $actorId) {
            $lockedOrder = Order::query()
                ->whereKey($order->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            // Cancellation is idempotent. A repeated request must never restore
            // inventory more than once.
            if ($lockedOrder->status === Order::STATUS_CANCELLED) {
                return $lockedOrder->fresh(['items', 'refunds', 'user']);
            }

            if (ReturnRequest::query()
                ->where('exchange_order_id', $lockedOrder->id)
                ->where('status', ReturnRequest::STATUS_COMPLETED)
                ->exists()) {
                throw ValidationException::withMessages([
                    'status' => __('An order linked to a completed exchange cannot be cancelled without reversing the exchange first.'),
                ]);
            }

            if (! $lockedOrder->canTransitionTo(Order::STATUS_CANCELLED)) {
                throw ValidationException::withMessages([
                    'status' => 'This order cannot be cancelled anymore.',
                ]);
            }

            if (! in_array($lockedOrder->delivery_status, [
                Order::DELIVERY_STATUS_PENDING,
                Order::DELIVERY_STATUS_PREPARING,
            ], true)) {
                throw ValidationException::withMessages([
                    'status' => __('Orders cannot be cancelled after shipping has started. Use the return workflow instead.'),
                ]);
            }

            if ($lockedOrder->refundable_balance > 0 && in_array($lockedOrder->payment_status, [
                Order::PAYMENT_STATUS_PAID,
                Order::PAYMENT_STATUS_PARTIALLY_REFUNDED,
            ], true)) {
                throw ValidationException::withMessages([
                    'status' => __('Refund the remaining paid balance before cancelling this order.'),
                ]);
            }

            if ($lockedOrder->payment_method === Order::PAYMENT_METHOD_ONLINE) {
                $this->stockReservationService->releaseForOrder(
                    $lockedOrder,
                    'order_cancelled'
                );
            }

            foreach ($lockedOrder->items()->with(['product', 'variant', 'stockReservation'])->get() as $item) {
                if (
                    $lockedOrder->payment_method === Order::PAYMENT_METHOD_ONLINE
                    && $item->stockReservation
                    && in_array($item->stockReservation->status, [
                        \App\Models\OrderStockReservation::STATUS_RELEASED,
                        \App\Models\OrderStockReservation::STATUS_EXPIRED,
                    ], true)
                ) {
                    continue;
                }

                if (! $item->product) {
                    throw ValidationException::withMessages([
                        'status' => __('Order cancellation cannot restore stock because a catalog product no longer exists.'),
                    ]);
                }

                $this->assertRestockTarget($item);

                $this->inventoryService->increase(
                    $item->product,
                    $item->variant,
                    (int) $item->quantity,
                    InventoryMovement::TYPE_REFUND_RESTOCK,
                    [
                        'order_id' => $lockedOrder->id,
                        'reason' => 'Order cancellation restock',
                        'movement_unit_cost' => (float) ($item->unit_cost ?? 0),
                        'expiration_date' => $item->expires_at,
                        'meta' => [
                            'order_number' => $lockedOrder->order_number,
                            'order_item_id' => $item->id,
                            'cancelled_by' => $actorId,
                        ],
                    ]
                );
            }

            $this->couponService->releaseUsageForCancelledOrder($lockedOrder);

            $meta = $lockedOrder->meta ?? [];
            $meta['cancelled_by'] = $actorId;

            $paymentStatus = $lockedOrder->payment_status;
            $openPayments = $lockedOrder->payments()
                ->whereIn('status', [Payment::STATUS_PENDING, Payment::STATUS_AUTHORIZED]);

            if ($lockedOrder->payment_method === Order::PAYMENT_METHOD_COD) {
                // A closed receivable is not evidence of a failed collection.
                // Preserve existing metadata and genuine failed/paid/refunded rows.
                foreach ($openPayments->lockForUpdate()->get() as $payment) {
                    $updates = [
                        'status' => Payment::STATUS_FAILED,
                        'failed_at' => now(),
                    ];
                    if ($payment->method === Order::PAYMENT_METHOD_COD) {
                        $paymentMeta = $payment->meta ?? [];
                        $paymentMeta['cod_closure_reason'] = Payment::COD_CLOSURE_REASON;
                        $updates['meta'] = $paymentMeta;
                    }
                    $payment->update($updates);
                }

                if (in_array($paymentStatus, [Order::PAYMENT_STATUS_UNPAID, Order::PAYMENT_STATUS_PENDING, Order::PAYMENT_STATUS_FAILED], true)) {
                    $paymentStatus = $this->paymentService->inspectOrderPaymentSync($lockedOrder)['payment_status'];
                    if ($paymentStatus === Order::PAYMENT_STATUS_PENDING && ! $lockedOrder->payments()->exists()) {
                        $paymentStatus = Order::PAYMENT_STATUS_UNPAID;
                    }
                }
            } else {
                if ($paymentStatus === Order::PAYMENT_STATUS_PENDING) {
                    $paymentStatus = Order::PAYMENT_STATUS_FAILED;
                }

                $openPayments->update([
                    'status' => Payment::STATUS_FAILED,
                    'failed_at' => now(),
                ]);
            }

            $oldDeliveryStatus = $lockedOrder->delivery_status;
            $lockedOrder->update([
                'status' => Order::STATUS_CANCELLED,
                'delivery_status' => Order::DELIVERY_STATUS_CANCELLED,
                'payment_status' => $paymentStatus,
                'cancelled_at' => now(),
                'cancelled_reason' => $reason,
                'meta' => $meta,
            ]);

            $this->profitService->refreshOrderTotals($lockedOrder);
            $freshOrder = $lockedOrder->fresh(['items', 'refunds', 'user']);
            $this->analyticsTracker->syncRealizedPurchase($freshOrder);

            $occurrence = OrderNotificationOccurrence::cancellation((int) $freshOrder->id);
            $this->notifyAfterCommit(
                $freshOrder,
                'notifyCancelled',
                $occurrence,
                __('Your order :order was cancelled.', ['order' => $freshOrder->order_number])
            );

            $this->notifyAfterCommit(
                $freshOrder,
                'notifyDeliveryUpdated',
                OrderNotificationOccurrence::associatedDelivery($occurrence, $oldDeliveryStatus, $freshOrder->delivery_status),
                __('Delivery for order :order is now :status.', [
                    'order' => $freshOrder->order_number,
                    'status' => $freshOrder->delivery_status_label,
                ])
            );

            return $freshOrder;
        });
    }

    private function assertRestockTarget(OrderItem $item): void
    {
        $lineWasVariantBased = filled($item->variant_name) || $item->product_variant_id !== null;

        if ($lineWasVariantBased && ! $item->variant) {
            throw ValidationException::withMessages([
                'status' => __('Order cancellation cannot restore stock because a product variant no longer exists.'),
            ]);
        }

        if ($item->variant && (int) $item->variant->product_id !== (int) $item->product_id) {
            throw ValidationException::withMessages([
                'status' => __('Order cancellation cannot restore stock because the product variant no longer matches the product.'),
            ]);
        }
    }

    public function updateStatus(Order $order, string $newStatus): Order
    {
        return DB::transaction(function () use ($order, $newStatus) {
            $lockedOrder = Order::query()
                ->whereKey($order->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedOrder->status === $newStatus) {
                return $lockedOrder->fresh(['user']);
            }

            if (! $lockedOrder->canTransitionTo($newStatus)) {
                throw ValidationException::withMessages([
                    'status' => 'Invalid order status transition.',
                ]);
            }

            if (in_array($newStatus, [Order::STATUS_PROCESSING, Order::STATUS_COMPLETED], true)) {
                $this->assertFulfillmentReady($lockedOrder);
            }

            if (
                $newStatus === Order::STATUS_COMPLETED
                && $lockedOrder->sales_channel !== Order::SALES_CHANNEL_POS
                && $lockedOrder->payment_method !== Order::PAYMENT_METHOD_COD
                && (
                    $lockedOrder->delivery_status !== Order::DELIVERY_STATUS_DELIVERED
                    || ! $lockedOrder->delivered_at
                )
            ) {
                throw ValidationException::withMessages([
                    'status' => __('Storefront orders cannot be completed before delivery is marked Delivered with a delivery timestamp.'),
                ]);
            }

            if (
                $newStatus === Order::STATUS_COMPLETED
                && $lockedOrder->sales_channel !== Order::SALES_CHANNEL_POS
                && $lockedOrder->delivery_method !== Order::DELIVERY_METHOD_PICKUP
                && $lockedOrder->shipped_at
                && $lockedOrder->delivered_at
                && $lockedOrder->delivered_at->lt($lockedOrder->shipped_at)
            ) {
                throw ValidationException::withMessages([
                    'status' => __('Delivery timeline is invalid because Delivered is recorded before Shipped.'),
                ]);
            }

            $updates = [
                'status' => $newStatus,
            ];

            if ($newStatus === Order::STATUS_PROCESSING && $lockedOrder->delivery_status === Order::DELIVERY_STATUS_PENDING) {
                $updates['delivery_status'] = Order::DELIVERY_STATUS_PREPARING;
            }

            $codPayment = null;
            if ($newStatus === Order::STATUS_COMPLETED && $lockedOrder->payment_method === Order::PAYMENT_METHOD_COD) {
                $activeCodPayments = $lockedOrder->payments()
                    ->where('method', Order::PAYMENT_METHOD_COD)
                    ->whereIn('status', [
                        Payment::STATUS_PENDING,
                        Payment::STATUS_AUTHORIZED,
                        Payment::STATUS_PAID,
                    ])
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                if ($activeCodPayments->isEmpty()) {
                    throw ValidationException::withMessages([
                        'status' => __('Cash on Delivery cannot be completed without its payment ledger record.'),
                    ]);
                }

                if ($activeCodPayments->count() !== 1) {
                    throw ValidationException::withMessages([
                        'status' => __('Cash on Delivery cannot be completed while multiple active payment ledger records exist.'),
                    ]);
                }

                $codPayment = $activeCodPayments->first();

                if (
                    $this->moneyToCents($codPayment->amount) !== $this->moneyToCents($lockedOrder->grand_total)
                    || strtoupper((string) $codPayment->currency) !== strtoupper((string) $lockedOrder->currency)
                ) {
                    throw ValidationException::withMessages([
                        'status' => __('Cash on Delivery payment details do not match the order total and currency.'),
                    ]);
                }

                $updates['payment_status'] = Order::PAYMENT_STATUS_PAID;

                if ($lockedOrder->delivery_status !== Order::DELIVERY_STATUS_DELIVERED) {
                    $updates['delivery_status'] = Order::DELIVERY_STATUS_DELIVERED;
                    $updates['delivered_at'] = now();
                }
            }

            $oldStatus = $lockedOrder->status;
            $oldDeliveryStatus = $lockedOrder->delivery_status;

            if ($codPayment && in_array($codPayment->status, [Payment::STATUS_PENDING, Payment::STATUS_AUTHORIZED], true)) {
                $codPayment->update([
                    'status' => Payment::STATUS_PAID,
                    'paid_at' => now(),
                    'failed_at' => null,
                ]);
            }

            $lockedOrder->update($updates);

            if ($newStatus === Order::STATUS_COMPLETED) {
                $this->profitService->refreshOrderTotals($lockedOrder);
            }

            $freshOrder = $lockedOrder->fresh(['user']);
            $this->analyticsTracker->syncRealizedPurchase($freshOrder);

            if ($newStatus === Order::STATUS_COMPLETED) {
                $this->growthAttributionService->refreshOrderAttribution((int) $freshOrder->id);
            }

            $occurrence = OrderNotificationOccurrence::status((int) $freshOrder->id, $oldStatus, $newStatus);
            $this->notifyAfterCommit($freshOrder, 'notifyStatusUpdated', $occurrence);

            if ($oldDeliveryStatus !== $freshOrder->delivery_status) {
                $this->notifyAfterCommit($freshOrder, 'notifyDeliveryUpdated',
                    OrderNotificationOccurrence::associatedDelivery($occurrence, $oldDeliveryStatus, $freshOrder->delivery_status));
            }

            return $freshOrder;
        });
    }

    private function assertFulfillmentReady(Order $order): void
    {
        if (! in_array($order->payment_method, [
            Order::PAYMENT_METHOD_ONLINE,
            Order::PAYMENT_METHOD_BANK_TRANSFER,
        ], true)) {
            return;
        }

        if (! in_array($order->payment_status, [
            Order::PAYMENT_STATUS_PAID,
            Order::PAYMENT_STATUS_PARTIALLY_REFUNDED,
        ], true)) {
            throw ValidationException::withMessages([
                'status' => $order->payment_method === Order::PAYMENT_METHOD_BANK_TRANSFER
                    ? __('Bank transfer orders cannot enter fulfillment until payment is confirmed.')
                    : __('Online orders cannot enter fulfillment until payment is confirmed.'),
            ]);
        }

        if ($order->payment_method === Order::PAYMENT_METHOD_ONLINE
            && $order->payments()->where('provider', 'paymob')
                ->where('meta->paymob_attempts->needs_attention', true)
                ->lockForUpdate()->first(['id'])) {
            throw ValidationException::withMessages([
                'status' => __('Online payment evidence requires review before fulfillment.'),
            ]);
        }

        $paidPayments = $order->payments()
            ->where('method', $order->payment_method)
            ->where('status', Payment::STATUS_PAID)
            ->lockForUpdate()
            ->get();

        if ($paidPayments->isEmpty()) {
            throw ValidationException::withMessages([
                'status' => $order->payment_method === Order::PAYMENT_METHOD_BANK_TRANSFER
                    ? __('Bank transfer fulfillment requires a paid payment ledger record.')
                    : __('Online fulfillment requires a paid payment ledger record.'),
            ]);
        }

        $paidTotalCents = (int) $paidPayments->sum(
            fn (Payment $payment) => $this->moneyToCents($payment->amount)
        );
        $currencyMismatch = $paidPayments->contains(
            fn (Payment $payment) => strtoupper((string) $payment->currency) !== strtoupper((string) $order->currency)
        );

        if ($currencyMismatch || $paidTotalCents !== $this->moneyToCents($order->grand_total)) {
            throw ValidationException::withMessages([
                'status' => __('Paid payment ledger must exactly match this order total and currency before fulfillment can continue.'),
            ]);
        }

        if (
            $order->payment_method === Order::PAYMENT_METHOD_ONLINE
            && data_get($order->meta, 'stock_reservation_exception')
        ) {
            throw ValidationException::withMessages([
                'status' => __('This paid online order requires stock review before fulfillment can continue.'),
            ]);
        }
    }

    public function refund(Order $order, int|float|string $amount, string $reason, ?string $notes = null, ?int $processedBy = null, ?int $returnRequestId = null, ?string $idempotencyKey = null, string $allocationScope = RefundAllocationService::SCOPE_ORDER): array
    {
        $amountCents = $this->refundAmountToCents($amount);
        $amount = $this->centsToMoney($amountCents);

        return DB::transaction(function () use ($order, $amount, $amountCents, $reason, $notes, $processedBy, $returnRequestId, $idempotencyKey, $allocationScope) {
            $lockedOrder = Order::query()
                ->whereKey($order->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $idempotencyKey = filled($idempotencyKey) ? trim((string) $idempotencyKey) : null;
            $reason = trim($reason);
            $notes = filled($notes) ? trim((string) $notes) : null;

            if ($returnRequestId !== null) {
                $returnBelongsToOrder = \App\Models\ReturnRequest::query()
                    ->whereKey($returnRequestId)
                    ->where('order_id', $lockedOrder->id)
                    ->lockForUpdate()
                    ->exists();

                if (! $returnBelongsToOrder) {
                    throw ValidationException::withMessages([
                        'refund' => __('The return request does not belong to this order.'),
                    ]);
                }
            }

            if ($idempotencyKey) {
                $existingRefund = $lockedOrder->refunds()
                    ->where('idempotency_key', $idempotencyKey)
                    ->first();

                if ($existingRefund) {
                    $existingScope = data_get($existingRefund->allocation, 'scope');
                    $samePayload = $this->moneyToCents($existingRefund->amount) === $amountCents
                        && ($existingScope === null || $existingScope === $allocationScope)
                        && (string) $existingRefund->reason === $reason
                        && (string) ($existingRefund->notes ?? '') === (string) ($notes ?? '')
                        && (int) ($existingRefund->processed_by ?? 0) === (int) ($processedBy ?? 0)
                        && (int) ($existingRefund->return_request_id ?? 0) === (int) ($returnRequestId ?? 0);

                    if (! $samePayload) {
                        throw ValidationException::withMessages([
                            'refund' => __('This refund request key was already used with different details.'),
                        ]);
                    }

                    return [
                        'order' => $lockedOrder->fresh(['refunds', 'user']),
                        'refund' => $existingRefund,
                        'created' => false,
                    ];
                }
            }

            // Unresolved excess captures must be refunded against their
            // verified transaction, never an unallocated order-level amount.
            if ($lockedOrder->payment_method === Order::PAYMENT_METHOD_ONLINE
                && $lockedOrder->payments()->where('provider', 'paymob')
                    ->where('meta->paymob_attempts->needs_attention', true)
                    ->whereJsonContains('meta->paymob_attempts->attention', ['kind' => 'distinct_success', 'resolved' => false])
                    ->lockForUpdate()->first(['id'])) {
                throw ValidationException::withMessages([
                    'refund' => __('Resolve excess payment evidence before recording an order refund.'),
                ]);
            }

            $alreadyRefundedCents = $this->moneyToCents($lockedOrder->refunds()->sum('amount'));
            $capturedTotalCents = $this->moneyToCents($lockedOrder->payments()
                ->whereIn('status', [Payment::STATUS_PAID, Payment::STATUS_REFUNDED])
                ->sum('amount'));
            $exchangeCompensationCents = app(OrderRevenueAllocationService::class)
                ->completedExchangeCompensationCents($lockedOrder);
            $refundableBalanceCents = max(
                0,
                $capturedTotalCents - $alreadyRefundedCents - $exchangeCompensationCents
            );

            if (! in_array($lockedOrder->payment_status, [
                Order::PAYMENT_STATUS_PAID,
                Order::PAYMENT_STATUS_PARTIALLY_REFUNDED,
            ], true) || $refundableBalanceCents <= 0) {
                throw ValidationException::withMessages([
                    'refund' => __('This order cannot be refunded in its current state.'),
                ]);
            }

            if ($amountCents > $refundableBalanceCents) {
                throw ValidationException::withMessages([
                    'refund' => __('Refund amount must be within the remaining refundable balance.'),
                ]);
            }

            $allocation = $this->refundAllocationService->allocateNewRefund(
                $lockedOrder,
                $amount,
                $allocationScope,
                $this->centsToMoney($exchangeCompensationCents),
            );

            $refund = $lockedOrder->refunds()->create([
                'return_request_id' => $returnRequestId,
                'idempotency_key' => $idempotencyKey,
                'amount' => $amount,
                'allocation' => $allocation,
                'reason' => $reason,
                'notes' => $notes,
                'processed_by' => $processedBy,
                'processed_at' => now(),
            ]);

            $lockedOrder->unsetRelation('refunds');
            $newRefundTotalCents = $alreadyRefundedCents + $amountCents;
            $newRefundTotal = $this->centsToMoney($newRefundTotalCents);
            $newCommercialRefundTotal = $this->centsToMoney(
                $this->refundAllocationService->commercialRefundTotalCents($lockedOrder)
            );
            $newPaymentStatus = $newRefundTotalCents >= $capturedTotalCents
                ? Order::PAYMENT_STATUS_REFUNDED
                : Order::PAYMENT_STATUS_PARTIALLY_REFUNDED;

            $lockedOrder->update([
                'refund_total' => $newRefundTotal,
                'commercial_refund_total' => $newCommercialRefundTotal,
                'refunded_at' => now(),
                'payment_status' => $newPaymentStatus,
            ]);

            if ($newPaymentStatus === Order::PAYMENT_STATUS_REFUNDED) {
                $refundedAt = now();

                $orderMeta = $lockedOrder->meta ?? [];
                $orderMetaChanged = false;

                if (data_get($orderMeta, 'payment_exception.code') === 'paid_after_cancellation') {
                    data_set($orderMeta, 'payment_exception.refund_required', false);
                    data_set($orderMeta, 'payment_exception.resolved_at', $refundedAt->toIso8601String());
                    $orderMetaChanged = true;
                }

                if (data_get($orderMeta, 'payment_overcapture.code') === 'payment_overcapture') {
                    data_set($orderMeta, 'payment_overcapture.refund_required', false);
                    data_set($orderMeta, 'payment_overcapture.resolved_at', $refundedAt->toIso8601String());
                    $orderMetaChanged = true;
                }

                if ($orderMetaChanged) {
                    $lockedOrder->update(['meta' => $orderMeta]);
                }

                $lockedOrder->payments()
                    ->where('status', Payment::STATUS_PAID)
                    ->lockForUpdate()
                    ->get()
                    ->each(function (Payment $payment) use ($refundedAt) {
                        $meta = $payment->meta ?? [];
                        $events = $meta['events'] ?? [];
                        $events[] = [
                            'event' => 'order_refund_completed',
                            'message' => __('Payment was marked refunded after the order refund ledger reached the full paid amount.'),
                            'at' => $refundedAt->toDateTimeString(),
                        ];
                        $meta['events'] = array_slice($events, -20);

                        if (data_get($meta, 'payment_exception.code') === 'paid_after_cancellation') {
                            data_set($meta, 'payment_exception.refund_required', false);
                            data_set($meta, 'payment_exception.resolved_at', $refundedAt->toIso8601String());
                        }

                        if (data_get($meta, 'payment_overcapture.code') === 'payment_overcapture') {
                            data_set($meta, 'payment_overcapture.refund_required', false);
                            data_set($meta, 'payment_overcapture.resolved_at', $refundedAt->toIso8601String());
                        }

                        $payment->update([
                            'status' => Payment::STATUS_REFUNDED,
                            'refunded_at' => $refundedAt,
                            'meta' => $meta,
                        ]);
                    });
            }

            $this->paymentService->reconcileProviderReversalEvidence($lockedOrder, $newRefundTotalCents / 100, $processedBy);
            $this->profitService->refreshOrderTotals($lockedOrder);
            $freshOrder = $lockedOrder->fresh(['refunds', 'user']);
            $this->growthAttributionService->refreshOrderAttribution((int) $freshOrder->id);
            $this->analyticsTracker->syncRealizedPurchase($freshOrder);

            $this->notifyAfterCommit($freshOrder, 'notifyRefundRecorded',
                OrderNotificationOccurrence::refund((int) $freshOrder->id, (int) $refund->id, $freshOrder->status));

            return [
                'order' => $freshOrder,
                'refund' => $refund,
                'created' => true,
            ];
        });
    }

    /**
     * Retain the event-time order attributes and loaded customer identity.
     * Do not refresh to a later business state or expose a mutable returned
     * model to the callback. The existing dispatcher owns channel selection.
     */
    private function notifyAfterCommit(Order $order, string $method, ?OrderNotificationOccurrence $occurrence, ?string $message = null): void
    {
        $snapshot = clone $order;
        if ($order->relationLoaded('user') && $order->user !== null) {
            $snapshot->setRelation('user', clone $order->user);
        }
        $locale = app()->getLocale();

        DB::afterCommit(function () use ($snapshot, $method, $message, $locale, $occurrence): void {
            $previousLocale = app()->getLocale();
            try {
                try {
                    if ($previousLocale !== $locale) {
                        app()->setLocale($locale);
                    }
                    $this->orderNotificationService->{$method}($snapshot, $message, $occurrence);
                } finally {
                    if (app()->getLocale() !== $previousLocale) {
                        app()->setLocale($previousLocale);
                    }
                }
            } catch (\Throwable $exception) {
                // The business transaction has committed. Never report a
                // notification failure as a rolled-back commerce operation
                // or retry an uncertain outbound attempt here.
                try {
                    Log::error('Committed order notification failed.', [
                        'order_id' => $snapshot->getKey(),
                        'notification' => $method,
                        'exception_type' => $exception::class,
                    ]);
                } catch (\Throwable) {
                    // A logging outage must not turn a committed action into
                    // a reported business failure either.
                }
            }
        });
    }

    private function refundAmountToCents(int|float|string $amount): int
    {
        try {
            $decimal = BigDecimal::of((string) $amount)
                ->toScale(2, RoundingMode::Unnecessary);
        } catch (\Throwable) {
            throw ValidationException::withMessages([
                'refund' => __('Refund amount must use at most two decimal places.'),
            ]);
        }

        if ($decimal->compareTo('0.01') < 0) {
            throw ValidationException::withMessages([
                'refund' => __('Refund amount must be greater than zero.'),
            ]);
        }

        if ($decimal->compareTo('9999999999.99') > 0) {
            throw ValidationException::withMessages([
                'refund' => __('Refund amount exceeds the supported monetary range.'),
            ]);
        }

        return $decimal->multipliedBy('100')->toInt();
    }

    private function moneyToCents(mixed $amount): int
    {
        return BigDecimal::of((string) $amount)
            ->multipliedBy('100')
            ->toScale(0, RoundingMode::HalfUp)
            ->toInt();
    }

    private function centsToMoney(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $absolute = abs($cents);

        return $sign.intdiv($absolute, 100).'.'.str_pad((string) ($absolute % 100), 2, '0', STR_PAD_LEFT);
    }

}
