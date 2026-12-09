<?php

namespace Tests\Feature;

use App\Models\EmployeeAttendanceSession;
use App\Models\EmployeeLeaveRequest;
use App\Models\EmployeeLeaveType;
use App\Models\EmployeeProfile;
use App\Models\Role;
use App\Models\User;
use App\Services\Auth\AuthorizationService;
use App\Services\Workforce\WorkforceAccessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Seven entirely synthetic personas in the isolated PHPUnit database.
 * This class never connects to QAS or creates accounts on a running site.
 */
class WorkforceDemoPersonaMatrixTest extends TestCase
{
    use RefreshDatabase;

    public function test_seven_personas_preserve_two_team_boundaries_and_separate_payroll_rights(): void
    {
        [$users, $staff] = $this->personas();
        $access = app(WorkforceAccessService::class);

        $this->assertEqualsCanonicalizing(
            [$staff['alpha_manager']->id, $staff['alpha_lead']->id, $staff['alpha_worker']->id],
            $access->visibleEmployeeIds($users['alpha_manager'])
        );
        $this->assertEqualsCanonicalizing(
            [$staff['alpha_lead']->id, $staff['alpha_worker']->id],
            $access->visibleEmployeeIds($users['alpha_lead'])
        );
        $this->assertEqualsCanonicalizing(
            [$staff['beta_manager']->id, $staff['beta_worker']->id],
            $access->visibleEmployeeIds($users['beta_manager'])
        );
        $this->assertEqualsCanonicalizing(
            array_map(fn (EmployeeProfile $profile) => $profile->id, array_values($staff)),
            $access->visibleEmployeeIds($users['operations_manager'])
        );

        EmployeeAttendanceSession::create([
            'employee_profile_id' => $staff['alpha_worker']->id,
            'clock_in_at' => now()->subHour(),
            'source' => 'admin',
        ]);
        EmployeeAttendanceSession::create([
            'employee_profile_id' => $staff['beta_worker']->id,
            'clock_in_at' => now()->subHour(),
            'source' => 'admin',
        ]);

        $this->actingAs($users['alpha_manager'])
            ->get(route('admin.workforce.employees.index'))
            ->assertOk()
            ->assertSee('QA-ALPHA-LEAD')
            ->assertSee('QA-ALPHA-WORKER')
            ->assertDontSee('QA-BETA-WORKER');
        $this->get(route('admin.workforce.attendance.index'))
            ->assertOk()
            ->assertSee('QA-ALPHA-WORKER')
            ->assertDontSee('QA-BETA-WORKER');
        $this->get(route('admin.workforce.payroll.compensation.index'))->assertForbidden();
        $this->get(route('admin.workforce.leave-types.index'))->assertForbidden();

        $this->actingAs($users['alpha_lead'])
            ->get(route('admin.workforce.employees.index'))
            ->assertOk()
            ->assertSee('QA-ALPHA-WORKER')
            ->assertDontSee('QA-BETA-WORKER');

        $this->actingAs($users['beta_manager'])
            ->get(route('admin.workforce.employees.index'))
            ->assertOk()
            ->assertSee('QA-BETA-WORKER')
            ->assertDontSee('QA-ALPHA-WORKER');

        $this->actingAs($users['alpha_worker'])
            ->get(route('admin.workforce.time-clock'))->assertOk();
        $this->get(route('admin.workforce.my-schedule'))->assertOk();
        $this->get(route('admin.workforce.my-leave'))->assertOk();
        $this->get(route('admin.workforce.employees.index'))->assertForbidden();
        $this->get(route('admin.workforce.payroll.compensation.index'))->assertForbidden();

        $this->actingAs($users['operations_manager'])
            ->get(route('admin.workforce.employees.index'))
            ->assertOk()
            ->assertSee('QA-ALPHA-WORKER')
            ->assertSee('QA-BETA-WORKER');
        $this->get(route('admin.workforce.leave-types.index'))->assertOk();
        $this->get(route('admin.workforce.payroll.compensation.index'))->assertForbidden();

        $this->actingAs($users['finance_manager'])
            ->get(route('admin.workforce.payroll.compensation.index'))
            ->assertOk()
            ->assertSee('QA-ALPHA-WORKER')
            ->assertSee('QA-BETA-WORKER');
        $this->get(route('admin.workforce.employees.index'))->assertForbidden();
        $this->get(route('admin.workforce.leave-types.index'))->assertForbidden();
    }

    public function test_team_manager_cannot_edit_other_team_or_approve_own_leave(): void
    {
        [$users, $staff] = $this->personas();
        $this->actingAs($users['alpha_manager']);

        $this->get(route('admin.workforce.employees.edit', $staff['beta_worker']))
            ->assertForbidden();
        $this->put(route('admin.workforce.employees.update', $staff['beta_worker']), [
            'employee_code' => 'QA-BETA-WORKER',
            'employment_type' => EmployeeProfile::TYPE_FULL_TIME,
            'status' => EmployeeProfile::STATUS_ACTIVE,
        ])->assertForbidden();
        $this->get(route('admin.workforce.employees.edit', $staff['alpha_manager']))
            ->assertForbidden();

        $type = EmployeeLeaveType::create([
            'code' => 'QA-TEST-LEAVE',
            'name' => 'QA synthetic leave',
            'is_active' => true,
            'is_paid' => true,
            'default_annual_entitlement_days' => 20,
        ]);
        $outsideLeave = $this->leave($staff['beta_worker'], $type);
        $ownLeave = $this->leave($staff['alpha_manager'], $type);

        $this->patch(route('admin.workforce.leave.approve', $outsideLeave))->assertForbidden();
        $this->patch(route('admin.workforce.leave.approve', $ownLeave))->assertForbidden();
        $this->assertSame(EmployeeLeaveRequest::STATUS_PENDING, $outsideLeave->fresh()->status);
        $this->assertSame(EmployeeLeaveRequest::STATUS_PENDING, $ownLeave->fresh()->status);

        $this->actingAs($users['beta_manager'])
            ->get(route('admin.workforce.employees.edit', $staff['alpha_worker']))
            ->assertForbidden();
    }

    public function test_seven_persona_attendance_leave_and_payroll_handoff_preserves_private_statement_lifecycle(): void
    {
        config(['workforce.timezone'=>'UTC','workforce.leave_approval.routing_mode'=>'scoped']);
        [$users,$staff]=$this->personas();
        $finance=$users['finance_manager'];
        $worker=$users['alpha_worker'];
        $other=$users['beta_worker'];
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-11-02 09:00:00','UTC'));
        $this->actingAs($worker)->post(route('admin.workforce.clock-in'))->assertSessionHas('success');
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-11-02 10:00:00','UTC'));
        $this->post(route('admin.workforce.break-start'))->assertSessionHas('success');
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-11-02 10:30:00','UTC'));
        $this->post(route('admin.workforce.break-end'))->assertSessionHas('success');
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-11-02 12:00:00','UTC'));
        $this->post(route('admin.workforce.clock-out'))->assertSessionHas('success');
        $session=$staff['alpha_worker']->attendanceSessions()->sole();
        $this->post(route('admin.workforce.corrections.store',$session),[
            'requested_clock_in_at'=>'2026-11-02 08:30:00','requested_clock_out_at'=>'2026-11-02 12:00:00','reason'=>'Synthetic clock correction',
        ])->assertSessionHas('success');
        $correction=\App\Models\EmployeeAttendanceCorrection::query()->sole();
        $this->actingAs($users['beta_manager'])->patch(route('admin.workforce.corrections.approve',$correction))->assertForbidden();
        $this->actingAs($users['alpha_lead'])->patch(route('admin.workforce.corrections.approve',$correction))->assertSessionHas('success');
        $type=EmployeeLeaveType::create(['code'=>'QA-LIFECYCLE','name'=>'Synthetic paid leave','is_active'=>true,'is_paid'=>true,'default_annual_entitlement_days'=>20]);
        $this->actingAs($worker)->post(route('admin.workforce.leave.request'),[
            'employee_leave_type_id'=>$type->id,'starts_on'=>'2026-11-03','ends_on'=>'2026-11-03',
        ])->assertSessionHas('success');
        $leave=EmployeeLeaveRequest::query()->sole();
        $this->actingAs($users['alpha_manager'])->patch(route('admin.workforce.leave.approve',$leave))->assertSessionHas('success');
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-11-05 12:00:00','UTC'));
        $this->actingAs($finance)->withSession(['locale'=>'en']);
        foreach (['alpha_worker'=>['hourly','60.00','EGP'],'beta_worker'=>['salary','100.00','USD']] as $key=>[$basis,$rate,$currency]) {
            $this->put(route('admin.workforce.payroll.compensation.update',$staff[$key]),[
                'pay_basis'=>$basis,'base_rate'=>$rate,'currency'=>$currency,'effective_from'=>'2026-11-01','overtime_eligible'=>0,
            ])->assertSessionHas('success');
        }
        $this->post(route('admin.workforce.payroll.periods.store'),[
            'name'=>'QA November lifecycle','starts_on'=>'2026-11-01','ends_on'=>'2026-11-04',
        ])->assertSessionHas('success');
        $period=\App\Models\PayrollPeriod::query()->sole();
        $this->post(route('admin.workforce.payroll.periods.generate',$period))->assertSessionHas('success');
        $run=\App\Models\PayrollRun::query()->sole();
        $entry=$run->entries()->where('employee_profile_id',$staff['alpha_worker']->id)->sole();
        $beta=$run->entries()->where('employee_profile_id',$staff['beta_worker']->id)->sole();
        $this->assertSame(180,(int)$entry->net_work_minutes);
        $this->assertSame('180.00',$entry->base_pay);
        $this->assertSame('1.00',$entry->paid_leave_days);
        $this->assertSame('100.00',$beta->net_pay);
        $this->post(route('admin.workforce.payroll.adjustments.store',$entry),[
            'type'=>'allowance','label'=>'Synthetic allowance','amount'=>'20.00','reason'=>'Synthetic approved component',
        ])->assertSessionHas('success');
        $this->assertSame('200.00',$entry->fresh()->net_pay);
        $url=route('admin.workforce.payroll.entries.show',$entry);
        $draft=$this->get($url)->assertOk()->assertSee('data-payroll-statement-status="draft"',false)
            ->assertSee('Draft payroll preview');
        $this->assertStringContainsString('no-store',$draft->headers->get('Cache-Control'));
        $own=route('admin.workforce.payroll.my-payslip',$entry);
        $this->actingAs($worker)->get($own)->assertNotFound();
        $this->actingAs($users['operations_manager'])->get($url)->assertForbidden();
        $this->patch(route('admin.workforce.payroll.runs.approve',$run))->assertForbidden();
        $this->actingAs($finance)->patch(route('admin.workforce.payroll.runs.approve',$run))->assertSessionHas('success');
        $approved=$this->actingAs($worker)->get($own)->assertOk()->assertSee('data-payroll-statement-status="approved"',false)
            ->assertSee('payment has not been recorded');
        $this->assertStringContainsString('no-store',$approved->headers->get('Cache-Control'));
        $this->actingAs($other)->get($own)->assertForbidden();
        $this->actingAs($finance)->patch(route('admin.workforce.payroll.runs.paid',$run))->assertSessionHas('success');
        $this->actingAs($worker)->withSession(['locale'=>'ar'])->get($own)->assertOk()
            ->assertSee('data-payroll-statement-status="paid"',false)->assertSee('200.00')->assertSee('لا تثبت حدوث تسوية بنكية');
        $this->assertSame('200.00',$entry->fresh()->net_pay);
        $this->assertSame('100.00',$beta->fresh()->net_pay);
        $this->assertDatabaseCount('payments',0);
        $this->travelBack();
    }

    /** @return array{0: array<string, User>, 1: array<string, EmployeeProfile>} */
    private function personas(): array
    {
        app(AuthorizationService::class)->syncDefaults();

        $roles = [
            'alpha_manager' => 'team_supervisor',
            'alpha_lead' => 'team_supervisor',
            'alpha_worker' => 'cashier',
            'beta_manager' => 'team_supervisor',
            'beta_worker' => 'cashier',
            'operations_manager' => 'operations_manager',
            'finance_manager' => 'finance_manager',
        ];
        $codes = [
            'alpha_manager' => 'QA-ALPHA-MANAGER',
            'alpha_lead' => 'QA-ALPHA-LEAD',
            'alpha_worker' => 'QA-ALPHA-WORKER',
            'beta_manager' => 'QA-BETA-MANAGER',
            'beta_worker' => 'QA-BETA-WORKER',
            'operations_manager' => 'QA-OPS-MANAGER',
            'finance_manager' => 'QA-FINANCE-MANAGER',
        ];

        $users = [];
        $staff = [];
        foreach ($roles as $key => $role) {
            $user = User::factory()->create(['role_as' => 1]);
            $user->roles()->sync([Role::query()->where('slug', $role)->firstOrFail()->id]);
            $users[$key] = $user->fresh();
            $staff[$key] = EmployeeProfile::create([
                'user_id' => $user->id,
                'employee_code' => $codes[$key],
                'department' => str_starts_with($key, 'alpha_') ? 'QA Alpha' : (str_starts_with($key, 'beta_') ? 'QA Beta' : 'QA Shared'),
                'employment_type' => EmployeeProfile::TYPE_FULL_TIME,
                'status' => EmployeeProfile::STATUS_ACTIVE,
            ]);
        }

        foreach ([
            'alpha_lead' => 'alpha_manager',
            'alpha_worker' => 'alpha_lead',
            'beta_worker' => 'beta_manager',
        ] as $child => $parent) {
            $staff[$child]->manager_employee_profile_id = $staff[$parent]->id;
            $staff[$child]->save();
        }

        return [$users, $staff];
    }

    private function leave(EmployeeProfile $employee, EmployeeLeaveType $type): EmployeeLeaveRequest
    {
        return EmployeeLeaveRequest::create([
            'employee_profile_id' => $employee->id,
            'employee_leave_type_id' => $type->id,
            'starts_on' => now()->addMonth()->startOfDay()->toDateString(),
            'ends_on' => now()->addMonth()->startOfDay()->toDateString(),
            'requested_days' => 1,
            'status' => EmployeeLeaveRequest::STATUS_PENDING,
        ]);
    }
}
