<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Auth\SessionCredentialBinding;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Tests\TestCase;

class QasCommerceEvidenceTest extends TestCase
{
    // No nested test transaction: the endpoint must create its own real
    // MySQL READ ONLY transaction. Rebuild only the isolated CI schema;
    // do not run migration down() or disturb RefreshDatabase's suite state.
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('dynamic_test', DB::selectOne('SELECT DATABASE() AS db')->db);
        RefreshDatabaseState::$migrated = false;
        $this->artisan('migrate:fresh')->assertExitCode(0);
        $this->app[ConsoleKernel::class]->setArtisan(null);
    }

    protected function tearDown(): void
    {
        RefreshDatabaseState::$migrated = false;
        parent::tearDown();
    }

    private const PATH = '/admin/qa/commerce-evidence';
    private const RUN = 'QA-C1-20261201-6F3A9C';
    private const CASE_TAG = self::RUN.'-M1-B-AR-D-01';

    private function evidence(string $suffix = '')
    {
        return $this->get(self::PATH.$suffix, ['Accept' => 'application/json']);
    }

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
        foreach ([18 => ['order_out', -2, 3], 19 => ['refund_restock', 2, 5]] as $id => [$type, $delta, $balance]) {
            DB::table('inventory_movements')->insert([
                'id' => $id, 'product_id' => 17, 'order_id' => 69, 'type' => $type,
                'quantity_change' => $delta, 'balance_after' => $balance,
            ]);
            DB::table('inventory_lot_movements')->insert([
                'id' => $id - 3, 'inventory_lot_id' => 10, 'inventory_movement_id' => $id,
                'order_id' => 69, 'order_item_id' => 35, 'quantity_change' => $delta, 'balance_after' => $balance,
            ]);
        }
        return $admin;
    }

    private function withBoundSession(User $user): static
    {
        $this->withSession([auth('web')->getName() => $user->id]);
        SessionCredentialBinding::bind(session()->driver(), $user);

        return $this;
    }

    public function test_snapshot_exact_scoped_read_only_and_fail_closed(): void
    {
        $admin = $this->fixtures();
        $route = app('router')->getRoutes()->match(Request::create(self::PATH, 'GET'));
        $this->assertSame('admin.qa.commerce-evidence', $route->getName());
        $this->assertSame('admin/qa/commerce-evidence', $route->uri());
        $this->assertSame(\App\Http\Controllers\Admin\QasCommerceEvidenceController::class, $route->getActionName());
        $this->assertSame(\App\Http\Controllers\Admin\QasCommerceEvidenceController::class.'@__invoke', $route->getAction('uses'));
        $queryLog = [];
        $readOnlyProbe = null;
        DB::listen(static function (QueryExecuted $query) use (&$queryLog, &$readOnlyProbe): void {
            $queryLog[] = $query->sql;
            if ($readOnlyProbe === null && str_contains($query->sql, 'from `order_items`')) {
                // Synthetic CI-only no-op UPDATE must be rejected by MySQL itself.
                try {
                    $query->connection->getPdo()->exec('UPDATE products SET quantity=quantity WHERE id=17');
                    $readOnlyProbe = false;
                } catch (\PDOException $error) {
                    $readOnlyProbe = (int) ($error->errorInfo[1] ?? 0) === 1792;
                }
            }
        });
        $this->withBoundSession($admin);
        $response = $this->evidence('?case='.self::CASE_TAG);
        $response->assertOk()->assertJsonPath('status', 'EVIDENCE_ONLY')->assertJsonPath('environment', 'TEST_ONLY')
            ->assertJsonPath('case.matching_orders', 1)->assertJsonPath('case.orders.0.id', 69)
            ->assertJsonPath('case.orders.0.payment_status', 'failed')->assertJsonPath('case.orders.0.grand_total', '100.00')
            ->assertJsonPath('case.orders.0.items.0.id', 35)->assertJsonPath('case.orders.0.payments.0.id', 40)
            ->assertJsonPath('case.orders.0.payments.0.paid', false)
            ->assertJsonPath('case.orders.0.refund_ledger_total', '0.00')
            ->assertJsonPath('case.orders.0.inventory_movements.0.quantity_change', -2)
            ->assertJsonPath('case.orders.0.inventory_movements.1.balance_after', 5)
            ->assertJsonPath('case.orders.0.lot_movements.0.inventory_lot_id', 10)
            ->assertJsonPath('case.orders.0.lot_movements.1.inventory_movement_id', 19)
            ->assertJsonPath('lots.2.quantity_on_hand', 4)
            ->assertJsonPath('variants.0.price', '75.25')
            ->assertJsonPath('products.1.base_price', '0.10');
        $this->assertTrue($readOnlyProbe, 'MySQL must reject even a no-op UPDATE within the snapshot.');
        foreach (['private-test-name', 'private-test-address', 'qa-flowra-b@example.invalid', 'QA-NO-CONTACT'] as $private) {
            $response->assertDontSee($private);
        }
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertSame('no-referrer', $response->headers->get('Referrer-Policy'));
        $this->assertNotEmpty($queryLog);
        foreach ($queryLog as $sql) {
            $this->assertMatchesRegularExpression('/^\s*select\b/i', $sql);
        }
        // A route with the right name and URI but an unrelated executable
        // action must still be rejected by the early guard, before dispatch.
        $originalAction = $route->getAction();
        $wrongAction = $originalAction;
        $wrongAction['uses'] = static fn () => response()->json(['unexpected_dispatch' => true]);
        try {
            $route->setAction($wrongAction);
            $this->evidence()->assertNotFound()->assertDontSee('unexpected_dispatch');
        } finally {
            $route->setAction($originalAction);
        }
        $this->evidence()->assertOk()->assertJsonPath('run_order_count', 1)->assertJsonPath('case', null);
        $this->evidence('?case='.self::RUN.'-M2-B-AR-D-02')->assertOk()->assertJsonPath('case.matching_orders', 0);
        $this->evidence('?case=invalid')->assertStatus(422);
        $this->evidence('?sql=SELECT+1')->assertStatus(422);
        $this->evidence('?case[]='.self::CASE_TAG)->assertStatus(422);
        $this->evidence('?case='.self::CASE_TAG.'&case='.self::CASE_TAG)->assertStatus(422);
        $this->call('HEAD', self::PATH, [], [], [], ['HTTP_ACCEPT' => 'application/json'])->assertOk();
        $this->get('/admin/qa/%63ommerce-evidence', ['Accept' => 'application/json'])->assertOk();
        $this->postJson(self::PATH, [])->assertStatus(405);
        config(['session.driver' => 'database']);
        $this->evidence()->assertStatus(503);
        config(['session.driver' => 'array', 'cache.limiter' => 'database']);
        $this->evidence()->assertStatus(503);
        config(['cache.limiter' => null]);
        $this->app->instance('env', 'staging');
        config(['app.env' => 'staging', 'app.url' => 'https://v42.tag-marketplace.com', 'session.driver' => 'file']);
        $this->get('https://v42.tag-marketplace.com'.self::PATH, ['Accept' => 'application/json'])->assertNotFound();
        $this->app->instance('env', 'testing');
        config(['app.env' => 'testing', 'app.url' => 'http://localhost', 'session.driver' => 'array']);
        $customer = User::where('email', 'qa-flowra-b@example.invalid')->firstOrFail();
        $this->withBoundSession($customer)->actingAs($customer)->evidence()->assertForbidden();
        $staff = User::factory()->create(['role_as' => 1]);
        $roleId = DB::table('roles')->insertGetId(['name' => 'Evidence partial test', 'slug' => 'evidence-partial-test', 'is_system' => false]);
        $staff->roles()->attach($roleId);
        $role = \App\Models\Role::findOrFail($roleId);
        $role->permissions()->attach(DB::table('permissions')->where('slug', 'settings.manage')->value('id'));
        $this->withBoundSession($staff)->actingAs($staff)->evidence()->assertForbidden();
        $this->withBoundSession($admin)->actingAs($admin);
        DB::table('orders')->where('id', 69)->update(['user_id' => $staff->id]);
        $this->evidence('?case='.self::CASE_TAG)->assertStatus(409)->assertJsonPath('status', 'BLOCKED');
        DB::table('orders')->where('id', 69)->update(['user_id' => $customer->id]);
        $duplicate = (array) DB::table('orders')->where('id', 69)->first();
        unset($duplicate['id']);
        $duplicate['order_number'] = 'CI-DUPLICATE';
        $duplicateId = DB::table('orders')->insertGetId($duplicate);
        $this->evidence('?case='.self::CASE_TAG)->assertStatus(409);
        DB::table('orders')->where('id', $duplicateId)->delete();
        $overflowIds = [];
        foreach (range(1, 12) as $sequence) {
            $duplicate['order_number'] = 'CI-OVERFLOW-'.$sequence;
            $duplicate['notes'] = self::RUN.'-M2-B-EN-D-'.str_pad((string) $sequence, 2, '0', STR_PAD_LEFT);
            $overflowIds[] = DB::table('orders')->insertGetId($duplicate);
        }
        $this->evidence()->assertStatus(409);
        DB::table('orders')->whereIn('id', $overflowIds)->delete();
        DB::table('products')->where('id', 18)->update(['sku' => 'foreign-fixture-marker']);
        $this->evidence()->assertStatus(409)->assertDontSee('foreign-fixture-marker');
        $this->app->instance('env', 'production');
        config(['app.env' => 'production']);
        $this->evidence()->assertNotFound();
    }

    public function test_fresh_http_boot_does_not_sync_authorization_defaults(): void
    {
        // In the disposable CI schema only, leave a missing default so a boot
        // sync would perform real DML if the route-specific skip regressed.
        app(\App\Services\Auth\AuthorizationService::class)->syncDefaults();
        DB::table('permissions')->where('slug', 'settings.manage')->delete();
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
        $this->assertDatabaseMissing('permissions', ['slug' => 'settings.manage']);

        // An unrelated fresh HTTP boot must retain the existing sync behavior.
        try {
            Facade::clearResolvedInstances();
            $normal = require base_path('bootstrap/app.php');
            $request = Request::create('/login', 'GET');
            $kernel = $normal->make(Kernel::class);
            $response = $kernel->handle($request);
            $kernel->terminate($request, $response);
        } finally {
            Application::setInstance($original);
            Facade::clearResolvedInstances();
            Facade::setFacadeApplication($original);
        }
        $this->assertDatabaseHas('permissions', ['slug' => 'settings.manage']);
    }
}
