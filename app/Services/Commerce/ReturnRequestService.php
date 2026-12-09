<?php

namespace App\Services\Commerce;

use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PosReturnItem;
use App\Models\ReturnRequest;
use App\Models\ReturnRequestItem;
use App\Models\User;
use App\Services\Growth\GrowthAttributionService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ReturnRequestService
{
    public function __construct(
        protected InventoryService $inventoryService,
        protected OrderActionService $orderActionService,
        protected AdminActivityLogService $activityLogService,
        protected ProfitService $profitService,
        protected GrowthAttributionService $growthAttributionService,
        protected OrderRevenueAllocationService $orderRevenueAllocationService,
    ) {
    }

    public function canCustomerRequest(Order $order, User $user): bool
    {
        if ((int) $order->user_id !== (int) $user->id) {
            return false;
        }

        if ($order->status === Order::STATUS_CANCELLED) {
            return false;
        }

        if (! in_array($order->payment_status, [
            Order::PAYMENT_STATUS_PAID,
            Order::PAYMENT_STATUS_PARTIALLY_REFUNDED,
            Order::PAYMENT_STATUS_REFUNDED,
        ], true)) {
            return false;
        }

        return $order->status === Order::STATUS_COMPLETED
            || $order->delivery_status === Order::DELIVERY_STATUS_DELIVERED;
    }

    public function remainingReturnableQuantity(OrderItem $item): int
    {
        $rmaReserved = (int) ($this->rmaReservedQuantities([$item->id])[$item->id] ?? 0);
        $posReturned = (int) PosReturnItem::query()
            ->where('order_item_id', $item->id)
            ->sum('quantity');

        return max(0, (int) $item->quantity - $rmaReserved - $posReturned);
    }

    /**
     * @param  array<int,int>  $orderItemIds
     * @return array<int,int>
     */
    public function rmaReservedQuantities(array $orderItemIds): array
    {
        $ids = collect($orderItemIds)
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->values();

        if ($ids->isEmpty()) {
            return [];
        }

        return ReturnRequestItem::query()
            ->whereIn('order_item_id', $ids->all())
            ->with('returnRequest:id,status')
            ->get()
            ->groupBy('order_item_id')
            ->map(fn ($items) => (int) $items->sum(function (ReturnRequestItem $returnItem) {
                $status = $returnItem->returnRequest?->status;

                return match ($status) {
                    ReturnRequest::STATUS_REQUESTED => (int) $returnItem->requested_quantity,
                    ReturnRequest::STATUS_APPROVED,
                    ReturnRequest::STATUS_RECEIVED,
                    ReturnRequest::STATUS_COMPLETED => (int) ($returnItem->approved_quantity ?? $returnItem->requested_quantity),
                    default => 0,
                };
            }))
            ->mapWithKeys(fn ($quantity, $orderItemId) => [(int) $orderItemId => (int) $quantity])
            ->all();
    }

    public function createForCustomer(Order $order, User $user, array $items, ?string $notes = null): ReturnRequest
    {
        return DB::transaction(function () use ($order, $user, $items, $notes) {
            $lockedOrder = Order::query()
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $this->canCustomerRequest($lockedOrder, $user)) {
                throw ValidationException::withMessages([
                    'return' => __('This order is not currently eligible for a return request.'),
                ]);
            }

            $selected = collect($items)
                ->filter(fn ($row) => (int) ($row['quantity'] ?? 0) > 0)
                ->values();

            if ($selected->isEmpty()) {
                throw ValidationException::withMessages([
                    'items' => __('Select at least one item and quantity to return.'),
                ]);
            }

            $orderItems = $lockedOrder->items()
                ->whereIn('id', $selected->pluck('order_item_id')->map(fn ($id) => (int) $id)->all())
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($orderItems->count() !== $selected->count()) {
                throw ValidationException::withMessages([
                    'items' => __('One or more selected items do not belong to this order.'),
                ]);
            }

            $returnRequest = ReturnRequest::query()->create([
                'reference' => $this->nextReference(),
                'order_id' => $lockedOrder->id,
                'user_id' => $user->id,
                'status' => ReturnRequest::STATUS_REQUESTED,
                'customer_notes' => $this->nullableTrim($notes),
                'requested_at' => now(),
            ]);

            foreach ($selected as $row) {
                $orderItem = $orderItems[(int) $row['order_item_id']];
                $quantity = (int) $row['quantity'];
                $remaining = $this->remainingReturnableQuantity($orderItem);

                if ($quantity < 1 || $quantity > $remaining) {
                    throw ValidationException::withMessages([
                        'items' => __('Requested return quantity exceeds the remaining returnable quantity for :product.', [
                            'product' => $orderItem->product_name,
                        ]),
                    ]);
                }

                $reasonCode = (string) ($row['reason_code'] ?? '');
                if (! array_key_exists($reasonCode, ReturnRequestItem::reasonOptions())) {
                    throw ValidationException::withMessages([
                        'items' => __('Choose a valid return reason for every selected item.'),
                    ]);
                }

                $resolution = (string) ($row['requested_resolution'] ?? ReturnRequestItem::RESOLUTION_REFUND);
                if (! array_key_exists($resolution, ReturnRequestItem::resolutionOptions())) {
                    throw ValidationException::withMessages([
                        'items' => __('Choose a valid requested resolution for every selected item.'),
                    ]);
                }

                if ($resolution === ReturnRequestItem::RESOLUTION_EXCHANGE
                    && ! $this->hasExchangeValueCapacity($lockedOrder, $orderItem, $quantity)) {
                    throw ValidationException::withMessages([
                        'items' => __('Exchange quantity exceeds the uncompensated merchandise value remaining for :product.', [
                            'product' => $orderItem->product_name,
                        ]),
                    ]);
                }

                ReturnRequestItem::query()->create([
                    'return_request_id' => $returnRequest->id,
                    'order_id' => $lockedOrder->id,
                    'order_item_id' => $orderItem->id,
                    'requested_quantity' => $quantity,
                    'approved_quantity' => null,
                    'received_quantity' => 0,
                    'restock_quantity' => 0,
                    'reason_code' => $reasonCode,
                    'reason_details' => $this->nullableTrim($row['reason_details'] ?? null),
                    'requested_resolution' => $resolution,
                ]);
            }

            $this->activityLogService->log(
                'returns',
                'return_requested',
                __('Return request :reference was created.', ['reference' => $returnRequest->reference]),
                null,
                $returnRequest,
                [
                    'order_id' => $lockedOrder->id,
                    'user_id' => $user->id,
                ]
            );

            return $returnRequest->fresh(['items.orderItem', 'order']);
        });
    }

    public function approve(ReturnRequest $returnRequest, array $approvedQuantities, ?string $notes, User $actor): ReturnRequest
    {
        return DB::transaction(function () use ($returnRequest, $approvedQuantities, $notes, $actor) {
            $locked = $this->lockRequest($returnRequest);

            if (! $locked->canTransitionTo(ReturnRequest::STATUS_APPROVED)) {
                throw ValidationException::withMessages([
                    'status' => __('Only requested returns can be approved.'),
                ]);
            }

            $items = $locked->items()->orderBy('id')->lockForUpdate()->get();
            $approvedCount = 0;

            foreach ($items as $item) {
                $approved = max(0, (int) ($approvedQuantities[$item->id] ?? 0));

                if ($approved > (int) $item->requested_quantity) {
                    throw ValidationException::withMessages([
                        'items' => __('Approved quantity cannot exceed requested quantity.'),
                    ]);
                }

                $item->update(['approved_quantity' => $approved]);
                $approvedCount += $approved;
            }

            if ($approvedCount < 1) {
                throw ValidationException::withMessages([
                    'items' => __('Approve at least one unit, or reject the return request instead.'),
                ]);
            }

            $locked->update([
                'status' => ReturnRequest::STATUS_APPROVED,
                'review_notes' => $this->nullableTrim($notes),
                'reviewed_by_user_id' => $actor->id,
                'reviewed_at' => now(),
            ]);

            $this->activityLogService->log(
                'returns',
                'return_approved',
                __('Return request :reference was approved.', ['reference' => $locked->reference]),
                $actor->id,
                $locked,
                ['approved_units' => $approvedCount]
            );

            return $locked->fresh(['items.orderItem', 'order']);
        });
    }

    public function reject(ReturnRequest $returnRequest, string $notes, User $actor): ReturnRequest
    {
        return DB::transaction(function () use ($returnRequest, $notes, $actor) {
            $locked = $this->lockRequest($returnRequest);

            if (! $locked->canTransitionTo(ReturnRequest::STATUS_REJECTED)) {
                throw ValidationException::withMessages([
                    'status' => __('Only requested returns can be rejected.'),
                ]);
            }

            $locked->update([
                'status' => ReturnRequest::STATUS_REJECTED,
                'review_notes' => trim($notes),
                'reviewed_by_user_id' => $actor->id,
                'reviewed_at' => now(),
            ]);

            $this->activityLogService->log(
                'returns',
                'return_rejected',
                __('Return request :reference was rejected.', ['reference' => $locked->reference]),
                $actor->id,
                $locked,
            );

            return $locked->fresh(['items.orderItem', 'order']);
        });
    }

    public function cancelByCustomer(ReturnRequest $returnRequest, User $user): ReturnRequest
    {
        return DB::transaction(function () use ($returnRequest, $user) {
            $locked = $this->lockRequest($returnRequest);

            if ((int) $locked->user_id !== (int) $user->id) {
                abort(404);
            }

            if (! $locked->canTransitionTo(ReturnRequest::STATUS_CANCELLED)) {
                throw ValidationException::withMessages([
                    'status' => __('Only a requested return can be cancelled by the customer.'),
                ]);
            }

            $locked->update([
                'status' => ReturnRequest::STATUS_CANCELLED,
                'cancelled_at' => now(),
            ]);

            $this->activityLogService->log(
                'returns',
                'return_cancelled_by_customer',
                __('Return request :reference was cancelled by the customer.', ['reference' => $locked->reference]),
                null,
                $locked,
                ['user_id' => $user->id]
            );

            return $locked->fresh(['items.orderItem', 'order']);
        });
    }

    public function receive(
        ReturnRequest $returnRequest,
        array $receivedQuantities,
        array $restockQuantities,
        User $actor,
    ): ReturnRequest {
        return DB::transaction(function () use ($returnRequest, $receivedQuantities, $restockQuantities, $actor) {
            $locked = $this->lockRequest($returnRequest);

            if (! $locked->canTransitionTo(ReturnRequest::STATUS_RECEIVED)) {
                throw ValidationException::withMessages([
                    'status' => __('Only approved returns can be marked received.'),
                ]);
            }

            $items = $locked->items()
                ->with(['orderItem.product', 'orderItem.variant'])
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $receivedTotal = 0;
            $restockedTotal = 0;

            foreach ($items as $item) {
                $approved = (int) ($item->approved_quantity ?? 0);
                $received = max(0, (int) ($receivedQuantities[$item->id] ?? 0));
                $restock = max(0, (int) ($restockQuantities[$item->id] ?? 0));

                if ($approved === 0) {
                    if ($received !== 0 || $restock !== 0) {
                        throw ValidationException::withMessages([
                            'items' => __('Unapproved return items cannot be received or restocked.'),
                        ]);
                    }

                    continue;
                }

                if ($received !== $approved) {
                    throw ValidationException::withMessages([
                        'items' => __('V1 requires the full approved quantity to be received before moving the return to Received.'),
                    ]);
                }

                if ($restock > $received) {
                    throw ValidationException::withMessages([
                        'items' => __('Restock quantity cannot exceed received quantity.'),
                    ]);
                }

                $orderItem = $item->orderItem;
                if ($restock > 0 && ! $orderItem?->product) {
                    throw ValidationException::withMessages([
                        'items' => __('A received item cannot be restocked because its catalog product no longer exists.'),
                    ]);
                }

                $lineWasVariantBased = filled($orderItem?->variant_name) || $orderItem?->product_variant_id !== null;
                if ($restock > 0 && $lineWasVariantBased && ! $orderItem?->variant) {
                    throw ValidationException::withMessages([
                        'items' => __('A received item cannot be restocked because its product variant no longer exists.'),
                    ]);
                }

                if ($restock > 0 && $orderItem?->variant && (int) $orderItem->variant->product_id !== (int) $orderItem->product_id) {
                    throw ValidationException::withMessages([
                        'items' => __('A received item cannot be restocked because its product variant no longer matches the product.'),
                    ]);
                }

                if ($restock > 0) {
                    $this->inventoryService->increase(
                        $orderItem->product,
                        $orderItem->variant,
                        $restock,
                        InventoryMovement::TYPE_RETURN_RESTOCK,
                        [
                            'order_id' => $locked->order_id,
                            'reason' => 'Received RMA restock',
                            'movement_unit_cost' => (float) ($orderItem->unit_cost ?? 0),
                            'expiration_date' => $orderItem->expires_at,
                            'meta' => [
                                'return_request_id' => $locked->id,
                                'return_reference' => $locked->reference,
                                'return_request_item_id' => $item->id,
                                'order_item_id' => $orderItem->id,
                                'received_by' => $actor->id,
                            ],
                        ]
                    );
                }

                $item->update([
                    'received_quantity' => $received,
                    'restock_quantity' => $restock,
                ]);

                $receivedTotal += $received;
                $restockedTotal += $restock;
            }

            if ($receivedTotal < 1) {
                throw ValidationException::withMessages([
                    'items' => __('At least one approved unit must be received.'),
                ]);
            }

            $locked->update([
                'status' => ReturnRequest::STATUS_RECEIVED,
                'received_by_user_id' => $actor->id,
                'received_at' => now(),
            ]);

            $order = Order::query()
                ->whereKey($locked->order_id)
                ->lockForUpdate()
                ->firstOrFail();
            $this->profitService->refreshOrderTotals($order);
            $freshOrder = $order->fresh();
            $this->growthAttributionService->refreshOrderAttribution((int) $order->id);
            app(\App\Services\Analytics\AnalyticsTracker::class)->syncRealizedPurchase($freshOrder);

            $this->activityLogService->log(
                'returns',
                'return_received',
                __('Return request :reference was received.', ['reference' => $locked->reference]),
                $actor->id,
                $locked,
                [
                    'received_units' => $receivedTotal,
                    'restocked_units' => $restockedTotal,
                ]
            );

            return $locked->fresh(['items.orderItem', 'order']);
        });
    }

    public function complete(
        ReturnRequest $returnRequest,
        int|float|string $refundAmount,
        ?int $exchangeOrderId,
        ?string $notes,
        User $actor,
    ): ReturnRequest {
        return DB::transaction(function () use ($returnRequest, $refundAmount, $exchangeOrderId, $notes, $actor) {
            $locked = $this->lockRequest($returnRequest);

            if (! $locked->canTransitionTo(ReturnRequest::STATUS_COMPLETED)) {
                throw ValidationException::withMessages([
                    'status' => __('Only received returns can be completed.'),
                ]);
            }

            $refundAmountCents = $this->refundAmountToCents($refundAmount);
            $refundAmount = $this->centsToMoney($refundAmountCents);
            $notes = $this->nullableTrim($notes);
            $hasReceivedExchangeItems = $locked->items()
                ->where('requested_resolution', ReturnRequestItem::RESOLUTION_EXCHANGE)
                ->where('received_quantity', '>', 0)
                ->exists();

            if ($hasReceivedExchangeItems && ! $exchangeOrderId) {
                throw ValidationException::withMessages([
                    'exchange_order_id' => __('Link an exchange order before completing items approved for exchange.'),
                ]);
            }

            if (! $hasReceivedExchangeItems && $exchangeOrderId) {
                throw ValidationException::withMessages([
                    'exchange_order_id' => __('An exchange order can only be linked when received items are approved for exchange.'),
                ]);
            }

            $order = Order::query()
                ->whereKey($locked->order_id)
                ->lockForUpdate()
                ->firstOrFail();

            $exchangeOrder = null;
            if ($exchangeOrderId) {
                if ((int) $exchangeOrderId === (int) $locked->order_id) {
                    throw ValidationException::withMessages([
                        'exchange_order_id' => __('The exchange order must be different from the original order.'),
                    ]);
                }

                $exchangeOrder = Order::query()
                    ->whereKey($exchangeOrderId)
                    ->lockForUpdate()
                    ->first();
                if (! $exchangeOrder) {
                    throw ValidationException::withMessages([
                        'exchange_order_id' => __('The selected exchange order does not exist.'),
                    ]);
                }

                if ((int) $exchangeOrder->user_id !== (int) $locked->user_id) {
                    throw ValidationException::withMessages([
                        'exchange_order_id' => __('The exchange order must belong to the same customer.'),
                    ]);
                }

                if ($exchangeOrder->status === Order::STATUS_CANCELLED) {
                    throw ValidationException::withMessages([
                        'exchange_order_id' => __('A cancelled order cannot be used as an exchange order.'),
                    ]);
                }

                if (! $exchangeOrder->items()->where('quantity', '>', 0)->exists()) {
                    throw ValidationException::withMessages([
                        'exchange_order_id' => __('The exchange order must contain at least one replacement item.'),
                    ]);
                }

                if (ReturnRequest::query()
                    ->where('exchange_order_id', $exchangeOrder->id)
                    ->where('id', '!=', $locked->id)
                    ->exists()) {
                    throw ValidationException::withMessages([
                        'exchange_order_id' => __('This exchange order is already linked to another return request.'),
                    ]);
                }
            }

            foreach ($locked->items()
                ->with('orderItem')
                ->where('requested_resolution', ReturnRequestItem::RESOLUTION_EXCHANGE)
                ->where('received_quantity', '>', 0)
                ->get() as $exchangeItem) {
                if (! $exchangeItem->orderItem
                    || ! $this->hasExchangeValueCapacity(
                        $order,
                        $exchangeItem->orderItem,
                        (int) $exchangeItem->received_quantity,
                        (int) $locked->id,
                    )) {
                    throw ValidationException::withMessages([
                        'exchange_order_id' => __('Exchange would exceed the uncompensated merchandise value remaining for the returned items.'),
                    ]);
                }
            }

            $maxRmaRefundCents = $this->maxAdditionalRmaRefundCents($locked, $order);

            if ($refundAmountCents > $maxRmaRefundCents) {
                throw ValidationException::withMessages([
                    'refund_amount' => __('Refund amount cannot exceed the value of received items approved for refund (:amount).', [
                        'amount' => $this->centsToMoney($maxRmaRefundCents),
                    ]),
                ]);
            }

            if ($refundAmountCents <= 0 && ! $exchangeOrder && ! $notes) {
                throw ValidationException::withMessages([
                    'completion_notes' => __('Record a refund, link an exchange order, or enter completion notes before closing the return.'),
                ]);
            }

            if ($refundAmountCents > 0) {
                $this->orderActionService->refund(
                    $order,
                    $refundAmount,
                    __('Return :reference completed.', ['reference' => $locked->reference]),
                    $notes,
                    $actor->id,
                    $locked->id,
                    null,
                    RefundAllocationService::SCOPE_MERCHANDISE,
                );
            }

            $locked->update([
                'status' => ReturnRequest::STATUS_COMPLETED,
                'completion_notes' => $notes,
                'exchange_order_id' => $exchangeOrder?->id,
                'completed_by_user_id' => $actor->id,
                'completed_at' => now(),
            ]);

            $this->profitService->refreshOrderTotals($order->fresh());
            $freshOrder = $order->fresh();
            $this->growthAttributionService->refreshOrderAttribution((int) $order->id);
            app(\App\Services\Analytics\AnalyticsTracker::class)->syncRealizedPurchase($freshOrder);

            $this->activityLogService->log(
                'returns',
                'return_completed',
                __('Return request :reference was completed.', ['reference' => $locked->reference]),
                $actor->id,
                $locked,
                [
                    'refund_amount' => $refundAmount,
                    'exchange_order_id' => $exchangeOrder?->id,
                ]
            );

            return $locked->fresh(['items.orderItem', 'order', 'refunds', 'exchangeOrder']);
        });
    }

    /**
     * Read-only merchandise capacity at review time. The completion command
     * independently recalculates under lock and validates the payment ledger.
     */
    public function previewMerchandiseRefundCapacity(ReturnRequest $returnRequest): ?string
    {
        $current = ReturnRequest::query()->with('order')->findOrFail($returnRequest->id);
        if ($current->status !== ReturnRequest::STATUS_RECEIVED || ! $current->order) {
            return null;
        }

        return $this->centsToMoney($this->maxAdditionalRmaRefundCents($current, $current->order));
    }

    private function maxAdditionalRmaRefundCents(ReturnRequest $returnRequest, Order $order): int
    {
        $order->loadMissing(['items', 'refunds.posReturnItems', 'refunds.returnRequest.items']);
        $grossAllocations = $this->orderRevenueAllocationService->grossAllocateCents($order);
        $realizedAllocations = $this->orderRevenueAllocationService->allocateCents($order);
        $maxRefundCents = 0;

        $items = $returnRequest->items()
            ->with('orderItem:id,quantity')
            ->where('requested_resolution', ReturnRequestItem::RESOLUTION_REFUND)
            ->get();

        foreach ($items as $item) {
            $orderItem = $item->orderItem;
            $receivedQuantity = max(0, (int) $item->received_quantity);

            if (! $orderItem || $receivedQuantity < 1 || (int) $orderItem->quantity < 1) {
                continue;
            }

            $orderItemId = (int) $orderItem->id;
            $soldQuantity = (int) $orderItem->quantity;
            $linePaidCents = max(0, (int) ($grossAllocations[$orderItemId] ?? 0));

            if ($linePaidCents < 1) {
                continue;
            }

            $receivedQuantity = min($soldQuantity, $receivedQuantity);
            $requestCapacityCents = (int) round(
                ($linePaidCents * $receivedQuantity) / $soldQuantity
            );
            $cumulativeReturnedQuantity = min(
                $soldQuantity,
                $this->refundEligibleReturnedQuantity($orderItemId)
            );
            $cumulativeCapacityCents = (int) round(
                ($linePaidCents * $cumulativeReturnedQuantity) / $soldQuantity
            );
            $alreadyRefundedCents = max(
                0,
                $linePaidCents - (int) ($realizedAllocations[$orderItemId] ?? 0)
            );
            $remainingCumulativeCapacityCents = max(
                0,
                $cumulativeCapacityCents - $alreadyRefundedCents
            );

            $maxRefundCents += min(
                $requestCapacityCents,
                $remainingCumulativeCapacityCents
            );
        }

        return $maxRefundCents;
    }

    private function refundEligibleReturnedQuantity(int $orderItemId): int
    {
        $posReturned = (int) PosReturnItem::query()
            ->where('order_item_id', $orderItemId)
            ->sum('quantity');

        $rmaReturned = (int) ReturnRequestItem::query()
            ->where('order_item_id', $orderItemId)
            ->where('requested_resolution', ReturnRequestItem::RESOLUTION_REFUND)
            ->where('received_quantity', '>', 0)
            ->whereHas('returnRequest', fn ($query) => $query->whereIn('status', [
                ReturnRequest::STATUS_RECEIVED,
                ReturnRequest::STATUS_COMPLETED,
            ]))
            ->sum('received_quantity');

        return max(0, $posReturned + $rmaReturned);
    }

    private function hasExchangeValueCapacity(
        Order $order,
        OrderItem $orderItem,
        int $quantity,
        ?int $excludeReturnRequestId = null,
    ): bool {
        $soldQuantity = max(0, (int) $orderItem->quantity);
        $quantity = min($soldQuantity, max(0, $quantity));

        if ($soldQuantity < 1 || $quantity < 1) {
            return false;
        }

        $grossAllocations = $this->orderRevenueAllocationService->grossAllocateCents($order);
        $realizedAllocations = $this->orderRevenueAllocationService->allocateCents($order);
        $orderItemId = (int) $orderItem->id;
        $grossCents = max(0, (int) ($grossAllocations[$orderItemId] ?? 0));
        $realizedCents = max(0, (int) ($realizedAllocations[$orderItemId] ?? 0));

        if ($grossCents < 1 || $realizedCents < 1) {
            return false;
        }

        $usedExchangeQuantity = (int) ReturnRequestItem::query()
            ->where('order_item_id', $orderItemId)
            ->where('requested_resolution', ReturnRequestItem::RESOLUTION_EXCHANGE)
            ->with('returnRequest:id,status')
            ->whereHas('returnRequest', function ($query) use ($excludeReturnRequestId) {
                $query->whereIn('status', [
                    ReturnRequest::STATUS_REQUESTED,
                    ReturnRequest::STATUS_APPROVED,
                    ReturnRequest::STATUS_RECEIVED,
                    ReturnRequest::STATUS_COMPLETED,
                ]);

                if ($excludeReturnRequestId) {
                    $query->where('id', '!=', $excludeReturnRequestId);
                }
            })
            ->get()
            ->sum(function (ReturnRequestItem $item) {
                return match ($item->returnRequest?->status) {
                    ReturnRequest::STATUS_REQUESTED => (int) $item->requested_quantity,
                    ReturnRequest::STATUS_APPROVED,
                    ReturnRequest::STATUS_RECEIVED,
                    ReturnRequest::STATUS_COMPLETED => (int) ($item->approved_quantity ?? $item->requested_quantity),
                    default => 0,
                };
            });

        $usedExchangeQuantity = min($soldQuantity, max(0, $usedExchangeQuantity));
        $usedExchangeCents = (int) round(($grossCents * $usedExchangeQuantity) / $soldQuantity);
        $requiredExchangeCents = (int) round(($grossCents * $quantity) / $soldQuantity);
        $availableExchangeCents = max(0, $realizedCents - $usedExchangeCents);

        return $requiredExchangeCents > 0 && $requiredExchangeCents <= $availableExchangeCents;
    }

    private function lockRequest(ReturnRequest $returnRequest): ReturnRequest
    {
        return ReturnRequest::query()
            ->whereKey($returnRequest->id)
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function nextReference(): string
    {
        do {
            $reference = 'RMA-' . now()->format('Ymd') . '-' . Str::upper(Str::random(6));
        } while (ReturnRequest::query()->where('reference', $reference)->exists());

        return $reference;
    }

    private function refundAmountToCents(int|float|string $amount): int
    {
        try {
            $decimal = BigDecimal::of((string) $amount)
                ->toScale(2, RoundingMode::Unnecessary);
        } catch (\Throwable) {
            throw ValidationException::withMessages([
                'refund_amount' => __('Refund amount must use at most two decimal places.'),
            ]);
        }

        if ($decimal->compareTo('0') < 0) {
            throw ValidationException::withMessages([
                'refund_amount' => __('Refund amount cannot be negative.'),
            ]);
        }

        if ($decimal->compareTo('9999999999.99') > 0) {
            throw ValidationException::withMessages([
                'refund_amount' => __('Refund amount exceeds the supported monetary range.'),
            ]);
        }

        return $decimal->multipliedBy('100')->toInt();
    }

    private function centsToMoney(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $absolute = abs($cents);

        return $sign.intdiv($absolute, 100).'.'.str_pad((string) ($absolute % 100), 2, '0', STR_PAD_LEFT);
    }

    private function nullableTrim(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
