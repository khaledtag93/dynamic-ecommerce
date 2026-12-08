<?php

namespace Tests\Feature;

use App\Models\AnalyticsEvent;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\Services\Analytics\AnalyticsDashboardService;
use App\Services\Analytics\GrowthAutomationService;
use App\Services\Auth\AuthorizationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class AnalyticsAuthorizationG06Test extends TestCase
{
    use RefreshDatabase;

    private function staff(string $slug): User
    {
        $user = User::factory()->create(['role_as' => 1]);
        $user->roles()->attach(Role::query()->where('slug', $slug)->firstOrFail()->id);
        return $user;
    }

    private function customStaff(array $permissions): User
    {
        $role = Role::query()->create([
            'name' => 'G06 synthetic role', 'slug' => 'g06-'.Str::random(12),
            'description' => 'Synthetic isolated test', 'is_system' => false,
        ]);
        $role->permissions()->sync(Permission::query()->whereIn('slug', $permissions)->pluck('id'));
        $user = User::factory()->create(['role_as' => 1]);
        $user->roles()->attach($role->id);
        return $user;
    }

    private function product(): Product
    {
        $category = DB::table('categories')->insertGetId([
            'name' => 'G06 synthetic category', 'slug' => 'g06-'.Str::random(12),
            'description' => 'Synthetic', 'meta_title' => 'Synthetic', 'meta_keyword' => 'Synthetic',
            'meta_description' => 'Synthetic', 'status' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        return Product::query()->create([
            'name' => 'G06 synthetic product', 'slug' => 'g06-'.Str::random(12),
            'sku' => 'G06-'.Str::random(12), 'category_id' => $category,
            'base_price' => 100, 'quantity' => 1, 'status' => true, 'has_variants' => false,
        ]);
    }

    private function urls(Product $product): array
    {
        return [
            route('admin.analytics.index', ['range' => 'today']),
            route('admin.analytics.offers', ['range' => 'today']),
            route('admin.analytics.products.show', ['product' => $product, 'range' => 'today']),
            route('admin.analytics.growth', ['range' => 'today']),
        ];
    }

    private function paths(string $html): array
    {
        $document = new \DOMDocument();
        @$document->loadHTML($html);
        $paths = [];
        foreach ($document->getElementsByTagName('a') as $anchor) {
            $paths[] = parse_url($anchor->getAttribute('href'), PHP_URL_PATH);
        }
        return $paths;
    }

    public function test_system_and_custom_roles_enforce_four_direct_routes_and_navigation(): void
    {
        app(AuthorizationService::class)->syncDefaults();
        $product = $this->product();
        $urls = $this->urls($product);
        $matrix = [
            [$this->staff('super_admin'), true, true],
            [$this->staff('finance_manager'), true, false],
            [$this->staff('operations_manager'), false, false],
            [$this->staff('cashier'), false, false],
            [$this->staff('support_agent'), false, false],
            [$this->staff('team_supervisor'), false, false],
            [$this->customStaff(['analytics.revenue.view']), true, false],
            [$this->customStaff(['analytics.growth.view']), false, true],
            [$this->customStaff(['analytics.revenue.view', 'analytics.growth.view']), true, true],
            [$this->customStaff(['dashboard.view', 'growth.view']), false, false],
        ];

        // A second sync must not overwrite explicitly assigned custom grants.
        app(AuthorizationService::class)->syncDefaults();
        foreach ($matrix as [$user, $revenue, $growth]) {
            $this->assertSame($revenue, $user->hasPermission('analytics.revenue.view'));
            $this->assertSame($growth, $user->hasPermission('analytics.growth.view'));
            foreach ($urls as $i => $url) {
                $allow = $i === 3 ? $growth : $revenue;
                $response = $this->actingAs($user)->get($url);
                if (! $allow) {
                    $response->assertForbidden();
                    continue;
                }
                $response->assertOk();
                $paths = $this->paths($response->getContent());
                foreach ($urls as $j => $target) {
                    if (! ($j === 3 ? $growth : $revenue)) {
                        $this->assertNotContains(parse_url($target, PHP_URL_PATH), $paths);
                    }
                }
                if (! $user->hasPermission('dashboard.view')) {
                    $this->assertNotContains('/admin/dashboard', $paths);
                }
            }
            if ($user->hasPermission('dashboard.view')) {
                $dashboard = $this->actingAs($user)->get(route('admin.dashboard'))->assertOk();
                $paths = $this->paths($dashboard->getContent());
                if (! $revenue) $this->assertNotContains('/admin/analytics', $paths);
                if (! $growth) $this->assertNotContains('/admin/analytics/growth', $paths);
            }
        }
    }

    public function test_guest_customer_and_roleless_admin_are_rejected(): void
    {
        $product = $this->product();
        foreach ($this->urls($product) as $url) $this->get($url)->assertRedirect();
        foreach ([0, 1] as $roleAs) {
            $user = User::factory()->create(['role_as' => $roleAs]);
            foreach ($this->urls($product) as $url) $this->actingAs($user)->get($url)->assertRedirect('/');
        }
    }

    public function test_denied_requests_do_not_build_reports(): void
    {
        app(AuthorizationService::class)->syncDefaults();
        $product = $this->product();
        $urls = $this->urls($product);
        $date = now()->format('Ymd');
        $key = "admin.analytics.v2.revenue.snapshot.today.$date.$date";
        $growthKey = "admin.analytics.v2.growth.snapshot.today.$date.$date";
        $offerKey = "admin.analytics.v2.revenue.offers.today.$date.$date";
        $productKey = "admin.analytics.v2.revenue.product.today.{$product->id}.$date.$date";
        Cache::forget($key);
        Cache::forget($growthKey);
        Cache::forget($offerKey);
        Cache::forget($productKey);
        $cashier = $this->staff('cashier');
        $this->mock(AnalyticsDashboardService::class, function ($mock) {
            $mock->shouldNotReceive('buildSnapshot')->andThrow(new \LogicException('Denied report attempted to build'));
            $mock->shouldNotReceive('buildProductDrilldown')->andThrow(new \LogicException('Denied product report attempted to build'));
        });
        $this->mock(GrowthAutomationService::class, fn ($mock) => $mock->shouldNotReceive('buildSnapshot')->andThrow(new \LogicException('Denied growth report attempted to build')));
        foreach ($urls as $url) $this->actingAs($cashier)->get($url)->assertForbidden();
        foreach ([$key, $growthKey, $offerKey, $productKey] as $cacheKey) $this->assertFalse(Cache::has($cacheKey));
    }

    public function test_real_report_cache_isolated_and_revocation_blocks_warm_cache(): void
    {
        app(AuthorizationService::class)->syncDefaults();
        $product = $this->product();
        $urls = $this->urls($product);
        $date = now()->format('Ymd');
        $key = "admin.analytics.v2.revenue.snapshot.today.$date.$date";
        $growthKey = "admin.analytics.v2.growth.snapshot.today.$date.$date";
        $offerKey = "admin.analytics.v2.revenue.offers.today.$date.$date";
        $productKey = "admin.analytics.v2.revenue.product.today.{$product->id}.$date.$date";
        Cache::forget($key);
        Cache::forget($growthKey);
        Cache::forget($offerKey);
        Cache::forget($productKey);
        // This test uses only real services in a fresh application lifecycle.
        // Never rebind service mocks after Laravel has cached route controllers.
        $cashier = $this->staff('cashier');
        $viewer = $this->customStaff(['analytics.revenue.view']);
        Cache::put("admin.analytics.snapshot.today.$date.$date", ['obsolete_marker' => 'G06-OLD'], 300);
        $revenueResponse = $this->actingAs($viewer)->get($urls[0])->assertOk()->assertDontSee('G06-OLD');
        $revenueSnapshot = $revenueResponse->viewData('snapshot');
        $this->assertArrayHasKey('current', $revenueSnapshot);
        $this->assertArrayNotHasKey('obsolete_marker', $revenueSnapshot);
        $this->assertEquals($revenueSnapshot, Cache::get($key));
        $this->assertFalse(Cache::has($growthKey));
        // Distinct cache identities must survive even if two valid reports contain equal values.
        $revenueSnapshot['g06_cache_probe'] = 'revenue-only';
        Cache::put($key, $revenueSnapshot, 300);
        $viewer->roles()->firstOrFail()->permissions()->detach();
        $this->actingAs($viewer->fresh())->get($urls[0])->assertForbidden();
        $this->actingAs($cashier)->get($urls[0])->assertForbidden();
        $this->assertTrue(Cache::has($key));
        $growthResponse = $this->actingAs($this->staff('super_admin'))->get($urls[3])->assertOk();
        $growthSnapshot = $growthResponse->viewData('snapshot');
        $this->assertArrayHasKey('summary', $growthSnapshot);
        $this->assertEquals($growthSnapshot, Cache::get($growthKey));
        $this->assertSame('revenue-only', Cache::get($key)['g06_cache_probe']);
        $this->assertArrayNotHasKey('g06_cache_probe', Cache::get($growthKey));
    }

    public function test_custom_range_rejects_invalid_input_before_snapshot_and_accepts_ninety_days(): void
    {
        $owner = $this->createSuperAdmin();
        $product = $this->product();
        $today = now()->toDateString();
        $invalid = [
            ['range' => 'unsupported'],
            ['range' => ['custom']],
            ['range' => 'custom', 'from_date' => 'yesterday', 'to_date' => $today],
            ['range' => 'custom', 'from_date' => '2026-02-30', 'to_date' => $today],
            ['range' => 'custom', 'from_date' => [$today], 'to_date' => $today],
            ['range' => 'custom', 'from_date' => $today],
            ['range' => 'custom', 'from_date' => $today, 'to_date' => now()->subDay()->toDateString()],
            ['range' => 'custom', 'from_date' => $today, 'to_date' => now()->addDay()->toDateString()],
            ['range' => 'custom', 'from_date' => now()->subDays(90)->toDateString(), 'to_date' => $today],
        ];
        $this->actingAs($owner);
        $this->mock(AnalyticsDashboardService::class, function ($mock) {
            $mock->shouldNotReceive('buildSnapshot');
            $mock->shouldNotReceive('buildProductDrilldown');
        });
        $this->mock(GrowthAutomationService::class, fn ($mock) => $mock->shouldNotReceive('buildSnapshot'));
        foreach ($this->urls($product) as $url) {
            $path = explode('?', $url)[0];
            foreach ($invalid as $query) {
                $this->get($path.'?'.http_build_query($query))->assertStatus(422)->assertSee('Invalid reporting period');
            }
        }
    }

    public function test_ninety_day_inclusive_boundary_and_minimized_snapshot(): void
    {
        $owner = $this->createSuperAdmin();
        $marker = 'g06-synthetic-session-'.Str::random(12);
        AnalyticsEvent::query()->create([
            'event_type' => AnalyticsEvent::EVENT_VIEW_CART, 'entity_type' => AnalyticsEvent::ENTITY_CART,
            'session_id' => $marker, 'occurred_at' => now(), 'meta' => [],
        ]);
        $from = now()->subDays(89)->startOfDay();
        $to = now()->endOfDay();
        $response = $this->actingAs($owner)->get(route('admin.analytics.index', [
            'range' => 'custom', 'from_date' => $from->toDateString(), 'to_date' => $to->toDateString(),
        ]))->assertOk()->assertDontSee('Session watchlist')->assertDontSee($marker);
        $snapshot = $response->viewData('snapshot');
        foreach (['current', 'previous'] as $period) {
            $insights = $snapshot[$period]['user_insights'];
            $this->assertArrayNotHasKey('top_buyers', $insights);
            $this->assertArrayNotHasKey('top_sessions', $insights);
            $this->assertArrayHasKey('tracked_sessions', $insights);
        }
        $key = sprintf('admin.analytics.v2.revenue.snapshot.custom.%s.%s', $from->format('Ymd'), $to->format('Ymd'));
        $this->assertTrue(Cache::has($key));
        $this->assertStringNotContainsString($marker, json_encode(Cache::get($key), JSON_THROW_ON_ERROR));
    }
}
