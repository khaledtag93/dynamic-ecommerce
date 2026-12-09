<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\InventoryLot;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\OrderRefund;
use App\Models\Payment;
use App\Models\PosCart;
use App\Models\PosCartItem;
use App\Models\PosCashShift;
use App\Models\PosReturnItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Models\User;
use App\Services\Auth\AuthorizationService;
use App\Services\Commerce\PosService;
use App\Services\Commerce\PosCashShiftService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PosCashierTest extends TestCase
{
    use RefreshDatabase;

    public function test_cashier_cannot_open_manager_shift_review_but_operations_manager_can(): void
    {
        app(AuthorizationService::class)->syncDefaults();
        $cashier = User::factory()->create(['role_as' => 1]);
        $manager = User::factory()->create(['role_as' => 1]);
        $cashier->roles()->sync([Role::query()->where('slug', 'cashier')->firstOrFail()->id]);
        $manager->roles()->sync([Role::query()->where('slug', 'operations_manager')->firstOrFail()->id]);

        $this->actingAs($cashier)
            ->get(route('admin.pos.shifts.index'))
            ->assertForbidden();

        $this->actingAs($manager)
            ->get(route('admin.pos.shifts.index'))
            ->assertOk()
            ->assertSee(__('Cash Shift Review'));

        $this->actingAs($cashier)
            ->withHeader('X-Live-List', '1')
            ->get(route('admin.pos.shifts.index'))
            ->assertForbidden();
    }

    public function test_manager_shift_review_filters_the_same_server_records_for_full_and_live_requests(): void
    {
        app(AuthorizationService::class)->syncDefaults();
        $manager = User::factory()->create(['role_as' => 1]);
        $manager->roles()->sync([Role::query()->where('slug', 'operations_manager')->firstOrFail()->id]);
        $matchingCashier = User::factory()->create(['role_as' => 1, 'name' => 'Mina Youssef']);
        $otherCashier = User::factory()->create(['role_as' => 1, 'name' => 'Other Cashier']);

        PosCashShift::query()->create([
            'cashier_user_id' => $matchingCashier->id,
            'opening_cash' => 100,
            'expected_cash' => 120,
            'closing_cash_counted' => 115,
            'cash_variance' => -5,
            'opened_at' => now()->subHour(),
            'closed_at' => now(),
            'closing_notes' => '<private note>',
        ]);
        PosCashShift::query()->create([
            'cashier_user_id' => $otherCashier->id,
            'opening_cash' => 50,
            'opened_at' => now(),
        ]);

        $url = route('admin.pos.shifts.index', ['cashier' => 'Youssef', 'status' => 'variance']);

        $this->actingAs($manager)->get($url)
            ->assertOk()
            ->assertSee('data-live-filter', false)
            ->assertSee('data-live-results', false)
            ->assertSee('Mina Youssef')
            ->assertDontSee('Other Cashier')
            ->assertSee('&lt;private note&gt;', false);

        $this->withHeader('X-Live-List', '1')->get($url)
            ->assertOk()
            ->assertSee('data-live-results', false)
            ->assertSee('Mina Youssef')
            ->assertDontSee('Other Cashier')
            ->assertDontSee('data-live-filter', false)
            ->assertDontSee('<html', false);
    }

    public function test_arabic_pos_validation_does_not_leak_default_english_required_message(): void
    {
        app()->setLocale('ar');
        $admin = $this->createSuperAdmin();
        $cart = app(PosService::class)->cartFor($admin);

        $this->actingAs($admin)
            ->post(route('admin.pos.scan', $cart), ['barcode' => ''])
            ->assertSessionHasErrors(['barcode' => 'حقل الباركود مطلوب.']);
    }

    public function test_pos_service_and_cash_shift_messages_have_arabic_translations(): void
    {
        $arabic = json_decode(file_get_contents(lang_path('ar.json')), true, flags: JSON_THROW_ON_ERROR);

        foreach ([
            'Choose an exact variant before adding this product to the POS cart.',
            'Open a cash shift before completing a cash sale.',
            'You already have an open cash shift.',
            'POS cash shift opened.',
            'This cash shift cannot be closed by the current cashier.',
            'POS cash shift closed.',
            'Cash amount must use at most two decimal places.',
            'Cash amount cannot be negative.',
            'Cash amount exceeds the supported monetary range.',
        ] as $message) {
            $this->assertArrayHasKey($message, $arabic);
            $this->assertNotSame('', trim((string) $arabic[$message]));
        }
    }

    public function test_cashier_role_can_use_pos_without_broader_order_management_access(): void
    {
        app(AuthorizationService::class)->syncDefaults();

        $cashier = User::factory()->create(['role_as' => 1]);
        $cashierRole = Role::query()->where('slug', 'cashier')->firstOrFail();
        $cashier->roles()->sync([$cashierRole->id]);

        $this->actingAs($cashier)
            ->get(route('admin.pos.index'))
            ->assertOk()
            ->assertSee(__('Point of Sale'))
            ->assertSee('id="posBarcodeInput"', false);

        $this->get(route('admin.orders.index'))->assertForbidden();
        $this->assertTrue($cashier->fresh()->hasPermission('pos.manage'));
        $this->assertFalse($cashier->fresh()->hasPermission('orders.view'));
    }

    public function test_customer_cannot_access_pos(): void
    {
        $customer = User::factory()->create();

        $this->actingAs($customer)
            ->get(route('admin.pos.index'))
            ->assertRedirect('/');
    }

    public function test_scanning_simple_product_adds_one_unit_without_changing_stock(): void
    {
        $admin = $this->createSuperAdmin();
        $product = $this->product('POS Simple Product', '6224000000001', 3, false, 25);

        $this->actingAs($admin)->get(route('admin.pos.index'))->assertOk();
        $cart = PosCart::query()->where('cashier_user_id', $admin->id)->where('status', PosCart::STATUS_OPEN)->firstOrFail();

        $this->post(route('admin.pos.scan', $cart), [
            'barcode' => $product->barcode,
        ])->assertRedirect(route('admin.pos.index'))->assertSessionHas('success');

        $this->assertDatabaseHas('pos_cart_items', [
            'pos_cart_id' => $cart->id,
            'product_id' => $product->id,
            'product_variant_id' => null,
            'quantity' => 1,
        ]);
        $this->assertSame(3, (int) $product->fresh()->quantity);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_pos_page_uses_live_lookup_endpoints_without_legacy_search_query_state(): void
    {
        $admin = $this->createSuperAdmin();

        $this->actingAs($admin)
            ->get(route('admin.pos.index', ['product_search' => 'legacy', 'customer_search' => 'legacy']))
            ->assertOk()
            ->assertSee(route('admin.pos.lookups.products'), false)
            ->assertSee(route('admin.pos.lookups.customers'), false)
            ->assertDontSee('name="product_search"', false)
            ->assertDontSee('name="customer_search"', false);
    }

    public function test_pos_live_product_lookup_supports_name_and_barcode_free_products(): void
    {
        $admin = $this->createSuperAdmin();
        $product = $this->product('Live Search Jacket', '', 4, false, 55);

        $this->actingAs($admin)
            ->getJson(route('admin.pos.lookups.products', ['q' => 'Jacket']))
            ->assertOk()
            ->assertJsonPath('results.0.product_id', $product->id)
            ->assertJsonPath('results.0.selectable', true);
    }

    public function test_pos_live_customer_lookup_supports_contains_email_search(): void
    {
        $admin = $this->createSuperAdmin();
        $customer = User::factory()->create(['role_as' => 0, 'name' => 'Lookup Customer', 'email' => 'lookup.customer@example.test']);

        $this->actingAs($admin)
            ->getJson(route('admin.pos.lookups.customers', ['q' => 'customer@example']))
            ->assertOk()
            ->assertJsonPath('results.0.id', $customer->id)
            ->assertJsonPath('results.0.email', $customer->email);
    }

    public function test_pos_live_lookups_treat_like_wildcards_as_literals(): void
    {
        $admin = $this->createSuperAdmin();
        $percentProduct = $this->product('POS 100% Cotton', '', 4, false, 25);
        $this->product('POS 100 Cotton', '', 4, false, 25);

        $literalCustomer = User::factory()->create([
            'role_as' => 0,
            'name' => 'Literal Customer',
            'email' => 'literal_user@example.test',
        ]);
        User::factory()->create([
            'role_as' => 0,
            'name' => 'Wildcard Customer',
            'email' => 'literalXuser@example.test',
        ]);

        $productResponse = $this->actingAs($admin)
            ->getJson(route('admin.pos.lookups.products', ['q' => '100%']))
            ->assertOk();

        $productIds = collect($productResponse->json('results'))->pluck('product_id');
        $this->assertTrue($productIds->contains($percentProduct->id));
        $this->assertCount(1, $productIds);

        $customerResponse = $this->getJson(
            route('admin.pos.lookups.customers', ['q' => 'literal_user'])
        )->assertOk();

        $customerIds = collect($customerResponse->json('results'))->pluck('id');
        $this->assertTrue($customerIds->contains($literalCustomer->id));
        $this->assertCount(1, $customerIds);
    }

    public function test_pos_free_text_searches_are_bounded_and_ui_matches_the_contract(): void
    {
        $controller = file_get_contents(app_path('Http/Controllers/Admin/PosController.php'));
        $posView = file_get_contents(resource_path('views/admin/pos/index.blade.php'));
        $shiftView = file_get_contents(resource_path('views/admin/pos/shifts/index.blade.php'));

        $this->assertSame(
            2,
            substr_count($controller, 'mb_substr(trim((string) $request->string(\'q\')), 0, 100)')
        );
        $this->assertStringContainsString(
            'mb_substr(trim((string) $request->string(\'cashier\')), 0, 100)',
            $controller
        );
        $this->assertStringContainsString("str_replace(['\\\\', '%', '_']", $controller);
        $this->assertStringNotContainsString('"%{$term}%"', $controller);
        $this->assertStringNotContainsString('"%{$cashierSearch}%"', $controller);

        $this->assertStringContainsString('for="posProductSearch"', $posView);
        $this->assertStringContainsString('id="posProductSearch"', $posView);
        $this->assertStringContainsString('id="posProductSearch" type="search" minlength="2" maxlength="100"', $posView);
        $this->assertStringContainsString('id="posCustomerSearch" type="search" class="form-control" minlength="2" maxlength="100"', $posView);
        $this->assertStringContainsString('id="shiftCashierSearch" type="search" name="cashier" maxlength="100"', $shiftView);
    }

    public function test_pos_forms_match_server_contract_and_expose_accessible_required_state(): void
    {
        $posView = file_get_contents(resource_path('views/admin/pos/index.blade.php'))
            .file_get_contents(resource_path('views/admin/pos/_current_sale.blade.php'))
            .file_get_contents(resource_path('views/admin/pos/_totals.blade.php'));
        $saleView = file_get_contents(resource_path('views/admin/pos/sale.blade.php'));
        $controller = file_get_contents(app_path('Http/Controllers/Admin/PosController.php'));

        foreach ([
            'posOpeningCash',
            'posOpeningNotes',
            'posClosingCash',
            'posClosingNotes',
            'posSaleDiscountType',
            'posSaleDiscountValue',
            'posSaleDiscountReason',
            'posPaymentMethod',
            'posCashReceived',
        ] as $controlId) {
            $this->assertStringContainsString('id="' . $controlId . '"', $posView);
        }

        $this->assertStringContainsString('id="posOpeningCash" name="opening_cash" type="number" min="0" max="999999999.99" step="0.01"', $posView);
        $this->assertStringContainsString('id="posClosingCash" name="closing_cash_counted" type="number" min="0" max="999999999.99" step="0.01" required aria-required="true"', $posView);
        $this->assertStringContainsString('id="posPaymentMethod" name="payment_method"', $posView);
        $this->assertStringContainsString('id="posCashReceived" name="cash_received" type="number" min="0" max="999999999.99"', $posView);
        $this->assertStringContainsString("cashInput.setAttribute('aria-required', isCash ? 'true' : 'false');", $posView);
        $this->assertStringContainsString('id="posLineDiscountType-{{ $item->id }}"', $posView);
        $this->assertStringContainsString('id="posLineDiscountValue-{{ $item->id }}"', $posView);
        $this->assertStringContainsString('id="posLineDiscountReason-{{ $item->id }}"', $posView);

        $this->assertStringContainsString('for="posReturnReason"', $saleView);
        $this->assertStringContainsString('id="posReturnReason" type="text" name="reason"', $saleView);
        $this->assertStringContainsString('required aria-required="true"', $saleView);
        $this->assertStringContainsString('for="posReturnNotes"', $saleView);
        $this->assertStringContainsString('id="posReturnNotes" type="text" name="notes"', $saleView);

        $this->assertStringContainsString("'opening_cash' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999.99']", $controller);
        $this->assertStringContainsString("'closing_cash_counted' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999.99']", $controller);
        $this->assertStringContainsString("'cash_received' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999.99']", $controller);
        $this->assertStringContainsString("'discount_value' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:999999999.99']", $controller);
        $this->assertStringContainsString("'discount_reason' => ['required', 'string', 'max:255']", $controller);
        $this->assertStringContainsString("'reason' => ['required', 'string', 'max:255']", $controller);
    }

    public function test_manual_catalog_add_does_not_require_a_barcode(): void
    {
        $admin = $this->createSuperAdmin();
        $product = $this->product('Manual POS Product', '', 3, false, 22);
        $cart = app(PosService::class)->cartFor($admin);

        $this->actingAs($admin)
            ->post(route('admin.pos.catalog.add', ['posCart' => $cart->id, 'product' => $product->id]))
            ->assertRedirect(route('admin.pos.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('pos_cart_items', [
            'pos_cart_id' => $cart->id,
            'product_id' => $product->id,
            'product_variant_id' => null,
            'quantity' => 1,
        ]);
        $this->assertSame(3, (int) $product->fresh()->quantity);
    }

    public function test_manual_catalog_add_requires_exact_variant_for_variant_products(): void
    {
        $admin = $this->createSuperAdmin();
        $product = $this->product('Manual Variant Product', '', 0, true, 30);
        $variant = $this->variant($product, 'MANUAL-VAR-1', '', 2, 35);
        $cart = app(PosService::class)->cartFor($admin);

        $this->actingAs($admin)
            ->post(route('admin.pos.catalog.add', ['posCart' => $cart->id, 'product' => $product->id]))
            ->assertSessionHasErrors('product');

        $this->post(route('admin.pos.catalog.add', ['posCart' => $cart->id, 'product' => $product->id]), [
            'variant_id' => $variant->id,
        ])->assertSessionHas('success');

        $this->assertDatabaseHas('pos_cart_items', [
            'pos_cart_id' => $cart->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'quantity' => 1,
        ]);
    }

    public function test_variant_product_requires_exact_variant_barcode(): void
    {
        $admin = $this->createSuperAdmin();
        $product = $this->product('POS Variant Product', '6224000000002', 0, true, 30);
        $variant = $this->variant($product, 'POS-VAR-001', '6224000000021', 2, 35);

        $cart = app(PosService::class)->cartFor($admin);

        $this->actingAs($admin)
            ->post(route('admin.pos.scan', $cart), ['barcode' => $product->barcode])
            ->assertSessionHasErrors('barcode');

        $this->assertDatabaseCount('pos_cart_items', 0);

        $this->post(route('admin.pos.scan', $cart), ['barcode' => $variant->barcode])
            ->assertSessionHas('success');

        $this->assertDatabaseHas('pos_cart_items', [
            'pos_cart_id' => $cart->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'quantity' => 1,
        ]);
        $this->assertSame(2, (int) $variant->fresh()->stock);
    }

    public function test_scanning_cannot_put_more_units_in_cart_than_current_stock(): void
    {
        $admin = $this->createSuperAdmin();
        $product = $this->product('POS Limited Product', '6224000000003', 2, false, 15);
        $cart = app(PosService::class)->cartFor($admin);

        $this->actingAs($admin);

        $this->post(route('admin.pos.scan', $cart), ['barcode' => $product->barcode])->assertSessionHas('success');
        $this->post(route('admin.pos.scan', $cart), ['barcode' => $product->barcode])->assertSessionHas('success');
        $this->post(route('admin.pos.scan', $cart), ['barcode' => $product->barcode])->assertSessionHasErrors('barcode');

        $this->assertSame(2, (int) PosCartItem::query()->where('pos_cart_id', $cart->id)->value('quantity'));
        $this->assertSame(2, (int) $product->fresh()->quantity);
    }

    public function test_quantity_update_rejects_stale_form_and_stock_overflow(): void
    {
        $admin = $this->createSuperAdmin();
        $product = $this->product('POS Quantity Product', '6224000000004', 4, false, 10);
        $cart = app(PosService::class)->cartFor($admin);

        $this->actingAs($admin)
            ->post(route('admin.pos.scan', $cart), ['barcode' => $product->barcode])
            ->assertSessionHas('success');

        $item = PosCartItem::query()->where('pos_cart_id', $cart->id)->firstOrFail();

        $this->patch(route('admin.pos.items.update', ['posCart' => $cart->id, 'posCartItem' => $item->id]), [
            'expected_quantity' => 1,
            'quantity' => 3,
        ])->assertSessionHas('success');

        $this->patch(route('admin.pos.items.update', ['posCart' => $cart->id, 'posCartItem' => $item->id]), [
            'expected_quantity' => 1,
            'quantity' => 2,
        ])->assertSessionHasErrors('quantity');

        $this->patch(route('admin.pos.items.update', ['posCart' => $cart->id, 'posCartItem' => $item->id]), [
            'expected_quantity' => 3,
            'quantity' => 5,
        ])->assertSessionHasErrors('quantity');

        $this->assertSame(3, (int) $item->fresh()->quantity);
        $this->assertSame(4, (int) $product->fresh()->quantity);
    }

    public function test_cash_checkout_is_atomic_paid_inventory_safe_and_replay_safe(): void
    {
        $admin = $this->createSuperAdmin();
        $product = $this->product('POS Cash Product', '6224000000005', 5, false, 20, 8);
        $cart = app(PosService::class)->cartFor($admin);

        $this->actingAs($admin);
        app(PosCashShiftService::class)->openShift($admin, 100);
        $this->post(route('admin.pos.scan', $cart), ['barcode' => $product->barcode])->assertSessionHas('success');
        $this->post(route('admin.pos.scan', $cart), ['barcode' => $product->barcode])->assertSessionHas('success');

        $response = $this->post(route('admin.pos.checkout', $cart), [
            'payment_method' => Order::PAYMENT_METHOD_POS_CASH,
            'cash_received' => 50,
            'customer_name' => 'Counter Customer',
        ]);

        $order = Order::query()->where('sales_channel', Order::SALES_CHANNEL_POS)->firstOrFail();

        $response->assertRedirect(route('admin.pos.sales.show', $order))->assertSessionHas('success');

        $this->assertSame(Order::STATUS_COMPLETED, $order->status);
        $this->assertSame(Order::PAYMENT_STATUS_PAID, $order->payment_status);
        $this->assertSame(Order::PAYMENT_METHOD_POS_CASH, $order->payment_method);
        $this->assertSame('40.00', $order->grand_total);
        $this->assertSame('16.00', $order->cost_total);
        $this->assertSame('24.00', $order->profit_total);
        $this->assertNull($order->user_id);
        $this->assertNull($order->customer_email);
        $this->assertNull($order->shipping_address_line_1);
        $this->assertSame(10.0, (float) data_get($order->meta, 'pos.change_due'));

        $this->assertSame(3, (int) $product->fresh()->quantity);
        $this->assertDatabaseHas('inventory_movements', [
            'order_id' => $order->id,
            'product_id' => $product->id,
            'type' => InventoryMovement::TYPE_ORDER_OUT,
            'quantity_change' => -2,
            'balance_after' => 3,
        ]);
        $this->assertDatabaseHas('payments', [
            'order_id' => $order->id,
            'method' => Order::PAYMENT_METHOD_POS_CASH,
            'status' => Payment::STATUS_PAID,
            'amount' => 40,
        ]);
        $this->assertDatabaseHas('pos_carts', [
            'id' => $cart->id,
            'status' => PosCart::STATUS_COMPLETED,
            'order_id' => $order->id,
            'open_token' => null,
        ]);
        $this->assertDatabaseHas('admin_activity_logs', [
            'admin_user_id' => $admin->id,
            'action' => 'pos_sale_completed',
            'subject_id' => $order->id,
        ]);

        $this->post(route('admin.pos.checkout', $cart), [
            'payment_method' => Order::PAYMENT_METHOD_POS_CASH,
            'cash_received' => 50,
        ])->assertRedirect(route('admin.pos.sales.show', $order))->assertSessionHas('warning');

        $this->assertSame(3, (int) $product->fresh()->quantity);
        $this->assertSame(1, Order::query()->where('sales_channel', Order::SALES_CHANNEL_POS)->count());
        $this->assertSame(1, InventoryMovement::query()->where('order_id', $order->id)->count());
        $this->assertSame(1, Payment::query()->where('order_id', $order->id)->count());
    }

    public function test_pos_profit_uses_actual_fefo_lot_costs_after_inventory_consumption(): void
    {
        $admin = $this->createSuperAdmin();
        $product = $this->product('POS Lot Cost Product', '6224000000199', 3, false, 20, 20);
        $product->forceFill(['inventory_cost_price' => 20])->save();

        $earlyLot = InventoryLot::query()->create([
            'product_id' => $product->id,
            'lot_code' => 'POS-COST-EARLY-'.Str::upper(Str::random(6)),
            'source_type' => 'test_seed',
            'initial_quantity' => 1,
            'quantity_on_hand' => 1,
            'unit_cost' => 5,
            'expiration_date' => today()->addDays(5),
            'received_at' => now()->subDay(),
        ]);
        $laterLot = InventoryLot::query()->create([
            'product_id' => $product->id,
            'lot_code' => 'POS-COST-LATE-'.Str::upper(Str::random(6)),
            'source_type' => 'test_seed',
            'initial_quantity' => 2,
            'quantity_on_hand' => 2,
            'unit_cost' => 15,
            'expiration_date' => today()->addDays(30),
            'received_at' => now(),
        ]);

        $cart = app(PosService::class)->cartFor($admin);
        $this->actingAs($admin);
        app(PosCashShiftService::class)->openShift($admin, 100);

        $this->post(route('admin.pos.scan', $cart), ['barcode' => $product->barcode])
            ->assertSessionHas('success');
        $this->post(route('admin.pos.scan', $cart), ['barcode' => $product->barcode])
            ->assertSessionHas('success');

        $this->post(route('admin.pos.checkout', $cart), [
            'payment_method' => Order::PAYMENT_METHOD_POS_CASH,
            'cash_received' => 40,
        ])->assertSessionHas('success');

        $order = Order::query()
            ->where('sales_channel', Order::SALES_CHANNEL_POS)
            ->firstOrFail();
        $item = $order->items()->firstOrFail();
        $allocations = data_get($item->meta, 'inventory_lot_allocations', []);

        $this->assertSame('20.00', $order->cost_total);
        $this->assertSame('20.00', $order->profit_total);
        $this->assertSame('20.00', $item->profit_amount);
        $this->assertSame(2, count($allocations));
        $this->assertSame($earlyLot->id, (int) $allocations[0]['lot_id']);
        $this->assertSame(5.0, (float) $allocations[0]['unit_cost']);
        $this->assertSame($laterLot->id, (int) $allocations[1]['lot_id']);
        $this->assertSame(15.0, (float) $allocations[1]['unit_cost']);
    }

    public function test_cash_checkout_requires_an_open_cash_shift_but_card_checkout_does_not(): void
    {
        $admin = $this->createSuperAdmin();
        $cashProduct = $this->product('POS Shift Guard Cash', '6224000000090', 2, false, 20);
        $cart = app(PosService::class)->cartFor($admin);

        $this->actingAs($admin)
            ->post(route('admin.pos.scan', $cart), ['barcode' => $cashProduct->barcode])
            ->assertSessionHas('success');

        $this->post(route('admin.pos.checkout', $cart), [
            'payment_method' => Order::PAYMENT_METHOD_POS_CASH,
            'cash_received' => 20,
        ])->assertSessionHasErrors('cash_shift');

        $this->assertDatabaseCount('orders', 0);
        $this->assertSame(2, (int) $cashProduct->fresh()->quantity);

        $this->post(route('admin.pos.checkout', $cart), [
            'payment_method' => Order::PAYMENT_METHOD_POS_CARD,
        ])->assertSessionHas('success');

        $this->assertDatabaseCount('orders', 1);
    }

    public function test_cash_shift_rejects_overprecision_opening_and_closing_cash(): void
    {
        $admin = $this->createSuperAdmin();

        $this->actingAs($admin)
            ->post(route('admin.pos.shifts.open'), [
                'opening_cash' => '100.009',
            ])
            ->assertSessionHasErrors('opening_cash');

        $this->assertDatabaseCount('pos_cash_shifts', 0);

        $shift = app(PosCashShiftService::class)->openShift($admin, '100.10');

        $this->actingAs($admin)
            ->post(route('admin.pos.shifts.close', $shift), [
                'closing_cash_counted' => '100.109',
            ])
            ->assertSessionHasErrors('closing_cash_counted');

        $this->assertNull($shift->fresh()->closed_at);
        $this->assertNull($shift->fresh()->closing_cash_counted);
    }

    public function test_cash_shift_reconciliation_uses_exact_cents_for_split_sales_refunds_and_variance(): void
    {
        $admin = $this->createSuperAdmin();
        $shiftService = app(PosCashShiftService::class);
        $shift = $shiftService->openShift($admin, '0.10');

        $first = Order::query()->create([
            'sales_channel' => Order::SALES_CHANNEL_POS,
            'order_number' => 'POS-SHIFT-EXACT-001',
            'status' => Order::STATUS_COMPLETED,
            'payment_status' => Order::PAYMENT_STATUS_PAID,
            'payment_method' => Order::PAYMENT_METHOD_POS_CASH,
            'delivery_status' => Order::DELIVERY_STATUS_DELIVERED,
            'delivery_method' => Order::DELIVERY_METHOD_PICKUP,
            'currency' => 'EGP',
            'subtotal' => '0.10',
            'discount_total' => '0.00',
            'shipping_total' => '0.00',
            'tax_total' => '0.00',
            'grand_total' => '0.10',
            'refund_total' => '0.10',
            'customer_name' => 'Exact Shift Customer',
            'customer_email' => 'exact-shift-1@example.test',
            'customer_phone' => '01000000000',
            'shipping_address_line_1' => 'POS counter',
            'shipping_city' => 'Cairo',
            'placed_at' => now(),
            'meta' => [
                'cashier_user_id' => $admin->id,
                'pos_cash_shift_id' => $shift->id,
            ],
        ]);

        $second = Order::query()->create([
            'sales_channel' => Order::SALES_CHANNEL_POS,
            'order_number' => 'POS-SHIFT-EXACT-002',
            'status' => Order::STATUS_COMPLETED,
            'payment_status' => Order::PAYMENT_STATUS_PAID,
            'payment_method' => Order::PAYMENT_METHOD_POS_CASH,
            'delivery_status' => Order::DELIVERY_STATUS_DELIVERED,
            'delivery_method' => Order::DELIVERY_METHOD_PICKUP,
            'currency' => 'EGP',
            'subtotal' => '0.20',
            'discount_total' => '0.00',
            'shipping_total' => '0.00',
            'tax_total' => '0.00',
            'grand_total' => '0.20',
            'refund_total' => '0.00',
            'customer_name' => 'Exact Shift Customer',
            'customer_email' => 'exact-shift-2@example.test',
            'customer_phone' => '01000000000',
            'shipping_address_line_1' => 'POS counter',
            'shipping_city' => 'Cairo',
            'placed_at' => now(),
            'meta' => [
                'cashier_user_id' => $admin->id,
                'pos_cash_shift_id' => $shift->id,
            ],
        ]);

        $orderItem = $first->items()->create([
            'product_name' => 'Exact Cash Return Item',
            'unit_price' => '0.10',
            'unit_cost' => '0.05',
            'quantity' => 1,
            'line_total' => '0.10',
            'profit_amount' => '0.05',
        ]);

        $refund = OrderRefund::query()->create([
            'order_id' => $first->id,
            'amount' => '0.10',
            'reason' => 'Exact cash return',
            'processed_by' => $admin->id,
            'processed_at' => now(),
        ]);

        PosReturnItem::query()->create([
            'order_refund_id' => $refund->id,
            'order_id' => $first->id,
            'order_item_id' => $orderItem->id,
            'quantity' => 1,
            'amount' => '0.10',
            'restocked' => false,
        ]);

        $summary = $shiftService->summary($shift->fresh());

        $this->assertSame(0.10, $summary['opening_cash']);
        $this->assertSame(0.30, $summary['cash_sales']);
        $this->assertSame(0.10, $summary['cash_refunds']);
        $this->assertSame(0.30, $summary['expected_cash']);

        $closed = $shiftService->closeShift($shift, $admin, '0.20');

        $this->assertSame('0.30', $closed->expected_cash);
        $this->assertSame('0.20', $closed->closing_cash_counted);
        $this->assertSame('-0.10', $closed->cash_variance);
    }

    public function test_cash_shift_boundary_does_not_count_cash_sale_or_pos_refund_in_two_shifts(): void
    {
        $cashier = $this->createSuperAdmin();
        $boundary = '2026-10-16 12:30:00';

        $firstShift = PosCashShift::query()->create([
            'cashier_user_id' => $cashier->id,
            'opening_cash' => '100.00',
            'opened_at' => '2026-10-16 12:00:00',
            'closed_at' => $boundary,
        ]);
        $nextShift = PosCashShift::query()->create([
            'cashier_user_id' => $cashier->id,
            'opening_cash' => '200.00',
            'opened_at' => $boundary,
            'closed_at' => '2026-10-16 13:00:00',
        ]);

        $makeOrder = function (string $number, string $placedAt, string $amount, array $metadata) {
            return Order::query()->create([
                'sales_channel' => Order::SALES_CHANNEL_POS,
                'order_number' => $number,
                'status' => Order::STATUS_COMPLETED,
                'payment_status' => Order::PAYMENT_STATUS_PARTIALLY_REFUNDED,
                'payment_method' => Order::PAYMENT_METHOD_POS_CASH,
                'delivery_status' => Order::DELIVERY_STATUS_DELIVERED,
                'delivery_method' => Order::DELIVERY_METHOD_PICKUP,
                'grand_total' => $amount,
                'customer_name' => 'Shift Boundary Customer',
                'placed_at' => $placedAt,
                'meta' => $metadata,
            ]);
        };

        // Historical sale/refund without shift attribution must still reconcile once.
        $legacyOrder = $makeOrder('POS-LEGACY-SHIFT-BOUNDARY', '2026-10-16 12:20:00', '20.00', [
            'cashier_user_id' => $cashier->id,
        ]);
        $nextOrder = $makeOrder('POS-NEXT-SHIFT-BOUNDARY', $boundary, '30.00', [
            'cashier_user_id' => $cashier->id,
            'pos_cash_shift_id' => $nextShift->id,
        ]);

        foreach ([
            [$legacyOrder, '5.00', '2026-10-16 12:20:00', null],
            [$nextOrder, '10.00', $boundary, $nextShift->id],
        ] as [$order, $amount, $processedAt, $attributedShiftId]) {
            $item = $order->items()->create([
                'product_name' => 'Boundary return item',
                'unit_price' => $order->grand_total,
                'quantity' => 1,
                'line_total' => $order->grand_total,
            ]);
            $refund = OrderRefund::query()->create([
                'order_id' => $order->id,
                'amount' => $amount,
                'reason' => 'POS boundary test',
                'processed_by' => $cashier->id,
                'processed_at' => $processedAt,
                'allocation' => $attributedShiftId === null ? null : ['pos_cash_shift_id' => $attributedShiftId],
            ]);
            PosReturnItem::query()->create([
                'order_refund_id' => $refund->id,
                'order_id' => $order->id,
                'order_item_id' => $item->id,
                'quantity' => 1,
                'amount' => $amount,
                'restocked' => false,
            ]);
        }

        $service = app(PosCashShiftService::class);
        $first = $service->summary($firstShift->fresh());
        $second = $service->summary($nextShift->fresh());

        $this->assertSame(20.0, $first['cash_sales']);
        $this->assertSame(5.0, $first['cash_refunds']);
        $this->assertSame(115.0, $first['expected_cash']);
        $this->assertSame(30.0, $second['cash_sales']);
        $this->assertSame(10.0, $second['cash_refunds']);
        $this->assertSame(220.0, $second['expected_cash']);
        $this->assertSame(50.0, $first['cash_sales'] + $second['cash_sales']);
        $this->assertSame(15.0, $first['cash_refunds'] + $second['cash_refunds']);
    }

    public function test_cash_pos_return_records_the_current_shift_attribution_on_refund(): void
    {
        $cashier = $this->createSuperAdmin();
        $product = $this->product('Cash Return Shift Link', '6224000000912', 2, false, 25);
        $shift = app(PosCashShiftService::class)->openShift($cashier, 100);
        $cart = app(PosService::class)->cartFor($cashier);

        $this->actingAs($cashier)
            ->post(route('admin.pos.scan', $cart), ['barcode' => $product->barcode])
            ->assertSessionHas('success');
        $this->post(route('admin.pos.checkout', $cart), [
            'payment_method' => Order::PAYMENT_METHOD_POS_CASH,
            'cash_received' => 25,
        ])->assertSessionHas('success');

        $order = Order::query()->where('sales_channel', Order::SALES_CHANNEL_POS)->firstOrFail();
        $item = $order->items()->firstOrFail();
        $this->post(route('admin.pos.sales.return', $order), [
            'items' => [$item->id => 1],
            'reason' => 'Returned during current cash shift',
            'pos_return_idempotency_key' => (string) Str::uuid(),
        ])->assertSessionHas('success');

        $refund = $order->refunds()->firstOrFail();
        $this->assertSame($shift->id, (int) data_get($refund->allocation, 'pos_cash_shift_id'));
        $this->assertSame(25.0, app(PosCashShiftService::class)->summary($shift)['cash_refunds']);
    }

    public function test_cash_shift_reconciliation_records_expected_cash_and_variance(): void
    {
        $admin = $this->createSuperAdmin();
        $product = $this->product('POS Shift Product', '6224000000091', 2, false, 30);
        $shiftService = app(PosCashShiftService::class);
        $shift = $shiftService->openShift($admin, 100, 'Opening float');
        $cart = app(PosService::class)->cartFor($admin);

        $this->actingAs($admin)
            ->post(route('admin.pos.scan', $cart), ['barcode' => $product->barcode])
            ->assertSessionHas('success');
        $this->post(route('admin.pos.checkout', $cart), [
            'payment_method' => Order::PAYMENT_METHOD_POS_CASH,
            'cash_received' => 30,
        ])->assertSessionHas('success');

        $summary = $shiftService->summary($shift->fresh());
        $this->assertSame(100.0, $summary['opening_cash']);
        $this->assertSame(30.0, $summary['cash_sales']);
        $this->assertSame(130.0, $summary['expected_cash']);

        $closed = $shiftService->closeShift($shift, $admin, 128, 'Two pounds short');
        $this->assertSame('130.00', $closed->expected_cash);
        $this->assertSame('128.00', $closed->closing_cash_counted);
        $this->assertSame('-2.00', $closed->cash_variance);
        $this->assertNotNull($closed->closed_at);
        $this->assertDatabaseHas('admin_activity_logs', [
            'admin_user_id' => $admin->id,
            'action' => 'pos_cash_shift_closed',
            'subject_id' => $shift->id,
        ]);
    }

    public function test_cash_shift_keeps_original_cash_sale_when_order_is_fully_refunded(): void
    {
        $admin = $this->createSuperAdmin();
        $shiftService = app(PosCashShiftService::class);
        $shift = $shiftService->openShift($admin, 100);

        $order = Order::query()->create([
            'sales_channel' => Order::SALES_CHANNEL_POS,
            'order_number' => 'POS-SHIFT-REFUND-001',
            'status' => Order::STATUS_COMPLETED,
            'payment_status' => Order::PAYMENT_STATUS_REFUNDED,
            'payment_method' => Order::PAYMENT_METHOD_POS_CASH,
            'delivery_status' => Order::DELIVERY_STATUS_DELIVERED,
            'delivery_method' => Order::DELIVERY_METHOD_PICKUP,
            'grand_total' => 100,
            'refund_total' => 100,
            'customer_name' => 'Cash Refund Customer',
            'customer_email' => 'cash-refund@example.test',
            'customer_phone' => '01000000000',
            'shipping_address_line_1' => 'POS counter',
            'shipping_city' => 'Cairo',
            'placed_at' => now(),
            'meta' => [
                'cashier_user_id' => $admin->id,
                'pos_cash_shift_id' => $shift->id,
            ],
        ]);

        $orderItem = $order->items()->create([
            'product_name' => 'Cash Refund Item',
            'unit_price' => 100,
            'unit_cost' => 40,
            'quantity' => 1,
            'line_total' => 100,
            'profit_amount' => 60,
        ]);

        $refund = OrderRefund::query()->create([
            'order_id' => $order->id,
            'amount' => 100,
            'reason' => 'Full cash return',
            'processed_by' => $admin->id,
            'processed_at' => now(),
        ]);
        PosReturnItem::query()->create([
            'order_refund_id' => $refund->id,
            'order_id' => $order->id,
            'order_item_id' => $orderItem->id,
            'quantity' => 1,
            'amount' => 100,
            'restocked' => false,
        ]);

        $summary = $shiftService->summary($shift->fresh());

        $this->assertSame(100.0, $summary['cash_sales']);
        $this->assertSame(100.0, $summary['cash_refunds']);
        $this->assertSame(100.0, $summary['expected_cash']);
    }

    public function test_generic_order_refund_does_not_reduce_pos_cash_shift(): void
    {
        $admin = $this->createSuperAdmin();
        $shiftService = app(PosCashShiftService::class);
        $shift = $shiftService->openShift($admin, 100);

        $order = Order::query()->create([
            'sales_channel' => Order::SALES_CHANNEL_POS,
            'order_number' => 'POS-SHIFT-GENERIC-REFUND-001',
            'status' => Order::STATUS_COMPLETED,
            'payment_status' => Order::PAYMENT_STATUS_PAID,
            'payment_method' => Order::PAYMENT_METHOD_POS_CASH,
            'delivery_status' => Order::DELIVERY_STATUS_DELIVERED,
            'delivery_method' => Order::DELIVERY_METHOD_PICKUP,
            'grand_total' => 100,
            'refund_total' => 0,
            'customer_name' => 'Generic Refund Customer',
            'customer_email' => 'generic-refund@example.test',
            'customer_phone' => '01000000000',
            'shipping_address_line_1' => 'POS counter',
            'shipping_city' => 'Cairo',
            'placed_at' => now(),
            'meta' => [
                'cashier_user_id' => $admin->id,
                'pos_cash_shift_id' => $shift->id,
            ],
        ]);

        Payment::query()->create([
            'order_id' => $order->id,
            'method' => Order::PAYMENT_METHOD_POS_CASH,
            'provider' => 'pos',
            'status' => Payment::STATUS_PAID,
            'transaction_reference' => 'POS-CAPTURE-GENERIC-001',
            'amount' => 100,
            'currency' => 'EGP',
            'paid_at' => now(),
        ]);

        app(\App\Services\Commerce\OrderActionService::class)->refund(
            $order,
            100,
            'Generic admin refund',
            null,
            $admin->id,
            null,
            (string) Str::uuid()
        );

        $summary = $shiftService->summary($shift->fresh());

        $this->assertSame(100.0, $summary['cash_sales']);
        $this->assertSame(0.0, $summary['cash_refunds']);
        $this->assertSame(200.0, $summary['expected_cash']);
        $this->assertDatabaseCount('pos_return_items', 0);
    }

    public function test_pos_return_replayed_http_request_is_idempotent_but_new_return_key_processes_remaining_unit(): void
    {
        $admin = $this->createSuperAdmin();
        $product = $this->product('POS Replay Guard', '6224000000612', 5, false, 100);
        $cart = app(PosService::class)->cartFor($admin);

        $this->actingAs($admin);
        $this->post(route('admin.pos.scan', $cart), ['barcode' => $product->barcode])->assertSessionHas('success');
        $this->post(route('admin.pos.scan', $cart), ['barcode' => $product->barcode])->assertSessionHas('success');
        $this->post(route('admin.pos.checkout', $cart), [
            'payment_method' => Order::PAYMENT_METHOD_POS_CARD,
        ])->assertSessionHas('success');

        $order = Order::query()->where('sales_channel', Order::SALES_CHANNEL_POS)->firstOrFail();
        $item = $order->items()->firstOrFail();
        $this->assertSame(2, (int) $item->quantity);
        $this->assertSame(3, (int) $product->fresh()->quantity);
        $this->get(route('admin.pos.sales.show', $order))
            ->assertOk()
            ->assertSee('name="pos_return_idempotency_key"', false);

        $key = (string) Str::uuid();
        $payload = [
            'items' => [$item->id => 1],
            'reason' => 'Same physical POS return',
            'notes' => 'Replay must be ignored',
            'pos_return_idempotency_key' => $key,
        ];

        $this->post(route('admin.pos.sales.return', $order), collect($payload)->except('pos_return_idempotency_key')->all())
            ->assertSessionHasErrors('pos_return_idempotency_key');
        $this->assertSame(3, (int) $product->fresh()->quantity);

        $this->post(route('admin.pos.sales.return', $order), $payload)->assertSessionHas('success');
        $this->assertSame(4, (int) $product->fresh()->quantity);
        $this->assertSame(1, $order->refunds()->count());

        $this->post(route('admin.pos.sales.return', $order), $payload)->assertSessionHas('success');

        $this->assertSame(4, (int) $product->fresh()->quantity, 'An HTTP replay must not restock a different unit.');
        $this->assertSame(1, $order->refunds()->count(), 'An HTTP replay must not record a second refund.');
        $this->assertSame(1, (int) PosReturnItem::query()->where('order_id', $order->id)->sum('quantity'));
        $this->assertSame(1, InventoryMovement::query()
            ->where('order_id', $order->id)
            ->where('type', InventoryMovement::TYPE_REFUND_RESTOCK)
            ->count());

        $this->post(route('admin.pos.sales.return', $order), array_merge($payload, [
            'reason' => 'Different details with reused key',
        ]))->assertSessionHasErrors('pos_return_idempotency_key');
        $this->assertSame(1, $order->refunds()->count());
        $this->assertSame(4, (int) $product->fresh()->quantity);

        $this->post(route('admin.pos.sales.return', $order), array_merge($payload, [
            'pos_return_idempotency_key' => (string) Str::uuid(),
            'reason' => 'Another intentionally returned unit',
        ]))->assertSessionHas('success');

        $this->assertSame(5, (int) $product->fresh()->quantity);
        $this->assertSame(2, $order->refunds()->count());
        $this->assertSame(2, (int) PosReturnItem::query()->where('order_id', $order->id)->sum('quantity'));
    }

    public function test_cash_pos_return_requires_an_open_cash_shift(): void
    {
        $admin = $this->createSuperAdmin();
        $product = $this->product('POS Cash Return Shift Guard', '6224000000092', 2, false, 25);
        $shiftService = app(PosCashShiftService::class);
        $shift = $shiftService->openShift($admin, 100);
        $cart = app(PosService::class)->cartFor($admin);

        $this->actingAs($admin)
            ->post(route('admin.pos.scan', $cart), ['barcode' => $product->barcode])
            ->assertSessionHas('success');

        $this->post(route('admin.pos.checkout', $cart), [
            'payment_method' => Order::PAYMENT_METHOD_POS_CASH,
            'cash_received' => 25,
        ])->assertSessionHas('success');

        $order = Order::query()->where('sales_channel', Order::SALES_CHANNEL_POS)->firstOrFail();
        $orderItem = $order->items()->firstOrFail();

        $shiftService->closeShift($shift, $admin, 125);

        $this->post(route('admin.pos.sales.return', $order), [
            'items' => [$orderItem->id => 1],
            'reason' => 'Cash refund after shift close',
            'pos_return_idempotency_key' => (string) Str::uuid(),
        ])->assertSessionHasErrors('cash_shift');

        $this->assertDatabaseCount('order_refunds', 0);
        $this->assertDatabaseCount('pos_return_items', 0);
        $this->assertSame(Order::PAYMENT_STATUS_PAID, $order->fresh()->payment_status);
        $this->assertSame('0.00', $order->fresh()->refund_total);
        $this->assertSame(1, (int) $product->fresh()->quantity);
    }

    public function test_cash_checkout_rejects_insufficient_cash_without_writing_sale_or_stock(): void
    {
        $admin = $this->createSuperAdmin();
        $product = $this->product('POS Cash Guard Product', '6224000000006', 2, false, 30);
        $cart = app(PosService::class)->cartFor($admin);

        $this->actingAs($admin);
        app(PosCashShiftService::class)->openShift($admin, 100);
        $this->post(route('admin.pos.scan', $cart), ['barcode' => $product->barcode])
            ->assertSessionHas('success');

        $this->post(route('admin.pos.checkout', $cart), [
            'payment_method' => Order::PAYMENT_METHOD_POS_CASH,
            'cash_received' => 20,
        ])->assertSessionHasErrors('cash_received');

        $this->assertSame(2, (int) $product->fresh()->quantity);
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertSame(PosCart::STATUS_OPEN, $cart->fresh()->status);
    }

    public function test_card_terminal_checkout_does_not_require_cash_received(): void
    {
        $admin = $this->createSuperAdmin();
        $product = $this->product('POS Card Product', '6224000000007', 2, false, 45);
        $cart = app(PosService::class)->cartFor($admin);

        $this->actingAs($admin)
            ->post(route('admin.pos.scan', $cart), ['barcode' => $product->barcode])
            ->assertSessionHas('success');

        $this->post(route('admin.pos.checkout', $cart), [
            'payment_method' => Order::PAYMENT_METHOD_POS_CARD,
        ])->assertSessionHas('success');

        $order = Order::query()->where('sales_channel', Order::SALES_CHANNEL_POS)->firstOrFail();

        $this->assertSame(Order::PAYMENT_METHOD_POS_CARD, $order->payment_method);
        $this->assertSame(Order::PAYMENT_STATUS_PAID, $order->payment_status);
        $this->assertSame(0.0, (float) data_get($order->meta, 'pos.change_due'));
        $this->assertSame(1, (int) $product->fresh()->quantity);
        $this->assertDatabaseHas('payments', [
            'order_id' => $order->id,
            'method' => Order::PAYMENT_METHOD_POS_CARD,
            'provider' => 'card_terminal',
            'status' => Payment::STATUS_PAID,
        ]);
    }

    public function test_pos_checkout_snapshots_inventory_valuation_cost_for_cogs(): void
    {
        $admin = $this->createSuperAdmin();
        $product = $this->product('POS Valuation Product', '6224000000099', 3, false, 50, 10);
        $product->forceFill(['inventory_cost_price' => 27])->save();
        $cart = app(PosService::class)->cartFor($admin);

        $this->actingAs($admin)
            ->post(route('admin.pos.scan', $cart), ['barcode' => $product->barcode])
            ->assertSessionHas('success');

        $this->post(route('admin.pos.checkout', $cart), [
            'payment_method' => Order::PAYMENT_METHOD_POS_CARD,
        ])->assertSessionHas('success');

        $order = Order::query()
            ->where('sales_channel', Order::SALES_CHANNEL_POS)
            ->firstOrFail();
        $item = $order->items()->firstOrFail();

        $this->assertSame(27.0, (float) $item->unit_cost);
        $this->assertSame(27.0, (float) $order->cost_total);
        $this->assertDatabaseHas('inventory_movements', [
            'order_id' => $order->id,
            'product_id' => $product->id,
            'quantity_change' => -1,
            'unit_cost' => 27,
        ]);
        $this->assertSame(10.0, (float) $product->fresh()->cost_price);
        $this->assertSame(27.0, (float) $product->fresh()->inventory_cost_price);
    }

    public function test_pos_customer_search_attach_and_checkout_links_customer_account(): void
    {
        $admin = $this->createSuperAdmin();
        $customer = User::factory()->create([
            'role_as' => 0,
            'name' => 'Mona POS Customer',
            'email' => 'mona.pos@example.test',
        ]);
        $staff = User::factory()->create([
            'role_as' => 1,
            'name' => 'Mona Internal Staff',
            'email' => 'mona.staff@example.test',
        ]);
        $product = $this->product('POS Customer Product', '6224000000014', 3, false, 25, 10);
        $cart = app(PosService::class)->cartFor($admin);

        $this->actingAs($admin)
            ->getJson(route('admin.pos.lookups.customers', ['q' => 'Mona']))
            ->assertOk()
            ->assertJsonPath('results.0.id', $customer->id)
            ->assertJsonPath('results.0.email', 'mona.pos@example.test')
            ->assertDontSee('Mona Internal Staff')
            ->assertDontSee('mona.staff@example.test');

        $this->post(route('admin.pos.customer.attach', [
            'posCart' => $cart->id,
            'user' => $customer->id,
        ]))->assertRedirect(route('admin.pos.index'))->assertSessionHas('success');

        $attachedCart = $cart->fresh('customer');
        $this->assertSame($customer->id, (int) $attachedCart->customer_user_id);
        $this->assertSame($customer->name, $attachedCart->customer_name);
        $this->assertSame($customer->email, $attachedCart->customer->email);
        $this->assertDatabaseHas('admin_activity_logs', [
            'admin_user_id' => $admin->id,
            'action' => 'pos_customer_attached',
            'subject_id' => $cart->id,
        ]);

        $this->post(route('admin.pos.scan', $cart), ['barcode' => $product->barcode])
            ->assertSessionHas('success');

        $this->post(route('admin.pos.checkout', $cart), [
            'payment_method' => Order::PAYMENT_METHOD_POS_CARD,
            'customer_name' => 'Ignored manual name',
        ])->assertSessionHas('success');

        $order = Order::query()->where('sales_channel', Order::SALES_CHANNEL_POS)->firstOrFail();

        $this->assertSame($customer->id, (int) $order->user_id);
        $this->assertSame($customer->name, $order->customer_name);
        $this->assertSame($customer->email, $order->customer_email);
        $this->assertSame($customer->id, (int) data_get($order->meta, 'customer_user_id'));
        $this->assertSame(2, (int) $product->fresh()->quantity);

        $this->actingAs($customer)
            ->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee(__('In-store purchase'))
            ->assertSee(__('This purchase was completed at the store counter. No shipping address is required.'))
            ->assertSee(__('Paid by card terminal at the store counter.'))
            ->assertDontSee(__('Shipping address'));
    }

    public function test_pos_customer_attachment_is_owner_scoped_and_rejects_staff_accounts(): void
    {
        $firstCashier = $this->createSuperAdmin();
        $secondCashier = $this->createSuperAdmin();
        $customer = User::factory()->create(['role_as' => 0]);
        $staff = User::factory()->create(['role_as' => 1]);
        $cart = app(PosService::class)->cartFor($firstCashier);

        $this->actingAs($secondCashier)
            ->post(route('admin.pos.customer.attach', [
                'posCart' => $cart->id,
                'user' => $customer->id,
            ]))
            ->assertSessionHasErrors('cart');

        $this->assertNull($cart->fresh()->customer_user_id);

        $this->actingAs($firstCashier)
            ->post(route('admin.pos.customer.attach', [
                'posCart' => $cart->id,
                'user' => $staff->id,
            ]))
            ->assertSessionHasErrors('customer');

        $this->assertNull($cart->fresh()->customer_user_id);

        $this->post(route('admin.pos.customer.attach', [
            'posCart' => $cart->id,
            'user' => $customer->id,
        ]))->assertSessionHas('success');

        $this->delete(route('admin.pos.customer.detach', $cart))
            ->assertRedirect(route('admin.pos.index'))
            ->assertSessionHas('success');

        $this->assertNull($cart->fresh()->customer_user_id);
        $this->assertNull($cart->fresh()->customer_name);
        $this->assertDatabaseHas('admin_activity_logs', [
            'admin_user_id' => $firstCashier->id,
            'action' => 'pos_customer_detached',
            'subject_id' => $cart->id,
        ]);
    }

    public function test_pos_checkout_rechecks_attached_customer_account_before_writing_sale(): void
    {
        $admin = $this->createSuperAdmin();
        $customer = User::factory()->create([
            'role_as' => 0,
            'name' => 'Customer Before Role Change',
            'email' => 'before-change@example.test',
        ]);
        $product = $this->product('POS Customer Recheck Product', '6224000000015', 2, false, 30);
        $cart = app(PosService::class)->cartFor($admin);

        $this->actingAs($admin)
            ->post(route('admin.pos.customer.attach', [
                'posCart' => $cart->id,
                'user' => $customer->id,
            ]))
            ->assertSessionHas('success');

        $this->post(route('admin.pos.scan', $cart), ['barcode' => $product->barcode])
            ->assertSessionHas('success');

        $customer->update(['role_as' => 1]);

        $this->post(route('admin.pos.checkout', $cart), [
            'payment_method' => Order::PAYMENT_METHOD_POS_CARD,
        ])->assertSessionHasErrors('customer');

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertSame(2, (int) $product->fresh()->quantity);
        $this->assertSame(PosCart::STATUS_OPEN, $cart->fresh()->status);
    }

    public function test_cashier_can_hold_and_resume_sale_without_mutating_inventory(): void
    {
        $admin = $this->createSuperAdmin();
        $product = $this->product('POS Held Product', '6224000000010', 5, false, 22, 8);
        $cart = app(PosService::class)->cartFor($admin);

        $this->actingAs($admin);
        $this->post(route('admin.pos.scan', $cart), ['barcode' => $product->barcode])->assertSessionHas('success');
        $this->post(route('admin.pos.scan', $cart), ['barcode' => $product->barcode])->assertSessionHas('success');

        $this->post(route('admin.pos.hold', $cart), [
            'hold_label' => 'Counter A',
            'customer_name' => 'Held Customer',
            'notes' => 'Customer will return.',
        ])->assertRedirect(route('admin.pos.index'))->assertSessionHas('success');

        $heldCart = $cart->fresh();
        $this->assertSame(PosCart::STATUS_HELD, $heldCart->status);
        $this->assertNull($heldCart->open_token);
        $this->assertSame('Counter A', $heldCart->hold_label);
        $this->assertNotNull($heldCart->held_at);
        $this->assertSame('Held Customer', $heldCart->customer_name);
        $this->assertSame('Customer will return.', $heldCart->notes);
        $this->assertSame(5, (int) $product->fresh()->quantity);
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseHas('admin_activity_logs', [
            'admin_user_id' => $admin->id,
            'action' => 'pos_sale_held',
            'subject_id' => $heldCart->id,
        ]);

        $this->get(route('admin.pos.index'))
            ->assertOk()
            ->assertSee('Counter A')
            ->assertSee(__('Resume sale'));

        $newOpenCart = PosCart::query()
            ->where('cashier_user_id', $admin->id)
            ->where('status', PosCart::STATUS_OPEN)
            ->firstOrFail();

        $this->assertNotSame($heldCart->id, $newOpenCart->id);
        $this->assertTrue($newOpenCart->items()->doesntExist());

        $this->post(route('admin.pos.resume', $heldCart))
            ->assertRedirect(route('admin.pos.index'))
            ->assertSessionHas('success');

        $this->assertSame(PosCart::STATUS_ABANDONED, $newOpenCart->fresh()->status);
        $this->assertNull($newOpenCart->fresh()->open_token);

        $resumedCart = $heldCart->fresh();
        $this->assertSame(PosCart::STATUS_OPEN, $resumedCart->status);
        $this->assertSame('cashier:' . $admin->id, $resumedCart->open_token);
        $this->assertNull($resumedCart->held_at);
        $this->assertSame('Held Customer', $resumedCart->customer_name);
        $this->assertSame('Customer will return.', $resumedCart->notes);
        $this->assertSame(2, (int) $resumedCart->items()->sum('quantity'));
        $this->assertSame(5, (int) $product->fresh()->quantity);
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseHas('admin_activity_logs', [
            'admin_user_id' => $admin->id,
            'action' => 'pos_sale_resumed',
            'subject_id' => $resumedCart->id,
        ]);
    }

    public function test_resume_is_blocked_when_current_sale_contains_items(): void
    {
        $admin = $this->createSuperAdmin();
        $heldProduct = $this->product('POS First Held Product', '6224000000011', 3, false, 12);
        $currentProduct = $this->product('POS Current Product', '6224000000012', 3, false, 14);

        $heldCart = app(PosService::class)->cartFor($admin);

        $this->actingAs($admin)
            ->post(route('admin.pos.scan', $heldCart), ['barcode' => $heldProduct->barcode])
            ->assertSessionHas('success');

        $this->post(route('admin.pos.hold', $heldCart), [
            'hold_label' => 'Waiting customer',
        ])->assertSessionHas('success');

        $currentCart = app(PosService::class)->cartFor($admin);

        $this->post(route('admin.pos.scan', $currentCart), ['barcode' => $currentProduct->barcode])
            ->assertSessionHas('success');

        $this->post(route('admin.pos.resume', $heldCart))
            ->assertSessionHasErrors('cart');

        $this->assertSame(PosCart::STATUS_HELD, $heldCart->fresh()->status);
        $this->assertSame(PosCart::STATUS_OPEN, $currentCart->fresh()->status);
        $this->assertSame('cashier:' . $admin->id, $currentCart->fresh()->open_token);
        $this->assertSame(1, (int) $currentCart->items()->sum('quantity'));
    }

    public function test_held_sale_discard_and_ownership_guards_do_not_touch_stock(): void
    {
        $firstCashier = $this->createSuperAdmin();
        $secondCashier = $this->createSuperAdmin();
        $product = $this->product('POS Discard Held Product', '6224000000013', 4, false, 16);
        $cart = app(PosService::class)->cartFor($firstCashier);

        $this->actingAs($firstCashier)
            ->post(route('admin.pos.scan', $cart), ['barcode' => $product->barcode])
            ->assertSessionHas('success');

        $this->post(route('admin.pos.hold', $cart), [
            'hold_label' => 'Do not lose',
        ])->assertSessionHas('success');

        $this->actingAs($secondCashier)
            ->post(route('admin.pos.resume', $cart))
            ->assertSessionHasErrors('cart');

        $this->delete(route('admin.pos.held.destroy', $cart))
            ->assertSessionHasErrors('cart');

        $this->assertSame(PosCart::STATUS_HELD, $cart->fresh()->status);
        $this->assertSame(4, (int) $product->fresh()->quantity);

        $this->actingAs($firstCashier)
            ->delete(route('admin.pos.held.destroy', $cart))
            ->assertRedirect(route('admin.pos.index'))
            ->assertSessionHas('success');

        $this->assertSame(PosCart::STATUS_ABANDONED, $cart->fresh()->status);
        $this->assertNull($cart->fresh()->held_at);
        $this->assertSame(4, (int) $product->fresh()->quantity);
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseHas('admin_activity_logs', [
            'admin_user_id' => $firstCashier->id,
            'action' => 'pos_held_sale_discarded',
            'subject_id' => $cart->id,
        ]);
    }

    public function test_cashier_role_cannot_apply_pos_discounts(): void
    {
        app(AuthorizationService::class)->syncDefaults();

        $cashier = User::factory()->create(['role_as' => 1]);
        $cashierRole = Role::query()->where('slug', 'cashier')->firstOrFail();
        $cashier->roles()->sync([$cashierRole->id]);

        $product = $this->product('POS Discount Permission Product', '6224000000010', 2, false, 25);
        $cart = app(PosService::class)->cartFor($cashier);

        $this->actingAs($cashier)
            ->post(route('admin.pos.scan', $cart), ['barcode' => $product->barcode])
            ->assertSessionHas('success');

        $item = PosCartItem::query()->where('pos_cart_id', $cart->id)->firstOrFail();

        $this->patch(route('admin.pos.items.discount.update', ['posCart' => $cart->id, 'posCartItem' => $item->id]), [
            'discount_type' => PosService::DISCOUNT_TYPE_PERCENT,
            'discount_value' => 10,
            'discount_reason' => 'Not authorized',
        ])->assertForbidden();

        $this->patch(route('admin.pos.discount.update', $cart), [
            'discount_type' => PosService::DISCOUNT_TYPE_FIXED,
            'discount_value' => 5,
            'discount_reason' => 'Not authorized',
        ])->assertForbidden();

        $this->assertFalse($cashier->fresh()->hasPermission('pos.discount'));
        $this->assertNull($item->fresh()->discount_type);
        $this->assertNull($cart->fresh()->discount_type);
    }

    public function test_pos_money_inputs_reject_overprecision_before_sale_mutation(): void
    {
        $admin = $this->createSuperAdmin();
        $product = $this->product('POS Money Precision Guard', '6224000000031', 2, false, 1.00, 0.40);
        $cart = app(PosService::class)->cartFor($admin);

        $this->actingAs($admin);
        app(PosCashShiftService::class)->openShift($admin, '0.00');
        $this->post(route('admin.pos.scan', $cart), ['barcode' => $product->barcode])
            ->assertSessionHas('success');

        $item = PosCartItem::query()->where('pos_cart_id', $cart->id)->firstOrFail();

        $this->patch(route('admin.pos.items.discount.update', ['posCart' => $cart->id, 'posCartItem' => $item->id]), [
            'discount_type' => PosService::DISCOUNT_TYPE_FIXED,
            'discount_value' => '0.009',
            'discount_reason' => 'Invalid precision',
        ])->assertSessionHasErrors('discount_value');

        $this->patch(route('admin.pos.discount.update', $cart), [
            'discount_type' => PosService::DISCOUNT_TYPE_FIXED,
            'discount_value' => '0.009',
            'discount_reason' => 'Invalid precision',
        ])->assertSessionHasErrors('discount_value');

        $this->post(route('admin.pos.checkout', $cart), [
            'payment_method' => Order::PAYMENT_METHOD_POS_CASH,
            'cash_received' => '1.009',
        ])->assertSessionHasErrors('cash_received');

        $this->assertNull($item->fresh()->discount_type);
        $this->assertNull($cart->fresh()->discount_type);
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('payments', 0);
        $this->assertSame(2, (int) $product->fresh()->quantity);
        $this->assertSame(PosCart::STATUS_OPEN, $cart->fresh()->status);
    }

    public function test_pos_checkout_uses_exact_cents_for_percentage_discount_allocation_and_change(): void
    {
        $admin = $this->createSuperAdmin();
        $firstProduct = $this->product('POS Exact Ten Cents', '6224000000032', 2, false, 0.10, 0.04);
        $secondProduct = $this->product('POS Exact Twenty Cents', '6224000000033', 2, false, 0.20, 0.08);
        $cart = app(PosService::class)->cartFor($admin);

        $this->actingAs($admin);
        app(PosCashShiftService::class)->openShift($admin, '0.00');
        $this->post(route('admin.pos.scan', $cart), ['barcode' => $firstProduct->barcode])
            ->assertSessionHas('success');
        $this->post(route('admin.pos.scan', $cart), ['barcode' => $secondProduct->barcode])
            ->assertSessionHas('success');

        $this->patch(route('admin.pos.discount.update', $cart), [
            'discount_type' => PosService::DISCOUNT_TYPE_PERCENT,
            'discount_value' => '5.00',
            'discount_reason' => 'Exact cents regression',
        ])->assertSessionHas('success');

        $summary = app(PosService::class)->summary($cart->fresh(['items.product', 'items.variant']));
        $this->assertSame(0.30, $summary['subtotal']);
        $this->assertSame(0.02, $summary['order_discount_total']);
        $this->assertSame(0.28, $summary['grand_total']);

        $this->post(route('admin.pos.checkout', $cart), [
            'payment_method' => Order::PAYMENT_METHOD_POS_CASH,
            'cash_received' => '0.30',
        ])->assertSessionHas('success');

        $order = Order::query()->where('sales_channel', Order::SALES_CHANNEL_POS)->firstOrFail();
        $firstItem = $order->items()->where('product_id', $firstProduct->id)->firstOrFail();
        $secondItem = $order->items()->where('product_id', $secondProduct->id)->firstOrFail();
        $payment = Payment::query()->where('order_id', $order->id)->firstOrFail();

        $this->assertSame('0.30', $order->subtotal);
        $this->assertSame('0.02', $order->discount_total);
        $this->assertSame('0.28', $order->grand_total);
        $this->assertSame('0.09', $firstItem->line_total);
        $this->assertSame('0.19', $secondItem->line_total);
        $this->assertSame('0.28', $payment->amount);
        $this->assertSame(0.02, (float) data_get($order->meta, 'pos.change_due'));
        $this->assertSame(0.02, (float) data_get($order->meta, 'pos.discounts.order_discount.amount'));
    }

    public function test_pos_line_and_sale_discounts_flow_into_order_payment_profit_and_change(): void
    {
        $admin = $this->createSuperAdmin();
        $product = $this->product('POS Discount Product', '6224000000011', 5, false, 100, 40);
        $cart = app(PosService::class)->cartFor($admin);

        $this->actingAs($admin);
        app(PosCashShiftService::class)->openShift($admin, 100);
        $this->post(route('admin.pos.scan', $cart), ['barcode' => $product->barcode])->assertSessionHas('success');
        $this->post(route('admin.pos.scan', $cart), ['barcode' => $product->barcode])->assertSessionHas('success');

        $item = PosCartItem::query()->where('pos_cart_id', $cart->id)->firstOrFail();

        $this->patch(route('admin.pos.items.discount.update', ['posCart' => $cart->id, 'posCartItem' => $item->id]), [
            'discount_type' => PosService::DISCOUNT_TYPE_PERCENT,
            'discount_value' => 10,
            'discount_reason' => 'Loyalty adjustment',
        ])->assertSessionHas('success');

        $this->patch(route('admin.pos.discount.update', $cart), [
            'discount_type' => PosService::DISCOUNT_TYPE_FIXED,
            'discount_value' => 30,
            'discount_reason' => 'Manager approved promotion',
        ])->assertSessionHas('success');

        $summary = app(PosService::class)->summary($cart->fresh(['items.product', 'items.variant']));
        $this->assertSame(200.0, $summary['subtotal']);
        $this->assertSame(20.0, $summary['line_discount_total']);
        $this->assertSame(30.0, $summary['order_discount_total']);
        $this->assertSame(50.0, $summary['discount_total']);
        $this->assertSame(150.0, $summary['grand_total']);

        $this->post(route('admin.pos.checkout', $cart), [
            'payment_method' => Order::PAYMENT_METHOD_POS_CASH,
            'cash_received' => 160,
        ])->assertSessionHas('success');

        $order = Order::query()->where('sales_channel', Order::SALES_CHANNEL_POS)->firstOrFail();
        $orderItem = $order->items()->firstOrFail();

        $this->assertSame('200.00', $order->subtotal);
        $this->assertSame('50.00', $order->discount_total);
        $this->assertSame('150.00', $order->grand_total);
        $this->assertSame('80.00', $order->cost_total);
        $this->assertSame('70.00', $order->profit_total);
        $this->assertSame('150.00', $orderItem->line_total);
        $this->assertSame('70.00', $orderItem->profit_amount);
        $this->assertSame(20.0, (float) data_get($orderItem->meta, 'pos.discount.line_amount'));
        $this->assertSame(30.0, (float) data_get($orderItem->meta, 'pos.discount.order_share'));
        $this->assertSame(50.0, (float) data_get($orderItem->meta, 'pos.discount.total_amount'));
        $this->assertSame('Manager approved promotion', data_get($order->meta, 'pos.discounts.order_discount.reason'));
        $this->assertSame(10.0, (float) data_get($order->meta, 'pos.change_due'));

        $this->assertDatabaseHas('payments', [
            'order_id' => $order->id,
            'amount' => 150,
            'status' => Payment::STATUS_PAID,
        ]);
        $this->assertSame(3, (int) $product->fresh()->quantity);
        $this->assertDatabaseHas('admin_activity_logs', [
            'admin_user_id' => $admin->id,
            'action' => 'pos_line_discount_updated',
            'subject_id' => $cart->id,
        ]);
        $this->assertDatabaseHas('admin_activity_logs', [
            'admin_user_id' => $admin->id,
            'action' => 'pos_sale_discount_updated',
            'subject_id' => $cart->id,
        ]);
    }

    public function test_pos_discount_requires_reason_and_cannot_exceed_eligible_total(): void
    {
        $admin = $this->createSuperAdmin();
        $product = $this->product('POS Discount Guard Product', '6224000000012', 2, false, 20);
        $cart = app(PosService::class)->cartFor($admin);

        $this->actingAs($admin)
            ->post(route('admin.pos.scan', $cart), ['barcode' => $product->barcode])
            ->assertSessionHas('success');

        $item = PosCartItem::query()->where('pos_cart_id', $cart->id)->firstOrFail();

        $this->patch(route('admin.pos.items.discount.update', ['posCart' => $cart->id, 'posCartItem' => $item->id]), [
            'discount_type' => PosService::DISCOUNT_TYPE_FIXED,
            'discount_value' => 5,
            'discount_reason' => '',
        ])->assertSessionHasErrors('discount_reason');

        $this->patch(route('admin.pos.items.discount.update', ['posCart' => $cart->id, 'posCartItem' => $item->id]), [
            'discount_type' => PosService::DISCOUNT_TYPE_FIXED,
            'discount_value' => 25,
            'discount_reason' => 'Too large',
        ])->assertSessionHasErrors('discount_value');

        $this->patch(route('admin.pos.discount.update', $cart), [
            'discount_type' => PosService::DISCOUNT_TYPE_PERCENT,
            'discount_value' => 101,
            'discount_reason' => 'Too large',
        ])->assertSessionHasErrors('discount_value');

        $this->assertNull($item->fresh()->discount_type);
        $this->assertNull($cart->fresh()->discount_type);
        $this->assertDatabaseCount('orders', 0);
        $this->assertSame(2, (int) $product->fresh()->quantity);
    }

    public function test_pos_receipt_is_read_only_and_supports_print_paper_sizes(): void
    {
        $admin = $this->createSuperAdmin();
        $product = $this->product('POS Receipt Product', '6224000000009', 3, false, 18, 7);
        $cart = app(PosService::class)->cartFor($admin);

        app(PosCashShiftService::class)->openShift($admin, 100);
        $this->actingAs($admin)
            ->post(route('admin.pos.scan', $cart), ['barcode' => $product->barcode])
            ->assertSessionHas('success');

        $this->post(route('admin.pos.checkout', $cart), [
            'payment_method' => Order::PAYMENT_METHOD_POS_CASH,
            'cash_received' => 20,
            'customer_name' => 'Receipt Customer',
        ])->assertSessionHas('success');

        $order = Order::query()->where('sales_channel', Order::SALES_CHANNEL_POS)->firstOrFail();
        $orderCount = Order::query()->count();
        $paymentCount = Payment::query()->count();
        $movementCount = InventoryMovement::query()->count();
        $stockAfterSale = (int) $product->fresh()->quantity;

        $this->get(route('admin.pos.sales.show', $order) . '?receipt=1&paper=58')
            ->assertOk()
            ->assertSee(__('Sales receipt'))
            ->assertSee($order->order_number)
            ->assertSee('POS Receipt Product')
            ->assertSee('data-receipt-paper="58"', false);

        $this->get(route('admin.pos.sales.show', $order) . '?receipt=1&paper=unsupported')
            ->assertOk()
            ->assertSee('data-receipt-paper="80"', false);

        $this->assertSame($orderCount, Order::query()->count());
        $this->assertSame($paymentCount, Payment::query()->count());
        $this->assertSame($movementCount, InventoryMovement::query()->count());
        $this->assertSame($stockAfterSale, (int) $product->fresh()->quantity);
    }

    public function test_completed_sale_page_is_limited_to_owner_or_broader_order_reviewers(): void
    {
        app(AuthorizationService::class)->syncDefaults();

        $firstCashier = $this->createSuperAdmin();
        $secondCashier = $this->createSuperAdmin();
        $cashierRole = Role::query()->where('slug', 'cashier')->firstOrFail();
        $firstCashier->roles()->sync([$cashierRole->id]);
        $secondCashier->roles()->sync([$cashierRole->id]);

        $product = $this->product('POS Ownership Product', '6224000000008', 2, false, 12);
        $cart = app(PosService::class)->cartFor($firstCashier);

        $this->actingAs($firstCashier)
            ->post(route('admin.pos.scan', $cart), ['barcode' => $product->barcode])
            ->assertSessionHas('success');

        $this->post(route('admin.pos.checkout', $cart), [
            'payment_method' => Order::PAYMENT_METHOD_POS_CARD,
        ])->assertSessionHas('success');

        $order = Order::query()->where('sales_channel', Order::SALES_CHANNEL_POS)->firstOrFail();

        $this->get(route('admin.pos.sales.show', $order))->assertOk();

        $this->actingAs($secondCashier)
            ->get(route('admin.pos.sales.show', $order))
            ->assertForbidden();

        $this->get(route('admin.pos.sales.show', $order) . '?receipt=1&paper=80')
            ->assertForbidden();
    }

    public function test_pos_rejects_expired_tracked_stock_before_cart_add(): void
    {
        $admin = $this->createSuperAdmin();
        $product = $this->product('POS Expired Product', '6224000000098', 2, false, 50, 20);

        InventoryLot::query()->create([
            'product_id' => $product->id,
            'lot_code' => 'POS-EXP-'.Str::upper(Str::random(6)),
            'source_type' => 'test_seed',
            'initial_quantity' => 2,
            'quantity_on_hand' => 2,
            'unit_cost' => 20,
            'expiration_date' => today()->subDay(),
            'received_at' => now()->subDays(2),
        ]);

        $cart = app(PosService::class)->cartFor($admin);

        $this->actingAs($admin)
            ->post(route('admin.pos.scan', $cart), ['barcode' => $product->barcode])
            ->assertSessionHasErrors('barcode');

        $this->assertDatabaseCount('pos_cart_items', 0);
        $this->assertSame(2, (int) $product->fresh()->quantity);
    }

    public function test_pos_item_return_uses_discounted_snapshot_and_restocks_once(): void
    {
        $admin = $this->createSuperAdmin();
        $product = $this->product('POS Return Product', '6224000000020', 5, false, 100, 40);
        $product->forceFill(['inventory_cost_price' => 40])->save();

        $earlyLot = InventoryLot::query()->create([
            'product_id' => $product->id,
            'lot_code' => 'POS-RETURN-EARLY-'.Str::upper(Str::random(6)),
            'source_type' => 'test_seed',
            'initial_quantity' => 1,
            'quantity_on_hand' => 1,
            'unit_cost' => 10,
            'expiration_date' => today()->addDays(5),
            'received_at' => now()->subDay(),
        ]);
        InventoryLot::query()->create([
            'product_id' => $product->id,
            'lot_code' => 'POS-RETURN-LATE-'.Str::upper(Str::random(6)),
            'source_type' => 'test_seed',
            'initial_quantity' => 4,
            'quantity_on_hand' => 4,
            'unit_cost' => 30,
            'expiration_date' => today()->addDays(30),
            'received_at' => now(),
        ]);

        $cart = app(PosService::class)->cartFor($admin);

        $this->actingAs($admin);
        app(PosCashShiftService::class)->openShift($admin, 100);
        $this->post(route('admin.pos.scan', $cart), ['barcode' => $product->barcode])->assertSessionHas('success');
        $this->post(route('admin.pos.scan', $cart), ['barcode' => $product->barcode])->assertSessionHas('success');

        $item = PosCartItem::query()->where('pos_cart_id', $cart->id)->firstOrFail();
        $this->patch(route('admin.pos.items.discount.update', ['posCart' => $cart->id, 'posCartItem' => $item->id]), [
            'discount_type' => PosService::DISCOUNT_TYPE_PERCENT,
            'discount_value' => 10,
            'discount_reason' => 'Return snapshot test',
        ])->assertSessionHas('success');
        $this->patch(route('admin.pos.discount.update', $cart), [
            'discount_type' => PosService::DISCOUNT_TYPE_FIXED,
            'discount_value' => 30,
            'discount_reason' => 'Manager discount',
        ])->assertSessionHas('success');

        $this->post(route('admin.pos.checkout', $cart), [
            'payment_method' => Order::PAYMENT_METHOD_POS_CASH,
            'cash_received' => 160,
        ])->assertSessionHas('success');

        $order = Order::query()->where('sales_channel', Order::SALES_CHANNEL_POS)->firstOrFail();
        $orderItem = $order->items()->firstOrFail();
        $allocations = $orderItem->meta['inventory_lot_allocations'] ?? [];
        $sourceLotId = (int) ($allocations[0]['lot_id'] ?? 0);

        $this->assertSame('150.00', $orderItem->line_total);
        $this->assertNotSame(0, $sourceLotId);
        $this->assertSame($earlyLot->id, $sourceLotId);
        $this->assertSame('40.00', $order->fresh()->cost_total);
        $this->assertSame('110.00', $order->fresh()->profit_total);
        $this->assertSame(0, (int) $earlyLot->fresh()->quantity_on_hand);
        $this->assertSame(3, (int) $product->fresh()->quantity);

        $this->post(route('admin.pos.sales.return', $order), [
            'items' => [$orderItem->id => 1],
            'reason' => 'Customer changed mind',
            'notes' => 'Returned at counter',
            'pos_return_idempotency_key' => (string) Str::uuid(),
        ])->assertRedirect(route('admin.pos.sales.show', $order))->assertSessionHas('success');

        $this->assertDatabaseHas('order_refunds', [
            'order_id' => $order->id,
            'amount' => 75,
            'reason' => 'Customer changed mind',
            'processed_by' => $admin->id,
        ]);
        $refundId = $order->refunds()->value('id');
        $this->assertDatabaseHas('pos_return_items', [
            'order_refund_id' => $refundId,
            'order_id' => $order->id,
            'order_item_id' => $orderItem->id,
            'quantity' => 1,
            'amount' => 75,
            'restocked' => 1,
        ]);

        $otherOrder = Order::query()->create([
            'sales_channel' => Order::SALES_CHANNEL_POS,
            'order_number' => 'POS-RETURN-OWN-'.Str::upper(Str::random(6)),
            'status' => Order::STATUS_COMPLETED,
            'payment_status' => Order::PAYMENT_STATUS_PAID,
            'payment_method' => Order::PAYMENT_METHOD_POS_CASH,
            'delivery_status' => Order::DELIVERY_STATUS_DELIVERED,
            'delivery_method' => Order::DELIVERY_METHOD_PICKUP,
            'grand_total' => 50,
            'customer_name' => 'Ownership Customer',
            'customer_email' => 'ownership@example.test',
            'customer_phone' => '01000000001',
            'shipping_address_line_1' => 'POS counter',
            'shipping_city' => 'Cairo',
            'placed_at' => now(),
        ]);
        $otherItem = $otherOrder->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'sku' => $product->sku,
            'unit_price' => 50,
            'unit_cost' => 20,
            'quantity' => 1,
            'line_total' => 50,
            'profit_amount' => 30,
        ]);
        $posReturnItem = PosReturnItem::query()->where('order_refund_id', $refundId)->firstOrFail();

        try {
            $posReturnItem->forceFill([
                'order_id' => $otherOrder->id,
                'order_item_id' => $otherItem->id,
            ])->save();
            $this->fail('Database must reject POS return provenance that crosses orders.');
        } catch (QueryException) {
            $this->assertTrue(true);
        }

        $this->assertSame($order->id, (int) $posReturnItem->fresh()->order_id);
        $this->assertSame($orderItem->id, (int) $posReturnItem->fresh()->order_item_id);
        $this->assertSame(4, (int) $product->fresh()->quantity);
        $this->assertSame(1, (int) InventoryLot::query()->whereKey($sourceLotId)->value('quantity_on_hand'));
        $this->assertSame(
            4,
            (int) InventoryLot::query()->where('product_id', $product->id)->sum('quantity_on_hand')
        );
        $this->assertSame(Order::PAYMENT_STATUS_PARTIALLY_REFUNDED, $order->fresh()->payment_status);
        $this->assertSame('75.00', $order->fresh()->refund_total);
        $this->assertSame('40.00', $order->fresh()->cost_total);
        $this->assertSame('45.00', $order->fresh()->profit_total);
        $this->assertDatabaseHas('inventory_movements', [
            'order_id' => $order->id,
            'product_id' => $product->id,
            'type' => InventoryMovement::TYPE_REFUND_RESTOCK,
            'quantity_change' => 1,
        ]);

        $this->post(route('admin.pos.sales.return', $order), [
            'items' => [$orderItem->id => 2],
            'reason' => 'Attempt duplicate return',
            'pos_return_idempotency_key' => (string) Str::uuid(),
        ])->assertSessionHasErrors('items');

        $this->assertSame(4, (int) $product->fresh()->quantity);
        $this->assertSame(1, (int) $order->refunds()->count());
    }

    public function test_cashier_role_cannot_process_pos_returns_without_return_permission(): void
    {
        app(AuthorizationService::class)->syncDefaults();

        $cashier = User::factory()->create(['role_as' => 1]);
        $cashierRole = Role::query()->where('slug', 'cashier')->firstOrFail();
        $cashier->roles()->sync([$cashierRole->id]);
        $product = $this->product('POS Return Permission Product', '6224000000021', 2, false, 25);
        $cart = app(PosService::class)->cartFor($cashier);

        $this->actingAs($cashier)
            ->post(route('admin.pos.scan', $cart), ['barcode' => $product->barcode])
            ->assertSessionHas('success');
        $this->post(route('admin.pos.checkout', $cart), [
            'payment_method' => Order::PAYMENT_METHOD_POS_CARD,
        ])->assertSessionHas('success');

        $order = Order::query()->where('sales_channel', Order::SALES_CHANNEL_POS)->firstOrFail();
        $orderItem = $order->items()->firstOrFail();

        $this->post(route('admin.pos.sales.return', $order), [
            'items' => [$orderItem->id => 1],
            'reason' => 'Not authorized',
            'pos_return_idempotency_key' => (string) Str::uuid(),
        ])->assertForbidden();

        $this->assertFalse($cashier->fresh()->hasPermission('pos.return'));
        $this->assertDatabaseCount('order_refunds', 0);
        $this->assertDatabaseCount('pos_return_items', 0);
        $this->assertSame(1, (int) $product->fresh()->quantity);
    }

    public function test_task_first_workspace_integrated_counter_lifecycle(): void
    {
        $admin = $this->createSuperAdmin();
        $product = $this->product('Synthetic Counter Item', '6224000000876', 5, false, 20, 8);
        $this->actingAs($admin)->withSession(['locale'=>'en']);
        $cart = app(PosService::class)->cartFor($admin);

        $this->get(route('admin.pos.index'))->assertOk()
            ->assertSee('data-pos-taskbar', false)
            ->assertSee('id="pos-shift"', false)
            ->assertSee('data-pos-scan-link', false)
            ->assertSee('href="#pos-checkout"', false);
        $this->post(route('admin.pos.shifts.open'), ['opening_cash'=>100])->assertSessionHas('success');
        $this->post(route('admin.pos.scan', $cart), ['barcode'=>$product->barcode])->assertSessionHas('success');
        $this->post(route('admin.pos.catalog.add', [$cart, $product]))->assertSessionHas('success');
        $this->patch(route('admin.pos.discount.update', $cart), [
            'discount_type'=>PosService::DISCOUNT_TYPE_FIXED,'discount_value'=>10,'discount_reason'=>'Synthetic counter test',
        ])->assertSessionHas('success');
        $this->post(route('admin.pos.hold', $cart), ['hold_label'=>'Synthetic pause'])->assertSessionHas('success');
        $this->get(route('admin.pos.index'))->assertOk()->assertSeeInOrder(['id="pos-checkout"', 'id="pos-held"'], false);
        $this->assertSame(5, (int) $product->fresh()->quantity);
        $this->post(route('admin.pos.resume', $cart))->assertSessionHas('success');
        $this->get(route('admin.pos.index'))->assertOk()->assertSee('data-pos-server-total>EGP 30.00', false);
        $this->post(route('admin.pos.checkout', $cart), [
            'payment_method'=>Order::PAYMENT_METHOD_POS_CASH,'cash_received'=>40,
        ])->assertSessionHas('success');
        $order = Order::where('sales_channel', Order::SALES_CHANNEL_POS)->firstOrFail();
        $this->assertSame('30.00', $order->grand_total);
        $this->assertSame(10.0, (float) data_get($order->meta,'pos.change_due'));
        $this->assertSame(3, (int) $product->fresh()->quantity);
        $this->get(route('admin.pos.sales.show', $order))->assertOk();
        $this->get(route('admin.pos.index'))->assertOk()->assertSeeInOrder(['id="pos-checkout"', 'id="pos-recent"'], false);
        $this->post(route('admin.pos.sales.return', $order), [
            'items'=>[$order->items()->firstOrFail()->id=>1],
            'reason'=>'Synthetic counter return','pos_return_idempotency_key'=>(string) Str::uuid(),
        ])->assertSessionHas('success');
        $this->assertSame(4, (int) $product->fresh()->quantity);
        $this->assertDatabaseHas('order_refunds', ['order_id'=>$order->id,'amount'=>15]);
        $shift = PosCashShift::where('cashier_user_id',$admin->id)->whereNull('closed_at')->firstOrFail();
        $this->post(route('admin.pos.shifts.close',$shift), ['closing_cash_counted'=>115])->assertSessionHas('success');
        $this->assertSame(0.0, (float) $shift->fresh()->cash_variance);
    }

    public function test_task_first_sale_receipt_and_shift_review_reflect_recorded_state(): void
    {
        $admin = $this->createSuperAdmin();
        $product = $this->product('Synthetic Receipt Item', '6224000000879', 4, false, 20, 8);
        $cart = app(PosService::class)->cartFor($admin);
        $this->actingAs($admin)->withSession(['locale'=>'en']);
        $this->post(route('admin.pos.shifts.open'), ['opening_cash'=>100])->assertSessionHas('success');
        $this->post(route('admin.pos.scan', $cart), ['barcode'=>$product->barcode])->assertSessionHas('success');
        $this->post(route('admin.pos.scan', $cart), ['barcode'=>$product->barcode])->assertSessionHas('success');
        $this->post(route('admin.pos.checkout', $cart), ['payment_method'=>Order::PAYMENT_METHOD_POS_CASH,'cash_received'=>40])->assertSessionHas('success');
        $order = Order::where('sales_channel', Order::SALES_CHANNEL_POS)->firstOrFail();
        $item = $order->items()->firstOrFail();
        $url = route('admin.pos.sales.show', $order);
        $this->get($url)->assertOk()->assertSee('data-pos-payment-status="paid"',false)->assertDontSee('data-pos-refund-total',false);
        $this->post(route('admin.pos.sales.return',$order), ['items'=>[$item->id=>1],'reason'=>'Synthetic receipt return','pos_return_idempotency_key'=>(string) Str::uuid()])->assertSessionHas('success');
        $this->get($url)->assertOk()->assertSee('data-pos-payment-status="partially_refunded"',false)->assertSee('data-pos-refund-total',false)->assertSee('data-pos-return-form',false);
        foreach (['58','80','a4'] as $paper) {
            $this->get(route('admin.pos.sales.show', ['order'=>$order,'receipt'=>1,'paper'=>$paper]))->assertOk()
                ->assertSee('data-receipt-paper="'.$paper.'"',false)->assertSee('data-pos-receipt-payment-status="partially_refunded"',false)
                ->assertSee('data-pos-receipt-refund-total',false);
        }
        $this->post(route('admin.pos.sales.return',$order), ['items'=>[$item->id=>1],'reason'=>'Synthetic final return','pos_return_idempotency_key'=>(string) Str::uuid()])->assertSessionHas('success');
        $this->get($url)->assertOk()->assertSee('data-pos-payment-status="refunded"',false)->assertSee('data-pos-refund-total',false)->assertDontSee('data-pos-return-form',false);
        $this->assertSame('40.00',$order->fresh()->grand_total);
        $this->assertSame('40.00',$order->fresh()->refund_total);
        $this->assertSame(4,(int)$product->fresh()->quantity);

        app(AuthorizationService::class)->syncDefaults();
        $role = Role::query()->create(['name'=>'Synthetic Shift Reviewer','slug'=>'synthetic-shift-reviewer','is_system'=>false]);
        $role->permissions()->sync(\App\Models\Permission::where('slug','pos.shifts.review')->pluck('id'));
        $reviewer = User::factory()->create(['role_as'=>1]);
        $reviewer->roles()->attach($role->id);
        $this->actingAs($reviewer)->get(route('admin.pos.shifts.index'))->assertOk()
            ->assertSee('data-pos-all-shift-metrics',false)->assertDontSee('href="'.route('admin.pos.index').'"',false);
        $this->get(route('admin.pos.index'))->assertForbidden();
    }

    public function test_integrated_sales_channel_order_ledger_and_authorized_pos_linkage(): void
    {
        $admin = $this->createSuperAdmin();
        $product = $this->product('Synthetic Linked Item', '6224000000880', 5, false, 20, 8);
        $cart = app(PosService::class)->cartFor($admin);
        $this->actingAs($admin)->withSession(['locale'=>'en']);
        $this->post(route('admin.pos.scan',$cart),['barcode'=>$product->barcode])->assertSessionHas('success');
        $this->post(route('admin.pos.checkout',$cart),['payment_method'=>Order::PAYMENT_METHOD_POS_CARD])->assertSessionHas('success');
        $pos = Order::where('sales_channel',Order::SALES_CHANNEL_POS)->firstOrFail();
        $online = Order::query()->create([
            'sales_channel'=>Order::SALES_CHANNEL_STOREFRONT,'order_number'=>'SYNTHETIC-WEB-LEDGER',
            'status'=>Order::STATUS_PENDING,'payment_status'=>Order::PAYMENT_STATUS_UNPAID,
            'payment_method'=>Order::PAYMENT_METHOD_COD,'grand_total'=>25,'currency'=>'EGP',
            'customer_name'=>'Synthetic web customer','placed_at'=>now(),
        ]);
        $ledger = route('admin.orders.index',['sales_channel'=>'pos']);
        $this->get($ledger)->assertOk()->assertSee($pos->order_number)->assertDontSee($online->order_number)
            ->assertSee('data-order-sales-channel="pos"',false)->assertSee('data-order-global-metrics',false);
        $this->get(route('admin.orders.index',['sales_channel'=>'storefront']))->assertOk()
            ->assertSee($online->order_number)->assertDontSee($pos->order_number);
        $this->get(route('admin.orders.index',['sales_channel'=>'invalid']))->assertOk()
            ->assertSee($online->order_number)->assertSee($pos->order_number);
        $this->withHeader('X-Live-List','1')->get($ledger)->assertOk()->assertSee($pos->order_number)
            ->assertDontSee($online->order_number)->assertSee('sales_channel=pos',false);
        $this->flushHeaders();
        $this->get(route('admin.orders.show',$pos))->assertOk()->assertSee('data-order-pos-record',false);
        $this->get(route('admin.orders.show',$online))->assertOk()->assertDontSee('data-order-pos-record',false);
        $this->get(route('admin.pos.index'))->assertOk()->assertSee('data-pos-orders-ledger',false);
        $this->assertSame(4,(int)$product->fresh()->quantity);
        $this->assertSame('20.00',$pos->fresh()->grand_total);

        app(AuthorizationService::class)->syncDefaults();
        $role=Role::query()->create(['name'=>'Synthetic Ledger Reader','slug'=>'synthetic-ledger-reader','is_system'=>false]);
        $role->permissions()->sync(\App\Models\Permission::where('slug','orders.view')->pluck('id'));
        $reader=User::factory()->create(['role_as'=>1]);
        $reader->roles()->attach($role->id);
        $this->actingAs($reader)->get(route('admin.orders.show',$pos))->assertOk()->assertDontSee('data-order-pos-record',false);
        $this->get(route('admin.pos.sales.show',$pos))->assertForbidden();
    }

    public function test_integrated_counter_finance_customer_stock_and_delivery_scope(): void
    {
        $admin = $this->createSuperAdmin();
        $customer = User::factory()->create(['role_as'=>0,'name'=>'Synthetic linked customer']);
        $product = $this->product('Synthetic Reconciliation Item','6224000000881',5,false,20,8);
        $cart = app(PosService::class)->cartFor($admin);
        $this->actingAs($admin)->withSession(['locale'=>'en']);
        $this->post(route('admin.pos.shifts.open'),['opening_cash'=>100])->assertSessionHas('success');
        $this->post(route('admin.pos.customer.attach',[$cart,$customer]))->assertSessionHas('success');
        $this->post(route('admin.pos.scan',$cart),['barcode'=>$product->barcode])->assertSessionHas('success');
        $this->post(route('admin.pos.scan',$cart),['barcode'=>$product->barcode])->assertSessionHas('success');
        $this->post(route('admin.pos.checkout',$cart),['payment_method'=>Order::PAYMENT_METHOD_POS_CASH,'cash_received'=>50])->assertSessionHas('success');
        $pos = Order::where('sales_channel',Order::SALES_CHANNEL_POS)->firstOrFail();
        $payment = $pos->payments()->firstOrFail();
        $online = Order::query()->create([
            'sales_channel'=>Order::SALES_CHANNEL_STOREFRONT,'order_number'=>'SYNTHETIC-WEB-PICKUP',
            'status'=>Order::STATUS_PENDING,'payment_status'=>Order::PAYMENT_STATUS_UNPAID,
            'payment_method'=>Order::PAYMENT_METHOD_COD,'grand_total'=>25,'currency'=>'EGP',
            'delivery_method'=>Order::DELIVERY_METHOD_PICKUP,'delivery_status'=>Order::DELIVERY_STATUS_PENDING,
            'customer_name'=>'Synthetic pickup customer','placed_at'=>now(),
        ]);
        $online->payments()->create(['method'=>Order::PAYMENT_METHOD_COD,'status'=>Payment::STATUS_PENDING,'amount'=>25,'currency'=>'EGP']);
        $this->post(route('admin.pos.sales.return',$pos),[
            'items'=>[$pos->items()->firstOrFail()->id=>1],'reason'=>'Synthetic reconciliation return',
            'pos_return_idempotency_key'=>(string) Str::uuid(),
        ])->assertSessionHas('success');

        $this->get(route('admin.payments.index',['sales_channel'=>'pos']))->assertOk()
            ->assertSee($pos->order_number)->assertDontSee($online->order_number)
            ->assertSee('data-payment-sales-channel="pos"',false)
            ->assertViewHas('stats',fn($stats)=>$stats['total']===2 && $stats['captured_by_currency']->firstWhere('currency','EGP')['amount']==='40.00');
        $this->withHeader('X-Live-List','1')->get(route('admin.payments.index',['sales_channel'=>'storefront']))
            ->assertOk()->assertSee($online->order_number)->assertDontSee($pos->order_number);
        $this->flushHeaders();
        $this->get(route('admin.deliveries.index'))->assertOk()
            ->assertSee($online->order_number)->assertDontSee($pos->order_number)
            ->assertViewHas('stats',fn($stats)=>$stats['total']===1 && $stats['delivered']===0 && $stats['action']===1);
        $this->withHeader('X-Live-List','1')->get(route('admin.deliveries.index',['queue'=>'action']))
            ->assertOk()->assertSee($online->order_number)->assertDontSee($pos->order_number);
        $this->flushHeaders();
        $this->get(route('admin.customers.show',$customer))->assertOk()
            ->assertViewHas('summary',fn($summary)=>$summary['spend_by_currency']->firstWhere('currency','EGP')['net_total']==='20.00');
        $this->assertSame($customer->id,(int)$pos->fresh()->user_id);
        $this->assertSame($admin->id,(int)data_get($pos->meta,'cashier_user_id'));
        $this->assertSame(4,(int)$product->fresh()->quantity);
        $this->assertSame('40.00',$pos->fresh()->grand_total);
        $this->assertSame('20.00',$pos->fresh()->refund_total);
        $this->assertSame('40.00',$payment->fresh()->amount);
        $shift=PosCashShift::where('cashier_user_id',$admin->id)->whereNull('closed_at')->firstOrFail();
        $this->assertSame(120.0,(float)app(PosCashShiftService::class)->summary($shift)['expected_cash']);

        app(AuthorizationService::class)->syncDefaults();
        $role=Role::query()->create(['name'=>'Synthetic Finance Reader','slug'=>'synthetic-finance-reader','is_system'=>false]);
        $role->permissions()->sync(\App\Models\Permission::where('slug','payments.view')->pluck('id'));
        $reader=User::factory()->create(['role_as'=>1]);
        $reader->roles()->attach($role->id);
        $this->actingAs($reader)->get(route('admin.payments.index',['sales_channel'=>'pos']))->assertOk()->assertDontSee('data-payment-order-link',false);
        $this->get(route('admin.payments.show',$payment))->assertOk()->assertDontSee('data-payment-order-link',false);
        $this->get(route('admin.orders.show',$pos))->assertForbidden();
    }

    public function test_integrated_customer_identity_and_workforce_availability_boundaries(): void
    {
        $admin = $this->createSuperAdmin();
        $customer = User::factory()->create(['role_as'=>0,'name'=>'Synthetic History Customer','email'=>'history-old@example.test']);
        $other = User::factory()->create(['role_as'=>0]);
        $product = $this->product('Synthetic Customer History Item','6224000000882',5,false,20,8);
        $cart = app(PosService::class)->cartFor($admin);
        $this->actingAs($admin)->withSession(['locale'=>'en']);
        $this->post(route('admin.pos.customer.attach',[$cart,$customer]))->assertSessionHas('success');
        $this->post(route('admin.pos.scan',$cart),['barcode'=>$product->barcode])->assertSessionHas('success');
        $this->post(route('admin.pos.checkout',$cart),['payment_method'=>Order::PAYMENT_METHOD_POS_CARD])->assertSessionHas('success');
        $pos = Order::where('sales_channel',Order::SALES_CHANNEL_POS)->firstOrFail();
        $customer->update(['email'=>'history-new@example.test']);
        $web = Order::query()->create([
            'user_id'=>$other->id,'sales_channel'=>Order::SALES_CHANNEL_STOREFRONT,
            'order_number'=>'SYNTHETIC-OTHER-HISTORY','status'=>Order::STATUS_PENDING,
            'payment_status'=>Order::PAYMENT_STATUS_UNPAID,'payment_method'=>Order::PAYMENT_METHOD_COD,
            'customer_name'=>'Synthetic other account','customer_email'=>$customer->email,
            'grand_total'=>25,'currency'=>'EGP','delivery_method'=>Order::DELIVERY_METHOD_PICKUP,
            'delivery_status'=>Order::DELIVERY_STATUS_PENDING,'placed_at'=>now(),
        ]);
        $this->get(route('admin.customers.show',$customer))->assertOk()
            ->assertSee('data-customer-orders',false)->assertSee('data-customer-sales-channel="pos"',false);
        $ledger=route('admin.orders.index',['customer_id'=>$customer->id]);
        $this->get($ledger)->assertOk()->assertSee($pos->order_number)->assertDontSee($web->order_number)
            ->assertSee('data-customer-order-scope',false);
        $this->withHeader('X-Live-List','1')->get($ledger)->assertOk()->assertSee($pos->order_number)
            ->assertDontSee($web->order_number)->assertSee('customer_id='.$customer->id,false);
        $this->flushHeaders();
        $this->get(route('admin.orders.show',$pos))->assertOk()->assertSee('data-counter-handover',false)
            ->assertDontSee('data-delivery-form data-current-status=',false);
        $this->patch(route('admin.deliveries.update',$pos),['delivery_status'=>Order::DELIVERY_STATUS_DELIVERED,'tracking_number'=>'INVALID-COUNTER-TRACKING'])
            ->assertSessionHasErrors('delivery_status');
        $this->assertNull($pos->fresh()->tracking_number);
        $this->patch(route('admin.deliveries.update',$web),['delivery_status'=>Order::DELIVERY_STATUS_PENDING,'delivery_notes'=>'Synthetic pickup note'])
            ->assertSessionHas('success');
        $this->assertSame('Synthetic pickup note',$web->fresh()->delivery_notes);

        app(AuthorizationService::class)->syncDefaults();
        $role = Role::query()->create(['name'=>'Synthetic Team Viewer','slug'=>'synthetic-team-viewer','is_system'=>false]);
        $role->permissions()->sync(\App\Models\Permission::whereIn('slug',['workforce.view','workforce.clock'])->pluck('id'));
        $manager = User::factory()->create(['role_as'=>1,'name'=>'Synthetic Team Viewer']);
        $manager->roles()->attach($role->id);
        $staff = User::factory()->create(['role_as'=>1,'name'=>'Synthetic Visible Cashier']);
        $outsider = User::factory()->create(['role_as'=>1,'name'=>'Synthetic Outside Employee']);
        $profiles = [];
        foreach ([$manager,$staff,$outsider] as $i=>$user) {
            $profiles[] = \App\Models\EmployeeProfile::create(['user_id'=>$user->id,'employee_code'=>'QA-WF-'.$i,'employment_type'=>'full_time','status'=>'active']);
        }
        $profiles[1]->forceFill(['manager_employee_profile_id'=>$profiles[0]->id])->save();
        $attendance=app(\App\Services\Workforce\AttendanceService::class);
        $attendance->clockIn($staff);
        $attendance->clockIn($outsider);
        $this->actingAs($manager)->get(route('admin.workforce.employees.index',['attendance'=>'in']))->assertOk()
            ->assertSee('Synthetic Visible Cashier')->assertDontSee('Synthetic Outside Employee')->assertDontSee('QA-WF-0')
            ->assertSee('id="workforceAttendanceFilter"',false);
        $this->withHeader('X-Live-List','1')->get(route('admin.workforce.employees.index',['attendance'=>'in']))->assertOk()
            ->assertSee('Synthetic Visible Cashier')->assertDontSee('Synthetic Outside Employee');
        $this->flushHeaders();
        $attendance->clockOut($staff);
        $this->get(route('admin.workforce.employees.index',['attendance'=>'out']))->assertOk()
            ->assertSee('Synthetic Visible Cashier')->assertDontSee('Synthetic Outside Employee');
        $this->get(route('admin.workforce.employees.create'))->assertForbidden();
        $this->get(route('admin.workforce.payroll.index'))->assertForbidden();

        $customerRole=Role::query()->create(['name'=>'Synthetic Customer Viewer','slug'=>'synthetic-customer-viewer','is_system'=>false]);
        $customerRole->permissions()->sync(\App\Models\Permission::where('slug','customers.manage')->pluck('id'));
        $viewer=User::factory()->create(['role_as'=>1]);
        $viewer->roles()->attach($customerRole->id);
        $this->actingAs($viewer)->get(route('admin.customers.show',$customer))->assertOk()->assertDontSee('data-customer-orders',false);
        $this->get(route('admin.customers.statement',$customer))->assertOk()->assertDontSee('href="'.route('admin.orders.show',$pos).'"',false);
        $this->get($ledger)->assertForbidden();
    }

    public function test_pos_discount_rounding_budget_matches_payment_change_stock_and_return(): void
    {
        $admin = $this->createSuperAdmin();
        $cart = app(PosService::class)->cartFor($admin);
        $this->actingAs($admin);
        $shift = app(PosCashShiftService::class)->openShift($admin, '0.00');
        $products = [];
        for ($i = 1; $i <= 5; $i++) {
            $product = $this->product('Budget rounding item '.$i, '622499990000'.$i, 2, false, 10.00, 4.00);
            $products[] = $product;
            $this->post(route('admin.pos.scan', $cart), ['barcode'=>$product->barcode])->assertSessionHas('success');
        }
        $this->patch(route('admin.pos.discount.update', $cart), [
            'discount_type'=>PosService::DISCOUNT_TYPE_FIXED,
            'discount_value'=>'0.03',
            'discount_reason'=>'Synthetic rounding budget',
        ])->assertSessionHas('success');
        $summary = app(PosService::class)->summary($cart->fresh(['items.product','items.variant']));
        $this->assertSame(49.97, $summary['grand_total']);
        $this->post(route('admin.pos.checkout', $cart), [
            'payment_method'=>Order::PAYMENT_METHOD_POS_CASH, 'cash_received'=>'50.00',
        ])->assertSessionHas('success');
        $order = Order::query()->where('sales_channel',Order::SALES_CHANNEL_POS)->sole();
        $this->assertSame('49.97',$order->grand_total);
        $this->assertSame('0.03',$order->discount_total);
        $this->assertSame('49.97',Payment::query()->where('order_id',$order->id)->sole()->amount);
        $this->assertSame(0.03,(float) data_get($order->meta,'pos.change_due'));
        $items = $order->items()->orderBy('id')->get();
        $this->assertSame(['9.99','9.99','9.99','10.00','10.00'],$items->pluck('line_total')->all());
        $this->assertSame(3,(int) round($items->sum(fn ($item)=>(float)data_get($item->meta,'pos.discount.order_share'))*100));
        foreach ($products as $product) {
            $this->assertSame(1,(int)$product->fresh()->quantity);
        }
        $last = $items->last();
        $this->post(route('admin.pos.sales.return',$order), [
            'items'=>[$last->id=>1], 'reason'=>'Synthetic last line return',
            'pos_return_idempotency_key'=>(string) Str::uuid(),
        ])->assertSessionHas('success');
        $this->assertDatabaseHas('order_refunds',['order_id'=>$order->id,'amount'=>'10.00']);
        $this->assertSame(2,(int)$products[4]->fresh()->quantity);
    }

    public function test_live_pos_routine_snapshots_reconcile_quantities_and_totals_without_stock_mutation(): void
    {
        $admin = $this->createSuperAdmin();
        $other = $this->createSuperAdmin();
        $product = $this->product('Synthetic live counter item', '6224999900133', 12, false, 20);
        $cart = app(PosService::class)->cartFor($admin);
        $otherCart = app(PosService::class)->cartFor($other);
        $this->actingAs($admin)->withSession(['locale' => 'en']);
        $headers = ['X-Pos-Live' => '1'];
        $scan = route('admin.pos.scan', $cart);

        foreach ([1, 2, 3] as $quantity) {
            $result = $this->postJson($scan, ['barcode' => $product->barcode], $headers)
                ->assertOk()->assertJsonPath('cart_id', $cart->id)
                ->assertJsonPath('cash_default', number_format(20 * $quantity, 2, '.', ''))
                ->assertJsonPath('has_items', true);
            $this->assertStringContainsString('data-pos-quantity', $result->json('sale_html'));
            $this->assertStringContainsString('EGP '.number_format(20 * $quantity, 2), $result->json('totals_html'));
        }
        $item = $cart->items()->sole();
        $url = route('admin.pos.items.update', [$cart, $item]);
        $this->patchJson($url, ['expected_quantity' => 3, 'quantity' => 5], $headers)
            ->assertOk()->assertJsonPath('cash_default', '100.00');
        $this->patchJson($url, ['expected_quantity' => 3, 'quantity' => 6], $headers)->assertUnprocessable();
        $this->patchJson($url, ['expected_quantity' => 5, 'quantity' => 13], $headers)->assertUnprocessable();
        $this->postJson($scan, ['barcode' => ''], $headers)->assertUnprocessable();
        $this->getJson(route('admin.pos.index'), ['X-Pos-Snapshot' => (string) $cart->id])
            ->assertOk()->assertJsonPath('cash_default', '100.00');
        $this->getJson(route('admin.pos.index'), ['X-Pos-Snapshot' => (string) $otherCart->id])->assertNotFound();
        $this->assertSame(5, (int) $item->fresh()->quantity);
        $this->assertSame(12, (int) $product->fresh()->quantity);
        $this->assertDatabaseCount('orders', 0);
        $this->patchJson(route('admin.pos.discount.update', $cart), [
            'discount_type' => PosService::DISCOUNT_TYPE_FIXED, 'discount_value' => '5.00',
            'discount_reason' => 'Synthetic live sale discount',
        ], $headers)->assertOk()->assertJsonPath('cash_default', '95.00');
        $this->post(route('admin.pos.checkout', $cart), [
            'payment_method' => Order::PAYMENT_METHOD_POS_CARD,
        ])->assertSessionHas('success');
        $order = Order::query()->where('sales_channel', Order::SALES_CHANNEL_POS)->sole();
        $this->assertSame('95.00', $order->grand_total);
        $this->assertSame('95.00', Payment::query()->where('order_id', $order->id)->sole()->amount);
        $this->assertSame(7, (int) $product->fresh()->quantity);
        $this->getJson(route('admin.pos.index'), ['X-Pos-Snapshot' => (string) $cart->id])->assertNotFound();
    }

    private function product(
        string $name,
        string $barcode,
        int $quantity,
        bool $hasVariants,
        float $price,
        float $cost = 5
    ): Product {
        $token = Str::lower(Str::random(8));
        $category = Category::create([
            'name' => 'POS Category ' . $token,
            'slug' => 'pos-category-' . $token,
            'description' => 'POS test category',
            'meta_title' => 'POS test',
            'meta_keyword' => 'pos',
            'meta_description' => 'POS test category',
            'status' => false,
        ]);

        return Product::create([
            'name' => $name,
            'slug' => Str::slug($name) . '-' . $token,
            'sku' => 'POS-' . Str::upper(Str::random(7)),
            'barcode' => $barcode,
            'category_id' => $category->id,
            'base_price' => $price,
            'cost_price' => $cost,
            'quantity' => $quantity,
            'has_variants' => $hasVariants,
            'stock_status' => $quantity > 0 ? 'in_stock' : 'out_of_stock',
            'status' => true,
        ]);
    }

    private function variant(
        Product $product,
        string $sku,
        string $barcode,
        int $stock,
        float $price
    ): ProductVariant {
        return ProductVariant::create([
            'product_id' => $product->id,
            'sku' => $sku,
            'barcode' => $barcode,
            'price' => $price,
            'cost_price' => 9,
            'stock' => $stock,
            'is_default' => $product->variants()->doesntExist(),
            'status' => true,
        ]);
    }
}
