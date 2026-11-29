<?php

namespace App\Services\Commerce;

use App\Models\Order;
use InvalidArgumentException;

/**
 * Internal event-time identity. Constructed by the business writer while
 * holding its order lock; not derived from dispatch payloads or old logs.
 */
final readonly class OrderNotificationOccurrence
{
    public const VERSION = 1;

    private function __construct(
        public int $orderId,
        public string $event,
        public string $key,
        public string $status,
        public ?string $deliveryStatus = null,
        public ?int $refundId = null,
    ) {}

    public static function status(int $orderId, string $from, string $to): self
    {
        self::assertTransition($from, $to);

        return new self($orderId, OrderNotificationService::EVENT_STATUS_UPDATED,
            "order:$orderId:status:$from:$to", $to);
    }

    public static function cancellation(int $orderId): self
    {
        return new self($orderId, OrderNotificationService::EVENT_CANCELLED,
            "order:$orderId:cancelled", Order::STATUS_CANCELLED);
    }

    public static function associatedDelivery(self $cause, string $from, string $to): ?self
    {
        if (! in_array($cause->event, [OrderNotificationService::EVENT_STATUS_UPDATED, OrderNotificationService::EVENT_CANCELLED], true)
            || $from === $to || ! array_key_exists($from, Order::deliveryStatusOptions())
            || ! array_key_exists($to, Order::deliveryStatusOptions())) {
            return null;
        }
        $valid = match ($cause->event) {
            OrderNotificationService::EVENT_CANCELLED => $to === Order::DELIVERY_STATUS_CANCELLED
                && in_array($from, [Order::DELIVERY_STATUS_PENDING, Order::DELIVERY_STATUS_PREPARING], true),
            default => ($cause->status === Order::STATUS_PROCESSING && $from === Order::DELIVERY_STATUS_PENDING && $to === Order::DELIVERY_STATUS_PREPARING)
                || ($cause->status === Order::STATUS_COMPLETED && $to === Order::DELIVERY_STATUS_DELIVERED),
        };
        if (! $valid) {
            return null;
        }

        $suffix = substr($cause->key, strlen("order:{$cause->orderId}:"));

        return new self($cause->orderId, OrderNotificationService::EVENT_DELIVERY_UPDATED,
            "order:{$cause->orderId}:delivery:$suffix:$from:$to", $cause->status, $to);
    }

    public static function refund(int $orderId, int $refundId, string $status): self
    {
        if ($refundId <= 0) {
            throw new InvalidArgumentException('Invalid refund occurrence.');
        }

        return new self($orderId, OrderNotificationService::EVENT_REFUND_RECORDED,
            "order:$orderId:refund:$refundId", $status, refundId: $refundId);
    }

    public function matches(string $event, Order $snapshot): bool
    {
        return $this->orderId > 0 && (int) $snapshot->getKey() === $this->orderId
            && $event === $this->event && $snapshot->status === $this->status
            && ($this->deliveryStatus === null || $snapshot->delivery_status === $this->deliveryStatus);
    }

    private static function assertTransition(string $from, string $to): void
    {
        // Same acyclic business transition matrix as Order::canTransitionTo.
        $order = new Order(['status' => $from]);
        if ($from === $to || ! $order->canTransitionTo($to)) {
            throw new InvalidArgumentException('Invalid order status occurrence.');
        }
    }
}
