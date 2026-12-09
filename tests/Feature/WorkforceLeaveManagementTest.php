<?php

namespace Tests\Feature;

use App\Models\EmployeeLeaveAdjustment;
use App\Models\EmployeeLeaveRequest;
use App\Models\EmployeeLeaveType;
use App\Models\EmployeeProfile;
use App\Models\EmployeeWorkShift;
use App\Models\Role;
use App\Models\User;
use App\Services\Auth\AuthorizationService;
use App\Services\Workforce\LeaveBalanceService;
use App\Services\Workforce\WorkShiftService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkforceLeaveManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_manager_can_create_leave_type_with_normalized_code_and_audit(): void
    {
        app(AuthorizationService::class)->syncDefaults();
        $manager = $this->staffWithRole('operations_manager');

        $this->actingAs($manager)
            ->post(route('admin.workforce.leave-types.store'), [
                'code' => ' annual ',
                'name' => 'Annual Leave',
                'name_ar' => 'إجازة سنوية',
                'is_paid' => 1,
                'default_annual_entitlement_days' => 21,
                'is_active' => 1,
            ])
            ->assertRedirect(route('admin.workforce.leave-types.index'))
            ->assertSessionHas('success');

        $type = EmployeeLeaveType::query()->firstOrFail();

        $this->assertSame('ANNUAL', $type->code);
        $this->assertSame('21.00', $type->default_annual_entitlement_days);

        $this->assertDatabaseHas('admin_activity_logs', [
            'admin_user_id' => $manager->id,
            'action' => 'leave_type_created',
            'subject_id' => $type->id,
        ]);
    }

    public function test_leave_balance_uses_entitlement_adjustments_approved_usage_and_pending_projection(): void
    {
        Carbon::setTestNow('2026-09-25 10:00:00');
        app(AuthorizationService::class)->syncDefaults();

        $manager = $this->staffWithRole('operations_manager');
        $cashier = $this->staffWithRole('cashier');
        $employee = $this->employeeFor($cashier, 'EMP-LEAVE-BAL');
        $type = $this->leaveType('ANNUAL', 20);

        EmployeeLeaveAdjustment::query()->create([
            'employee_profile_id' => $employee->id,
            'employee_leave_type_id' => $type->id,
            'year' => 2026,
            'type' => EmployeeLeaveAdjustment::TYPE_OPENING,
            'days' => 5,
            'reason' => 'Opening balance import',
            'created_by_user_id' => $manager->id,
        ]);

        $pending = EmployeeLeaveRequest::query()->create([
            'employee_profile_id' => $employee->id,
            'employee_leave_type_id' => $type->id,
            'starts_on' => '2026-10-10',
            'ends_on' => '2026-10-12',
            'requested_days' => 3,
            'status' => EmployeeLeaveRequest::STATUS_PENDING,
        ]);

        $balance = app(LeaveBalanceService::class)->balance($employee, $type, 2026);

        $this->assertSame(20.0, $balance['entitlement']);
        $this->assertSame(5.0, $balance['adjustments']);
        $this->assertSame(0.0, $balance['used']);
        $this->assertSame(3.0, $balance['pending']);
        $this->assertSame(25.0, $balance['available']);
        $this->assertSame(22.0, $balance['projected_available']);

        $this->actingAs($manager)
            ->patch(route('admin.workforce.leave.approve', $pending))
            ->assertRedirect(route('admin.workforce.leave.index'))
            ->assertSessionHas('success');

        $balance = app(LeaveBalanceService::class)->balance($employee, $type, 2026);

        $this->assertSame(3.0, $balance['used']);
        $this->assertSame(0.0, $balance['pending']);
        $this->assertSame(22.0, $balance['available']);
        $this->assertSame(22.0, $balance['projected_available']);
    }

    public function test_employee_leave_request_uses_inclusive_days_rejects_overlap_and_cross_year(): void
    {
        app(AuthorizationService::class)->syncDefaults();

        $cashier = $this->staffWithRole('cashier');
        $employee = $this->employeeFor($cashier, 'EMP-LEAVE-REQ');
        $type = $this->leaveType('ANNUAL', 30);

        $this->actingAs($cashier)
            ->post(route('admin.workforce.leave.request'), [
                'employee_leave_type_id' => $type->id,
                'starts_on' => '2026-10-10',
                'ends_on' => '2026-10-12',
                'reason' => 'Family trip',
            ])
            ->assertRedirect(route('admin.workforce.my-leave'))
            ->assertSessionHas('success');

        $request = EmployeeLeaveRequest::query()->firstOrFail();
        $this->assertSame('3.00', $request->requested_days);
        $this->assertSame($employee->id, $request->employee_profile_id);

        $this->post(route('admin.workforce.leave.request'), [
            'employee_leave_type_id' => $type->id,
            'starts_on' => '2026-10-12',
            'ends_on' => '2026-10-14',
        ])->assertSessionHasErrors('starts_on');

        $this->post(route('admin.workforce.leave.request'), [
            'employee_leave_type_id' => $type->id,
            'starts_on' => '2026-12-31',
            'ends_on' => '2027-01-02',
        ])->assertSessionHasErrors('ends_on');

        $this->assertDatabaseCount('employee_leave_requests', 1);
    }

    public function test_leave_approval_requires_balance_and_resolved_schedule_conflicts(): void
    {
        Carbon::setTestNow('2026-09-25 10:00:00');
        app(AuthorizationService::class)->syncDefaults();

        $manager = $this->staffWithRole('operations_manager');
        $cashier = $this->staffWithRole('cashier');
        $employee = $this->employeeFor($cashier, 'EMP-LEAVE-CONFLICT');
        $type = $this->leaveType('ANNUAL', 10);

        $leave = EmployeeLeaveRequest::query()->create([
            'employee_profile_id' => $employee->id,
            'employee_leave_type_id' => $type->id,
            'starts_on' => '2026-10-10',
            'ends_on' => '2026-10-12',
            'requested_days' => 3,
            'status' => EmployeeLeaveRequest::STATUS_PENDING,
        ]);

        $shift = app(WorkShiftService::class)->create($employee, [
            'starts_at' => '2026-10-11 09:00:00',
            'ends_at' => '2026-10-11 17:00:00',
            'status' => EmployeeWorkShift::STATUS_PUBLISHED,
        ], $manager);

        $this->actingAs($manager)
            ->patch(route('admin.workforce.leave.approve', $leave))
            ->assertSessionHasErrors('leave');

        $this->assertSame(EmployeeLeaveRequest::STATUS_PENDING, $leave->fresh()->status);

        app(WorkShiftService::class)->cancel($shift, $manager);

        $this->patch(route('admin.workforce.leave.approve', $leave))
            ->assertRedirect(route('admin.workforce.leave.index'))
            ->assertSessionHas('success');

        $this->assertSame(EmployeeLeaveRequest::STATUS_APPROVED, $leave->fresh()->status);

        $this->post(route('admin.workforce.schedule.store'), [
            'employee_profile_id' => $employee->id,
            'starts_at' => '2026-10-10 09:00:00',
            'ends_at' => '2026-10-10 17:00:00',
            'status' => EmployeeWorkShift::STATUS_PUBLISHED,
        ])->assertSessionHasErrors('starts_at');
    }

    public function test_leave_approval_is_blocked_when_available_balance_is_insufficient(): void
    {
        app(AuthorizationService::class)->syncDefaults();

        $manager = $this->staffWithRole('operations_manager');
        $cashier = $this->staffWithRole('cashier');
        $employee = $this->employeeFor($cashier, 'EMP-LEAVE-LOW');
        $type = $this->leaveType('ANNUAL', 2);

        $leave = EmployeeLeaveRequest::query()->create([
            'employee_profile_id' => $employee->id,
            'employee_leave_type_id' => $type->id,
            'starts_on' => '2026-10-10',
            'ends_on' => '2026-10-12',
            'requested_days' => 3,
            'status' => EmployeeLeaveRequest::STATUS_PENDING,
        ]);

        $this->actingAs($manager)
            ->patch(route('admin.workforce.leave.approve', $leave))
            ->assertSessionHasErrors('leave');

        $this->assertSame(EmployeeLeaveRequest::STATUS_PENDING, $leave->fresh()->status);
    }

    public function test_leave_adjustments_are_append_only_audited_and_cannot_drive_available_balance_negative(): void
    {
        app(AuthorizationService::class)->syncDefaults();

        $manager = $this->staffWithRole('operations_manager');
        $cashier = $this->staffWithRole('cashier');
        $employee = $this->employeeFor($cashier, 'EMP-LEAVE-ADJ');
        $type = $this->leaveType('ANNUAL', 5);

        $this->actingAs($manager)
            ->post(route('admin.workforce.leave.adjust'), [
                'employee_profile_id' => $employee->id,
                'employee_leave_type_id' => $type->id,
                'year' => 2026,
                'type' => EmployeeLeaveAdjustment::TYPE_CARRYOVER,
                'days' => 2,
                'reason' => 'Carryover from previous year',
            ])
            ->assertRedirect(route('admin.workforce.leave.index'))
            ->assertSessionHas('success');

        $adjustment = EmployeeLeaveAdjustment::query()->firstOrFail();
        $this->assertSame('2.00', $adjustment->days);

        $this->assertDatabaseHas('admin_activity_logs', [
            'admin_user_id' => $manager->id,
            'action' => 'leave_balance_adjusted',
            'subject_id' => $adjustment->id,
        ]);

        $this->post(route('admin.workforce.leave.adjust'), [
            'employee_profile_id' => $employee->id,
            'employee_leave_type_id' => $type->id,
            'year' => 2026,
            'type' => EmployeeLeaveAdjustment::TYPE_ADJUSTMENT,
            'days' => -8,
            'reason' => 'Invalid excessive debit',
        ])->assertSessionHasErrors('days');

        $this->assertDatabaseCount('employee_leave_adjustments', 1);
    }

    public function test_direct_balance_adjustment_rejects_unknown_type_without_ledger_or_audit_write(): void
    {
        app(AuthorizationService::class)->syncDefaults();
        $manager = $this->staffWithRole('operations_manager');
        $employee = $this->employeeFor($this->staffWithRole('cashier'), 'EMP-BAD-ADJ-TYPE');
        $type = $this->leaveType('ANNUAL', 10);
        try {
            app(\App\Services\Workforce\LeaveRequestService::class)->adjustBalance(
                $employee, $type, 2026, 'unknown_type', 2, 'Should be rejected', $manager,
            );
            $this->fail('Unknown adjustment type was accepted');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->assertArrayHasKey('type', $exception->errors());
        }
        $this->assertDatabaseCount('employee_leave_adjustments', 0);
        $this->assertDatabaseMissing('admin_activity_logs', ['action' => 'leave_balance_adjusted']);
    }
    public function test_direct_adjustment_rejects_out_of_range_days_without_writes(): void
    {
        app(AuthorizationService::class)->syncDefaults();
        $manager = $this->staffWithRole('operations_manager');
        $employee = $this->employeeFor($this->staffWithRole('cashier'), 'EMP-ADJ-RANGE');
        $type = $this->leaveType('ANNUAL', 10);
        foreach ([366.0, -366.0, INF] as $invalid) {
            try {
                app(\App\Services\Workforce\LeaveRequestService::class)->adjustBalance(
                    $employee, $type, 2026, EmployeeLeaveAdjustment::TYPE_ADJUSTMENT, $invalid, 'Invalid range', $manager,
                );
                $this->fail('Invalid adjustment accepted');
            } catch (\Illuminate\Validation\ValidationException $e) {
                $this->assertArrayHasKey('days', $e->errors());
            }
        }
        $this->assertDatabaseCount('employee_leave_adjustments', 0);
        $this->assertDatabaseMissing('admin_activity_logs', ['action' => 'leave_balance_adjusted']);
    }
    public function test_direct_leave_balance_adjustment_requires_org_admin_scope_without_writes(): void
    {
        app(AuthorizationService::class)->syncDefaults();
        $cashier = $this->staffWithRole('cashier');
        $employee = $this->employeeFor($this->staffWithRole('cashier'), 'EMP-ADJ-NO-SCOPE');
        $type = $this->leaveType('ANNUAL', 10);
        try {
            app(\App\Services\Workforce\LeaveRequestService::class)->adjustBalance(
                $employee, $type, 2026, EmployeeLeaveAdjustment::TYPE_ADJUSTMENT, 2.0, 'Unauthorized', $cashier,
            );
            $this->fail('Non-admin adjusted another employee balance');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        $this->assertDatabaseCount('employee_leave_adjustments', 0);
        $this->assertDatabaseMissing('admin_activity_logs', ['action' => 'leave_balance_adjusted']);
    }
    public function test_submission_rechecks_disabled_leave_type_from_database_without_writes(): void
    {
        app(AuthorizationService::class)->syncDefaults();
        $cashier = $this->staffWithRole('cashier');
        $this->employeeFor($cashier, 'EMP-STALE-LEAVE-TYPE');
        $type = $this->leaveType('ANNUAL', 10);
        EmployeeLeaveType::query()->whereKey($type->id)->update(['is_active' => false]);
        try {
            app(\App\Services\Workforce\LeaveRequestService::class)->request($cashier, $type, '2026-11-10', '2026-11-11');
            $this->fail('Disabled leave type was accepted through stale model');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('employee_leave_type_id', $e->errors());
        }
        $this->assertDatabaseCount('employee_leave_requests', 0);
        $this->assertDatabaseMissing('admin_activity_logs', ['action' => 'leave_requested']);
    }
    public function test_preview_rejects_stale_disabled_leave_type_without_writes(): void
    {
        app(AuthorizationService::class)->syncDefaults();
        $cashier = $this->staffWithRole('cashier');
        $this->employeeFor($cashier, 'EMP-PREVIEW-STALE-TYPE');
        $type = $this->leaveType('ANNUAL', 10);
        EmployeeLeaveType::query()->whereKey($type->id)->update(['is_active' => false]);
        try {
            app(\App\Services\Workforce\LeaveRequestService::class)->preview($cashier, $type, '2026-11-10', '2026-11-11');
            $this->fail('Preview accepted disabled type from stale model');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->assertArrayHasKey('employee_leave_type_id', $exception->errors());
        }
        $this->assertDatabaseCount('employee_leave_requests', 0);
        $this->assertDatabaseMissing('admin_activity_logs', ['action' => 'leave_requested']);
    }
    public function test_employee_can_cancel_only_own_pending_leave_request(): void
    {
        app(AuthorizationService::class)->syncDefaults();

        $cashier = $this->staffWithRole('cashier');
        $employee = $this->employeeFor($cashier, 'EMP-LEAVE-CANCEL');
        $other = $this->staffWithRole('cashier');
        $otherEmployee = $this->employeeFor($other, 'EMP-LEAVE-OTHER');
        $type = $this->leaveType('ANNUAL', 10);

        $own = $this->pendingLeave($employee, $type, '2026-10-10', '2026-10-11', 2);
        $otherRequest = $this->pendingLeave($otherEmployee, $type, '2026-10-15', '2026-10-16', 2);

        $this->actingAs($cashier)
            ->patch(route('admin.workforce.leave.cancel', $otherRequest))
            ->assertSessionHasErrors('leave');

        $this->patch(route('admin.workforce.leave.cancel', $own))
            ->assertRedirect(route('admin.workforce.my-leave'))
            ->assertSessionHas('success');

        $this->assertSame(EmployeeLeaveRequest::STATUS_CANCELLED, $own->fresh()->status);
        $this->assertNotNull($own->fresh()->cancelled_at);
    }

    public function test_cancel_rechecks_current_leave_owner_when_passed_request_is_stale(): void
    {
        app(AuthorizationService::class)->syncDefaults();
        $owner = $this->staffWithRole('cashier');
        $ownerEmployee = $this->employeeFor($owner, 'EMP-STALE-LEAVE-OWNER');
        $newOwner = $this->staffWithRole('cashier');
        $newEmployee = $this->employeeFor($newOwner, 'EMP-STALE-LEAVE-NEW');
        $request = $this->pendingLeave($ownerEmployee, $this->leaveType('ANNUAL', 10), '2026-10-10', '2026-10-11', 2);
        EmployeeLeaveRequest::query()->whereKey($request->id)->update(['employee_profile_id' => $newEmployee->id]);

        try {
            app(\App\Services\Workforce\LeaveRequestService::class)->cancel($request, $owner);
            $this->fail('Stale owner incorrectly cancelled another employee leave');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->assertArrayHasKey('leave', $exception->errors());
        }
        $this->assertSame(EmployeeLeaveRequest::STATUS_PENDING, $request->fresh()->status);
        $this->assertSame($newEmployee->id, $request->fresh()->employee_profile_id);
    }
    public function test_approval_uses_current_owner_schedule_not_stale_request_owner(): void
    {
        app(AuthorizationService::class)->syncDefaults();
        $manager = $this->staffWithRole('operations_manager');
        $oldOwner = $this->employeeFor($this->staffWithRole('cashier'), 'EMP-APPROVE-OLD');
        $currentOwner = $this->employeeFor($this->staffWithRole('cashier'), 'EMP-APPROVE-NEW');
        $leave = $this->pendingLeave($oldOwner, $this->leaveType('ANNUAL', 10), '2026-10-10', '2026-10-11', 2);
        EmployeeLeaveRequest::query()->whereKey($leave->id)->update(['employee_profile_id' => $currentOwner->id]);
        app(WorkShiftService::class)->create($currentOwner, [
            'starts_at' => '2026-10-10 09:00:00',
            'ends_at' => '2026-10-10 17:00:00',
        ], $manager);
        try {
            app(\App\Services\Workforce\LeaveRequestService::class)->approve($leave, $manager);
            $this->fail('Approval ignored current employee schedule conflict');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->assertArrayHasKey('leave', $exception->errors());
        }
        $this->assertSame(EmployeeLeaveRequest::STATUS_PENDING, $leave->fresh()->status);
        $this->assertSame($currentOwner->id, $leave->fresh()->employee_profile_id);
    }
    public function test_manager_leave_review_is_live_and_cashier_cannot_access_it(): void
    {
        app(AuthorizationService::class)->syncDefaults();

        $manager = $this->staffWithRole('operations_manager');
        $cashier = $this->staffWithRole('cashier');
        $cashier->update(['name' => '<script>Leave Employee</script>']);
        $employee = $this->employeeFor($cashier, 'EMP-LEAVE-LIVE');
        $type = $this->leaveType('ANNUAL', 20);

        $this->pendingLeave($employee, $type, '2026-10-10', '2026-10-12', 3, '<script>Family</script>');

        $url = route('admin.workforce.leave.index', [
            'search' => 'EMP-LEAVE-LIVE',
            'status' => EmployeeLeaveRequest::STATUS_PENDING,
            'type' => $type->id,
        ]);

        $this->actingAs($manager)->get($url)
            ->assertOk()
            ->assertSee('data-live-list', false)
            ->assertSee('&lt;script&gt;Leave Employee&lt;/script&gt;', false)
            ->assertSee('&lt;script&gt;Family&lt;/script&gt;', false);

        $this->withHeader('X-Live-List', '1')->get($url)
            ->assertOk()
            ->assertSee('data-live-results', false)
            ->assertSee('&lt;script&gt;Family&lt;/script&gt;', false)
            ->assertDontSee('<html', false);

        $this->actingAs($cashier)
            ->get(route('admin.workforce.leave.index'))
            ->assertForbidden();

        $this->withoutExceptionHandling();

        $this->get(route('admin.workforce.my-leave'))
            ->assertOk();
    }

    public function test_review_schedule_conflicts_use_workforce_local_day_in_full_and_live_views(): void
    {
        config(['workforce.timezone' => 'Africa/Cairo']);
        Carbon::setTestNow('2026-12-01 10:00:00');
        app(AuthorizationService::class)->syncDefaults();
        $manager = $this->createSuperAdmin();
        $employee = $this->employeeFor($this->staffWithRole('cashier'), 'EMP-LOCAL-BOUNDARY');
        $type = $this->leaveType('QA-LOCAL', 20);
        $leave = $this->pendingLeave($employee, $type, '2026-12-10', '2026-12-10', 1);
        // Cairo midnight is 22:00 UTC on the previous day in December.
        // The first shift overlaps the leave; the second starts at its exclusive end.
        foreach ([
            ['2026-12-09 22:30:00', '2026-12-09 23:30:00'],
            ['2026-12-10 22:00:00', '2026-12-10 23:00:00'],
        ] as [$start, $end]) {
            app(WorkShiftService::class)->create($employee, [
                'starts_at' => $start, 'ends_at' => $end,
                'status' => EmployeeWorkShift::STATUS_PUBLISHED,
            ], $manager);
        }
        $url = route('admin.workforce.leave.index', ['search' => 'EMP-LOCAL-BOUNDARY']);
        $this->actingAs($manager)->withSession(['locale' => 'en'])->get($url)
            ->assertOk()->assertViewHas('scheduleConflicts', fn ($counts) => $counts->get($leave->id) === 1);
        $this->withHeader('X-Live-List', '1')->get($url)
            ->assertOk()->assertSee('1 shift conflict');
        $this->patch(route('admin.workforce.leave.approve', $leave))->assertSessionHasErrors('leave');
        $this->assertSame(EmployeeLeaveRequest::STATUS_PENDING, $leave->fresh()->status);
        $first = $employee->workShifts()->orderBy('starts_at')->firstOrFail();
        app(WorkShiftService::class)->cancel($first, $manager);
        $this->get($url)->assertOk()->assertSee('No schedule conflict');
        $this->patch(route('admin.workforce.leave.approve', $leave))
            ->assertRedirect(route('admin.workforce.leave.index'));
        $this->assertSame(EmployeeLeaveRequest::STATUS_APPROVED, $leave->fresh()->status);
    }

    private function staffWithRole(string $slug): User
    {
        $user = User::factory()->create(['role_as' => 1]);
        $role = Role::query()->where('slug', $slug)->firstOrFail();
        $user->roles()->sync([$role->id]);

        return $user->fresh();
    }

    private function employeeFor(User $user, string $code): EmployeeProfile
    {
        return EmployeeProfile::query()->create([
            'user_id' => $user->id,
            'employee_code' => $code,
            'job_title' => 'Team Member',
            'department' => 'Retail',
            'employment_type' => EmployeeProfile::TYPE_FULL_TIME,
            'status' => EmployeeProfile::STATUS_ACTIVE,
            'hire_date' => now()->subMonth()->toDateString(),
        ]);
    }

    private function leaveType(string $code, float $entitlement): EmployeeLeaveType
    {
        return EmployeeLeaveType::query()->create([
            'code' => $code,
            'name' => 'Annual Leave '.$code,
            'is_paid' => true,
            'default_annual_entitlement_days' => $entitlement,
            'is_active' => true,
        ]);
    }

    private function pendingLeave(
        EmployeeProfile $employee,
        EmployeeLeaveType $type,
        string $start,
        string $end,
        float $days,
        ?string $reason = null,
    ): EmployeeLeaveRequest {
        return EmployeeLeaveRequest::query()->create([
            'employee_profile_id' => $employee->id,
            'employee_leave_type_id' => $type->id,
            'starts_on' => $start,
            'ends_on' => $end,
            'requested_days' => $days,
            'reason' => $reason,
            'status' => EmployeeLeaveRequest::STATUS_PENDING,
        ]);
    }
}
