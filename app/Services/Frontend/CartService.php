<?php

namespace App\Services\Frontend;

use App\Models\CartItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Commerce\CouponService;
use App\Services\Commerce\InventoryAvailabilityService;
use App\Services\Commerce\PromotionEngine;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class CartService
{
    public function __construct(
        protected CouponService $couponService,
        protected PromotionEngine $promotionEngine,
        protected InventoryAvailabilityService $inventoryAvailabilityService,
    ) {
    }

    public function currentSessionId(): string
    {
        return (string) request()->session()->getId();
    }

    public function baseQuery()
    {
        return CartItem::query()
            ->when(
                Auth::check(),
                fn ($q) => $q->where('user_id', Auth::id())
            )
            ->when(
                ! Auth::check(),
                fn ($q) => $q->where('session_id', $this->currentSessionId())
            );
    }

    public function items()
    {
        return $this->baseQuery()
            ->with(['product', 'variant'])
            ->latest()
            ->get();
    }

    public function itemsForCheckout(): \Illuminate\Support\Collection
    {
        return $this->baseQuery()
            ->lockForUpdate()
            ->orderBy('id')
            ->get();
    }

    /**
     * Reprice a detached checkout snapshot; never rewrite historical orders or cart rows.
     * During placement acquire current catalog rows in stable ID order.
     */
    public function currentPricingItems(\Illuminate\Support\Collection $items, bool $lock = false, bool $rejectChanged = false): \Illuminate\Support\Collection
    {
        $products = Product::query()->whereIn('id', $items->pluck('product_id')->unique())
            ->orderBy('id')->when($lock, fn ($query) => $query->lockForUpdate())->get()->keyBy('id');
        $variants = ProductVariant::query()->whereIn('id', $items->pluck('product_variant_id')->filter()->unique())
            ->orderBy('id')->when($lock, fn ($query) => $query->lockForUpdate())->get()->keyBy('id');

        return $items->map(function (CartItem $item) use ($products, $variants, $rejectChanged) {
            $product = $products->get($item->product_id);
            $variant = $item->product_variant_id === null ? null : $variants->get($item->product_variant_id);
            if (! $product) {
                throw ValidationException::withMessages(['cart' => __('Product data is missing for :product. Please review your cart.', ['product' => $item->product_name])]);
            }
            $this->assertCurrentPurchaseTarget($product, $variant, $item->product_variant_id);
            $price = $this->moneyToCents($variant ? $variant->current_price : $product->current_price);
            if ($rejectChanged && $price !== $this->moneyToCents($item->unit_price)) {
                throw ValidationException::withMessages(['quote_reference' => __('Your checkout quote has changed or expired. Review the updated total and confirm again.')]);
            }

            $snapshot = clone $item;
            $snapshot->unit_price = $this->centsToFloat($price);
            $snapshot->setRelation('product', $product);
            $snapshot->setRelation('variant', $variant);

            return $snapshot;
        });
    }

    /** Validate the exact saved option, never silently substitute a different item. */
    private function assertCurrentPurchaseTarget(Product $product, ?ProductVariant $variant, mixed $variantId): void
    {
        if (! $product->status) {
            throw ValidationException::withMessages(['cart' => __('This product is no longer available for purchase.')]);
        }

        if ((bool) $product->has_variants !== ($variantId !== null)
            || ($variantId !== null && (! $variant || ! $variant->status
                || (int) $variant->id !== (int) $variantId
                || (int) $variant->product_id !== (int) $product->id))) {
            throw ValidationException::withMessages(['cart' => __('The selected product option is no longer available.')]);
        }
    }

    /** Advisory before confirmation; placement calls this again on locked catalog rows. */
    public function assertCheckoutStock(\Illuminate\Support\Collection $items): void
    {
        foreach ($items as $item) {
            $currentStock = $this->inventoryAvailabilityService->sellableQuantity($item->product, $item->variant);
            if ($currentStock < (int) $item->quantity) {
                throw ValidationException::withMessages([
                    'cart' => __('Not enough stock for :product. Available: :stock. Please update your cart.', [
                        'product' => $item->product_name,
                        'stock' => $currentStock,
                    ]),
                ]);
            }
        }
    }

    public function summary(?\Illuminate\Support\Collection $items = null): array
    {
        $items ??= $this->items();
        $subtotalCents = (int) $items->sum(
            fn ($item) => $this->moneyToCents($item->unit_price) * (int) $item->quantity
        );
        $count = (int) $items->sum('quantity');
        $shippingCents = 0;
        $taxCents = 0;
        $subtotal = $this->centsToFloat($subtotalCents);

        $couponSummary = $this->couponService->resolveDiscountSummary($subtotal);
        $couponDiscountCents = min(
            $subtotalCents,
            max(0, $this->moneyToCents($couponSummary['discount'] ?? 0))
        );

        $promotionSummary = $this->promotionEngine->resolve($items, $subtotal);
        $promotionDiscountCents = min(
            max(0, $subtotalCents - $couponDiscountCents),
            max(0, $this->moneyToCents($promotionSummary['discount'] ?? 0))
        );
        $discountCents = $couponDiscountCents + $promotionDiscountCents;
        $totalCents = max(0, $subtotalCents + $shippingCents + $taxCents - $discountCents);

        return [
            'items' => $items,
            'items_count' => $count,
            'subtotal' => $subtotal,
            'shipping' => $this->centsToFloat($shippingCents),
            'tax' => $this->centsToFloat($taxCents),
            'discount' => $this->centsToFloat($discountCents),
            'coupon' => $couponSummary['coupon'],
            'coupon_discount' => $this->centsToFloat($couponDiscountCents),
            'coupon_code' => $couponSummary['code'],
            'coupon_label' => $couponSummary['label'],
            'promotion_discount' => $this->centsToFloat($promotionDiscountCents),
            'promotion_label' => $promotionSummary['label'],
            'promotion_id' => ($promotionSummary['rule'] ?? null)?->id,
            'total' => $this->centsToFloat($totalCents),
        ];
    }

    public function count(): int
    {
        return (int) $this->baseQuery()->sum('quantity');
    }

    /**
     * Resolve the same purchasable option for display and cart addition.
     */
    public function resolvePurchaseVariant(Product $product, ?int $variantId = null): ?ProductVariant
    {
        if (! (bool) $product->status) {
            throw ValidationException::withMessages([
                'cart' => __('This product is not currently available for purchase.'),
            ]);
        }

        $variant = null;

        if ($variantId !== null) {
            if (! $product->has_variants) {
                throw ValidationException::withMessages([
                    'cart' => __('The selected product option is no longer available.'),
                ]);
            }

            $variant = ProductVariant::query()
                ->with('attributes.attribute')
                ->where('product_id', $product->id)
                ->where('status', true)
                ->whereKey($variantId)
                ->first();

            if (! $variant) {
                throw ValidationException::withMessages([
                    'cart' => __('The selected product option is no longer available.'),
                ]);
            }
        } elseif ($product->has_variants) {
            $variantQuery = ProductVariant::query()
                ->with('attributes.attribute')
                ->where('product_id', $product->id)
                ->where('status', true);
            $this->inventoryAvailabilityService->applySellableVariantFilter($variantQuery);
            $variant = $variantQuery
                ->orderByDesc('is_default')
                ->orderBy('sort_order')
                ->orderBy('id')
                ->first();
            if (! $variant) {
                throw ValidationException::withMessages([
                    'cart' => __('The selected product option is no longer available.'),
                ]);
            }
        }

        return $variant;
    }

    public function add(Product $product, int $quantity = 1, ?int $variantId = null): CartItem
    {
        $variant = $this->resolvePurchaseVariant($product, $variantId);
        $availableStock = $this->inventoryAvailabilityService->sellableQuantity($product, $variant);

        $price = $variant
            ? (float) $variant->current_price
            : (float) $product->current_price;

        if ($availableStock < 1) {
            throw ValidationException::withMessages([
                'cart' => __('This product is currently out of stock.'),
            ]);
        }

        $lookup = $this->baseQuery()
            ->where('product_id', $product->id)
            ->where('product_variant_id', $variant?->id)
            ->first();

        $requested = max(1, $quantity);
        $existingQuantity = (int) ($lookup?->quantity ?? 0);
        if ($requested > $availableStock - $existingQuantity) {
            throw ValidationException::withMessages([
                'cart' => __('Requested quantity exceeds available stock (:count).', ['count' => $availableStock]),
            ]);
        }
        $newQty = $existingQuantity + $requested;

        $variantName = $variant ? $this->variantLabel($variant) : null;
        $imagePath = $this->resolveSnapshotImage($product, $variant);

        if ($lookup) {
            $lookup->update([
                'quantity' => $newQty,
                'unit_price' => $price,
                'product_name' => $product->name,
                'variant_name' => $variantName,
                'sku' => $variant?->sku ?? $product->sku,
                'image' => $imagePath,
                'meta' => [
                    'product_slug' => $product->slug,
                ],
            ]);

            return $lookup->fresh();
        }

        return CartItem::create([
            'user_id' => Auth::id(),
            'session_id' => Auth::check() ? null : $this->currentSessionId(),
            'product_id' => $product->id,
            'product_variant_id' => $variant?->id,
            'product_name' => $product->name,
            'variant_name' => $variantName,
            'sku' => $variant?->sku ?? $product->sku,
            'image' => $imagePath,
            'unit_price' => $price,
            'quantity' => $newQty,
            'meta' => [
                'product_slug' => $product->slug,
            ],
        ]);
    }

    public function updateQuantity(CartItem $item, int $quantity): CartItem
    {
        $this->ensureOwns($item);

        if (! $item->product || ! (bool) $item->product->status) {
            throw ValidationException::withMessages([
                'cart' => __('This product is no longer available for purchase.'),
            ]);
        }

        $this->assertCurrentPurchaseTarget($item->product, $item->variant, $item->product_variant_id);

        $availableStock = $this->inventoryAvailabilityService->sellableQuantity(
            $item->product,
            $item->variant
        );

        if ($availableStock < 1) {
            throw ValidationException::withMessages([
                'cart' => __('This product is currently out of stock.'),
            ]);
        }

        if ($quantity > $availableStock) {
            throw ValidationException::withMessages([
                'cart' => __('Requested quantity exceeds available stock (:count).', ['count' => $availableStock]),
            ]);
        }
        $quantity = max(1, $quantity);

        $item->update([
            'quantity' => $quantity,
        ]);

        return $item->fresh();
    }

    public function remove(CartItem $item): void
    {
        $this->ensureOwns($item);

        $item->delete();
    }

    public function clear(): void
    {
        $this->baseQuery()->delete();
    }

    public function mergeGuestCartIntoUserCart(int $userId, ?string $guestSessionId = null): void
    {
        // Auth/login rotates the current session ID. The caller must pass the
        // server-captured pre-auth ID rather than a request-supplied value.
        $sessionId = $guestSessionId ?: $this->currentSessionId();

        $guestItems = CartItem::query()
            ->whereNull('user_id')
            ->where('session_id', $sessionId)
            ->get();

        foreach ($guestItems as $guestItem) {
            $existing = CartItem::query()
                ->where('user_id', $userId)
                ->where('product_id', $guestItem->product_id)
                ->where('product_variant_id', $guestItem->product_variant_id)
                ->first();

            $availableStock = $guestItem->product
                ? $this->inventoryAvailabilityService->sellableQuantity(
                    $guestItem->product,
                    $guestItem->variant
                )
                : 0;

            if ($availableStock < 1) {
                $guestItem->delete();

                continue;
            }

            if ($existing) {
                $existing->update([
                    'quantity' => min($existing->quantity + $guestItem->quantity, max(1, $availableStock)),
                    'unit_price' => $guestItem->unit_price,
                    'product_name' => $guestItem->product_name,
                    'variant_name' => $guestItem->variant_name,
                    'sku' => $guestItem->sku,
                    'image' => $guestItem->image,
                    'meta' => $guestItem->meta,
                ]);

                $guestItem->delete();
                continue;
            }

            $guestItem->update([
                'user_id' => $userId,
                'session_id' => null,
                'quantity' => min($guestItem->quantity, max(1, $availableStock)),
            ]);
        }
    }

    private function moneyToCents(mixed $amount): int
    {
        return BigDecimal::of((string) $amount)
            ->multipliedBy('100')
            ->toScale(0, RoundingMode::HalfUp)
            ->toInt();
    }

    private function centsToFloat(int $cents): float
    {
        return $cents / 100;
    }

    protected function ensureOwns(CartItem $item): void
    {
        $owned = Auth::check()
            ? (int) $item->user_id === (int) Auth::id()
            : $item->session_id === $this->currentSessionId();

        abort_unless($owned, 403);
    }

    protected function variantLabel(ProductVariant $variant): string
    {
        $attributes = $variant->attributes ?? collect();

        if ($attributes->isEmpty()) {
            return $variant->sku ?: 'Default Variant';
        }

        return $attributes
            ->map(fn ($item) => trim(($item->attribute?->name ?? 'Option') . ': ' . $item->attribute_value))
            ->implode(' / ');
    }

    protected function resolveSnapshotImage(Product $product, ?ProductVariant $variant = null): ?string
    {
        if ($variant && ! empty($variant->image)) {
            return $variant->image;
        }

        if ($product->relationLoaded('mainImage') && $product->mainImage && ! empty($product->mainImage->image_path)) {
            return $product->mainImage->image_path;
        }

        if ($product->relationLoaded('productImages')) {
            $firstImage = $product->productImages->first();

            if ($firstImage && ! empty($firstImage->image_path)) {
                return $firstImage->image_path;
            }
        }

        return null;
    }
}