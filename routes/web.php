<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Illuminate\Http\Request;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\CouponController as AdminCouponController;
use App\Http\Controllers\Admin\CustomerController as AdminCustomerController;
use App\Http\Controllers\Admin\DeliveryController;
use App\Http\Controllers\Admin\EmployeeController;
use App\Http\Controllers\Admin\AttendanceController;
use App\Http\Controllers\Admin\AttendanceCorrectionController;
use App\Http\Controllers\Admin\LeaveController;
use App\Http\Controllers\Admin\LeaveTypeController;
use App\Http\Controllers\Admin\CompensationController;
use App\Http\Controllers\Admin\PayrollController;
use App\Http\Controllers\Admin\WorkShiftController;
use App\Http\Controllers\Admin\DeployCenterController;
use App\Http\Controllers\Admin\AnalyticsController;
use App\Http\Controllers\Admin\DashBoardController;
use App\Http\Controllers\Admin\GrowthController;
use App\Http\Controllers\Admin\ImportController;
use App\Http\Controllers\Admin\PermissionController;
use App\Http\Controllers\Admin\PaymentSettingsController;
use App\Http\Controllers\Admin\NotificationController as AdminNotificationController;
use App\Http\Controllers\Admin\NotificationCenterController;
use App\Http\Controllers\Admin\SafeRuntimeEvidenceController;
use App\Http\Controllers\Admin\QasCommerceEvidenceController;
use App\Http\Controllers\Admin\InventoryController;
use App\Http\Controllers\Admin\PaymentController;
use App\Http\Controllers\Admin\PosController;
use App\Http\Controllers\Admin\PromotionController;
use App\Http\Controllers\Admin\PurchaseController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\MerchantControlCenterController;
use App\Http\Controllers\Admin\ShippingSettingsController;
use App\Http\Controllers\Admin\SupplierController;
use App\Http\Controllers\Admin\WhatsAppSettingsController;
use App\Http\Controllers\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Admin\ReturnRequestController as AdminReturnRequestController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\ProductReviewController;
use App\Http\Controllers\Admin\SupportCaseController as AdminSupportCaseController;
use App\Http\Controllers\Frontend\CartController;
use App\Http\Controllers\Frontend\AccountController;
use App\Http\Controllers\Frontend\AddressBookController;
use App\Http\Controllers\Frontend\CheckoutController;
use App\Http\Controllers\Frontend\FrontendController;
use App\Http\Controllers\Frontend\ProductController as FrontendProductController;
use App\Http\Controllers\Frontend\ProductReviewController as FrontendProductReviewController;
use App\Http\Controllers\Frontend\NotificationController as FrontendNotificationController;
use App\Http\Controllers\Frontend\PaymobController;
use App\Http\Controllers\Frontend\ReturnController;
use App\Http\Controllers\Frontend\SupportController;
use App\Http\Controllers\Frontend\ContentPageController;
use App\Http\Controllers\Admin\ContentSettingsController;
use App\Http\Controllers\Admin\CostCalculatorController;
use App\Http\Controllers\HomeController;
use App\Http\Livewire\Admin\Attribute\Index as AttributeIndex;
use App\Http\Livewire\Admin\Attribute\Values as AttributeValues;
use App\Http\Livewire\Admin\Brand\Index as BrandIndex;

Auth::routes();

// Customer-only, soft verification. Do not activate the global verified gate.
Route::get('/email/verify', [\App\Http\Controllers\Auth\VerificationController::class, 'show'])->name('verification.notice');
Route::get('/email/verify/{id}/{hash}', [\App\Http\Controllers\Auth\VerificationController::class, 'verify'])->name('verification.verify');
Route::post('/email/resend', [\App\Http\Controllers\Auth\VerificationController::class, 'resend'])->name('verification.resend');

Route::get('/ping', function () {
    return response()->json([
        'ok' => true,
        'message' => 'web pong',
    ]);
})->withoutMiddleware([
    \App\Http\Middleware\EncryptCookies::class,
    \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
    \Illuminate\Session\Middleware\StartSession::class,
    \App\Http\Middleware\SetLocale::class,
    \Illuminate\View\Middleware\ShareErrorsFromSession::class,
    \App\Http\Middleware\VerifyCsrfToken::class,
    \Illuminate\Routing\Middleware\SubstituteBindings::class,
]);


Route::get('/locale/{locale}', function (Request $request, string $locale) {
    abort_unless(in_array($locale, ['en', 'ar'], true), 404);

    session(['locale' => $locale]);

    $fallback = url()->previous() ?: route('frontend.home');
    $requestedRedirect = $request->query('redirect');
    $redirectTarget = $fallback;

    if (is_string($requestedRedirect) && $requestedRedirect !== '') {
        $parts = parse_url($requestedRedirect);

        if (is_array($parts)) {
            $hasAuthority = isset($parts['scheme'])
                || isset($parts['host'])
                || isset($parts['user'])
                || isset($parts['pass']);

            $isSafeRelativePath = !$hasAuthority
                && str_starts_with($requestedRedirect, '/')
                && !str_starts_with($requestedRedirect, '//');

            if ($isSafeRelativePath) {
                $redirectTarget = $requestedRedirect;
            } elseif (
                isset($parts['scheme'], $parts['host'])
                && !isset($parts['user'], $parts['pass'])
                && in_array(strtolower($parts['scheme']), ['http', 'https'], true)
            ) {
                $requestOrigin = parse_url($request->getSchemeAndHttpHost());

                $sameScheme = isset($requestOrigin['scheme'])
                    && strcasecmp($parts['scheme'], $requestOrigin['scheme']) === 0;
                $sameHost = isset($requestOrigin['host'])
                    && strcasecmp($parts['host'], $requestOrigin['host']) === 0;
                $samePort = ($parts['port'] ?? null) === ($requestOrigin['port'] ?? null);

                if ($sameScheme && $sameHost && $samePort) {
                    $redirectTarget = $requestedRedirect;
                }
            }
        }
    }

    return redirect()->to($redirectTarget);
})->name('locale.switch');

/*
|--------------------------------------------------------------------------
| Storefront
|--------------------------------------------------------------------------
*/
Route::get('/', [FrontendController::class, 'index'])->name('frontend.home');
Route::get('/search', [FrontendController::class, 'search'])->name('frontend.search');
Route::get('/category/{id}', [FrontendController::class, 'showCategoryProducts'])->name('category.products');
Route::get('/products/{product:slug}', [FrontendProductController::class, 'show'])->name('frontend.products.show');
Route::get('/contact', [ContentPageController::class, 'contact'])->name('frontend.contact');
Route::get('/privacy-policy', [ContentPageController::class, 'privacy'])->name('frontend.privacy');
Route::get('/terms-and-conditions', [ContentPageController::class, 'terms'])->name('frontend.terms');
Route::get('/refund-policy', [ContentPageController::class, 'refund'])->name('frontend.refund');
Route::get('/shipping-policy', [ContentPageController::class, 'shipping'])->name('frontend.shipping');

Route::get('/cart', [CartController::class, 'index'])->name('cart.index');
Route::post('/cart/coupon', [CartController::class, 'applyCoupon'])->name('cart.coupon.apply');
Route::delete('/cart/coupon', [CartController::class, 'removeCoupon'])->name('cart.coupon.remove');
Route::post('/cart/{product}', [CartController::class, 'store'])->name('cart.store');
Route::post('/cart/{product}/bundle', [CartController::class, 'storeBundle'])->name('cart.bundle.store');
Route::patch('/cart/items/{cartItem}', [CartController::class, 'update'])->name('cart.update');
Route::delete('/cart/items/{cartItem}', [CartController::class, 'destroy'])->name('cart.destroy');

Route::middleware('auth')->group(function () {
    Route::get('/account', [AccountController::class, 'index'])->name('account.index');
    Route::patch('/account/profile', [AccountController::class, 'updateProfile'])->name('account.profile.update');
    Route::patch('/account/password', [AccountController::class, 'updatePassword'])->name('account.password.update');
    Route::get('/account/email/confirm/{id}/{nonce}', [\App\Http\Controllers\Frontend\PendingEmailController::class, 'show'])->name('account.email.confirm');
    Route::post('/account/email/confirm/{id}/{nonce}', [\App\Http\Controllers\Frontend\PendingEmailController::class, 'confirm'])->name('account.email.commit');
    Route::post('/account/email/resend', [\App\Http\Controllers\Frontend\PendingEmailController::class, 'resend'])->name('account.email.resend');
    Route::post('/account/email/cancel', [\App\Http\Controllers\Frontend\PendingEmailController::class, 'cancel'])->name('account.email.cancel');
    Route::get('/account/addresses', [AddressBookController::class, 'index'])->name('account.addresses.index');
    Route::get('/account/addresses/new', [AddressBookController::class, 'create'])->name('account.addresses.create');
    Route::post('/account/addresses', [AddressBookController::class, 'store'])->name('account.addresses.store');
    Route::get('/account/addresses/{address}/edit', [AddressBookController::class, 'edit'])->name('account.addresses.edit');
    Route::patch('/account/addresses/{address}', [AddressBookController::class, 'update'])->name('account.addresses.update');
    Route::delete('/account/addresses/{address}', [AddressBookController::class, 'destroy'])->name('account.addresses.destroy');

    Route::post('/products/{product:slug}/review', [FrontendProductReviewController::class, 'store'])->name('reviews.store');
    Route::delete('/products/{product:slug}/review', [FrontendProductReviewController::class, 'destroy'])->name('reviews.destroy');

    Route::get('/checkout', [CheckoutController::class, 'index'])->name('checkout.index');
    Route::post('/checkout/shipping-quote', [CheckoutController::class, 'shippingQuote'])->name('checkout.shipping-quote');
    Route::post('/checkout', [CheckoutController::class, 'store'])->name('checkout.store');
    Route::get('/orders', [CheckoutController::class, 'orders'])->name('orders.index');
    Route::get('/orders/{order}', [CheckoutController::class, 'showOrder'])->name('orders.show');
    Route::get('/orders/{order}/receipt', [CheckoutController::class, 'receipt'])->name('orders.receipt');
    Route::patch('/orders/{order}/cancel', [CheckoutController::class, 'cancelOrder'])->name('orders.cancel');

    Route::get('/order-success/{order}', [CheckoutController::class, 'success'])->name('orders.success');

    Route::get('/returns', [ReturnController::class, 'index'])->name('returns.index');
    Route::get('/orders/{order}/return', [ReturnController::class, 'create'])->name('returns.create');
    Route::post('/orders/{order}/return', [ReturnController::class, 'store'])->name('returns.store');
    Route::get('/returns/{returnRequest}', [ReturnController::class, 'show'])->name('returns.show');
    Route::patch('/returns/{returnRequest}/cancel', [ReturnController::class, 'cancel'])->name('returns.cancel');

    Route::get('/support', [SupportController::class, 'index'])->name('support.index');
    Route::get('/support/new', [SupportController::class, 'create'])->name('support.create');
    Route::post('/support', [SupportController::class, 'store'])->name('support.store');
    Route::get('/support/{supportCase}', [SupportController::class, 'show'])->name('support.show');
    Route::post('/support/{supportCase}/reply', [SupportController::class, 'reply'])->name('support.reply');

    Route::get('/notifications', [FrontendNotificationController::class, 'index'])->name('notifications.index');
    Route::patch('/notifications/read-all', [FrontendNotificationController::class, 'markAllRead'])->name('notifications.read-all');
    Route::patch('/notifications/{notification}/read', [FrontendNotificationController::class, 'markRead'])->name('notifications.read');
    Route::get('/payments/paymob/{order}/redirect', [PaymobController::class, 'redirect'])->name('payments.paymob.redirect');
    Route::get('/payments/paymob/{order}/result', [PaymobController::class, 'result'])->name('payments.paymob.result');
});

Route::match(['get', 'post'], '/payments/paymob/callback', [PaymobController::class, 'callback'])->name('payments.paymob.callback');

Route::get('/home', [HomeController::class, 'index'])->name('home');

Route::get('/branding-media/{path}', function (string $path) {
    $path = trim(str_replace('\\', '/', $path), '/');
    abort_if($path === '' || str_contains($path, '..'), 404);

    if (!Storage::disk('public')->exists($path)) {
        abort(404);
    }

    $stream = Storage::disk('public')->readStream($path);
    abort_unless($stream !== false, 404);

    $mimeType = Storage::disk('public')->mimeType($path) ?: 'application/octet-stream';
    $lastModified = Storage::disk('public')->lastModified($path);
    $etag = md5($path.'|'.$lastModified);

    return response()->stream(function () use ($stream) {
        fpassthru($stream);
        if (is_resource($stream)) {
            fclose($stream);
        }
    }, 200, [
        'Content-Type' => $mimeType,
        'Cache-Control' => 'public, max-age=31536000, immutable',
        'ETag' => $etag,
        'Last-Modified' => gmdate('D, d M Y H:i:s', $lastModified).' GMT',
        'Content-Disposition' => 'inline; filename="'.basename($path).'"',
    ]);
})->where('path', '.*')->name('branding.media');


/*
|--------------------------------------------------------------------------
| Admin
|--------------------------------------------------------------------------
*/
Route::prefix('admin')
    ->middleware(['web', 'auth', 'isAdmin'])
    ->name('admin.')
    ->group(function () {
        Route::get('/qa/commerce-evidence', QasCommerceEvidenceController::class)
            ->middleware('throttle:30,1')->name('qa.commerce-evidence');
        Route::get('/', fn () => redirect()->route('admin.dashboard'));
        Route::middleware('permission:dashboard.view')->get('/dashboard', [DashBoardController::class, 'index'])->name('dashboard');
        Route::controller(AnalyticsController::class)->group(function () {
            Route::middleware('permission:analytics.revenue.view')->group(function () {
                Route::get('/analytics', 'index')->name('analytics.index');
                Route::get('/analytics/offers', 'offers')->name('analytics.offers');
                Route::get('/analytics/products/{product}', 'product')->name('analytics.products.show');
            });
            Route::middleware('permission:analytics.growth.view')->get('/analytics/growth', 'growth')->name('analytics.growth');
        });
        Route::middleware('permission:growth.view')->controller(GrowthController::class)->group(function () {
            Route::get('/growth', 'index')->name('growth.index');
            Route::get('/growth/content', 'content')->name('growth.content');
            Route::get('/growth/operations', 'operations')->name('growth.operations');
            Route::get('/growth/insights', 'insights')->middleware('permission:analytics.growth.view')->name('growth.insights');
        });

        Route::middleware('permission:growth.manage')->controller(GrowthController::class)->group(function () {
            Route::put('/growth/settings', 'updateSettings')->name('growth.settings.update');
            Route::post('/growth/run-now', 'runNow')->name('growth.run-now');
            Route::post('/growth/validation-demo/seed', 'seedValidationDemo')->name('growth.validation-demo.seed');
            Route::delete('/growth/validation-demo', 'clearValidationDemo')->name('growth.validation-demo.clear');

            Route::get('/growth/campaigns/create', 'createCampaign')->name('growth.campaigns.create');
            Route::post('/growth/campaigns', 'storeCampaign')->name('growth.campaigns.store');
            Route::get('/growth/campaigns/{campaign}/edit', 'editCampaign')->name('growth.campaigns.edit');
            Route::put('/growth/campaigns/{campaign}', 'updateCampaign')->name('growth.campaigns.update');
            Route::delete('/growth/campaigns/{campaign}', 'destroyCampaign')->name('growth.campaigns.destroy');
            Route::patch('/growth/campaigns/{campaign}/toggle', 'toggleCampaign')->name('growth.campaigns.toggle');
            Route::patch('/growth/campaigns/{campaign}/toggle-messaging', 'toggleCampaignMessaging')->name('growth.campaigns.toggle-messaging');

            Route::get('/growth/rules/create', 'createRule')->name('growth.rules.create');
            Route::post('/growth/rules', 'storeRule')->name('growth.rules.store');
            Route::get('/growth/rules/{rule}/edit', 'editRule')->name('growth.rules.edit');
            Route::put('/growth/rules/{rule}', 'updateRule')->name('growth.rules.update');
            Route::delete('/growth/rules/{rule}', 'destroyRule')->name('growth.rules.destroy');
            Route::patch('/growth/rules/{rule}/toggle', 'toggleRule')->name('growth.rules.toggle');

            Route::get('/growth/templates/create', 'createTemplate')->name('growth.templates.create');
            Route::post('/growth/templates', 'storeTemplate')->name('growth.templates.store');
            Route::get('/growth/templates/{template}/edit', 'editTemplate')->name('growth.templates.edit');
            Route::put('/growth/templates/{template}', 'updateTemplate')->name('growth.templates.update');
            Route::delete('/growth/templates/{template}', 'destroyTemplate')->name('growth.templates.destroy');

            Route::get('/growth/segments/create', 'createSegment')->name('growth.segments.create');
            Route::post('/growth/segments', 'storeSegment')->name('growth.segments.store');
            Route::get('/growth/segments/{segment}/edit', 'editSegment')->name('growth.segments.edit');
            Route::put('/growth/segments/{segment}', 'updateSegment')->name('growth.segments.update');
            Route::delete('/growth/segments/{segment}', 'destroySegment')->name('growth.segments.destroy');

            Route::get('/growth/experiments/create', 'createExperiment')->name('growth.experiments.create');
            Route::post('/growth/experiments', 'storeExperiment')->name('growth.experiments.store');
            Route::get('/growth/experiments/{experiment}/edit', 'editExperiment')->name('growth.experiments.edit');
            Route::put('/growth/experiments/{experiment}', 'updateExperiment')->name('growth.experiments.update');
            Route::delete('/growth/experiments/{experiment}', 'destroyExperiment')->name('growth.experiments.destroy');
            Route::patch('/growth/experiments/{experiment}/toggle', 'toggleExperiment')->name('growth.experiments.toggle');

            Route::patch('/growth/deliveries/{delivery}/retry', 'retryDelivery')->name('growth.deliveries.retry');
        });

        Route::middleware('permission:catalog.manage')->group(function () {
            Route::controller(CategoryController::class)->group(function () {
                Route::get('/categories', 'index')->name('categories.index');
                Route::get('/categories/create', 'create')->name('categories.create');
                Route::post('/categories', 'store')->name('categories.store');
                Route::get('/categories/{category}/edit', 'edit')->name('categories.edit');
                Route::put('/categories/{category}', 'update')->name('categories.update');
                Route::delete('/categories/{category}', 'destroy')->name('categories.destroy');
            });

            Route::livewire('/brands', BrandIndex::class)->name('brands.index');

            Route::controller(ProductController::class)->group(function () {
                Route::get('/products', 'index')->name('products.index');
                Route::get('/products/create', 'create')->name('products.create');
                Route::get('/products/{product}/edit', 'edit')->name('products.edit');
            });

            Route::livewire('/attributes', AttributeIndex::class)->name('attributes.index');
            Route::livewire('/attributes/{id}/values', AttributeValues::class)->name('attributes.values');
        });

        Route::middleware('permission:reviews.manage')->controller(ProductReviewController::class)->group(function () {
            Route::get('/reviews', 'index')->name('reviews.index');
            Route::patch('/reviews/{review}/moderate', 'moderate')->name('reviews.moderate');
        });

        Route::middleware('permission:orders.view')->group(function () {
            Route::controller(AdminOrderController::class)->group(function () {
                Route::get('/orders', 'index')->name('orders.index');
                Route::get('/orders/{order}', 'show')->name('orders.show');
                Route::get('/orders/{order}/receipt', 'receipt')->name('orders.receipt');
            });
            Route::get('/returns', [AdminReturnRequestController::class, 'index'])->name('returns.index');
            Route::get('/returns/{returnRequest}', [AdminReturnRequestController::class, 'show'])->name('returns.show');
        });
        Route::middleware('permission:orders.manage')->group(function () {
            Route::controller(AdminOrderController::class)->group(function () {
                Route::patch('/orders/{order}/status', 'updateStatus')->name('orders.update-status');
                Route::patch('/orders/{order}/quick-status', 'quickStatus')->name('orders.quick-status');
                Route::post('/orders/{order}/refund', 'refund')->name('orders.refund');
                Route::delete('/orders/{order}', 'destroy')->name('orders.destroy');
            });
            Route::patch('/returns/{returnRequest}/approve', [AdminReturnRequestController::class, 'approve'])->name('returns.approve');
            Route::patch('/returns/{returnRequest}/reject', [AdminReturnRequestController::class, 'reject'])->name('returns.reject');
            Route::patch('/returns/{returnRequest}/receive', [AdminReturnRequestController::class, 'receive'])->name('returns.receive');
            Route::patch('/returns/{returnRequest}/complete', [AdminReturnRequestController::class, 'complete'])->name('returns.complete');
        });

        Route::middleware('permission:pos.shifts.review')->controller(PosController::class)->group(function () {
            Route::get('/pos/shifts', 'shifts')->name('pos.shifts.index');
        });

        Route::middleware('permission:pos.manage')->controller(PosController::class)->group(function () {
            Route::get('/pos', 'index')->name('pos.index');
            Route::get('/pos/lookups/products', 'productLookup')->name('pos.lookups.products');
            Route::get('/pos/lookups/customers', 'customerLookup')->name('pos.lookups.customers');
            Route::post('/pos/shifts/open', 'openShift')->name('pos.shifts.open');
            Route::post('/pos/shifts/{posCashShift}/close', 'closeShift')->name('pos.shifts.close');
            Route::post('/pos/carts/{posCart}/customers/{user}', 'attachCustomer')->name('pos.customer.attach');
            Route::delete('/pos/carts/{posCart}/customer', 'detachCustomer')->name('pos.customer.detach');
            Route::post('/pos/carts/{posCart}/scan', 'scan')->name('pos.scan');
            Route::post('/pos/carts/{posCart}/products/{product}', 'addCatalogItem')->name('pos.catalog.add');
            Route::patch('/pos/carts/{posCart}/items/{posCartItem}', 'updateQuantity')->name('pos.items.update');
            Route::patch('/pos/carts/{posCart}/items/{posCartItem}/discount', 'updateItemDiscount')->middleware('permission:pos.discount')->name('pos.items.discount.update');
            Route::delete('/pos/carts/{posCart}/items/{posCartItem}/discount', 'clearItemDiscount')->name('pos.items.discount.destroy');
            Route::delete('/pos/carts/{posCart}/items/{posCartItem}', 'removeItem')->name('pos.items.destroy');
            Route::patch('/pos/carts/{posCart}/discount', 'updateCartDiscount')->middleware('permission:pos.discount')->name('pos.discount.update');
            Route::delete('/pos/carts/{posCart}/discount', 'clearCartDiscount')->name('pos.discount.destroy');
            Route::delete('/pos/carts/{posCart}', 'clear')->name('pos.clear');
            Route::post('/pos/carts/{posCart}/hold', 'hold')->name('pos.hold');
            Route::post('/pos/carts/{posCart}/resume', 'resume')->name('pos.resume');
            Route::delete('/pos/carts/{posCart}/held', 'discardHeld')->name('pos.held.destroy');
            Route::post('/pos/carts/{posCart}/checkout', 'checkout')->name('pos.checkout');
            Route::get('/pos/sales/{order}', 'sale')->name('pos.sales.show');
            Route::post('/pos/sales/{order}/return', 'processReturn')->middleware('permission:pos.return')->name('pos.sales.return');
        });

        Route::middleware('permission:customers.manage')->group(function () {
            Route::controller(AdminCustomerController::class)->group(function () {
                Route::get('/customers', 'index')->name('customers.index');
                Route::get('/customers/{user}/statement', 'statement')->name('customers.statement');
                Route::get('/customers/{user}/statement/print', 'statementPrint')->name('customers.statement.print');
                Route::get('/customers/{user}/statement/export', 'statementExport')->name('customers.statement.export');
                Route::get('/customers/{user}', 'show')->name('customers.show');
                Route::patch('/customers/{user}/role', 'updateRole')->name('customers.update-role');
            });
        });

        Route::controller(PurchaseController::class)->group(function () {
            Route::middleware('permission:inventory.manage,purchasing.settlements.manage')->group(function () {
                Route::get('/purchases', 'index')->name('purchases.index');
                Route::get('/purchases/{purchase}', 'show')->whereNumber('purchase')->name('purchases.show');
            });
            Route::middleware('permission:purchasing.settlements.manage')->group(function () {
                Route::post('/purchases/{purchase}/settlements', 'recordSettlement')->name('purchases.settlements.store');
                Route::post('/purchases/{purchase}/settlements/{purchaseSettlement}/void', 'voidSettlement')->name('purchases.settlements.void');
            });
        });

        Route::middleware('permission:inventory.manage')->group(function () {
            Route::controller(SupplierController::class)->group(function () {
                Route::get('/suppliers', 'index')->name('suppliers.index');
                Route::get('/suppliers/create', 'create')->name('suppliers.create');
                Route::post('/suppliers', 'store')->name('suppliers.store');
                Route::get('/suppliers/{supplier}/edit', 'edit')->name('suppliers.edit');
                Route::put('/suppliers/{supplier}', 'update')->name('suppliers.update');
                Route::delete('/suppliers/{supplier}', 'destroy')->name('suppliers.destroy');
            });

            Route::controller(PurchaseController::class)->group(function () {
                Route::get('/purchases/create', 'create')->name('purchases.create');
                Route::post('/purchases', 'store')->name('purchases.store');
                Route::get('/purchases/{purchase}/receiving', 'receiving')->name('purchases.receiving');
                Route::post('/purchases/{purchase}/receiving/scan', 'scanReceiving')->name('purchases.receiving.scan');
                Route::post('/purchases/{purchase}/receiving/items/{purchaseItem}/undo', 'undoReceiving')->name('purchases.receiving.undo');
                Route::post('/purchases/{purchase}/receive-verified', 'receiveVerified')->name('purchases.receive-verified');
                Route::post('/purchases/{purchase}/receive-partial', 'receivePartial')->name('purchases.receive-partial');
                Route::post('/purchases/{purchase}/receipts/{purchaseReceipt}/reverse', 'reverseReceipt')->name('purchases.receipts.reverse');
                Route::post('/purchases/{purchase}/cancel', 'cancel')->name('purchases.cancel');
                Route::post('/purchases/{purchase}/receive', 'receive')->name('purchases.receive');
            });

            Route::get('/inventory', [InventoryController::class, 'index'])->name('inventory.index');
            Route::get('/inventory/scan', [InventoryController::class, 'scanForm'])->name('inventory.scan');
            Route::get('/inventory/labels/{product}', [InventoryController::class, 'labelPrint'])->name('inventory.labels');
            Route::get('/inventory/adjust', [InventoryController::class, 'adjustForm'])->name('inventory.adjust');
            Route::post('/inventory/adjust', [InventoryController::class, 'adjust'])->name('inventory.adjust.store');

            Route::controller(CostCalculatorController::class)->group(function () {
                Route::get('/cost-calculator', 'index')->name('cost-calculator.index');
                Route::post('/cost-calculator/materials', 'storeMaterial')->name('cost-calculator.materials.store');
                Route::delete('/cost-calculator/materials/{material}', 'destroyMaterial')->name('cost-calculator.materials.destroy');
                Route::post('/cost-calculator/save', 'saveProductCost')->name('cost-calculator.save');
            });
        });

        Route::middleware('permission:promotions.manage')->group(function () {
            Route::controller(PromotionController::class)->group(function () {
                Route::get('/promotions', 'index')->name('promotions.index');
                Route::get('/promotions/create', 'create')->name('promotions.create');
                Route::post('/promotions', 'store')->name('promotions.store');
                Route::get('/promotions/{promotion}/edit', 'edit')->name('promotions.edit');
                Route::put('/promotions/{promotion}', 'update')->name('promotions.update');
                Route::delete('/promotions/{promotion}', 'destroy')->name('promotions.destroy');
            });

            Route::controller(AdminCouponController::class)->group(function () {
                Route::get('/coupons', 'index')->name('coupons.index');
                Route::get('/coupons/create', 'create')->name('coupons.create');
                Route::post('/coupons', 'store')->name('coupons.store');
                Route::get('/coupons/{coupon}/edit', 'edit')->name('coupons.edit');
                Route::put('/coupons/{coupon}', 'update')->name('coupons.update');
                Route::delete('/coupons/{coupon}', 'destroy')->name('coupons.destroy');
            });
        });

        Route::get('/settings/control', MerchantControlCenterController::class)
            ->middleware('permission:settings.manage,payments.settings,permissions.manage,deploy.manage,imports.manage')
            ->name('settings.control');

        Route::middleware('permission:settings.manage')->group(function () {
            Route::get('/branding', [SettingController::class, 'edit'])->name('settings.branding');
            Route::put('/branding', [SettingController::class, 'update'])->name('settings.branding.update');
            Route::get('/content', [ContentSettingsController::class, 'edit'])->name('settings.content');
            Route::put('/content', [ContentSettingsController::class, 'update'])->name('settings.content.update');
            Route::get('/settings/shipping/methods', [ShippingSettingsController::class, 'methods'])->name('settings.shipping.methods');
            Route::put('/settings/shipping/methods/{shippingMethod}', [ShippingSettingsController::class, 'updateMethod'])->name('settings.shipping.methods.update');
            Route::get('/settings/shipping/zones', [ShippingSettingsController::class, 'zones'])->name('settings.shipping.zones');
            Route::post('/settings/shipping/zones', [ShippingSettingsController::class, 'storeZone'])->name('settings.shipping.zones.store');
            Route::put('/settings/shipping/zones/{shippingZone}', [ShippingSettingsController::class, 'updateZone'])->name('settings.shipping.zones.update');
            Route::post('/settings/shipping/zones/{shippingZone}/cities', [ShippingSettingsController::class, 'storeCity'])->name('settings.shipping.cities.store');
            Route::delete('/settings/shipping/cities/{shippingZoneCity}', [ShippingSettingsController::class, 'destroyCity'])->name('settings.shipping.cities.destroy');
            Route::get('/settings/shipping/rates', [ShippingSettingsController::class, 'rates'])->name('settings.shipping.rates');
            Route::post('/settings/shipping/rates', [ShippingSettingsController::class, 'upsertRate'])->name('settings.shipping.rates.upsert');
            Route::get('/settings/whatsapp', [WhatsAppSettingsController::class, 'edit'])->name('settings.whatsapp');
            Route::get('/settings/notifications', [NotificationCenterController::class, 'edit'])->name('settings.notifications');
            Route::get('/settings/notifications/logs', [NotificationCenterController::class, 'logs'])->name('settings.notifications.logs');
            Route::get('/settings/notifications/templates', [NotificationCenterController::class, 'templates'])->name('settings.notifications.templates');
            Route::get('/settings/notifications/automation', [NotificationCenterController::class, 'automation'])->name('settings.notifications.automation');
            Route::get('/settings/notifications/diagnostics', [NotificationCenterController::class, 'diagnostics'])->name('settings.notifications.diagnostics');
            Route::get('/settings/notifications/safe-runtime-evidence', SafeRuntimeEvidenceController::class)->name('settings.notifications.safe-evidence');
            Route::put('/settings/notifications', [NotificationCenterController::class, 'update'])->name('settings.notifications.update');
            Route::post('/settings/notifications/templates', [NotificationCenterController::class, 'saveTemplate'])->name('settings.notifications.templates.save');
            Route::post('/settings/notifications/test-send', [NotificationCenterController::class, 'sendTest'])->name('settings.notifications.test-send');
            Route::post('/settings/notifications/automation-rules', [NotificationCenterController::class, 'saveAutomationRule'])->name('settings.notifications.automation-rules.save');
            Route::post('/settings/notifications/run-scanner', [NotificationCenterController::class, 'runScanner'])->name('settings.notifications.run-scanner');
            Route::post('/settings/notifications/queue/retry-failed-job', [NotificationCenterController::class, 'retryFailedQueueJob'])->name('settings.notifications.retry-failed-job');
            Route::post('/settings/notifications/logs/{log}/run-escalation', [NotificationCenterController::class, 'runEscalation'])->name('settings.notifications.run-escalation');
            Route::post('/settings/notifications/logs/{log}/retry', [NotificationCenterController::class, 'retryLog'])->name('settings.notifications.retry-log');
            Route::post('/settings/notifications/whatsapp-logs/{log}/retry', [NotificationCenterController::class, 'retryWhatsAppLog'])->name('settings.notifications.retry-whatsapp-log');
            Route::put('/settings/whatsapp', [WhatsAppSettingsController::class, 'update'])->name('settings.whatsapp.update');
            Route::post('/settings/whatsapp/logs/{log}/retry', [WhatsAppSettingsController::class, 'retry'])->name('settings.whatsapp.retry');
            Route::post('/settings/whatsapp/send-order-event', [WhatsAppSettingsController::class, 'sendOrderEvent'])->name('settings.whatsapp.send-order-event');
            Route::post('/settings/whatsapp/test-send', [WhatsAppSettingsController::class, 'testSend'])->name('settings.whatsapp.test-send');
            Route::post('/settings/whatsapp/orders/{order}/resend', [WhatsAppSettingsController::class, 'resendOrderEvent'])->name('settings.whatsapp.order-resend');
        });

        Route::middleware('permission:deploy.manage')->group(function () {
            Route::get('/settings/deploy-center', [DeployCenterController::class, 'index'])->name('settings.deploy-center');
            Route::post('/settings/deploy-center/deploy', [DeployCenterController::class, 'deploy'])->name('settings.deploy-center.deploy');
            Route::post('/settings/deploy-center/rollback', [DeployCenterController::class, 'rollback'])->name('settings.deploy-center.rollback');
        });


        Route::middleware('permission:imports.manage')->group(function () {
            Route::controller(ImportController::class)->group(function () {
                Route::get('/imports', 'index')->name('imports.index');
                Route::post('/imports', 'store')->name('imports.store');
            });
        });
  

        Route::middleware('permission:support.manage')->controller(AdminSupportCaseController::class)->group(function () {
            Route::get('/support/create', 'create')->name('support.create');
            Route::post('/support', 'store')->name('support.store');
            Route::get('/support/settings', 'settings')->name('support.settings');
            Route::put('/support/settings/sla', 'updateSla')->name('support.settings.sla');
            Route::post('/support/templates', 'storeTemplate')->name('support.templates.store');
            Route::put('/support/templates/{supportReplyTemplate}', 'updateTemplate')->name('support.templates.update');
            Route::patch('/support/templates/{supportReplyTemplate}/toggle', 'toggleTemplate')->name('support.templates.toggle');
            Route::patch('/support/{supportCase}', 'update')->name('support.update');
            Route::post('/support/{supportCase}/reply', 'reply')->name('support.reply');
        });
        Route::middleware('permission:support.view')->controller(AdminSupportCaseController::class)->group(function () {
            Route::get('/support', 'index')->name('support.index');
            Route::get('/support/{supportCase}', 'show')->name('support.show');
        });

        Route::middleware('permission:payments.view')->group(function () {
            Route::get('/payments', [PaymentController::class, 'index'])->name('payments.index');
            Route::get('/payments/{payment}', [PaymentController::class, 'show'])->name('payments.show');
        });
        Route::middleware('permission:payments.manage')->patch('/payments/{payment}/status', [PaymentController::class, 'updateStatus'])->name('payments.update-status');
        Route::middleware(['permission:payments.view', 'permission:payments.manage', 'permission:orders.manage'])->group(function () {
            Route::post('/payments/{payment}/reconciliation/capture', [PaymentController::class, 'reconcileCapture'])->name('payments.reconcile-capture');
            Route::post('/payments/{payment}/reconciliation/refund', [PaymentController::class, 'reconcileRefund'])->name('payments.reconcile-refund');
        });

        Route::middleware('permission:payments.settings')->group(function () {
            Route::get('/settings/payments', [PaymentSettingsController::class, 'edit'])->name('settings.payments');
            Route::put('/settings/payments', [PaymentSettingsController::class, 'update'])->name('settings.payments.update');
        });

        Route::middleware('permission:delivery.view')->get('/deliveries', [DeliveryController::class, 'index'])->name('deliveries.index');
        Route::middleware('permission:delivery.manage')->patch('/deliveries/{order}', [DeliveryController::class, 'update'])->name('deliveries.update');

        Route::middleware('permission:workforce.clock')->controller(AttendanceController::class)->group(function () {
            Route::get('/workforce/time-clock', 'timeClock')->name('workforce.time-clock');
            Route::post('/workforce/time-clock/in', 'clockIn')->name('workforce.clock-in');
            Route::post('/workforce/time-clock/out', 'clockOut')->name('workforce.clock-out');
            Route::post('/workforce/time-clock/break/start', 'startBreak')->name('workforce.break-start');
            Route::post('/workforce/time-clock/break/end', 'endBreak')->name('workforce.break-end');
        });

        Route::middleware('permission:workforce.clock')->controller(AttendanceCorrectionController::class)->group(function () {
            Route::get('/workforce/time-clock/sessions/{employeeAttendanceSession}/correction', 'create')->name('workforce.corrections.create');
            Route::post('/workforce/time-clock/sessions/{employeeAttendanceSession}/correction', 'store')->name('workforce.corrections.store');
        });

        Route::middleware('permission:workforce.clock')->get('/workforce/my-schedule', [WorkShiftController::class, 'mySchedule'])->name('workforce.my-schedule');

        Route::middleware('permission:workforce.clock')->controller(LeaveController::class)->group(function () {
            Route::get('/workforce/my-leave', 'myLeave')->name('workforce.my-leave');
            Route::post('/workforce/my-leave/preview', 'previewLeave')->name('workforce.leave.preview');
            Route::post('/workforce/my-leave/request', 'requestLeave')->name('workforce.leave.request');
            Route::patch('/workforce/my-leave/{employeeLeaveRequest}/cancel', 'cancelLeave')->name('workforce.leave.cancel');
        });

        Route::middleware('permission:workforce.payroll.self')->controller(PayrollController::class)->group(function () {
            Route::get('/workforce/my-payslips', 'myPayslips')->name('workforce.payroll.my-payslips');
            Route::get('/workforce/my-payslips/{payrollEntry}', 'myPayslip')->name('workforce.payroll.my-payslip');
        });

        Route::middleware('permission:workforce.view')->group(function () {
            Route::get('/workforce/employees', [EmployeeController::class, 'index'])->name('workforce.employees.index');
            Route::get('/workforce/attendance', [AttendanceController::class, 'index'])->name('workforce.attendance.index');
            Route::get('/workforce/schedule', [WorkShiftController::class, 'index'])->name('workforce.schedule.index');
            Route::get('/workforce/corrections', [AttendanceCorrectionController::class, 'index'])->name('workforce.corrections.index');
            Route::get('/workforce/leave', [LeaveController::class, 'index'])->name('workforce.leave.index');
            Route::get('/workforce/leave-types', [LeaveTypeController::class, 'index'])->name('workforce.leave-types.index');
        });

        Route::middleware('permission:workforce.payroll.view')->group(function () {
            Route::get('/workforce/payroll', [PayrollController::class, 'index'])->name('workforce.payroll.index');
            Route::get('/workforce/payroll/runs/{payrollRun}', [PayrollController::class, 'showRun'])->name('workforce.payroll.runs.show');
            Route::get('/workforce/payroll/entries/{payrollEntry}', [PayrollController::class, 'showEntry'])->name('workforce.payroll.entries.show');
            Route::get('/workforce/payroll/compensation', [CompensationController::class, 'index'])->name('workforce.payroll.compensation.index');
        });

        Route::middleware('permission:workforce.manage')->post('/workforce/attendance/{employeeAttendanceSession}/void', [AttendanceController::class, 'voidSession'])->name('workforce.attendance.void');

        Route::middleware('permission:workforce.manage')->controller(EmployeeController::class)->group(function () {
            Route::get('/workforce/employees/create', 'create')->name('workforce.employees.create');
            Route::post('/workforce/employees', 'store')->name('workforce.employees.store');
            Route::get('/workforce/employees/{employeeProfile}/edit', 'edit')->name('workforce.employees.edit');
            Route::put('/workforce/employees/{employeeProfile}', 'update')->name('workforce.employees.update');
        });

        Route::middleware('permission:workforce.manage')->controller(WorkShiftController::class)->group(function () {
            Route::get('/workforce/schedule/create', 'create')->name('workforce.schedule.create');
            Route::post('/workforce/schedule', 'store')->name('workforce.schedule.store');
            Route::get('/workforce/schedule/{employeeWorkShift}/edit', 'edit')->name('workforce.schedule.edit');
            Route::put('/workforce/schedule/{employeeWorkShift}', 'update')->name('workforce.schedule.update');
            Route::patch('/workforce/schedule/{employeeWorkShift}/cancel', 'cancel')->name('workforce.schedule.cancel');
        });

        Route::middleware('permission:workforce.manage')->controller(AttendanceCorrectionController::class)->group(function () {
            Route::patch('/workforce/corrections/{employeeAttendanceCorrection}/approve', 'approve')->name('workforce.corrections.approve');
            Route::patch('/workforce/corrections/{employeeAttendanceCorrection}/reject', 'reject')->name('workforce.corrections.reject');
        });

        Route::middleware('permission:workforce.manage')->controller(LeaveController::class)->group(function () {
            Route::patch('/workforce/leave/{employeeLeaveRequest}/approve', 'approve')->name('workforce.leave.approve');
            Route::patch('/workforce/leave/{employeeLeaveRequest}/reject', 'reject')->name('workforce.leave.reject');
            Route::get('/workforce/leave-adjustment', 'adjustmentForm')->name('workforce.leave.adjustment');
            Route::post('/workforce/leave-adjustment', 'adjustBalance')->name('workforce.leave.adjust');
        });

        Route::middleware('permission:workforce.manage')->controller(LeaveTypeController::class)->group(function () {
            Route::get('/workforce/leave-types/create', 'create')->name('workforce.leave-types.create');
            Route::post('/workforce/leave-types', 'store')->name('workforce.leave-types.store');
            Route::get('/workforce/leave-types/{employeeLeaveType}/edit', 'edit')->name('workforce.leave-types.edit');
            Route::put('/workforce/leave-types/{employeeLeaveType}', 'update')->name('workforce.leave-types.update');
        });

        Route::middleware('permission:workforce.payroll.manage')->group(function () {
            Route::post('/workforce/payroll/periods', [PayrollController::class, 'storePeriod'])->name('workforce.payroll.periods.store');
            Route::post('/workforce/payroll/periods/{payrollPeriod}/generate', [PayrollController::class, 'generate'])->name('workforce.payroll.periods.generate');
            Route::post('/workforce/payroll/entries/{payrollEntry}/adjustments', [PayrollController::class, 'addAdjustment'])->name('workforce.payroll.adjustments.store');
            Route::delete('/workforce/payroll/adjustments/{payrollAdjustment}', [PayrollController::class, 'removeAdjustment'])->name('workforce.payroll.adjustments.destroy');
            Route::patch('/workforce/payroll/runs/{payrollRun}/refresh', [PayrollController::class, 'refresh'])->name('workforce.payroll.runs.refresh');
            Route::patch('/workforce/payroll/runs/{payrollRun}/approve', [PayrollController::class, 'approve'])->name('workforce.payroll.runs.approve');
            Route::patch('/workforce/payroll/runs/{payrollRun}/paid', [PayrollController::class, 'markPaid'])->name('workforce.payroll.runs.paid');

            Route::get('/workforce/payroll/compensation/{employeeProfile}/edit', [CompensationController::class, 'edit'])->name('workforce.payroll.compensation.edit');
            Route::put('/workforce/payroll/compensation/{employeeProfile}', [CompensationController::class, 'update'])->name('workforce.payroll.compensation.update');
        });

        Route::middleware('permission:notifications.view')->group(function () {
            Route::get('/notifications', [AdminNotificationController::class, 'index'])->name('notifications.index');
            Route::patch('/notifications/read-all', [AdminNotificationController::class, 'markAllRead'])->name('notifications.read-all');
            Route::patch('/notifications/{notification}/read', [AdminNotificationController::class, 'markRead'])->name('notifications.read');
        });

        Route::middleware('permission:permissions.manage')->group(function () {
            Route::get('/permissions', [PermissionController::class, 'index'])->name('permissions.index');
            Route::post('/permissions/roles', [PermissionController::class, 'storeRole'])->name('permissions.roles.store');
            Route::patch('/permissions/roles/{role}', [PermissionController::class, 'updateRole'])->name('permissions.roles.update');
            Route::delete('/permissions/roles/{role}', [PermissionController::class, 'destroyRole'])->name('permissions.roles.destroy');
            Route::post('/permissions/custom', [PermissionController::class, 'storePermission'])->name('permissions.custom.store');
            Route::patch('/permissions/users/{user}/role', [PermissionController::class, 'updateUserRole'])->name('permissions.users.role');
        });
    });
