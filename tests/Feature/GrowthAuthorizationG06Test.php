<?php

namespace Tests\Feature;

use App\Models\GrowthDelivery;
use App\Models\GrowthTriggerLog;
use App\Models\GrowthMessageLog;
use App\Models\GrowthCustomerScore;
use App\Models\GrowthAttributionTouch;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Auth\AuthorizationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class GrowthAuthorizationG06Test extends TestCase
{
    use RefreshDatabase;

    private function viewer(array $grants): User
    {
        app(AuthorizationService::class)->syncDefaults();
        $role = Role::query()->create([
            'name' => 'G06 synthetic role', 'slug' => 'g06-'.Str::random(12),
            'description' => 'Isolated test', 'is_system' => false,
        ]);
        $role->permissions()->sync(Permission::query()->whereIn('slug', $grants)->pluck('id'));
        $user = User::factory()->create(['role_as' => 1]);
        $user->roles()->attach($role->id);
        return $user;
    }

    private function requestWithQueries(string $route): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $response = $this->get(route($route));
            return [$response, collect(DB::getQueryLog())->pluck('query')->map(fn ($sql) => strtolower($sql))];
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    }

    public function test_growth_requires_both_grants_for_insights_and_keeps_operational_pages(): void
    {
        $operational = $this->viewer(['growth.view']);
        $analytics = $this->viewer(['analytics.growth.view']);
        $both = $this->viewer(['growth.view', 'analytics.growth.view']);
        $manager = $this->viewer(['growth.view', 'growth.manage']);

        $this->actingAs($operational);
        [$denied, $queries] = $this->requestWithQueries('admin.growth.insights');
        $denied->assertForbidden();
        $this->assertFalse($queries->contains(fn ($sql) => str_contains($sql, 'growth_attribution_touches') || str_contains($sql, 'growth_customer_scores')));
        [$overview, $queries] = $this->requestWithQueries('admin.growth.index');
        $overview->assertOk()->assertSee('Workspace health')->assertDontSee('Attributed revenue')->assertDontSee(route('admin.growth.insights'));
        $this->assertFalse($overview->viewData('canViewAnalytics'));
        $snapshot = $overview->viewData('snapshot');
        foreach (['attribution_summary', 'cohort_summary', 'predictive_summary'] as $key) {
            $this->assertSame([], $snapshot[$key]);
        }
        foreach (['attribution_breakdown', 'cohort_rows', 'predictive_rows', 'adaptive_learning_rows', 'experiment_performance'] as $key) {
            $this->assertTrue($snapshot[$key]->isEmpty());
        }
        $this->assertFalse($queries->contains(fn ($sql) => preg_match('/growth_(attribution_touches|customer_scores|cohort_snapshots|offer_learning_snapshots)/', $sql) === 1));
        $this->get(route('admin.growth.content'))->assertOk();
        $this->get(route('admin.growth.operations'))->assertOk();
        $this->get(route('admin.growth.campaigns.create'))->assertForbidden();

        $this->actingAs($analytics)->get(route('admin.analytics.growth'))->assertOk();
        foreach (['index', 'content', 'operations', 'insights'] as $page) {
            $this->get(route('admin.growth.'.$page))->assertForbidden();
        }

        $this->actingAs($both)->get(route('admin.growth.index'))->assertOk()->assertSee('Attributed revenue')->assertSee(route('admin.growth.insights'));
        $this->get(route('admin.growth.insights'))->assertOk();
        $this->get(route('admin.growth.campaigns.create'))->assertForbidden();

        $this->actingAs($manager)->get(route('admin.growth.campaigns.create'))->assertOk();
        $this->get(route('admin.growth.insights'))->assertForbidden();
    }

    public function test_growth_operations_only_loads_necessary_fields_and_names_require_customer_permission(): void
    {
        $customer = User::factory()->create(['name' => 'G06 Customer Name Marker', 'email' => 'g06-private@example.test']);
        $delivery = GrowthDelivery::query()->create([
            'user_id' => $customer->id, 'channel' => 'in_app', 'status' => 'failed',
            'recipient' => $customer->email, 'message' => 'G06_PRIVATE_MESSAGE', 'payload' => ['marker' => 'G06_PRIVATE_PAYLOAD'],
        ]);
        $trigger = GrowthTriggerLog::query()->create([
            'user_id' => $customer->id, 'trigger_event' => 'g06_synthetic_event',
            'triggered_at' => now(), 'session_id' => 'G06_PRIVATE_SESSION',
        ]);
        $message = GrowthMessageLog::query()->create([
            'user_id' => $customer->id, 'channel' => 'in_app', 'status' => 'simulated',
            'recipient' => $customer->email, 'message' => 'G06_PRIVATE_MESSAGE', 'sent_at' => now(),
        ]);

        foreach ([false, true] as $withNames) {
            $viewer = $this->viewer($withNames ? ['growth.view', 'customers.manage'] : ['growth.view']);
            $response = $this->actingAs($viewer)->get(route('admin.growth.operations'))->assertOk();
            $response->assertSee('#'.$delivery->id)->assertSee('g06_synthetic_event');
            $this->assertSame($withNames, $response->viewData('canViewCustomerNames'));
            if ($withNames) $response->assertSee($customer->name);
            else $response->assertDontSee($customer->name);
            foreach ([$customer->email, 'G06_PRIVATE_MESSAGE', 'G06_PRIVATE_PAYLOAD', 'G06_PRIVATE_SESSION'] as $marker) {
                $response->assertDontSee($marker);
            }
            $snapshot = $response->viewData('snapshot');
            foreach (['deliveries' => $delivery, 'trigger_logs' => $trigger, 'message_logs' => $message] as $key => $fixture) {
                $row = $snapshot[$key]->getCollection()->firstWhere('id', $fixture->id);
                $this->assertNotNull($row);
                $this->assertSame($withNames, $row->relationLoaded('user'));
                $this->assertSame($withNames, array_key_exists('user_id', $row->getAttributes()));
                foreach (['recipient', 'message', 'subject', 'session_id', 'payload', 'audience_snapshot', 'meta', 'error'] as $column) {
                    $this->assertArrayNotHasKey($column, $row->getAttributes());
                }
                if ($withNames) {
                    $this->assertSame($customer->name, $row->user->name);
                    $this->assertEqualsCanonicalizing(['id', 'name'], array_keys($row->user->getAttributes()));
                }
            }
        }
        $this->assertSame('failed', $delivery->fresh()->status);
        $this->assertSame('simulated', $message->fresh()->status);
    }

    public function test_entitled_insights_preserves_aggregates_without_personal_rankings(): void
    {
        $customer = User::factory()->create(['name' => 'G06 Private Predictive Name', 'email' => 'g06-predictive@example.test']);
        GrowthCustomerScore::query()->create([
            'user_id' => $customer->id, 'retention_stage' => 'at_risk',
            'churn_risk_score' => 91, 'next_best_campaign' => 'winback',
        ]);
        GrowthAttributionTouch::query()->create([
            'user_id' => $customer->id, 'revenue' => 123.45, 'profit_total' => 23.45, 'occurred_at' => now(),
        ]);
        $viewer = $this->viewer(['growth.view', 'analytics.growth.view', 'customers.manage']);
        $response = $this->actingAs($viewer)->get(route('admin.growth.insights'))->assertOk()
            ->assertSee('Attributed revenue')->assertSee('123.45')->assertDontSee($customer->name)->assertDontSee($customer->email);
        $snapshot = $response->viewData('snapshot');
        $this->assertEquals(123.45, $snapshot['attribution_summary']['attributed_revenue']);
        $this->assertEquals(23.45, $snapshot['attribution_summary']['attributed_profit']);
        $this->assertSame(1, $snapshot['predictive_summary']['at_risk_customers']);
        $this->assertSame(1, $snapshot['predictive_summary']['winback_ready']);
        $this->assertTrue($snapshot['predictive_rows']->isEmpty());
    }
}
