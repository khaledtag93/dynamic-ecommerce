<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Auth\AuthorizationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class StaffLandingQualificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_landing_uses_granted_existing_workspace_without_dashboard_permission(): void
    {
        app(AuthorizationService::class)->syncDefaults();
        $role = Role::create(['name'=>'Synthetic setup staff','slug'=>'qa_setup_staff','is_system'=>false]);
        $role->permissions()->sync(Permission::where('slug','settings.manage')->pluck('id'));
        $staff = User::factory()->create(['role_as'=>1,'password'=>Hash::make('synthetic-test-password')]);
        $staff->roles()->attach($role);
        $this->post(route('login'),['email'=>$staff->email,'password'=>'synthetic-test-password'])
            ->assertRedirect(route('admin.settings.control'));
        $this->assertAuthenticatedAs($staff);
        $this->get(route('admin.settings.control'))->assertOk()->assertSee('data-control-card="branding"',false);
        $this->get(route('admin.dashboard'))->assertForbidden();
        $this->get(route('admin.settings.payments'))->assertForbidden();
        $this->assertFalse($staff->fresh()->hasPermission('dashboard.view'));
        $this->assertFalse($staff->fresh()->hasPermission('payments.settings'));
    }
}
