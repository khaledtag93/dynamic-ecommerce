<?php

namespace App\Services\Commerce;

use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\OrderPaymentStatusUpdatedNotification;
use App\Services\Payments\PaymobAttemptHistory;
use App\Services\Payments\PaymobGatewayService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PaymentService
{
    public function __construct(
        protected StoreSettingsService $storeSettingsService,
        protected PaymobGatewayService $paymobGatewayService,
        protected StockReservationService $stockReservationService,
        protected AdminActivityLogService $activityLogService,
        protected ProfitService $profitService,
        protected RefundAllocationService $refundAllocationService,
    ) {
    }

    public function paymentOptionsForCheckout(): array
    {
        $settings = $this->storeSettingsService->all();
        $options = [];

        if (($settings['payment_cod_enabled'] ?? '1') === '1') {
            $options[Order::PAYMENT_METHOD_COD] = [
                'label' => __('Cash on Delivery'),
                'description' => __('Pay when the order is delivered to you.'),
                'provider' => null,
            ];
        }

        if (($settings['payment_bank_transfer_enabled'] ?? '1') === '1') {
            $options[Order::PAYMENT_METHOD_BANK_TRANSFER] = [
                'label' => __('Bank Transfer'),
                'description' => __('Place the order now and complete the transfer manually using your bank instructions.'),
                'provider' => null,
            ];
        }

        if (($settings['payment_online_enabled'] ?? '1') === '1' && $this->onlineGatewayConfigured()) {
            $options[Order::PAYMENT_METHOD_ONLINE] = [
                'label' => __('Online Payment'),
                'description' => __('Continue to a secure hosted payment page after placing the order.'),
                'provider' => $this->gatewayProvider(),
            ];
        }

        return $options;
    }

    public function enabledMethods(): array
    {
        return array_keys($this->paymentOptionsForCheckout());
    }

    public function isMethodEnabled(string $method): bool
    {
        return in_array($method, $this->enabledMethods(), true);
    }

    public function gatewayProvider(): string
    {
        $settings = $this->storeSettingsService->all();

        return strtolower((string) ($settings['payment_gateway_provider'] ?? 'paymob'));
    }

    public function initialOrderPaymentStatus(string $method): string
    {
        return match ($method) {
            Order::PAYMENT_METHOD_COD => Order::PAYMENT_STATUS_UNPAID,
            Order::PAYMENT_METHOD_BANK_TRANSFER, Order::PAYMENT_METHOD_ONLINE => Order::PAYMENT_STATUS_PENDING,
            default => Order::PAYMENT_STATUS_PENDING,
        };
    }

    public function createForOrder(Order $order): Payment
    {
        return Payment::create([
            'order_id' => $order->id,
            'method' => $order->payment_method,
            'provider' => $order->payment_method === Order::PAYMENT_METHOD_ONLINE ? ($this->gatewayProvider() ?? 'gateway_placeholder') : null,
            'status' => $this->initialStatus($order->payment_method),
            'transaction_reference' => 'PAY-' . now()->format('YmdHis') . '-' . Str::upper(Str::random(6)),
            'amount' => $order->grand_total,
            'currency' => $order->currency ?? 'EGP',
            'notes' => $order->payment_method === Order::PAYMENT_METHOD_ONLINE
                ? 'Gateway payment record created and ready for hosted checkout.'
                : 'Manual/offline-ready payment record created.',
            'meta' => [
                'foundation_only' => false,
                'gateway_provider' => $this->gatewayProvider(),
                'payment_method_label' => $order->payment_method_label,
                'events' => [[
                    'event' => 'payment_record_created',
                    'message' => __('Payment record was created automatically for this order.'),
                    'at' => now()->toDateTimeString(),
                ]],
            ],
        ]);
    }

    public function updateStatus(Payment $payment, string $status, array $context = []): Payment
    {
        $allowedStatuses = array_keys(Payment::statusOptions());
        abort_unless(in_array($status, $allowedStatuses, true), 422);

        if ($status === Payment::STATUS_REFUNDED) {
            throw ValidationException::withMessages([
                'status' => __('Record refunds from the order refund action so the financial ledger stays consistent.'),
            ]);
        }

        return DB::transaction(function () use ($payment, $status, $context) {
            // Keep financial mutations on one lock order (Order -> Payment).
            // Refund/cancel flows already lock the order first, so callbacks and
            // manual payment changes must do the same to avoid lock inversion.
            $lockedOrder = $this->lockParentOrderForPayment($payment);

            $lockedPayment = Payment::query()
                ->whereKey($payment->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedPayment->status === Payment::STATUS_REFUNDED) {
                throw ValidationException::withMessages([
                    'status' => __('A refunded payment is terminal and cannot be changed manually.'),
                ]);
            }

            if ($lockedOrder && $lockedOrder->status === Order::STATUS_CANCELLED && $lockedPayment->status !== $status) {
                throw ValidationException::withMessages([
                    'status' => __('Cancelled orders cannot have payment status changed manually.'),
                ]);
            }

            if ($lockedPayment->status === Payment::STATUS_PAID && $status !== Payment::STATUS_PAID) {
                throw ValidationException::withMessages([
                    'status' => __('A paid payment cannot be downgraded manually. Use the order refund action when money is returned.'),
                ]);
            }

            if (! $this->manualTransitionAllowed($lockedPayment->status, $status)) {
                throw ValidationException::withMessages([
                    'status' => __('This manual payment status transition is not allowed. Verify the payment evidence and use the appropriate order or gateway flow.'),
                ]);
            }

            if ($lockedPayment->status === $status) {
                return $lockedPayment;
            }

            $bankTransferReference = filled($context['bank_transfer_reference'] ?? null)
                ? trim((string) $context['bank_transfer_reference'])
                : null;

            if (
                $lockedPayment->method === Order::PAYMENT_METHOD_BANK_TRANSFER
                && $status === Payment::STATUS_PAID
                && blank($bankTransferReference)
            ) {
                throw ValidationException::withMessages([
                    'bank_transfer_reference' => __('Bank transfer reference is required before marking this payment as paid.'),
                ]);
            }

            if ($bankTransferReference !== null) {
                $context['bank_transfer_reference'] = $bankTransferReference;
            }

            if ($lockedOrder && $status === Payment::STATUS_PAID) {
                $this->assertCaptureWithinOrderTotal($lockedOrder, $lockedPayment);
            }

            $meta = array_merge($lockedPayment->meta ?? [], Arr::except($context, ['notes', 'provider_status']));
            $meta = $this->pushPaymentEvent($meta, 'manual_status_update', __('Payment status was updated manually from the admin panel.'));

            if ($lockedOrder) {
                $this->applyStockReservationTransition($lockedOrder, $lockedPayment, $status, $meta);
            }

            $updates = [
                'status' => $status,
                'notes' => $context['notes'] ?? $lockedPayment->notes,
                'provider_status' => $context['provider_status'] ?? $lockedPayment->provider_status,
                'meta' => $meta,
            ];

            if ($status === Payment::STATUS_AUTHORIZED) {
                $updates['authorized_at'] = now();
            }

            if ($status === Payment::STATUS_PAID) {
                $updates['paid_at'] = $lockedPayment->paid_at ?? now();
                $updates['failed_at'] = null;
            }

            if ($status === Payment::STATUS_FAILED) {
                $updates['failed_at'] = now();
            }

            if ($status === Payment::STATUS_PENDING) {
                $updates['failed_at'] = null;
            }

            if ($status !== Payment::STATUS_AUTHORIZED) {
                $updates['authorized_at'] = $status === Payment::STATUS_PENDING
                    ? null
                    : $lockedPayment->authorized_at;
            }

            $lockedPayment->update($updates);
            $lockedPayment->refresh();

            $order = $lockedOrder ?? $lockedPayment->order()->first();
            if ($order) {
                $this->syncOrderPaymentStatus($order);
                $this->notifyPaymentStatusChanged($order->fresh(), $lockedPayment);
            }

            return $lockedPayment;
        });
    }

    public function markAsPaid(Payment $payment, array $context = []): Payment
    {
        return $this->transitionGatewayPayment(
            $payment,
            Payment::STATUS_PAID,
            'gateway_paid',
            __('Payment was confirmed by the payment gateway.'),
            $context
        );
    }

    public function markAsFailed(Payment $payment, array $context = []): Payment
    {
        return $this->transitionGatewayPayment(
            $payment,
            Payment::STATUS_FAILED,
            'gateway_failed',
            __('Payment was declined or failed at the payment gateway.'),
            $context
        );
    }

    public function markAsPending(Payment $payment, array $context = []): Payment
    {
        return $this->transitionGatewayPayment(
            $payment,
            Payment::STATUS_PENDING,
            'gateway_pending',
            __('Payment is still pending confirmation from the payment gateway.'),
            $context
        );
    }

    protected function transitionGatewayPayment(Payment $payment, string $status, string $event, string $message, array $context = []): Payment
    {
        if (array_key_exists('paymob_callback_identity', $context)) {
            return PaymobAttemptHistory::serialized(fn () =>
                $this->applyGatewayPaymentTransition($payment, $status, $event, $message, $context));
        }

        return $this->applyGatewayPaymentTransition($payment, $status, $event, $message, $context);
    }

    private function applyGatewayPaymentTransition(Payment $payment, string $status, string $event, string $message, array $context): Payment
    {
        return DB::transaction(function () use ($payment, $status, $event, $message, $context) {
            // Match refund/cancel lock ordering so a gateway callback cannot
            // deadlock against an order mutation that subsequently touches its payment.
            $lockedOrder = $this->lockParentOrderForPayment($payment);

            $lockedPayment = Payment::query()
                ->whereKey($payment->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (array_key_exists('paymob_callback_identity', $context)) {
                if (! $lockedOrder || ! is_array($context['paymob_callback_identity'])) {
                    throw ValidationException::withMessages(['payment' => __('Payment callback identity no longer matches.')]);
                }
                if (! PaymobAttemptHistory::observe(
                    $lockedOrder, $lockedPayment, $context['paymob_callback_identity'], $status, $context
                )) {
                    return $lockedPayment->fresh();
                }
                $lockedPayment->refresh();
            }

            $providerReversalType = ! empty($context['provider_refunded'])
                ? 'refunded'
                : (! empty($context['provider_voided']) ? 'voided' : null);
            $providerRefundedAmountCents = is_numeric($context['provider_refunded_amount_cents'] ?? null)
                ? max(0, (int) $context['provider_refunded_amount_cents'])
                : null;

            if ($providerReversalType !== null) {
                $meta = $lockedPayment->meta ?? [];
                $existingEvidence = data_get($meta, 'provider_reversal_evidence');
                $incomingTransactionId = ! empty($context['transaction_id'])
                    ? (string) $context['transaction_id']
                    : null;
                $sameEvidence = is_array($existingEvidence)
                    && (string) ($existingEvidence['type'] ?? '') === $providerReversalType
                    && (string) ($existingEvidence['transaction_id'] ?? '') === (string) $incomingTransactionId
                    && (int) ($existingEvidence['provider_refunded_amount_cents'] ?? 0) === (int) ($providerRefundedAmountCents ?? 0);

                if (! $sameEvidence) {
                    $evidence = [
                        'type' => $providerReversalType,
                        'transaction_id' => $incomingTransactionId,
                        'provider_status' => $context['provider_status'] ?? $providerReversalType,
                        'response_code' => $context['response_code'] ?? null,
                        'response_message' => $context['response_message'] ?? null,
                        'provider_refunded_amount_cents' => $providerReversalType === 'refunded' ? $providerRefundedAmountCents : null,
                        'observed_at' => now()->toIso8601String(),
                        'canonical_refund_recorded' => false,
                    ];

                    $meta['provider_reversal_evidence'] = $evidence;
                    $meta = $this->pushPaymentEvent(
                        $meta,
                        'provider_reversal_observed',
                        __('Payment provider reported a refund or void. Review this evidence separately from the canonical order refund ledger.')
                    );
                    $lockedPayment->update(['meta' => $meta]);

                    if ($lockedOrder) {
                        $orderMeta = $lockedOrder->meta ?? [];
                        $orderMeta['provider_reversal_evidence'] = $evidence;
                        $lockedOrder->update(['meta' => $orderMeta]);

                        $this->activityLogService->log(
                            'commerce',
                            'provider_payment_reversal_observed',
                            __('Payment provider reported a refund or void that requires reconciliation review.'),
                            null,
                            $lockedOrder,
                            $evidence
                        );
                    }
                }
            }

            // Paid/refunded are terminal. Replayed callbacks and stale gateway
            // downgrades must not mutate financial state or duplicate timeline events.
            if (in_array($lockedPayment->status, [Payment::STATUS_PAID, Payment::STATUS_REFUNDED], true)) {
                return $lockedPayment->fresh();
            }

            $incomingTransactionId = ! empty($context['transaction_id'])
                ? (string) $context['transaction_id']
                : null;

            $lastGatewayTransition = data_get($lockedPayment->meta, 'last_gateway_transition');

            if (
                $lockedPayment->status === $status
                && $lastGatewayTransition
                && (string) data_get($lastGatewayTransition, 'status') === $status
                && (string) data_get($lastGatewayTransition, 'transaction_id') === (string) $incomingTransactionId
            ) {
                return $lockedPayment;
            }

            $meta = array_merge($lockedPayment->meta ?? [], Arr::except($context, ['notes', 'provider_status', 'transaction_id', 'paymob_callback_identity', 'paymob_order_id']));
            $meta = $this->pushPaymentEvent($meta, $event, $message);

            if (array_key_exists('raw', $context)) {
                $meta['gateway_callback_payload'] = $context['raw'];
            }

            if (array_key_exists('hmac_valid', $context)) {
                $meta['paymob_hmac_valid'] = $context['hmac_valid'];
            }

            if (! array_key_exists('paymob_callback_identity', $context) && ! empty($context['paymob_order_id'])) {
                $meta['paymob_order_id'] = (string) $context['paymob_order_id'];
            }

            if (! empty($context['response_code'])) {
                $meta['gateway_response_code'] = (string) $context['response_code'];
            }

            if (! empty($context['response_message'])) {
                $meta['gateway_response_message'] = (string) $context['response_message'];
            }

            $meta['last_gateway_transition'] = [
                'status' => $status,
                'transaction_id' => $incomingTransactionId,
                'provider_status' => $context['provider_status'] ?? null,
                'at' => now()->toDateTimeString(),
            ];

            if ($lockedOrder && $status === Payment::STATUS_PAID) {
                $projectedPaidTotalCents = $this->projectedPaidTotalCents($lockedOrder, $lockedPayment);
                $orderTotalCents = $this->moneyToCents($lockedOrder->grand_total);

                if ($projectedPaidTotalCents > $orderTotalCents) {
                    $exception = [
                        'code' => 'payment_overcapture',
                        'payment_id' => $lockedPayment->id,
                        'transaction_id' => $incomingTransactionId,
                        'projected_paid_total' => $projectedPaidTotalCents / 100,
                        'order_total' => $orderTotalCents / 100,
                        'at' => now()->toIso8601String(),
                        'refund_required' => true,
                    ];

                    $meta['payment_overcapture'] = $exception;
                    $orderMeta = $lockedOrder->meta ?? [];
                    $orderMeta['payment_overcapture'] = $exception;
                    $lockedOrder->update(['meta' => $orderMeta]);

                    $this->activityLogService->log(
                        'commerce',
                        'payment_overcapture_detected',
                        __('Captured payments exceeded the order total. Refund review is required before fulfillment.'),
                        null,
                        $lockedOrder,
                        $exception
                    );
                }
            }

            if ($lockedOrder && $lockedOrder->status === Order::STATUS_CANCELLED) {
                if ($status !== Payment::STATUS_PAID) {
                    return $lockedPayment;
                }

                $exception = [
                    'code' => 'paid_after_cancellation',
                    'payment_id' => $lockedPayment->id,
                    'transaction_id' => $incomingTransactionId,
                    'at' => now()->toIso8601String(),
                    'refund_required' => true,
                ];

                $meta['payment_exception'] = $exception;

                $orderMeta = $lockedOrder->meta ?? [];
                $orderMeta['payment_exception'] = $exception;
                $lockedOrder->update(['meta' => $orderMeta]);

                $this->activityLogService->log(
                    'commerce',
                    'paid_cancelled_order_refund_required',
                    __('Payment was confirmed after the order was cancelled. Refund review is required.'),
                    null,
                    $lockedOrder,
                    [
                        'payment_id' => $lockedPayment->id,
                        'transaction_id' => $incomingTransactionId,
                    ]
                );
            } elseif ($lockedOrder) {
                $this->applyStockReservationTransition($lockedOrder, $lockedPayment, $status, $meta);
            }

            $updates = [
                'status' => $status,
                'provider_status' => $context['provider_status'] ?? $lockedPayment->provider_status,
                'notes' => $context['notes'] ?? $lockedPayment->notes,
                'meta' => $meta,
            ];

            if (! empty($context['transaction_id'])) {
                $updates['transaction_reference'] = (string) $context['transaction_id'];
            }

            if ($status === Payment::STATUS_PAID) {
                $updates['paid_at'] = $lockedPayment->paid_at ?? now();
                $updates['failed_at'] = null;
            }

            if ($status === Payment::STATUS_FAILED) {
                $updates['failed_at'] = $lockedPayment->failed_at ?? now();
            }

            if ($status === Payment::STATUS_PENDING) {
                $updates['failed_at'] = null;
            }

            $lockedPayment->update($updates);
            $lockedPayment->refresh();

            $order = $lockedOrder ?? $lockedPayment->order()->first();
            if ($order) {
                $this->syncOrderPaymentStatus($order);
                $this->notifyPaymentStatusChanged($order->fresh(), $lockedPayment);
            }

            return $lockedPayment;
        });
    }

    public const ONLINE_CHECKOUT_INITIATION_CLAIM_SECONDS = 120;

    public function claimOnlineCheckoutInitiation(Payment $payment): ?string
    {
        return DB::transaction(function () use ($payment) {
            $lockedPayment = Payment::query()
                ->whereKey($payment->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (in_array($lockedPayment->status, [Payment::STATUS_PAID, Payment::STATUS_REFUNDED], true)) {
                return null;
            }

            $meta = $lockedPayment->meta ?? [];
            $claim = data_get($meta, 'online_checkout_initiation_claim');
            $expiresAt = is_array($claim) ? ($claim['expires_at'] ?? null) : null;

            if ($expiresAt) {
                try {
                    if (now()->lt(\Illuminate\Support\Carbon::parse($expiresAt))) {
                        return null;
                    }
                } catch (\Throwable) {
                    // Invalid stale metadata should never block a fresh checkout attempt.
                }
            }

            $claimedAt = now();
            $token = (string) Str::uuid();

            data_set($meta, 'online_checkout_initiation_claim', [
                'token' => $token,
                'claimed_at' => $claimedAt->toIso8601String(),
                'expires_at' => $claimedAt->copy()
                    ->addSeconds(self::ONLINE_CHECKOUT_INITIATION_CLAIM_SECONDS)
                    ->toIso8601String(),
            ]);

            $lockedPayment->update(['meta' => $meta]);

            return $token;
        });
    }

    public function releaseOnlineCheckoutInitiation(Payment $payment, string $token): void
    {
        DB::transaction(function () use ($payment, $token) {
            $lockedPayment = Payment::query()
                ->whereKey($payment->id)
                ->lockForUpdate()
                ->firstOrFail();

            $meta = $lockedPayment->meta ?? [];

            if ((string) data_get($meta, 'online_checkout_initiation_claim.token') !== $token) {
                return;
            }

            Arr::forget($meta, 'online_checkout_initiation_claim');
            $lockedPayment->update(['meta' => $meta]);
        });
    }

    public function prepareOnlineRetry(Order $order, Payment $payment): Payment
    {
        return DB::transaction(function () use ($order, $payment) {
            $lockedOrder = Order::query()
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedOrder->payment_method !== Order::PAYMENT_METHOD_ONLINE) {
                return Payment::query()->whereKey($payment->id)->firstOrFail();
            }

            if ($lockedOrder->status === Order::STATUS_CANCELLED) {
                throw ValidationException::withMessages([
                    'payment' => __('Cancelled orders cannot restart online payment.'),
                ]);
            }

            $lockedPayment = Payment::query()
                ->whereKey($payment->id)
                ->where('order_id', $lockedOrder->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (in_array($lockedPayment->status, [Payment::STATUS_PAID, Payment::STATUS_REFUNDED], true)) {
                return $lockedPayment;
            }

            if ($lockedPayment->provider === 'paymob') {
                $flow = $this->paymobGatewayService->checkoutMode();
                PaymobAttemptHistory::assertRetryAllowed(
                    $lockedPayment, $flow, PaymobAttemptHistory::canReuse($lockedPayment, $flow)
                );
            }

            $wasRetry = $lockedPayment->status === Payment::STATUS_FAILED
                || ! empty(data_get($lockedOrder->meta, 'stock_reservation_expired_at'))
                || (string) data_get($lockedPayment->meta, 'last_gateway_transition.status') === Payment::STATUS_FAILED;

            $this->stockReservationService->ensureReservedForOrder($lockedOrder, true);
            $this->profitService->refreshOrderTotals($lockedOrder);

            $meta = $lockedPayment->meta ?? [];
            $meta = $this->pushPaymentEvent(
                $meta,
                $wasRetry ? 'payment_retry_started' : 'payment_session_started',
                $wasRetry
                    ? __('Online payment retry started after stock availability was confirmed.')
                    : __('Online payment session started after stock availability was confirmed.')
            );
            unset($meta['stock_reservation_exception']);

            $lockedPayment->update([
                'status' => Payment::STATUS_PENDING,
                'provider_status' => 'retry_started',
                'failed_at' => null,
                'meta' => $meta,
            ]);

            $orderMeta = $lockedOrder->meta ?? [];
            unset($orderMeta['stock_reservation_exception'], $orderMeta['stock_reservation_expired_at']);

            $lockedOrder->update([
                'payment_status' => Order::PAYMENT_STATUS_PENDING,
                'meta' => $orderMeta,
            ]);

            return $lockedPayment->fresh();
        });
    }

    public function expireStockReservation(Order $order): bool
    {
        $result = DB::transaction(function () use ($order) {
            $lockedOrder = Order::query()
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedOrder->payment_method !== Order::PAYMENT_METHOD_ONLINE) {
                return ['expired' => false, 'payment' => null, 'order' => $lockedOrder];
            }

            $payment = $lockedOrder->payments()
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if ($payment && in_array($payment->status, [Payment::STATUS_PAID, Payment::STATUS_REFUNDED], true)) {
                $this->stockReservationService->commitForOrder($lockedOrder);

                return ['expired' => false, 'payment' => $payment, 'order' => $lockedOrder];
            }

            if ($lockedOrder->status === Order::STATUS_CANCELLED) {
                $this->stockReservationService->releaseForOrder($lockedOrder, 'order_cancelled');

                return ['expired' => false, 'payment' => $payment, 'order' => $lockedOrder];
            }

            $released = $this->stockReservationService->releaseForOrder(
                $lockedOrder,
                'online_payment_reservation_expired',
                true
            );

            if ($released < 1) {
                return ['expired' => false, 'payment' => $payment, 'order' => $lockedOrder];
            }

            if ($payment && in_array($payment->status, [Payment::STATUS_PENDING, Payment::STATUS_AUTHORIZED], true)) {
                $meta = $payment->meta ?? [];
                $meta = $this->pushPaymentEvent(
                    $meta,
                    'stock_reservation_expired',
                    __('Online payment stock reservation expired and inventory was released.')
                );

                $payment->update([
                    'status' => Payment::STATUS_FAILED,
                    'provider_status' => 'reservation_expired',
                    'failed_at' => now(),
                    'meta' => $meta,
                ]);
            }

            $orderMeta = $lockedOrder->meta ?? [];
            $orderMeta['stock_reservation_expired_at'] = now()->toDateTimeString();

            $lockedOrder->update([
                'payment_status' => Order::PAYMENT_STATUS_FAILED,
                'meta' => $orderMeta,
            ]);

            $this->activityLogService->log(
                'commerce',
                'stock_reservation_expired',
                __('Online payment stock reservation expired and inventory was released.'),
                null,
                $lockedOrder,
                ['released_reservations' => $released]
            );

            return [
                'expired' => true,
                'payment' => $payment?->fresh(),
                'order' => $lockedOrder->fresh(),
            ];
        });

        if ($result['expired'] && $result['payment']) {
            $this->notifyPaymentStatusChanged($result['order'], $result['payment']);
        }

        return (bool) $result['expired'];
    }

    protected function applyStockReservationTransition(
        Order $order,
        Payment $payment,
        string $status,
        array &$paymentMeta,
    ): void {
        if ($order->payment_method !== Order::PAYMENT_METHOD_ONLINE) {
            return;
        }

        if ($status === Payment::STATUS_FAILED) {
            $this->stockReservationService->releaseForOrder(
                $order,
                'online_payment_failed'
            );

            return;
        }

        if (in_array($status, [Payment::STATUS_PENDING, Payment::STATUS_AUTHORIZED], true)) {
            $this->stockReservationService->ensureReservedForOrder($order, true);
            $this->profitService->refreshOrderTotals($order);
            $this->clearStockReservationException($order, $paymentMeta);

            return;
        }

        if ($status !== Payment::STATUS_PAID) {
            return;
        }

        try {
            $this->stockReservationService->ensureReservedForOrder($order, false);
            $this->stockReservationService->commitForOrder($order);
            $this->profitService->refreshOrderTotals($order);
            $this->clearStockReservationException($order, $paymentMeta);
        } catch (ValidationException $exception) {
            $errors = $exception->errors();

            $paymentMeta['stock_reservation_exception'] = [
                'code' => 'paid_without_fulfillable_reservation',
                'at' => now()->toDateTimeString(),
                'errors' => $errors,
            ];

            $orderMeta = $order->meta ?? [];
            $orderMeta['stock_reservation_exception'] = [
                'code' => 'paid_without_fulfillable_reservation',
                'payment_id' => $payment->id,
                'at' => now()->toDateTimeString(),
                'errors' => $errors,
            ];
            $order->update(['meta' => $orderMeta]);

            $this->activityLogService->log(
                'commerce',
                'paid_order_stock_reservation_exception',
                __('Payment was confirmed after stock reservation had been released, but the order could not be fully re-reserved.'),
                null,
                $order,
                [
                    'payment_id' => $payment->id,
                    'errors' => $errors,
                ]
            );
        }
    }

    protected function clearStockReservationException(Order $order, array &$paymentMeta): void
    {
        unset($paymentMeta['stock_reservation_exception']);

        $orderMeta = $order->meta ?? [];
        if (array_key_exists('stock_reservation_exception', $orderMeta)) {
            unset($orderMeta['stock_reservation_exception']);
            $order->update(['meta' => $orderMeta]);
        }
    }

    public function reconcileProviderReversalEvidence(Order $order, int|float|string $canonicalRefundTotal, ?int $actorId = null): void
    {
        // A targeted excess refund cannot reconcile unrelated provider
        // reversal evidence merely by increasing an aggregate refund total.
        $targetedExcessCents = (int) $order->refunds()
            ->whereNotNull('allocation->paymob_reconciliation->refund_transaction_id')
            ->get(['amount'])
            ->sum(fn ($refund) => $this->moneyToCents($refund->amount));
        $canonicalRefundCents = max(0, $this->moneyToCents($canonicalRefundTotal) - $targetedExcessCents);
        if ($canonicalRefundCents < 1) {
            return;
        }

        $resolvedAt = now();
        $resolvedAny = false;
        $freshOrder = Order::query()->findOrFail($order->id);
        $orderMeta = $freshOrder->meta ?? [];
        $orderEvidence = data_get($orderMeta, 'provider_reversal_evidence');

        if (is_array($orderEvidence) && $this->providerRefundEvidenceSatisfied($orderEvidence, $canonicalRefundCents)) {
            $orderEvidence['canonical_refund_recorded'] = true;
            $orderEvidence['canonical_refund_total_cents'] = $canonicalRefundCents;
            $orderEvidence['reconciled_at'] = $resolvedAt->toIso8601String();
            $orderMeta['provider_reversal_evidence'] = $orderEvidence;
            $freshOrder->update(['meta' => $orderMeta]);
            $resolvedAny = true;
        }

        Payment::query()
            ->where('order_id', $order->id)
            ->lockForUpdate()
            ->get()
            ->each(function (Payment $payment) use ($canonicalRefundCents, $resolvedAt, &$resolvedAny) {
                $meta = $payment->meta ?? [];
                $evidence = data_get($meta, 'provider_reversal_evidence');

                if (! is_array($evidence) || ! $this->providerRefundEvidenceSatisfied($evidence, $canonicalRefundCents)) {
                    return;
                }

                $evidence['canonical_refund_recorded'] = true;
                $evidence['canonical_refund_total_cents'] = $canonicalRefundCents;
                $evidence['reconciled_at'] = $resolvedAt->toIso8601String();
                $meta['provider_reversal_evidence'] = $evidence;
                $meta = $this->pushPaymentEvent(
                    $meta,
                    'provider_reversal_reconciled',
                    __('Provider refund evidence was reconciled to the canonical order refund ledger.')
                );
                $payment->update(['meta' => $meta]);
                $resolvedAny = true;
            });

        if ($resolvedAny) {
            $this->activityLogService->log(
                'commerce',
                'provider_payment_reversal_reconciled',
                __('Provider refund evidence was reconciled to the canonical order refund ledger.'),
                $actorId,
                $freshOrder,
                ['canonical_refund_total_cents' => $canonicalRefundCents]
            );
        }
    }

    protected function providerRefundEvidenceSatisfied(array $evidence, int $canonicalRefundCents): bool
    {
        $providerRefundedAmountCents = $evidence['provider_refunded_amount_cents'] ?? null;

        return ($evidence['type'] ?? null) === 'refunded'
            && ! (bool) ($evidence['canonical_refund_recorded'] ?? false)
            && is_numeric($providerRefundedAmountCents)
            && (int) $providerRefundedAmountCents > 0
            && $canonicalRefundCents >= (int) $providerRefundedAmountCents;
    }

    public function inspectOrderPaymentSync(Order $order): array
    {
        // Refund records are the authoritative refund ledger. The denormalized
        // order snapshot must always be derived from this ledger.
        $refundTotalCents = (int) $order->refunds()
            ->get(['amount'])
            ->sum(fn ($refund) => $this->moneyToCents($refund->amount));

        if ($refundTotalCents > 0) {
            $order->unsetRelation('refunds');
            $commercialRefundTotalCents = $this->refundAllocationService->commercialRefundTotalCents($order);
            $capturedTotalCents = (int) $order->payments()
                ->whereIn('status', [Payment::STATUS_PAID, Payment::STATUS_REFUNDED])
                ->get(['amount'])
                ->sum(fn (Payment $payment) => $this->moneyToCents($payment->amount));

            return [
                'refund_total' => $this->centsToMoney($refundTotalCents),
                'commercial_refund_total' => $this->centsToMoney($commercialRefundTotalCents),
                'payment_status' => $capturedTotalCents > 0 && $refundTotalCents >= $capturedTotalCents
                    ? Order::PAYMENT_STATUS_REFUNDED
                    : Order::PAYMENT_STATUS_PARTIALLY_REFUNDED,
            ];
        }

        $payments = $order->payments()->get();

        if ($payments->isEmpty()) {
            return [
                'refund_total' => '0.00',
                'commercial_refund_total' => '0.00',
                'payment_status' => (string) $order->payment_status,
            ];
        }

        $paidTotalCents = (int) $payments
            ->where('status', Payment::STATUS_PAID)
            ->sum(fn (Payment $payment) => $this->moneyToCents($payment->amount));
        $orderTotalCents = $this->moneyToCents($order->grand_total);

        $status = match (true) {
            $paidTotalCents >= $orderTotalCents && $orderTotalCents > 0 => Order::PAYMENT_STATUS_PAID,
            $paidTotalCents > 0 => Order::PAYMENT_STATUS_PENDING,
            $payments->contains(fn (Payment $payment) => $payment->status === Payment::STATUS_REFUNDED) => Order::PAYMENT_STATUS_REFUNDED,
            $payments->contains(fn (Payment $payment) => in_array($payment->status, [Payment::STATUS_PENDING, Payment::STATUS_AUTHORIZED], true)
                && ($order->payment_method !== Order::PAYMENT_METHOD_COD || $payment->method !== Order::PAYMENT_METHOD_COD)) => Order::PAYMENT_STATUS_PENDING,
            $order->payment_method === Order::PAYMENT_METHOD_COD
                && $payments->contains(fn (Payment $payment) => $payment->method === Order::PAYMENT_METHOD_COD
                    && in_array($payment->status, [Payment::STATUS_PENDING, Payment::STATUS_AUTHORIZED], true)) => Order::PAYMENT_STATUS_UNPAID,
            $payments->contains(fn (Payment $payment) => $payment->status === Payment::STATUS_FAILED
                && ($order->payment_method !== Order::PAYMENT_METHOD_COD || ! $payment->isCodCancellationClosure())) => Order::PAYMENT_STATUS_FAILED,
            default => Order::PAYMENT_STATUS_UNPAID,
        };

        return [
            'refund_total' => '0.00',
            'commercial_refund_total' => '0.00',
            'payment_status' => $status,
        ];
    }

    public function syncOrderPaymentStatus(Order $order): void
    {
        DB::transaction(function () use ($order) {
            $lockedOrder = Order::query()
                ->whereKey($order->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $snapshot = $this->inspectOrderPaymentSync($lockedOrder);
            $lockedOrder->update($snapshot);
            $this->reconcileProviderReversalEvidence($lockedOrder, $snapshot['refund_total'] ?? '0.00');
        });
    }

    public function onlineGatewayUrlForOrder(Order $order, Payment $payment): string
    {
        $provider = $this->gatewayProvider();

        if ($provider === 'paymob') {
            return $this->paymobGatewayService->checkoutUrl($order->loadMissing('items'), $payment);
        }

        throw new \RuntimeException(__('The selected online gateway is not configured yet.'));
    }

    public function onlineGatewayConfigured(): bool
    {
        return match ($this->gatewayProvider()) {
            'paymob' => $this->paymobGatewayService->isConfigured(),
            default => false,
        };
    }

    public function checkoutInstructionsFor(Order $order): ?string
    {
        // Show recorded order/payment state, not an invitation to pay again.
        if ($order->status === Order::STATUS_CANCELLED) {
            return __('This order is cancelled. Contact support if you need clarification about any payment or refund.');
        }
        if (in_array($order->payment_status, [Order::PAYMENT_STATUS_PARTIALLY_REFUNDED, Order::PAYMENT_STATUS_REFUNDED], true)) {
            return __('A refund status is recorded for this order. Contact support for any questions about settlement.');
        }
        if ($order->payment_status === Order::PAYMENT_STATUS_PAID) {
            return match ($order->payment_method) {
                Order::PAYMENT_METHOD_POS_CASH => __('Paid in cash at the store counter.'),
                Order::PAYMENT_METHOD_POS_CARD => __('Paid by card terminal at the store counter.'),
                default => __('Payment is recorded as paid. No further payment is requested.'),
            };
        }
        $settings = $this->storeSettingsService->all();

        if ($order->payment_method === Order::PAYMENT_METHOD_BANK_TRANSFER) {
            return app()->getLocale() === 'ar'
                ? ($settings['bank_transfer_instructions_ar'] ?? __('Please transfer the amount using your bank details and keep the transfer reference for support.'))
                : ($settings['bank_transfer_instructions_en'] ?? __('Please transfer the amount using your bank details and keep the transfer reference for support.'));
        }

        if ($order->payment_method === Order::PAYMENT_METHOD_ONLINE) {
            return $this->onlineGatewayConfigured()
                ? __('Your online payment is ready. Tap the payment button to continue to the secure gateway. If you return before finishing, you can safely retry from your order details.')
                : __('Online payment is currently unavailable. Contact support with your order number.');
        }

        return match ($order->payment_method) {
            Order::PAYMENT_METHOD_POS_CASH, Order::PAYMENT_METHOD_POS_CARD => __('Contact support for payment instructions.'),
            Order::PAYMENT_METHOD_COD => ($order->delivery_method === Order::DELIVERY_METHOD_PICKUP || data_get($order->shipping_snapshot, 'pickup') === true)
                ? __('Pay at the store when collecting your order.')
                : __('You can pay the courier when the shipment reaches you.'),
            default => __('Contact support for payment instructions.'),
        };
    }

    public function notifyPaymentStatusChanged(Order $order, Payment $payment): void
    {
        if ($order->user && ! $this->hasRecentPaymentStatusNotification($order->user, $payment)) {
            $order->user->notify(new OrderPaymentStatusUpdatedNotification($order, $payment));
        }

        User::query()
            ->where('role_as', 1)
            ->whereKeyNot(optional($order->user)->id)
            ->get()
            ->each(function (User $admin) use ($order, $payment) {
                if (! $this->hasRecentPaymentStatusNotification($admin, $payment)) {
                    $admin->notify(new OrderPaymentStatusUpdatedNotification($order, $payment));
                }
            });
    }

    protected function hasRecentPaymentStatusNotification(User $user, Payment $payment): bool
    {
        return $user->notifications()
            ->where('type', OrderPaymentStatusUpdatedNotification::class)
            ->latest()
            ->take(10)
            ->get()
            ->contains(function ($notification) use ($payment) {
                return (int) data_get($notification->data, 'payment_id') === (int) $payment->id
                    && (string) data_get($notification->data, 'payment_status') === (string) $payment->status;
            });
    }

    protected function lockParentOrderForPayment(Payment $payment): ?Order
    {
        $orderId = Payment::query()
            ->whereKey($payment->getKey())
            ->value('order_id');

        if (! $orderId) {
            return null;
        }

        return Order::query()
            ->whereKey($orderId)
            ->lockForUpdate()
            ->first();
    }

    protected function projectedPaidTotalCents(Order $order, Payment $payment): int
    {
        $otherPaidTotalCents = (int) $order->payments()
            ->where('id', '!=', $payment->id)
            ->where('status', Payment::STATUS_PAID)
            ->lockForUpdate()
            ->get(['id', 'amount'])
            ->sum(fn (Payment $paidPayment) => $this->moneyToCents($paidPayment->amount));

        return $otherPaidTotalCents + $this->moneyToCents($payment->amount);
    }

    protected function assertCaptureWithinOrderTotal(Order $order, Payment $payment): void
    {
        $projectedPaidTotalCents = $this->projectedPaidTotalCents($order, $payment);
        $orderTotalCents = $this->moneyToCents($order->grand_total);

        if ($projectedPaidTotalCents > $orderTotalCents) {
            throw ValidationException::withMessages([
                'status' => __('Captured payments cannot exceed the order total. Review existing paid payments before recording another capture.'),
            ]);
        }
    }

    public function allowedManualStatuses(Payment $payment): array
    {
        return array_values(array_filter(
            array_keys(Payment::statusOptions()),
            fn (string $status) => $status !== Payment::STATUS_REFUNDED
                && $this->manualTransitionAllowed($payment->status, $status)
        ));
    }

    protected function manualTransitionAllowed(string $from, string $to): bool
    {
        if ($from === $to) {
            return true;
        }

        return match ($from) {
            Payment::STATUS_PENDING => in_array($to, [Payment::STATUS_AUTHORIZED, Payment::STATUS_PAID, Payment::STATUS_FAILED], true),
            Payment::STATUS_AUTHORIZED => in_array($to, [Payment::STATUS_PAID, Payment::STATUS_FAILED], true),
            Payment::STATUS_FAILED => in_array($to, [Payment::STATUS_PENDING, Payment::STATUS_PAID], true),
            Payment::STATUS_PAID, Payment::STATUS_REFUNDED => false,
            default => false,
        };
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

    protected function pushPaymentEvent(array $meta, string $event, string $message): array
    {
        $events = $meta['events'] ?? [];
        $events[] = [
            'event' => $event,
            'message' => $message,
            'at' => now()->toDateTimeString(),
        ];

        $meta['events'] = array_slice($events, -20);

        return $meta;
    }

    protected function initialStatus(string $method): string
    {
        return match ($method) {
            Order::PAYMENT_METHOD_COD => Payment::STATUS_PENDING,
            Order::PAYMENT_METHOD_BANK_TRANSFER, Order::PAYMENT_METHOD_ONLINE => Payment::STATUS_PENDING,
            default => Payment::STATUS_PENDING,
        };
    }
}