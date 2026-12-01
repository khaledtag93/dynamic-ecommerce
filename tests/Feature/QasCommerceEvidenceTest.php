<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Tests\TestCase;

class QasCommerceEvidenceTest extends TestCase
{
    use DatabaseMigrations;

    private const PATH = '/admin/qa/commerce-evidence';
    private const RUN = 'QA-C1-20261201-6F3A9C';
    private const CASE_TAG = self::RUN.'-M1-B-AR-D-01';

    private function fixtures(): User
    {
        $prefix = self::RUN;
        $admin = $this->createSuperAdmin();
        $customer = User::factory()->create(['email' => 'qa-flowra-b@example.invalid', 'role_as' => 0]);
        DB::table('categories')->insert([
            'id' => 13, 'name' => $prefix, 'slug' => strtolower($prefix), 'description' => 'synthetic',
            'meta_title' => 'synthetic', 'meta_keyword' => 'synthetic', 'meta_description' => 'synthetic', 'status' => 0,
        ]);
        foreach ([17 => ['S', '50.00', 5, false], 18 => ['P', '0.10', 5, false], 19 => ['V', '75.25', 4, true]] as $id => [$suffix, $price, $qty, $variants]) {
            DB::table('products')->insert([
                'id' => $id, 'category_id' => 13, 'name' => $prefix.'-'.$suffix, 'slug' => strtolower($prefix.'-'.$suffix),
                'sku' => $prefix.'-'.$suffix, 'base_price' => $price, 'quantity' => $qty, 'has_variants' => $variants, 'status' => 1,
            ]);
        }
        foreach ([2 => ['V1', '75.25', 4, true], 3 => ['V2', '80.00', 0, false]] as $id => [$suffix, $price, $qty, $active]) {
            DB::table('product_variants')->insert([
                'id' => $id, 'product_id' => 19, 'sku' => $prefix.'-'.$suffix, 'price' => $price, 'stock' => $qty,
                'is_default' => $active, 'status' => $active,
            ]);
        }
        foreach ([10 => [17, null, 5], 11 => [18, null, 5], 12 => [19, 2, 4]] as $id => [$product, $variant, $qty]) {
            DB::table('inventory_lots')->insert([
                'id' => $id, 'product_id' => $product, 'product_variant_id' => $variant, 'lot_code' => 'CI-'.$id,
                'source_type' => 'test_seed', 'initial_quantity' => $qty, 'quantity_on_hand' => $qty,
                'unit_cost' => '0.00', 'received_at' => now(),
            ]);
        }
        DB::table('orders')->insert([
            'id' => 69, 'user_id' => $customer->id, 'order_number' => 'CI-M1-69', 'sales_channel' => 'storefront',
            'status' => 'cancelled', 'payment_status' => 'failed', 'delivery_status' => 'cancelled',
            'payment_method' => 'cash_on_delivery', 'delivery_method' => 'store_pickup', 'currency' => 'EGP',
            'subtotal' => '100.00', 'grand_total' => '100.00', 'notes' => self::CASE_TAG,
            'customer_name' => 'private-test-name', 'customer_email' => $customer->email, 'customer_phone' => 'QA-NO-CONTACT',
            'shipping_address_line_1' => 'private-test-address', 'shipping_city' => 'QA Test City',
        ]);
        DB::table('order_items')->insert([
            'id' => 35, 'order_id' => 69, 'product_id' => 17, 'product_name' => $prefix.'-S', 'sku' => $prefix.'-S',
            'quantity' => 2, 'unit_price' => '50.00', 'line_total' => '100.00',
        ]);
        DB::table('payments')->insert([
            'id' => 40, 'order_id' => 69, 'method' => 'cash_on_delivery', 'status' => 'failed', 'amount' => '100.00', 'currency' => 'EGP',
        ]);
        return $admin;
    }

    public function test_snapshot_exact_scoped_read_only_and_fail_closed(): void
    {
        $admin = $this->fixtures();
        $queryLog = [];
        DB::listen(static function (QueryExecuted $query) use (&$queryLog): void { $queryLog[] = $query->sql; });
        $this->withSession([auth('web')->getName() => $admin->id])->actingAs($admin);
        $response = $this->getJson(self::PATH.'?case='.self::CASE_TAG);
        $response->assertOk()->assertJsonPath('status', 'EVIDENCE_ONLY')->assertJsonPath('environment', 'TEST_ONLY')
            ->assertJsonPath('case.matching_orders', 1)->assertJsonPath('case.orders.0.id', 69)
            ->assertJsonPath('case.orders.0.payment_status', 'failed')->assertJsonPath('case.orders.0.grand_total', '100.00')
            ->assertJsonPath('case.orders.0.items.0.id', 35)->assertJsonPath('case.orders.0.payments.0.id', 40)
            ->assertJsonPath('case.orders.0.payments.0.paid', false);
        foreach (['private-test-name', 'private-test-address', 'qa-flowra-b@example.invalid', 'QA-NO-CONTACT'] as $private) {
            $response->assertDontSee($private);
        }
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertSame('no-referrer', $response->headers->get('Referrer-Policy'));
        $this->assertNotEmpty($queryLog);
        foreach ($queryLog as $sql) {
            $this->assertMatchesRegularExpression('/^\s*select\b/i', $sql);
        }
        $this->getJson(self::PATH.'?case=invalid')->assertStatus(422);
        $this->getJson(self::PATH.'?sql=SELECT+1')->assertStatus(422);
        $this->postJson(self::PATH, [])->assertStatus(405);
        config(['session.driver' => 'database']);
        $this->getJson(self::PATH)->assertStatus(503);
        config(['session.driver' => 'array']);
        $this->app->instance('env', 'production');
        config(['app.env' => 'production']);
        $this->getJson(self::PATH)->assertNotFound();
    }

    public function test_fresh_http_boot_does_not_sync_authorization_defaults(): void
    {
        $original = $this->app;
        $queries = [];
        try {
            Facade::clearResolvedInstances();
            $fresh = require base_path('bootstrap/app.php');
            $fresh->make('events')->listen(QueryExecuted::class, static function (QueryExecuted $event) use (&$queries): void {
                $queries[] = $event->sql;
            });
            $request = Request::create(self::PATH, 'GET', [], [], [], ['HTTP_ACCEPT' => 'application/json']);
            $kernel = $fresh->make(Kernel::class);
            $response = $kernel->handle($request);
            $kernel->terminate($request, $response);
            $this->assertSame(401, $response->getStatusCode());
            foreach ($queries as $sql) {
                $this->assertMatchesRegularExpression('/^\s*select\b/i', $sql);
            }
        } finally {
            Application::setInstance($original);
            Facade::clearResolvedInstances();
            Facade::setFacadeApplication($original);
        }
    }
}
