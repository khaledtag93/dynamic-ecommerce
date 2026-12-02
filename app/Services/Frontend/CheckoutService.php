<?php

namespace App\Services\Frontend;

use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\User;
use App\Notifications\OrderPlacedNotification;
use App\Services\Commerce\CouponService;
use App\Services\Commerce\InventoryAvailabilityService;
use App\Services\Commerce\InventoryService;
use App\Services\Channels\WhatsApp\WhatsAppManager;
use App\Services\Commerce\PaymentService;
use App\Services\Commerce\ProfitService;
use App\Services\Commerce\ShippingService;
use App\Services\Commerce\StockReservationService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CheckoutService
{
    public function __construct(
        protected CartService $cartService,
        protected CouponService $couponService,
        protected InventoryAvailabilityService $inventoryAvailabilityService,
        protected InventoryService $inventoryService,
        protected PaymentService $paymentService,
        protected ProfitService $profitService,
        protected WhatsAppManager $whatsAppManager,
        protected ShippingService $shippingService,
        protected StockReservationService $stockReservationService,
    ) {
    }

    public function place(array $data, $user): Order
    {
        return $this->placeInternal($data, $user, null, null);
    }

    public function placeWithQuote(array $data, $user, ?string $reference, string $sessionId): Order
    {
        return $this->placeInternal($data, $user, $reference, $sessionId);
    }

    private function placeInternal(array $data, $user, ?string $reference, ?string $sessionId): Order
    {
        return DB::transaction(function () use ($data, $user, $reference, $sessionId) {
            // Lock the cart rows and build the checkout snapshot inside the same
            // transaction. A repeated/double submission will wait for the first
            // checkout to finish, then observe an empty cart instead of creating
            // a duplicate order from a stale pre-transaction snapshot.
            $items = $this->cartService->itemsForCheckout();
            $summary = $this->cartService->summary(
                $this->cartService->currentPricingItems($items, lock: true, rejectChanged: $sessionId === null)
            );

            if ($summary['items']->isEmpty()) {
                throw ValidationException::withMessages([
                    'cart' => __('Your cart is empty.'),
                ]);
            }

            $coupon = $summary['coupon'] ?? null;
            foreach ($summary['items'] as $item) {
                if (! $item->product) {
                    throw ValidationException::withMessages([
                        'cart' => __('Product data is missing for :product. Please review your cart.', [
                            'product' => $item->product_name,
                        ]),
                    ]);
                }

                $currentStock = $this->inventoryAvailabilityService->sellableQuantity(
                    $item->product,
                    $item->variant
                );

                if ($currentStock < $item->quantity) {
                    throw ValidationException::withMessages([
                        'cart' => __('Not enough stock for :product. Available: :stock. Please update your cart.', [
                            'product' => $item->product_name,
                            'stock' => $currentStock,
                        ]),
                    ]);
                }
            }

            $billingSameAsShipping = (bool) ($data['billing_same_as_shipping'] ?? true);
            $paymentMethod = (string) ($data['payment_method'] ?? Order::PAYMENT_METHOD_COD);
            $deliveryMethod = (string) ($data['delivery_method'] ?? Order::DELIVERY_METHOD_STANDARD);

            $subtotalCents = max(0, $this->moneyToCents($summary['subtotal']));
            $discountCents = min(
                $subtotalCents,
                max(0, $this->moneyToCents($summary['discount']))
            );
            $taxCents = max(0, $this->moneyToCents($summary['tax']));

            $shippingQuote = $this->shippingService->quote(
                $deliveryMethod,
                (string) ($data['shipping_city'] ?? ''),
                (string) ($data['shipping_country'] ?? ''),
                $this->centsToFloat($subtotalCents),
                $this->centsToFloat($discountCents),
            );

            $shippingCents = max(0, $this->moneyToCents($shippingQuote['amount']));
            $grandTotalCents = max(
                0,
                $subtotalCents + $shippingCents + $taxCents - $discountCents
            );

            if ($sessionId !== null) {
                CheckoutQuote::assertMatches($reference, (int) $user->id, $sessionId, $data, $summary, $shippingQuote);
            }

            $order = Order::create([
                'user_id' => $user->id,
                'order_number' => 'LC-' . now()->format('Ymd') . '-' . strtoupper(Str::random(6)),
                'status' => Order::STATUS_PENDING,
                'payment_status' => $this->paymentService->initialOrderPaymentStatus($paymentMethod),
                'payment_method' => $paymentMethod,
                'delivery_status' => Order::DELIVERY_STATUS_PENDING,
                'delivery_method' => $deliveryMethod,
                'shipping_method_id' => $shippingQuote['method_id'],
                'shipping_zone_id' => $shippingQuote['zone_id'],
                'shipping_rate_id' => $shippingQuote['rate_id'],
                'shipping_snapshot' => $shippingQuote,
                'estimated_delivery_date' => $shippingQuote['eta_max_days'] !== null
                    ? now()->addDays((int) $shippingQuote['eta_max_days'])->toDateString()
                    : null,
                'currency' => 'EGP',
                'subtotal' => $this->centsToMoney($subtotalCents),
                'discount_total' => $this->centsToMoney($discountCents),
                'shipping_total' => $this->centsToMoney($shippingCents),
                'tax_total' => $this->centsToMoney($taxCents),
                'grand_total' => $this->centsToMoney($grandTotalCents),
                'notes' => $data['notes'] ?? null,

                'customer_name' => $data['customer_name'],
                'customer_email' => $data['customer_email'],
                'customer_phone' => $data['customer_phone'],

                'shipping_address_line_1' => $data['shipping_address_line_1'],
                'shipping_address_line_2' => $data['shipping_address_line_2'] ?? null,
                'shipping_city' => $data['shipping_city'],
                'shipping_state' => $data['shipping_state'] ?? null,
                'shipping_postal_code' => $data['shipping_postal_code'] ?? null,
                'shipping_country' => $data['shipping_country'] ?? 'Egypt',

                'billing_same_as_shipping' => $billingSameAsShipping,
                'billing_address_line_1' => $billingSameAsShipping ? $data['shipping_address_line_1'] : ($data['billing_address_line_1'] ?? null),
                'billing_address_line_2' => $billingSameAsShipping ? ($data['shipping_address_line_2'] ?? null) : ($data['billing_address_line_2'] ?? null),
                'billing_city' => $billingSameAsShipping ? $data['shipping_city'] : ($data['billing_city'] ?? null),
                'billing_state' => $billingSameAsShipping ? ($data['shipping_state'] ?? null) : ($data['billing_state'] ?? null),
                'billing_postal_code' => $billingSameAsShipping ? ($data['shipping_postal_code'] ?? null) : ($data['billing_postal_code'] ?? null),
                'billing_country' => $billingSameAsShipping ? ($data['shipping_country'] ?? 'Egypt') : ($data['billing_country'] ?? 'Egypt'),

                'coupon_code' => $coupon?->code,
                'coupon_snapshot' => $coupon ? $this->couponService->couponSnapshot($coupon, $this->centsToFloat($subtotalCents)) : null,

                'meta' => [
                    'items_count' => $summary['items_count'],
                    'promotion_label' => $summary['promotion_label'] ?? null,
                    'promotion_discount' => $summary['promotion_discount'] ?? 0,
                    'locale' => app()->getLocale(),
                ],
                'placed_at' => now(),
            ]);

            foreach ($summary['items'] as $item) {
                $unitCost = (float) ($item->variant?->inventory_cost_price ?? $item->variant?->cost_price ?? $item->product?->inventory_cost_price ?? $item->product?->cost_price ?? 0);
                $expiresAt = $item->variant?->expiration_date ?? $item->product?->expiration_date;
                $lineProfit = ((float) $item->unit_price - $unitCost) * (int) $item->quantity;

                $orderItem = $order->items()->create([
                    'product_id' => $item->product_id,
                    'product_variant_id' => $item->product_variant_id,
                    'product_name' => $item->product_name,
                    'variant_name' => $item->variant_name,
                    'sku' => $item->sku,
                    'image' => $item->image,
                    'unit_price' => $item->unit_price,
                    'unit_cost' => $unitCost,
                    'quantity' => $item->quantity,
                    'line_total' => $item->line_total,
                    'profit_amount' => round($lineProfit, 2),
                    'expires_at' => $expiresAt,
                    'meta' => $item->meta,
                ]);

                if ($paymentMethod === Order::PAYMENT_METHOD_ONLINE) {
                    $this->stockReservationService->reserveOrderItem(
                        $order,
                        $orderItem,
                        $item->product,
                        $item->variant,
                    );
                } else {
                    $this->inventoryService->decrease(
                        $item->product,
                        $item->variant,
                        (int) $item->quantity,
                        InventoryMovement::TYPE_ORDER_OUT,
                        [
                            'order_id' => $order->id,
                            'reason' => 'Customer order placed',
                            'unit_cost' => $unitCost,
                            'expiration_date' => $expiresAt,
                            'meta' => ['order_number' => $order->order_number, 'order_item_id' => $orderItem->id],
                        ]
                    );
                }
            }

            $payment = $this->paymentService->createForOrder($order);
            $this->paymentService->syncOrderPaymentStatus($order);
            $this->profitService->refreshOrderTotals($order);
            $this->couponService->markCouponAsUsed($coupon, $order);
            $this->cartService->clear();
            $this->couponService->remove();

            $order = $order->fresh(['items', 'payments', 'user']);
            if ($order->user && ! $this->hasRecentOrderPlacedNotification($order->user, $order->id)) {
                $order->user->notify(new OrderPlacedNotification($order, $payment));
            }

            User::query()->where('role_as', 1)->whereKeyNot(optional($order->user)->id)->get()->each(function (User $admin) use ($order, $payment) {
                if (! $this->hasRecentOrderPlacedNotification($admin, $order->id)) {
                    $admin->notify(new OrderPlacedNotification($order, $payment));
                }
            });

            $this->whatsAppManager->queueOrderConfirmation($order);

            return $order;
        });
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

    private function centsToFloat(int $cents): float
    {
        return $cents / 100;
    }

    protected function hasRecentOrderPlacedNotification(User $user, int $orderId): bool
    {
        return $user->notifications()
            ->where('type', OrderPlacedNotification::class)
            ->latest()
            ->take(10)
            ->get()
            ->contains(function ($notification) use ($orderId) {
                return (int) data_get($notification->data, 'order_id') === $orderId;
            });
    }
}
