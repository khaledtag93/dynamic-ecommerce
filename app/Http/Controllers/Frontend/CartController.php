<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\CartItem;
use App\Models\Product;
use App\Services\Commerce\AIRecommendationEngine;
use App\Services\Commerce\BehaviorTrackingService;
use App\Services\Analytics\AnalyticsTracker;
use App\Services\Commerce\CouponService;
use App\Services\Commerce\OfferAutomationService;
use App\Services\Commerce\ProductRecommendationService;
use App\Services\Commerce\SmartMerchandisingService;
use App\Services\Frontend\CartService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CartController extends Controller
{
    public function __construct(
        protected CartService $cartService,
        protected CouponService $couponService,
        protected ProductRecommendationService $recommendationService,
        protected SmartMerchandisingService $smartMerchandisingService,
        protected BehaviorTrackingService $behaviorTrackingService,
        protected OfferAutomationService $offerAutomationService,
        protected AIRecommendationEngine $aiRecommendationEngine,
    ) {
    }

    public function index()
    {
        $cart = $this->cartService->summary();
        $this->behaviorTrackingService->track(BehaviorTrackingService::EVENT_VIEW_CART, null, [
            'items_count' => (int) ($cart['items_count'] ?? 0),
            'subtotal' => (float) ($cart['subtotal'] ?? 0),
            'discount' => (float) ($cart['discount'] ?? 0),
            'total' => (float) ($cart['total'] ?? 0),
            'coupon_code' => $cart['coupon_code'] ?? null,
            'product_ids' => $cart['items']->pluck('product_id')->filter()->map(fn ($id) => (int) $id)->unique()->values()->all(),
        ]);
        $upsellProducts = $this->recommendationService->forCart($cart['items'], 3);
        $shippingGoal = null;
        $merchandising = $this->smartMerchandisingService->forCart($cart['items'], 4);
        $behavioralOffers = $this->offerAutomationService->forCart($cart['items'], (float) $cart['subtotal']);
        $aiRecommendations = $this->aiRecommendationEngine->forCart($cart['items'], 4);

        return view('frontend.cart.index', [
            'cart' => $cart,
            'upsellProducts' => $upsellProducts,
            'shippingGoal' => $shippingGoal,
            'recentlyViewedProducts' => $merchandising['recentlyViewed'],
            'personalizedProducts' => $merchandising['recommendedForYou'],
            'offerSignals' => $merchandising['offerSignals'],
            'behavioralOffers' => $behavioralOffers,
            'aiRecommendedProducts' => $aiRecommendations['products'],
            'aiRecommendationInsight' => $aiRecommendations['insight'],
        ]);
    }

    public function store(Request $request, Product $product)
    {
        $data = $request->validate([
            'quantity' => ['nullable', 'integer', 'min:1'],
            'variant_id' => ['nullable', 'integer'],
        ]);

        $product->loadMissing([
            'mainImage',
            'productImages',
            'defaultVariant.attributes.attribute',
            'activeVariants.attributes.attribute',
        ]);

        try {
            $cartItem = $this->cartService->add(
                $product,
                (int) ($data['quantity'] ?? 1),
                $data['variant_id'] ?? null
            );

            $this->behaviorTrackingService->track(BehaviorTrackingService::EVENT_ADD_TO_CART, $product->id, [
                'quantity' => (int) ($data['quantity'] ?? 1),
                'variant_id' => $data['variant_id'] ?? null,
            ]);

            $message = __('Product added to cart successfully.');
            $redirectTo = (string) $request->input('redirect_to', 'back');
            $liveRequested = $request->expectsJson() || $request->header('X-Cart-Add-Live') === '1';

            if ($liveRequested && $redirectTo === 'back') {
                return response()->json([
                    'message' => $message,
                    'item' => [
                        'id' => (int) $cartItem->id,
                        'product_id' => (int) $cartItem->product_id,
                        'variant_id' => $cartItem->product_variant_id ? (int) $cartItem->product_variant_id : null,
                        'quantity' => (int) $cartItem->quantity,
                        'line_total' => round((float) $cartItem->line_total, 2),
                    ],
                    'cart' => [
                        'items_count' => $this->cartService->count(),
                    ],
                ]);
            }

            return match ($redirectTo) {
                'checkout' => redirect()->route('checkout.index')->with('success', $message),
                'cart' => redirect()->route('cart.index')->with('success', $message),
                default => back()->with('success', $message),
            };
        } catch (ValidationException $e) {
            if ($request->expectsJson() || $request->header('X-Cart-Add-Live') === '1') {
                throw $e;
            }

            return back()->withErrors($e->errors())->withInput();
        }
    }

    public function storeBundle(Request $request, Product $product): RedirectResponse
    {
        $data = $request->validate([
            'quantity' => ['nullable', 'integer', 'min:1'],
            'variant_id' => ['nullable', 'integer'],
            'bundle_product_ids' => ['nullable', 'array'],
            'bundle_product_ids.*' => ['integer', 'distinct'],
        ]);

        $selectedIds = collect($data['bundle_product_ids'] ?? [])
            ->map(fn ($id) => (int) $id)
            ->values();

        try {
            DB::transaction(function () use ($product, $data, $selectedIds) {
                $invalidSelection = fn () => ValidationException::withMessages([
                    'cart' => __('A selected bundle item is no longer available. Review your selection.'),
                ]);

                if ($selectedIds->contains((int) $product->id)
                    || $selectedIds->unique()->count() !== $selectedIds->count()) {
                    throw $invalidSelection();
                }

                // Match checkout's cart-before-catalog lock order.
                $this->cartService->itemsForCheckout();
                $products = Product::query()
                    ->whereIn('id', $selectedIds->concat([(int) $product->id])->all())
                    ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                $anchor = $products->get($product->id);
                if (! $anchor || ! $anchor->status) {
                    throw $invalidSelection();
                }

                if ($selectedIds->isNotEmpty()) {
                    $allowedIds = DB::table('product_related')
                        ->where('product_id', $anchor->id)
                        ->whereIn('related_product_id', $selectedIds->all())
                        ->whereIn('relation_type', ['bundle', 'addon'])
                        ->where('is_active', true)
                        ->lockForUpdate()->pluck('related_product_id')
                        ->map(fn ($id) => (int) $id)->unique();
                    foreach ($selectedIds as $id) {
                        if (! $allowedIds->contains($id) || ! $products->get($id)?->status) {
                            throw $invalidSelection();
                        }
                    }
                }

                $relations = ['mainImage', 'productImages', 'defaultVariant.attributes.attribute', 'activeVariants.attributes.attribute'];
                $anchor->load($relations);
                $mainItem = $this->cartService->add($anchor, (int) ($data['quantity'] ?? 1), $data['variant_id'] ?? null);
                $extras = [];
                foreach ($selectedIds as $id) {
                    $extra = $products->get($id);
                    $extra->load($relations);
                    $extras[] = $this->cartService->add($extra, 1);
                }

                $this->behaviorTrackingService->track(BehaviorTrackingService::EVENT_ADD_TO_CART, $anchor->id, [
                    'quantity' => (int) ($data['quantity'] ?? 1),
                    'variant_id' => $mainItem->product_variant_id,
                ]);
                foreach ($extras as $item) {
                    $this->behaviorTrackingService->track(BehaviorTrackingService::EVENT_ADD_TO_CART, (int) $item->product_id, [
                        'quantity' => 1, 'variant_id' => $item->product_variant_id, 'flow' => 'bundle_extra',
                    ]);
                }
            });

            $message = $selectedIds->isNotEmpty()
                ? __('Bundle added to cart successfully.')
                : __('Main product added to cart successfully.');

            $redirectTo = (string) $request->input('redirect_to', 'cart');

            return match ($redirectTo) {
                'checkout' => redirect()->route('checkout.index')->with('success', $message),
                'back' => back()->with('success', $message),
                default => redirect()->route('cart.index')->with('success', $message),
            };
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors())->withInput();
        }
    }

    public function update(Request $request, CartItem $cartItem)
    {
        $data = $request->validate([
            'quantity' => ['required', 'integer', 'min:1'],
        ]);

        $updatedItem = $this->cartService->updateQuantity(
            $cartItem->load(['product', 'variant']),
            (int) $data['quantity']
        );

        if ($request->expectsJson() || $request->header('X-Cart-Live') === '1') {
            $summary = $this->cartService->summary();

            return response()->json([
                'message' => __('Cart updated successfully.'),
                'item' => [
                    'id' => (int) $updatedItem->id,
                    'quantity' => (int) $updatedItem->quantity,
                    'line_total' => round((float) $updatedItem->line_total, 2),
                ],
                'cart' => $this->cartSummaryPayload($summary),
                'coupon' => $summary['coupon'] ? [
                    'code' => (string) $summary['coupon_code'],
                    'label' => (string) $summary['coupon_label'],
                ] : null,
            ]);
        }

        return back()->with('success', __('Cart updated successfully.'));
    }

    public function destroy(CartItem $cartItem): RedirectResponse
    {
        $this->behaviorTrackingService->track(BehaviorTrackingService::EVENT_REMOVE_FROM_CART, (int) $cartItem->product_id, ['quantity' => (int) $cartItem->quantity]);
        $this->cartService->remove($cartItem);

        return back()->with('success', __('Item removed from cart.'));
    }

    public function applyCoupon(Request $request)
    {
        $data = $request->validate([
            'coupon_code' => ['required', 'string', 'max:50'],
        ]);

        $summary = $this->cartService->summary();

        try {
            $coupon = $this->couponService->applyFromCode($data['coupon_code'], (float) $summary['subtotal']);
            $message = __('Coupon :code applied successfully.', ['code' => $coupon->code]);

            if ($request->expectsJson() || $request->header('X-Cart-Coupon-Live') === '1') {
                $updatedSummary = $this->cartService->summary();

                return response()->json([
                    'message' => $message,
                    'coupon' => [
                        'code' => (string) $updatedSummary['coupon_code'],
                        'label' => (string) $updatedSummary['coupon_label'],
                    ],
                    'cart' => $this->cartSummaryPayload($updatedSummary),
                ]);
            }

            return back()->with('success', $message);
        } catch (ValidationException $e) {
            if ($request->expectsJson() || $request->header('X-Cart-Coupon-Live') === '1') {
                throw $e;
            }

            return back()->withErrors($e->errors())->withInput();
        }
    }

    public function removeCoupon(Request $request)
    {
        $this->couponService->remove();
        $message = __('Coupon removed from cart.');

        if ($request->expectsJson() || $request->header('X-Cart-Coupon-Live') === '1') {
            $summary = $this->cartService->summary();

            return response()->json([
                'message' => $message,
                'coupon' => null,
                'cart' => $this->cartSummaryPayload($summary),
            ]);
        }

        return back()->with('status', $message);
    }

    protected function cartSummaryPayload(array $summary): array
    {
        return [
            'items_count' => (int) $summary['items_count'],
            'subtotal' => (float) $summary['subtotal'],
            'coupon_discount' => (float) ($summary['coupon_discount'] ?? 0),
            'promotion_discount' => (float) ($summary['promotion_discount'] ?? 0),
            'discount' => (float) $summary['discount'],
            'shipping' => (float) $summary['shipping'],
            'tax' => (float) $summary['tax'],
            'total' => (float) $summary['total'],
        ];
    }
}
