<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\Services\Auth\AuthorizationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminInventoryLiveListTest extends TestCase
{
    use RefreshDatabase;

    public function test_inventory_live_list_preserves_filters_permissions_and_escaped_movement_data(): void
    {
        app(AuthorizationService::class)->syncDefaults();

        $owner = $this->createSuperAdmin();
        $cashier = User::factory()->create(['role_as' => 1]);
        $cashier->roles()->sync([Role::where('slug', 'cashier')->firstOrFail()->id]);

        $product = $this->product('Live Stock Product');
        $otherProduct = $this->product('Other Stock Product');

        InventoryMovement::create([
            'product_id' => $product->id,
            'type' => InventoryMovement::TYPE_ADJUSTMENT,
            'reason' => '<script>Live movement</script>',
            'quantity_change' => 3,
            'balance_after' => 8,
            'meta' => ['source' => 'manual_adjustment'],
        ]);
        InventoryMovement::create([
            'product_id' => $otherProduct->id,
            'type' => InventoryMovement::TYPE_PURCHASE_IN,
            'reason' => 'Other movement',
            'quantity_change' => 4,
            'balance_after' => 9,
        ]);

        $url = route('admin.inventory.index', [
            'search' => 'Live Stock',
            'type' => InventoryMovement::TYPE_ADJUSTMENT,
            'reference' => 'manual',
        ]);

        $this->actingAs($owner)->get($url)
            ->assertOk()
            ->assertSee('data-live-list', false)
            ->assertSee('data-live-filter', false)
            ->assertSee('data-live-search', false)
            ->assertSee('data-live-results', false)
            ->assertSee('data-live-reset', false)
            ->assertSee('Live Stock Product')
            ->assertSee('&lt;script&gt;Live movement&lt;/script&gt;', false)
            ->assertDontSee('Other movement');

        $this->withHeader('X-Live-List', '1')->get($url)
            ->assertOk()
            ->assertSee('data-live-results', false)
            ->assertSee('Live Stock Product')
            ->assertSee('&lt;script&gt;Live movement&lt;/script&gt;', false)
            ->assertDontSee('Other movement')
            ->assertDontSee('data-live-filter', false)
            ->assertDontSee('<html', false);

        $this->actingAs($cashier)->get($url)->assertForbidden();
    }

    public function test_inventory_live_list_pagination_keeps_server_filtered_results(): void
    {
        $owner = $this->createSuperAdmin();
        $product = $this->product('Paging Stock Product');

        foreach (range(1, 21) as $number) {
            InventoryMovement::create([
                'product_id' => $product->id,
                'type' => InventoryMovement::TYPE_ADJUSTMENT,
                'reason' => 'PAGE-'.str_pad((string) $number, 2, '0', STR_PAD_LEFT),
                'quantity_change' => 1,
                'balance_after' => $number,
                'meta' => ['source' => 'manual_adjustment'],
            ]);
        }

        $url = route('admin.inventory.index', [
            'type' => InventoryMovement::TYPE_ADJUSTMENT,
            'reference' => 'manual',
            'per_page' => 20,
            'page' => 2,
        ]);

        $this->actingAs($owner)->get($url)
            ->assertOk()
            ->assertSee('PAGE-01')
            ->assertDontSee('PAGE-21');

        $this->withHeader('X-Live-List', '1')->get($url)
            ->assertOk()
            ->assertSee('PAGE-01')
            ->assertDontSee('PAGE-21')
            ->assertSee('data-live-results', false);
    }

    public function test_merchant_can_trace_received_purchase_and_pos_sale_to_exact_stock_records(): void
    {
        \Illuminate\Support\Facades\Http::preventStrayRequests();
        \Illuminate\Support\Facades\Notification::fake();
        $owner = $this->createSuperAdmin();
        $product = $this->product('Trace simple item');
        $product->forceFill(['sku' => 'TRACE-SIMPLE-773', 'barcode' => '6224000000773', 'quantity' => 0, 'stock_status' => 'out_of_stock'])->save();
        $customer = User::factory()->create(['role_as' => 0]);
        $this->actingAs($owner)->withSession(['locale' => 'en']);
        $this->post(route('admin.suppliers.store'), ['name' => 'Trace supplier', 'is_active' => 1])->assertSessionHas('success');
        $supplier = \App\Models\Supplier::query()->sole();
        $this->post(route('admin.purchases.store'), ['supplier_id' => $supplier->id, 'items' => [[
            'product_id' => $product->id, 'quantity' => 5, 'unit_cost' => '8.00',
        ]]])->assertSessionHas('success');
        $purchase = \App\Models\Purchase::query()->sole();
        $this->post(route('admin.purchases.receive', $purchase))->assertSessionHas('success');
        $this->assertSame(5, (int) $product->fresh()->quantity);
        $cart = app(\App\Services\Commerce\PosService::class)->cartFor($owner);
        $this->post(route('admin.pos.customer.attach', ['posCart' => $cart->id, 'user' => $customer->id]))->assertSessionHas('success');
        $this->post(route('admin.pos.scan', $cart), ['barcode' => $product->barcode])->assertSessionHas('success');
        $this->post(route('admin.pos.checkout', $cart), ['payment_method' => \App\Models\Order::PAYMENT_METHOD_POS_CARD])->assertSessionHas('success');
        $order = \App\Models\Order::query()->sole();
        $this->assertSame(4, (int) $product->fresh()->quantity);
        $this->assertSame((int) $customer->id, (int) $order->user_id);
        $this->assertSame('20.00', $order->payments()->sole()->amount);
        $this->assertSame(5, (int) InventoryMovement::where('purchase_id', $purchase->id)->sum('quantity_change'));
        $this->assertSame(-1, (int) InventoryMovement::where('order_id', $order->id)->sum('quantity_change'));
        $before = InventoryMovement::query()->count();
        $orderScope = route('admin.inventory.index', ['order_id' => $order->id]);
        $purchaseScope = route('admin.inventory.index', ['purchase_id' => $purchase->id]);
        $this->get(route('admin.purchases.show', $purchase))->assertOk()->assertSee('data-purchase-stock-history', false)->assertSee($purchaseScope);
        $this->get(route('admin.orders.show', $order))->assertOk()->assertSee('data-order-stock-history', false)->assertSee($orderScope);
        $this->get(route('admin.pos.sales.show', $order))->assertOk()->assertSee('data-pos-stock-history', false)->assertSee($orderScope);
        $this->get($orderScope)->assertOk()->assertSee('data-inventory-order-scope', false)
            ->assertSee('data-movement-order-link href=', false)->assertDontSee('data-movement-purchase-link href=', false)
            ->assertSee('TRACE-SIMPLE-773');
        $this->get($purchaseScope)->assertOk()->assertSee('data-inventory-purchase-scope', false)
            ->assertSee('data-movement-purchase-link href=', false)->assertDontSee('data-movement-order-link href=', false);
        $this->withHeader('X-Live-List', '1')->get(route('admin.inventory.index', ['purchase_id' => $purchase->id, 'search' => $purchase->reference]))
            ->assertOk()->assertSee('data-movement-purchase-link href=', false)->assertDontSee('data-movement-order-link href=', false);
        $this->get(route('admin.inventory.index', ['order_id' => $order->id, 'search' => 'TRACE-SIMPLE-773']))
            ->assertOk()->assertSee('data-movement-order-link href=', false)->assertDontSee('data-movement-purchase-link href=', false);
        $this->get(route('admin.orders.index', ['customer_id' => $customer->id]))->assertOk()
            ->assertSee('data-customer-order-scope', false)->assertSee($order->order_number);
        $this->get(route('admin.orders.index'))->assertOk()->assertDontSee('data-customer-order-scope', false);
        $this->withHeader('X-Live-List', '0')->get(route('admin.customers.statement', $customer))->assertOk()->assertSee($order->order_number);

        $role = Role::create(['name' => 'Synthetic inventory reader', 'slug' => 'synthetic-inventory-reader', 'is_system' => false]);
        $role->permissions()->sync([\App\Models\Permission::where('slug', 'inventory.manage')->firstOrFail()->id]);
        $reader = User::factory()->create(['role_as' => 1]);
        $reader->roles()->attach($role);
        $this->actingAs($reader)->get($orderScope)->assertOk()->assertDontSee('data-movement-order-link href=', false);
        $this->get(route('admin.orders.show', $order))->assertForbidden();

        $cashier = User::factory()->create(['role_as' => 1]);
        $cashier->roles()->attach(Role::where('slug', 'cashier')->firstOrFail());
        $this->actingAs($cashier)->get($orderScope)->assertForbidden();
        $finance = User::factory()->create(['role_as' => 1]);
        $finance->roles()->attach(Role::where('slug', 'finance_manager')->firstOrFail());
        $this->actingAs($finance)->get(route('admin.purchases.show', $purchase))->assertOk()->assertDontSee('data-purchase-stock-history', false);
        $this->get($purchaseScope)->assertForbidden();
        $this->assertDatabaseCount('inventory_movements', $before);
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('payments', 1);
        $this->assertSame(4, (int) $product->fresh()->quantity);
        \Illuminate\Support\Facades\Http::assertNothingSent();
    }

    private function product(string $name): Product
    {
        $token = Str::lower(Str::random(8));
        $category = Category::create([
            'name' => 'Inventory Category '.$token,
            'slug' => 'inventory-category-'.$token,
            'description' => 'Inventory live list category',
            'meta_title' => 'Inventory test',
            'meta_keyword' => 'inventory',
            'meta_description' => 'Inventory live list category',
            'status' => false,
        ]);

        return Product::create([
            'name' => $name,
            'slug' => 'inventory-product-'.$token,
            'category_id' => $category->id,
            'base_price' => 20,
            'quantity' => 5,
            'low_stock_threshold' => 2,
            'has_variants' => false,
            'status' => true,
        ]);
    }
}
