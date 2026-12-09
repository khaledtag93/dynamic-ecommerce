<?php

namespace App\Services\Commerce;

use App\Models\Order;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\User;
use App\Services\Frontend\CartService;
use App\Support\StorePolicyContent;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class MerchantSaleReviewService
{
    public function __construct(
        private CartService $cart,
        private InventoryAvailabilityService $inventory,
        private ShippingService $shipping,
        private PaymentService $payments,
        private PurchaseSettlementService $settlements,
        private StoreSettingsService $settings,
    ) {}

    public static function canReview(User $user): bool
    {
        return $user->hasPermission('settings.manage')
            && $user->hasPermission('catalog.manage')
            && $user->hasPermission('payments.settings');
    }

    public function operationalTasks(User $user): array
    {
        $tasks = [];
        if ($user->hasPermission('orders.view')) {
            $tasks[] = [
                'id'=>'orders', 'label'=>__('Orders needing action'),
                'count'=>Order::query()->whereIn('status', [Order::STATUS_PENDING, Order::STATUS_PROCESSING])->count(),
                'url'=>route('admin.orders.index', ['queue'=>'action']),
            ];
        }
        if ($user->hasPermission('purchasing.settlements.manage')) {
            $query = $this->settlements->withCurrentPayableEvidence(Purchase::query());
            $tasks[] = [
                'id'=>'supplier-due', 'label'=>__('Supplier payments due'),
                'count'=>$this->settlements->onlyOutstanding($query)->count(),
                'url'=>route('admin.purchases.index', ['status'=>'settlement_due']),
            ];
        }
        return $tasks;
    }

    public function review(Request $request): array
    {
        abort_unless(self::canReview($request->user()), 403);

        $search = mb_substr(trim((string) $request->string('review_search')), 0, 100);
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';
        $products = Product::query()->with('translations')
            ->when($search !== '', fn ($q) => $q->where(fn ($inner) => $inner
                ->where('name','like',$like)->orWhere('sku','like',$like)))
            ->orderByDesc('status')->orderBy('id')->limit(30)->get();

        $settings = $this->settings->all(false);
        $policies = StorePolicyContent::availability($settings);
        $methods = $this->shipping->methodOptions();
        $paymentOptions = $this->payments->paymentOptionsForCheckout();
        $input = [];
        $errors = [];
        $selected = null;
        $result = null;
        $validator = validator($request->query(), [
            'review_product'=>['nullable','integer','min:1'],
            'review_variant'=>['nullable','integer','min:1'],
            'review_delivery'=>['nullable','string','max:60'],
            'review_city'=>['nullable','string','max:120'],
            'review_country'=>['nullable','string','max:120'],
            'review_payment'=>['nullable','string','max:60'],
        ]);
        if ($validator->fails()) {
            $errors = $validator->errors()->all();
        } else {
            $input = $validator->validated();
            if (isset($input['review_product'])) {
                $selected = Product::query()->with(['translations','activeVariants'])->find($input['review_product']);
                if (! $selected) {
                    $errors[] = __('The selected product is no longer available.');
                }
            }
        }

        if (! $selected && $request->query('review_run') === '1' && ! $errors) {
            $errors[] = __('Select product');
        }
        if ($selected && $request->query('review_run') === '1' && ! $errors) {
            try {
                if ($selected->has_variants && ! isset($input['review_variant'])) {
                    throw ValidationException::withMessages(['review_variant'=>__('Select variant')]);
                }
                if (! $selected->has_variants && isset($input['review_variant'])) {
                    throw ValidationException::withMessages(['review_variant'=>__('The selected product option is no longer available.')]);
                }
                $variant = $this->cart->resolvePurchaseVariant($selected, isset($input['review_variant']) ? (int)$input['review_variant'] : null);
                $stock = $this->inventory->sellableQuantity($selected, $variant);
                if ($stock < 1) {
                    throw ValidationException::withMessages(['cart'=>__('This product is currently out of stock.')]);
                }
                $price = (float) ($variant ? $variant->current_price : $selected->current_price);
                if (! array_key_exists($input['review_payment'] ?? '', $paymentOptions)) {
                    throw ValidationException::withMessages(['review_payment'=>__('Choose an available payment method.')]);
                }
                $quote = $this->shipping->quote($input['review_delivery'] ?? '', $input['review_city'] ?? '', $input['review_country'] ?? '', $price, 0);
                $result = [
                    'product'=>$selected->name, 'variant'=>$variant?->sku, 'stock'=>$stock,
                    'price'=>number_format($price, 2, '.', ''),
                    'shipping'=>number_format($quote['amount'], 2, '.', ''),
                    'method'=>$quote['method_name'], 'zone'=>$quote['zone_name'],
                    'payment'=>$paymentOptions[$input['review_payment']]['label'],
                ];
            } catch (ValidationException $e) {
                $errors = $e->validator->errors()->all();
            }
        }

        return compact('search','products','selected','input','errors','result','policies','methods','paymentOptions');
    }
}
