<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Auth\AuthorizationService;
use App\Support\MerchantWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MerchantWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_shared_entry_points_are_permission_scoped(): void
    {
        app(AuthorizationService::class)->syncDefaults();
        $role = Role::query()->create(['name'=>'Workspace test','slug'=>'workspace-test','is_system'=>false]);
        $role->permissions()->sync(Permission::query()->whereIn('slug',['dashboard.view','payments.settings','pos.manage'])->pluck('id'));
        $user = User::factory()->create(['role_as'=>1]);
        $user->roles()->attach($role->id);
        $ids = array_column(MerchantWorkspace::entries($user), 'id');
        $this->assertSame(['pos','configuration'], $ids);
        $this->actingAs($user)->withSession(['locale'=>'en'])->get(route('admin.dashboard'))
            ->assertOk()->assertSee('data-workspace-task="pos"',false)
            ->assertSee('data-workspace-task="configuration"',false)
            ->assertDontSee('data-workspace-task="orders"',false);
        $this->get(route('admin.settings.control'))->assertOk()
            ->assertSee('data-module-entry="pos"',false)
            ->assertDontSee('data-module-entry="orders"',false)
            ->assertSee('data-control-card="payments"',false)
            ->assertDontSee('data-control-card="branding"',false)
            ->assertDontSee('data-merchant-workspace-nav',false);
        $this->get(route('admin.settings.branding'))->assertForbidden();
    }

    public function test_dashboard_priorities_precede_metrics_and_configuration_has_contextual_navigation(): void
    {
        $this->actingAs($this->createSuperAdmin())->withSession(['locale'=>'en'])
            ->get(route('admin.dashboard'))->assertOk()
            ->assertSeeInOrder(['id="home-priorities"','id="home-overview"'],false);
        $this->get(route('admin.settings.branding',['section'=>'homepage']))
            ->assertOk()->assertSee('data-merchant-workspace-nav',false);
    }
}