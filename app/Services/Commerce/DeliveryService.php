<?php

namespace App\Services\Commerce;

use App\Contracts\Services\WhatsAppServiceInterface;
use App\Models\Order;
use App\Models\User;
use App\Notifications\DeliveryStatusUpdatedNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeliveryService
{
    public function __construct(
        protected WhatsAppServiceInterface $whatsAppService,
        protected OrderActionService $orderActionService,
    ) {
    }

    /**
     * @return array{order: Order, status_changed: bool, previous: array}
     */
    public function update(Order $order, array $attributes): array
    {
        $statusChanged = false;
        $previous = [];

        $updatedOrder = DB::transaction(function () use ($order, $attributes, &$statusChanged, &$previous): Order {
            $lockedOrder = Order::query()
                ->with('user')
                ->lockForUpdate()
                ->findOrFail($order->getKey());

            if ($lockedOrder->sales_channel === Order::SALES_CHANNEL_POS) {
                throw ValidationException::withMessages([
                    'delivery_status' => __('This purchase was completed at the store counter. No shipping address is required.'),
                ]);
            }

            $previous = [
                'status' => $lockedOrder->delivery_status,
                'provider' => $lockedOrder->shipping_provider,
                'tracking' => $lockedOrder->tracking_number,
            ];

            $newStatus = (string) ($attributes['delivery_status'] ?? $lockedOrder->delivery_status);
            $statusChanged = $newStatus !== $lockedOrder->delivery_status;

            if ($statusChanged && ! $lockedOrder->canTransitionDeliveryTo($newStatus)) {
                throw ValidationException::withMessages([
                    'delivery_status' => __('This delivery status transition is not allowed.'),
                ]);
            }

            if (
                $statusChanged
                && $newStatus !== Order::DELIVERY_STATUS_PENDING
                && $lockedOrder->status === Order::STATUS_PENDING
            ) {
                throw ValidationException::withMessages([
                    'delivery_status' => __('Move the order to Processing before advancing delivery.'),
                ]);
            }

            if ($statusChanged && in_array($newStatus, [
                Order::DELIVERY_STATUS_PREPARING, Order::DELIVERY_STATUS_SHIPPED,
                Order::DELIVERY_STATUS_OUT_FOR_DELIVERY, Order::DELIVERY_STATUS_DELIVERED,
            ], true) && $lockedOrder->payment_method === Order::PAYMENT_METHOD_ONLINE
                && $lockedOrder->payments()->where('provider', 'paymob')
                    ->where('meta->paymob_attempts->needs_attention', true)
                    ->lockForUpdate()->first(['id'])) {
                throw ValidationException::withMessages([
                    'delivery_status' => __('Online payment evidence requires review before fulfillment.'),
                ]);
            }

            $updates = array_intersect_key($attributes, array_flip([
                'shipping_provider',
                'tracking_number',
                'estimated_delivery_date',
                'delivery_notes',
            ]));
            $updates['delivery_status'] = $newStatus;

            if ($statusChanged) {
                if ($newStatus === Order::DELIVERY_STATUS_SHIPPED && ! $lockedOrder->shipped_at) {
                    $updates['shipped_at'] = now();
                }

                if ($newStatus === Order::DELIVERY_STATUS_OUT_FOR_DELIVERY && ! $lockedOrder->shipped_at) {
                    throw ValidationException::withMessages([
                        'delivery_status' => __('A delivery must be marked as shipped before it can move out for delivery.'),
                    ]);
                }

                if (
                    $newStatus === Order::DELIVERY_STATUS_DELIVERED
                    && $lockedOrder->delivery_method !== Order::DELIVERY_METHOD_PICKUP
                    && ! $lockedOrder->shipped_at
                ) {
                    throw ValidationException::withMessages([
                        'delivery_status' => __('A shipped delivery requires a shipment timestamp before it can be marked Delivered.'),
                    ]);
                }

                if ($newStatus === Order::DELIVERY_STATUS_DELIVERED && ! $lockedOrder->delivered_at) {
                    $updates['delivered_at'] = now();
                }

                if ($newStatus === Order::DELIVERY_STATUS_RETURNED) {
                    $meta = $lockedOrder->meta ?? [];
                    $history = is_array($meta['delivery_return_history'] ?? null)
                        ? $meta['delivery_return_history']
                        : [];

                    $history[] = [
                        'returned_at' => now()->toDateTimeString(),
                        'from_status' => $lockedOrder->delivery_status,
                        'shipped_at' => $lockedOrder->shipped_at?->toDateTimeString(),
                        'shipping_provider' => $lockedOrder->shipping_provider,
                        'tracking_number' => $lockedOrder->tracking_number,
                    ];

                    $meta['delivery_return_history'] = array_slice($history, -20);
                    $updates['meta'] = $meta;
                }

                if (
                    $newStatus === Order::DELIVERY_STATUS_PREPARING
                    && $lockedOrder->delivery_status === Order::DELIVERY_STATUS_RETURNED
                ) {
                    $updates['shipped_at'] = null;
                    $updates['delivered_at'] = null;
                    $updates['shipping_provider'] = null;
                    $updates['tracking_number'] = null;
                }

                if ($newStatus === Order::DELIVERY_STATUS_CANCELLED) {
                    $updates['shipped_at'] = null;
                    $updates['delivered_at'] = null;
                }
            }

            $lockedOrder->fill($updates);

            if ($lockedOrder->isDirty()) {
                $lockedOrder->save();
            }

            if (
                $statusChanged
                && $newStatus === Order::DELIVERY_STATUS_DELIVERED
                && $lockedOrder->status === Order::STATUS_PROCESSING
            ) {
                $lockedOrder = $this->orderActionService->updateStatus(
                    $lockedOrder->fresh(),
                    Order::STATUS_COMPLETED
                );
            }

            return $lockedOrder->fresh('user');
        });

        if ($statusChanged) {
            $this->sendStatusNotifications($updatedOrder);
        }

        return [
            'order' => $updatedOrder,
            'status_changed' => $statusChanged,
            'previous' => $previous,
        ];
    }

    protected function sendStatusNotifications(Order $order): void
    {
        if ($order->user) {
            $order->user->notify(new DeliveryStatusUpdatedNotification($order));
        }

        User::query()
            ->where('role_as', 1)
            ->get()
            ->each(function (User $admin) use ($order): void {
                $admin->notify(new DeliveryStatusUpdatedNotification($order));
            });

        $this->whatsAppService->queueDeliveryUpdate($order);
    }
}
