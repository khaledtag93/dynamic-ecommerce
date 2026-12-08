<?php

namespace Tests\Feature;

use App\Models\EmployeeAttendanceBreak;
use App\Models\EmployeeAttendanceCorrection;
use App\Models\EmployeeAttendanceSession;
use App\Models\EmployeeCompensation;
use App\Models\EmployeeLeaveRequest;
use App\Models\EmployeeLeaveType;
use App\Models\EmployeeProfile;
use App\Models\PayrollAdjustment;
use App\Models\PayrollEntry;
use App\Models\PayrollPeriod;
use App\Models\PayrollRun;
use App\Models\Role;
use App\Models\User;
use App\Services\Auth\AuthorizationService;
use App\Services\Workforce\CompensationService;
use App\Services\Workforce\PayrollService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class WorkforcePayrollTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_default_roles_keep_payroll_management_scoped_to_finance_and_super_admin(): void
    {
        app(AuthorizationService::class)->syncDefaults();

        $operations = $this->staffWithRole('operations_manager');
        $cashier = $this->staffWithRole('cashier');
        $finance = $this->staffWithRole('finance_manager');

        $this->assertTrue($operations->hasPermission('workforce.payroll.self'));
        $this->assertFalse($operations->hasPermission('workforce.payroll.view'));
        $this->assertFalse($operations->hasPermission('workforce.payroll.manage'));

        $this->assertTrue($cashier->hasPermission('workforce.payroll.self'));
        $this->assertFalse($cashier->hasPermission('workforce.payroll.view'));

        $this->assertTrue($finance->hasPermission('workforce.payroll.self'));
        $this->assertTrue($finance->hasPermission('workforce.payroll.view'));
        $this->assertTrue($finance->hasPermission('workforce.payroll.manage'));
    }

    public function test_finance_manager_can_save_compensation_with_currency_normalization_and_audit(): void
    {
        app(AuthorizationService::class)->syncDefaults();

        $finance = $this->staffWithRole('finance_manager');
        $cashier = $this->staffWithRole('cashier');
        $employee = $this->employeeFor($cashier, 'EMP-PAY-1');

        $this->actingAs($finance)
            ->put(route('admin.workforce.payroll.compensation.update', $employee), [
                'pay_basis' => EmployeeCompensation::BASIS_HOURLY,
                'base_rate' => 125.50,
                'currency' => 'egp',
                'effective_from' => '2026-09-01',
                'overtime_eligible' => 1,
                'overtime_rate_multiplier' => 1.5,
                'notes' => 'Hourly cashier compensation',
            ])
            ->assertRedirect(route('admin.workforce.payroll.compensation.index'))
            ->assertSessionHas('success');

        $compensation = EmployeeCompensation::query()->firstOrFail();

        $this->assertSame('EGP', $compensation->currency);
        $this->assertSame(EmployeeCompensation::BASIS_HOURLY, $compensation->pay_basis);
        $this->assertSame('125.50', $compensation->base_rate);

        $this->assertDatabaseHas('admin_activity_logs', [
            'admin_user_id' => $finance->id,
            'action' => 'compensation_created',
            'subject_id' => $compensation->id,
        ]);
    }

    public function test_payroll_periods_cannot_overlap(): void
    {
        app(AuthorizationService::class)->syncDefaults();

        $finance = $this->staffWithRole('finance_manager');

        $this->actingAs($finance)
            ->post(route('admin.workforce.payroll.periods.store'), [
                'name' => 'First half',
                'starts_on' => '2026-09-01',
                'ends_on' => '2026-09-15',
                'pay_date' => '2026-09-16',
            ])
            ->assertRedirect(route('admin.workforce.payroll.index'));

        $this->post(route('admin.workforce.payroll.periods.store'), [
            'name' => 'Overlap',
            'starts_on' => '2026-09-15',
            'ends_on' => '2026-09-30',
            'pay_date' => '2026-10-01',
        ])->assertSessionHasErrors('starts_on');

        $this->assertDatabaseCount('payroll_periods', 1);
    }

    public function test_hourly_payroll_uses_effective_attendance_breaks_and_leave_snapshot_without_auto_monetizing_leave(): void
    {
        Carbon::setTestNow('2026-09-25 12:00:00');
        app(AuthorizationService::class)->syncDefaults();

        $finance = $this->staffWithRole('finance_manager');
        $cashier = $this->staffWithRole('cashier');
        $employee = $this->employeeFor($cashier, 'EMP-HOURLY-1');

        $this->compensation($employee, EmployeeCompensation::BASIS_HOURLY, 100, 'EGP', true);

        $session = EmployeeAttendanceSession::query()->create([
            'employee_profile_id' => $employee->id,
            'clock_in_at' => '2026-09-22 09:15:00',
            'clock_out_at' => '2026-09-22 17:00:00',
            'source' => 'admin',
        ]);

        EmployeeAttendanceBreak::query()->create([
            'employee_attendance_session_id' => $session->id,
            'starts_at' => '2026-09-22 12:00:00',
            'ends_at' => '2026-09-22 12:30:00',
        ]);

        EmployeeAttendanceCorrection::query()->create([
            'employee_attendance_session_id' => $session->id,
            'employee_profile_id' => $employee->id,
            'previous_clock_in_at' => '2026-09-22 09:15:00',
            'previous_clock_out_at' => '2026-09-22 17:00:00',
            'requested_clock_in_at' => '2026-09-22 09:00:00',
            'requested_clock_out_at' => '2026-09-22 17:00:00',
            'reason' => 'Approved terminal correction',
            'status' => EmployeeAttendanceCorrection::STATUS_APPROVED,
            'reviewed_by_user_id' => $finance->id,
            'reviewed_at' => now(),
        ]);

        $paidType = EmployeeLeaveType::query()->create([
            'code' => 'PAID',
            'name' => 'Paid Leave',
            'is_paid' => true,
            'default_annual_entitlement_days' => 20,
            'is_active' => true,
        ]);

        EmployeeLeaveRequest::query()->create([
            'employee_profile_id' => $employee->id,
            'employee_leave_type_id' => $paidType->id,
            'starts_on' => '2026-09-23',
            'ends_on' => '2026-09-23',
            'requested_days' => 1,
            'status' => EmployeeLeaveRequest::STATUS_APPROVED,
            'reviewed_by_user_id' => $finance->id,
            'reviewed_at' => now(),
        ]);

        $period = PayrollPeriod::query()->create([
            'name' => 'Sep payroll',
            'starts_on' => '2026-09-20',
            'ends_on' => '2026-09-24',
            'pay_date' => '2026-09-25',
            'status' => PayrollPeriod::STATUS_OPEN,
        ]);

        $this->actingAs($finance)
            ->post(route('admin.workforce.payroll.periods.generate', $period))
            ->assertRedirect();

        $entry = PayrollEntry::query()->firstOrFail();

        $this->assertSame(450, $entry->net_work_minutes);
        $this->assertSame('1.00', $entry->paid_leave_days);
        $this->assertSame('0.00', $entry->unpaid_leave_days);
        $this->assertSame('750.00', $entry->base_pay);
        $this->assertSame('750.00', $entry->gross_pay);
        $this->assertSame('750.00', $entry->net_pay);

        $snapshot = $entry->calculation_snapshot;
        $this->assertSame([$session->id], $snapshot['attendance_session_ids']);
        $this->assertFalse($snapshot['policy']['paid_leave_auto_pay']);
        $this->assertFalse($snapshot['policy']['statutory_tax_auto_calculation']);
    }

    public function test_salary_payroll_uses_fixed_period_amount_and_keeps_snapshot_after_compensation_changes(): void
    {
        Carbon::setTestNow('2026-09-25 12:00:00');
        app(AuthorizationService::class)->syncDefaults();

        $finance = $this->staffWithRole('finance_manager');
        $cashier = $this->staffWithRole('cashier');
        $employee = $this->employeeFor($cashier, 'EMP-SALARY-1');
        $compensation = $this->compensation($employee, EmployeeCompensation::BASIS_SALARY, 5000, 'USD');

        $period = PayrollPeriod::query()->create([
            'name' => 'Salary period',
            'starts_on' => '2026-09-01',
            'ends_on' => '2026-09-24',
            'status' => PayrollPeriod::STATUS_OPEN,
        ]);

        $this->actingAs($finance)
            ->post(route('admin.workforce.payroll.periods.generate', $period))
            ->assertRedirect();

        $entry = PayrollEntry::query()->firstOrFail();

        $this->assertSame('5000.00', $entry->base_pay);
        $this->assertSame('USD', $entry->currency_snapshot);

        $compensation->update([
            'base_rate' => 6000,
            'currency' => 'EUR',
        ]);

        $entry->refresh();

        $this->assertSame('5000.00', $entry->base_rate_snapshot);
        $this->assertSame('5000.00', $entry->base_pay);
        $this->assertSame('USD', $entry->currency_snapshot);
    }

    public function test_partial_period_salary_requires_explicit_proration_policy_instead_of_silent_full_salary(): void
    {
        Carbon::setTestNow('2026-09-25 12:00:00');
        app(AuthorizationService::class)->syncDefaults();

        $finance = $this->staffWithRole('finance_manager');
        $cashier = $this->staffWithRole('cashier');
        $employee = $this->employeeFor($cashier, 'EMP-PARTIAL-SALARY');
        $employee->update(['hire_date' => '2026-09-10']);

        EmployeeCompensation::query()->create([
            'employee_profile_id' => $employee->id,
            'pay_basis' => EmployeeCompensation::BASIS_SALARY,
            'base_rate' => 5000,
            'currency' => 'EGP',
            'effective_from' => '2026-09-10',
            'overtime_eligible' => false,
        ]);

        $period = PayrollPeriod::query()->create([
            'name' => 'Partial salary period',
            'starts_on' => '2026-09-01',
            'ends_on' => '2026-09-24',
            'status' => PayrollPeriod::STATUS_OPEN,
        ]);

        $this->actingAs($finance)
            ->post(route('admin.workforce.payroll.periods.generate', $period))
            ->assertSessionHasErrors('payroll');

        $this->assertDatabaseCount('payroll_runs', 0);
        $this->assertDatabaseCount('payroll_entries', 0);
    }

    public function test_generation_blocks_unstable_attendance_corrections_and_leave_inputs(): void
    {
        Carbon::setTestNow('2026-09-25 12:00:00');
        app(AuthorizationService::class)->syncDefaults();

        $finance = $this->staffWithRole('finance_manager');
        $cashier = $this->staffWithRole('cashier');
        $employee = $this->employeeFor($cashier, 'EMP-BLOCK-1');
        $this->compensation($employee, EmployeeCompensation::BASIS_SALARY, 3000, 'EGP');

        $session = EmployeeAttendanceSession::query()->create([
            'employee_profile_id' => $employee->id,
            'clock_in_at' => '2026-09-22 09:00:00',
            'clock_out_at' => '2026-09-22 17:00:00',
            'source' => 'admin',
        ]);

        EmployeeAttendanceCorrection::query()->create([
            'employee_attendance_session_id' => $session->id,
            'employee_profile_id' => $employee->id,
            'previous_clock_in_at' => '2026-09-22 09:00:00',
            'previous_clock_out_at' => '2026-09-22 17:00:00',
            'requested_clock_in_at' => '2026-09-22 08:50:00',
            'requested_clock_out_at' => '2026-09-22 17:00:00',
            'reason' => 'Pending',
            'status' => EmployeeAttendanceCorrection::STATUS_PENDING,
        ]);

        $period = PayrollPeriod::query()->create([
            'name' => 'Blocked correction',
            'starts_on' => '2026-09-20',
            'ends_on' => '2026-09-24',
            'status' => PayrollPeriod::STATUS_OPEN,
        ]);

        $this->actingAs($finance)
            ->post(route('admin.workforce.payroll.periods.generate', $period))
            ->assertSessionHasErrors('payroll');

        EmployeeAttendanceCorrection::query()->delete();

        $leaveType = EmployeeLeaveType::query()->create([
            'code' => 'ANNUAL',
            'name' => 'Annual',
            'is_paid' => true,
            'default_annual_entitlement_days' => 20,
            'is_active' => true,
        ]);

        EmployeeLeaveRequest::query()->create([
            'employee_profile_id' => $employee->id,
            'employee_leave_type_id' => $leaveType->id,
            'starts_on' => '2026-09-23',
            'ends_on' => '2026-09-23',
            'requested_days' => 1,
            'status' => EmployeeLeaveRequest::STATUS_PENDING,
        ]);

        $this->post(route('admin.workforce.payroll.periods.generate', $period))
            ->assertSessionHasErrors('payroll');

        $this->assertDatabaseCount('payroll_runs', 0);
    }

    public function test_future_or_current_unfinished_period_cannot_be_generated(): void
    {
        Carbon::setTestNow('2026-09-25 12:00:00');
        app(AuthorizationService::class)->syncDefaults();

        $finance = $this->staffWithRole('finance_manager');
        $cashier = $this->staffWithRole('cashier');
        $employee = $this->employeeFor($cashier, 'EMP-FUTURE-1');
        $this->compensation($employee, EmployeeCompensation::BASIS_SALARY, 3000, 'EGP');

        $period = PayrollPeriod::query()->create([
            'name' => 'Current unfinished',
            'starts_on' => '2026-09-25',
            'ends_on' => '2026-09-25',
            'status' => PayrollPeriod::STATUS_OPEN,
        ]);

        $this->actingAs($finance)
            ->post(route('admin.workforce.payroll.periods.generate', $period))
            ->assertSessionHasErrors('payroll');

        $this->assertDatabaseCount('payroll_runs', 0);
    }

    public function test_adjustments_recalculate_totals_and_approval_makes_run_immutable_then_paid(): void
    {
        Carbon::setTestNow('2026-09-25 12:00:00');
        app(AuthorizationService::class)->syncDefaults();

        $finance = $this->staffWithRole('finance_manager');
        $cashier = $this->staffWithRole('cashier');
        $employee = $this->employeeFor($cashier, 'EMP-ADJ-1');
        $this->compensation($employee, EmployeeCompensation::BASIS_SALARY, 5000, 'EGP', true);

        $period = PayrollPeriod::query()->create([
            'name' => 'Adjustment period',
            'starts_on' => '2026-09-01',
            'ends_on' => '2026-09-24',
            'status' => PayrollPeriod::STATUS_OPEN,
        ]);

        $this->actingAs($finance)->post(route('admin.workforce.payroll.periods.generate', $period))->assertRedirect();

        $entry = PayrollEntry::query()->firstOrFail();

        foreach ([
            [PayrollAdjustment::TYPE_OVERTIME, 'Overtime', 300],
            [PayrollAdjustment::TYPE_ALLOWANCE, 'Transport', 100],
            [PayrollAdjustment::TYPE_BONUS, 'Performance', 200],
            [PayrollAdjustment::TYPE_DEDUCTION, 'Documented deduction', 50],
        ] as [$type, $label, $amount]) {
            $this->post(route('admin.workforce.payroll.adjustments.store', $entry), [
                'type' => $type,
                'label' => $label,
                'amount' => $amount,
                'reason' => 'Approved payroll component',
            ])->assertRedirect();
        }

        $entry->refresh();

        $this->assertSame('300.00', $entry->overtime_pay);
        $this->assertSame('100.00', $entry->allowances_total);
        $this->assertSame('200.00', $entry->bonuses_total);
        $this->assertSame('50.00', $entry->deductions_total);
        $this->assertSame('5600.00', $entry->gross_pay);
        $this->assertSame('5550.00', $entry->net_pay);

        $run = $entry->payrollRun()->firstOrFail();

        $this->patch(route('admin.workforce.payroll.runs.approve', $run))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(PayrollRun::STATUS_APPROVED, $run->fresh()->status);
        $this->assertSame(PayrollPeriod::STATUS_CLOSED, $period->fresh()->status);

        $this->post(route('admin.workforce.payroll.adjustments.store', $entry), [
            'type' => PayrollAdjustment::TYPE_BONUS,
            'label' => 'Late bonus',
            'amount' => 10,
            'reason' => 'Should fail',
        ])->assertSessionHasErrors('payroll');

        $this->patch(route('admin.workforce.payroll.runs.paid', $run))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(PayrollRun::STATUS_PAID, $run->fresh()->status);
        $this->assertNotNull($run->fresh()->paid_at);

        $this->assertDatabaseHas('admin_activity_logs', [
            'admin_user_id' => $finance->id,
            'action' => 'payroll_run_approved',
            'subject_id' => $run->id,
        ]);

        $this->assertDatabaseHas('admin_activity_logs', [
            'admin_user_id' => $finance->id,
            'action' => 'payroll_run_paid',
            'subject_id' => $run->id,
        ]);
    }

    public function test_deduction_cannot_make_net_pay_negative(): void
    {
        Carbon::setTestNow('2026-09-25 12:00:00');
        app(AuthorizationService::class)->syncDefaults();

        $finance = $this->staffWithRole('finance_manager');
        $cashier = $this->staffWithRole('cashier');
        $employee = $this->employeeFor($cashier, 'EMP-NEG-1');
        $this->compensation($employee, EmployeeCompensation::BASIS_SALARY, 100, 'EGP');

        $period = PayrollPeriod::query()->create([
            'name' => 'Negative guard',
            'starts_on' => '2026-09-01',
            'ends_on' => '2026-09-24',
            'status' => PayrollPeriod::STATUS_OPEN,
        ]);

        $this->actingAs($finance)->post(route('admin.workforce.payroll.periods.generate', $period))->assertRedirect();
        $entry = PayrollEntry::query()->firstOrFail();

        $this->post(route('admin.workforce.payroll.adjustments.store', $entry), [
            'type' => PayrollAdjustment::TYPE_DEDUCTION,
            'label' => 'Too much',
            'amount' => 101,
            'reason' => 'Should rollback',
        ])->assertSessionHasErrors('amount');

        $this->assertDatabaseCount('payroll_adjustments', 0);
        $this->assertSame('100.00', $entry->fresh()->net_pay);
    }

    public function test_employee_sees_only_own_finalized_payslips_and_never_draft_payroll(): void
    {
        Carbon::setTestNow('2026-09-25 12:00:00');
        app(AuthorizationService::class)->syncDefaults();

        $finance = $this->staffWithRole('finance_manager');
        $cashier = $this->staffWithRole('cashier');
        $other = $this->staffWithRole('cashier');

        $employee = $this->employeeFor($cashier, 'EMP-SELF-1');
        $otherEmployee = $this->employeeFor($other, 'EMP-SELF-2');

        $this->compensation($employee, EmployeeCompensation::BASIS_SALARY, 1000, 'EGP');
        $this->compensation($otherEmployee, EmployeeCompensation::BASIS_SALARY, 2000, 'EGP');

        $period = PayrollPeriod::query()->create([
            'name' => 'Self payslip',
            'starts_on' => '2026-09-01',
            'ends_on' => '2026-09-24',
            'status' => PayrollPeriod::STATUS_OPEN,
        ]);

        $this->actingAs($finance)->post(route('admin.workforce.payroll.periods.generate', $period))->assertRedirect();

        $ownEntry = PayrollEntry::where('employee_profile_id', $employee->id)->firstOrFail();
        $otherEntry = PayrollEntry::where('employee_profile_id', $otherEmployee->id)->firstOrFail();

        $this->actingAs($cashier)
            ->get(route('admin.workforce.payroll.my-payslips'))
            ->assertOk()
            ->assertDontSee('Self payslip');

        $this->get(route('admin.workforce.payroll.my-payslip', $ownEntry))->assertNotFound();
        $this->get(route('admin.workforce.payroll.my-payslip', $otherEntry))->assertForbidden();

        $run = $ownEntry->payrollRun()->firstOrFail();

        $this->actingAs($finance)
            ->patch(route('admin.workforce.payroll.runs.approve', $run))
            ->assertRedirect();

        $this->actingAs($cashier)
            ->get(route('admin.workforce.payroll.my-payslips'))
            ->assertOk()
            ->assertSee('Self payslip')
            ->assertSee('1,000.00');

        $this->get(route('admin.workforce.payroll.my-payslip', $ownEntry))
            ->assertOk()
            ->assertSee(__('Payslip'));

        $this->get(route('admin.workforce.payroll.my-payslip', $otherEntry))
            ->assertForbidden();

        $this->get(route('admin.workforce.payroll.index'))
            ->assertForbidden();
    }

    public function test_compensation_changes_preserve_history_and_retroactive_payroll_uses_the_effective_rate(): void
    {
        Carbon::setTestNow('2026-09-29 12:00:00');
        app(AuthorizationService::class)->syncDefaults();

        $finance = $this->staffWithRole('finance_manager');
        $cashier = $this->staffWithRole('cashier');
        $employee = $this->employeeFor($cashier, 'EMP-HISTORY-1');

        $this->actingAs($finance)->put(
            route('admin.workforce.payroll.compensation.update', $employee),
            [
                'pay_basis' => EmployeeCompensation::BASIS_SALARY,
                'base_rate' => 3000,
                'currency' => 'EGP',
                'effective_from' => '2026-01-01',
                'overtime_eligible' => 0,
            ]
        )->assertRedirect();

        $this->put(
            route('admin.workforce.payroll.compensation.update', $employee),
            [
                'pay_basis' => EmployeeCompensation::BASIS_SALARY,
                'base_rate' => 4000,
                'currency' => 'EGP',
                'effective_from' => '2026-09-01',
                'overtime_eligible' => 0,
            ]
        )->assertRedirect();

        $history = EmployeeCompensation::query()
            ->where('employee_profile_id', $employee->id)
            ->orderBy('effective_from')
            ->get();

        $this->assertCount(2, $history);
        $this->assertSame('3000.00', $history[0]->base_rate);
        $this->assertSame('2026-08-31', $history[0]->effective_to?->toDateString());
        $this->assertSame('4000.00', $history[1]->base_rate);
        $this->assertNull($history[1]->effective_to);

        $period = PayrollPeriod::query()->create([
            'name' => 'August retro payroll',
            'starts_on' => '2026-08-01',
            'ends_on' => '2026-08-31',
            'status' => PayrollPeriod::STATUS_OPEN,
        ]);

        $this->post(route('admin.workforce.payroll.periods.generate', $period))
            ->assertRedirect();

        $entry = PayrollEntry::query()->firstOrFail();

        $this->assertSame('3000.00', $entry->base_rate_snapshot);
        $this->assertSame('3000.00', $entry->base_pay);
        $this->assertSame($history[0]->id, data_get($entry->calculation_snapshot, 'compensation.id'));
    }

    public function test_payroll_generation_blocks_mid_period_compensation_changes_until_proration_policy_exists(): void
    {
        Carbon::setTestNow('2026-09-29 12:00:00');
        app(AuthorizationService::class)->syncDefaults();

        $finance = $this->staffWithRole('finance_manager');
        $cashier = $this->staffWithRole('cashier');
        $employee = $this->employeeFor($cashier, 'EMP-SPLIT-RATE-1');

        $this->actingAs($finance)->put(
            route('admin.workforce.payroll.compensation.update', $employee),
            [
                'pay_basis' => EmployeeCompensation::BASIS_HOURLY,
                'base_rate' => 100,
                'currency' => 'EGP',
                'effective_from' => '2026-01-01',
                'overtime_eligible' => 0,
            ]
        )->assertRedirect();

        $this->put(
            route('admin.workforce.payroll.compensation.update', $employee),
            [
                'pay_basis' => EmployeeCompensation::BASIS_HOURLY,
                'base_rate' => 125,
                'currency' => 'EGP',
                'effective_from' => '2026-09-15',
                'overtime_eligible' => 0,
            ]
        )->assertRedirect();

        $period = PayrollPeriod::query()->create([
            'name' => 'Split rate payroll',
            'starts_on' => '2026-09-01',
            'ends_on' => '2026-09-28',
            'status' => PayrollPeriod::STATUS_OPEN,
        ]);

        $this->post(route('admin.workforce.payroll.periods.generate', $period))
            ->assertSessionHasErrors('payroll');

        $this->assertDatabaseCount('payroll_runs', 0);
        $this->assertDatabaseCount('payroll_entries', 0);
    }

    public function test_finalized_payroll_history_is_immutable_at_the_model_boundary(): void
    {
        Carbon::setTestNow('2026-09-29 12:00:00');
        app(AuthorizationService::class)->syncDefaults();

        $finance = $this->staffWithRole('finance_manager');
        $cashier = $this->staffWithRole('cashier');
        $employee = $this->employeeFor($cashier, 'EMP-IMMUTABLE-1');
        $this->compensation($employee, EmployeeCompensation::BASIS_SALARY, 1000, 'EGP');

        $period = PayrollPeriod::query()->create([
            'name' => 'Immutable payroll',
            'starts_on' => '2026-09-01',
            'ends_on' => '2026-09-28',
            'status' => PayrollPeriod::STATUS_OPEN,
        ]);

        $service = app(PayrollService::class);
        $run = $service->generateRun($period, $finance);
        $entry = $run->entries()->firstOrFail();
        $adjustment = $service->addAdjustment($entry, [
            'type' => PayrollAdjustment::TYPE_ALLOWANCE,
            'label' => 'Approved allowance',
            'amount' => '25.00',
            'reason' => 'Approved before finalization',
        ], $finance);

        $service->approveRun($run, $finance);

        $this->assertLogicException(
            fn () => $entry->fresh()->update(['net_pay' => '1.00'])
        );
        $this->assertLogicException(
            fn () => $adjustment->fresh()->delete()
        );
        $this->assertLogicException(
            fn () => $run->fresh()->update(['status' => PayrollRun::STATUS_DRAFT])
        );
        $this->assertLogicException(
            fn () => $period->fresh()->update(['name' => 'Tampered period'])
        );
        $this->assertLogicException(
            fn () => $run->fresh()->delete()
        );

        $paidRun = $service->markPaid($run->fresh(), $finance);
        $this->assertSame(PayrollRun::STATUS_PAID, $paidRun->status);

        $this->assertLogicException(
            fn () => $paidRun->fresh()->update(['notes' => 'Tampered paid run'])
        );
        $this->assertLogicException(
            fn () => $paidRun->fresh()->delete()
        );
    }

    public function test_payroll_money_boundaries_reject_overprecision_and_keep_exact_cent_totals(): void
    {
        Carbon::setTestNow('2026-09-29 12:00:00');
        app(AuthorizationService::class)->syncDefaults();

        $finance = $this->staffWithRole('finance_manager');
        $cashier = $this->staffWithRole('cashier');
        $employee = $this->employeeFor($cashier, 'EMP-MONEY-1');

        $this->actingAs($finance)->put(
            route('admin.workforce.payroll.compensation.update', $employee),
            [
                'pay_basis' => EmployeeCompensation::BASIS_SALARY,
                'base_rate' => '100.999',
                'currency' => 'EGP',
                'effective_from' => '2026-01-01',
                'overtime_eligible' => 0,
            ]
        )->assertSessionHasErrors('base_rate');

        $this->assertDatabaseCount('employee_compensations', 0);

        try {
            app(CompensationService::class)->save($employee, [
                'pay_basis' => EmployeeCompensation::BASIS_SALARY,
                'base_rate' => '1e3',
                'currency' => 'EGP',
                'effective_from' => '2026-01-01',
                'overtime_eligible' => false,
            ], $finance);
            $this->fail('Scientific notation must not bypass the payroll base-rate storage contract.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('base_rate', $exception->errors());
        }

        app(CompensationService::class)->save($employee, [
            'pay_basis' => EmployeeCompensation::BASIS_SALARY,
            'base_rate' => '100.00',
            'currency' => 'EGP',
            'effective_from' => '2026-01-01',
            'overtime_eligible' => false,
        ], $finance);

        $period = PayrollPeriod::query()->create([
            'name' => 'Money boundary payroll',
            'starts_on' => '2026-09-01',
            'ends_on' => '2026-09-28',
            'status' => PayrollPeriod::STATUS_OPEN,
        ]);

        $run = app(PayrollService::class)->generateRun($period, $finance);
        $entry = $run->entries()->firstOrFail();

        $this->actingAs($finance)->post(
            route('admin.workforce.payroll.adjustments.store', $entry),
            [
                'type' => PayrollAdjustment::TYPE_ALLOWANCE,
                'label' => 'Over precision',
                'amount' => '10.999',
                'reason' => 'Must fail',
            ]
        )->assertSessionHasErrors('amount');

        try {
            app(PayrollService::class)->addAdjustment($entry, [
                'type' => PayrollAdjustment::TYPE_ALLOWANCE,
                'label' => 'Scientific notation',
                'amount' => '1e3',
                'reason' => 'Must fail',
            ], $finance);
            $this->fail('Scientific notation must not bypass the payroll adjustment storage contract.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('amount', $exception->errors());
        }

        $service = app(PayrollService::class);
        foreach (['0.10', '0.20'] as $amount) {
            $service->addAdjustment($entry, [
                'type' => PayrollAdjustment::TYPE_ALLOWANCE,
                'label' => 'Exact cents',
                'amount' => $amount,
                'reason' => 'Exact cent arithmetic',
            ], $finance);
        }

        $entry->refresh();

        $this->assertDatabaseCount('payroll_adjustments', 2);
        $this->assertSame('0.30', $entry->allowances_total);
        $this->assertSame('100.30', $entry->gross_pay);
        $this->assertSame('100.30', $entry->net_pay);
    }

    public function test_payroll_summary_keeps_exact_cent_totals_separated_by_currency(): void
    {
        $firstUser = User::factory()->create();
        $secondUser = User::factory()->create();
        $thirdUser = User::factory()->create();

        $firstEmployee = $this->employeeFor($firstUser, 'EMP-SUM-1');
        $secondEmployee = $this->employeeFor($secondUser, 'EMP-SUM-2');
        $thirdEmployee = $this->employeeFor($thirdUser, 'EMP-SUM-3');

        $period = PayrollPeriod::query()->create([
            'name' => 'Exact summary',
            'starts_on' => '2026-09-01',
            'ends_on' => '2026-09-28',
            'status' => PayrollPeriod::STATUS_OPEN,
        ]);

        $run = PayrollRun::query()->create([
            'payroll_period_id' => $period->id,
            'status' => PayrollRun::STATUS_DRAFT,
        ]);

        foreach ([
            [$firstEmployee, 'EGP', '0.10', '0.10', '0.20', '0.30', '0.05', '0.70', '0.65'],
            [$secondEmployee, 'EGP', '0.20', '0.20', '0.10', '0.10', '0.05', '0.60', '0.55'],
            [$thirdEmployee, 'USD', '0.40', '0.00', '0.00', '0.00', '0.00', '0.40', '0.40'],
        ] as [$employee, $currency, $base, $overtime, $allowance, $bonus, $deduction, $gross, $net]) {
            PayrollEntry::query()->create([
                'payroll_run_id' => $run->id,
                'employee_profile_id' => $employee->id,
                'employee_code_snapshot' => $employee->employee_code,
                'employee_name_snapshot' => $employee->employee_code,
                'pay_basis_snapshot' => EmployeeCompensation::BASIS_SALARY,
                'base_rate_snapshot' => $base,
                'currency_snapshot' => $currency,
                'base_pay' => $base,
                'overtime_pay' => $overtime,
                'allowances_total' => $allowance,
                'bonuses_total' => $bonus,
                'deductions_total' => $deduction,
                'gross_pay' => $gross,
                'net_pay' => $net,
            ]);
        }

        $totals = app(PayrollService::class)
            ->totalsByCurrency($run)
            ->keyBy('currency');

        $this->assertSame(2, $totals['EGP']['employees']);
        $this->assertSame('0.30', $totals['EGP']['base']);
        $this->assertSame('0.30', $totals['EGP']['overtime']);
        $this->assertSame('0.30', $totals['EGP']['allowances']);
        $this->assertSame('0.40', $totals['EGP']['bonuses']);
        $this->assertSame('1.00', $totals['EGP']['credits']);
        $this->assertSame('0.10', $totals['EGP']['deductions']);
        $this->assertSame('1.30', $totals['EGP']['gross']);
        $this->assertSame('1.20', $totals['EGP']['net']);

        $this->assertSame(1, $totals['USD']['employees']);
        $this->assertSame('0.40', $totals['USD']['base']);
        $this->assertSame('0.40', $totals['USD']['gross']);
        $this->assertSame('0.40', $totals['USD']['net']);
    }

    public function test_compensation_service_enforces_domain_boundaries_without_http_validation(): void
    {
        app(AuthorizationService::class)->syncDefaults();

        $finance = $this->staffWithRole('finance_manager');
        $cashier = $this->staffWithRole('cashier');
        $employee = $this->employeeFor($cashier, 'EMP-COMP-BOUNDARY-1');
        $service = app(CompensationService::class);

        $valid = [
            'pay_basis' => EmployeeCompensation::BASIS_SALARY,
            'base_rate' => '1000.00',
            'currency' => 'EGP',
            'effective_from' => '2026-01-01',
            'overtime_eligible' => true,
            'overtime_rate_multiplier' => '1.500',
        ];

        foreach ([
            ['pay_basis', ['pay_basis' => 'commission']],
            ['currency', ['currency' => 'EGPX']],
            ['effective_from', ['effective_from' => '']],
            ['effective_from', ['effective_from' => 'not-a-date']],
            ['effective_to', ['effective_to' => 'not-a-date']],
            ['overtime_rate_multiplier', ['overtime_rate_multiplier' => '10.0001']],
            ['overtime_rate_multiplier', ['overtime_rate_multiplier' => '11']],
        ] as [$field, $override]) {
            $this->assertValidationError(
                fn () => $service->save($employee, array_replace($valid, $override), $finance),
                $field
            );
        }

        $this->assertDatabaseCount('employee_compensations', 0);
    }

    public function test_payroll_local_period_and_recorded_leave_policy_stay_consistent_through_payment(): void
    {
        config(['workforce.timezone' => 'Africa/Cairo']);
        Carbon::setTestNow(Carbon::parse('2026-10-21 21:01:00', 'UTC'));
        app(AuthorizationService::class)->syncDefaults();

        $finance = $this->staffWithRole('finance_manager');
        $manager = $this->staffWithRole('operations_manager');
        $worker = $this->staffWithRole('cashier');
        $other = $this->staffWithRole('cashier');
        $employee = $this->employeeFor($worker, 'EMP-LOCAL-PAY');
        $managerProfile = $this->employeeFor($manager, 'EMP-LOCAL-MANAGER');
        $employee->update(['manager_employee_profile_id' => $managerProfile->id]);
        $otherEmployee = $this->employeeFor($other, 'EMP-LOCAL-OTHER');
        $this->compensation($employee, EmployeeCompensation::BASIS_HOURLY, 60, 'EGP');
        $this->compensation($otherEmployee, EmployeeCompensation::BASIS_SALARY, 100, 'USD');

        $type = EmployeeLeaveType::query()->create([
            'code' => 'LOCAL-PAID', 'name' => 'Original paid leave',
            'is_paid' => true, 'is_active' => true, 'default_annual_entitlement_days' => 20,
            'duration_mode' => 'fixed', 'fixed_duration_days' => 2,
            'counting_mode' => 'workdays', 'working_weekdays' => [1, 2, 3, 4, 5],
            'holiday_dates' => ['2026-10-19'],
        ]);
        $leaveService = app(\App\Services\Workforce\LeaveRequestService::class);
        $leave = $leaveService->request($worker, $type, '2026-10-16', null);
        $this->assertSame('2026-10-20', $leave->ends_on->toDateString());
        $this->assertSame('2.00', $leave->requested_days);
        $leaveService->approve($leave, $manager);
        $type->update(['code' => 'EDITED-UNPAID', 'is_paid' => false, 'counting_mode' => 'calendar']);

        $first = EmployeeAttendanceSession::query()->create([
            'employee_profile_id' => $employee->id, 'source' => 'admin',
            'clock_in_at' => '2026-10-16 21:30:00', 'clock_out_at' => '2026-10-16 22:30:00',
        ]);
        EmployeeAttendanceBreak::query()->create([
            'employee_attendance_session_id' => $first->id,
            'starts_at' => '2026-10-16 21:45:00', 'ends_at' => '2026-10-16 21:55:00',
        ]);
        $last = EmployeeAttendanceSession::query()->create([
            'employee_profile_id' => $employee->id, 'source' => 'admin',
            'clock_in_at' => '2026-10-21 20:30:00', 'clock_out_at' => '2026-10-21 21:30:00',
        ]);

        $service = app(PayrollService::class);
        $period = $service->createPeriod([
            'name' => 'Local period', 'starts_on' => '2026-10-17', 'ends_on' => '2026-10-21',
        ], $finance);
        Carbon::setTestNow(Carbon::parse('2026-10-21 20:59:00', 'UTC'));
        $this->assertValidationError(fn () => $service->generateRun($period, $finance), 'payroll');
        $this->assertDatabaseCount('payroll_runs', 0);
        Carbon::setTestNow(Carbon::parse('2026-10-21 21:31:00', 'UTC'));

        $run = $service->generateRun($period, $finance);
        $entry = $run->entries()->where('employee_profile_id', $employee->id)->firstOrFail();
        $otherEntry = $run->entries()->where('employee_profile_id', $otherEmployee->id)->firstOrFail();
        $this->assertSame(80, $entry->net_work_minutes);
        $this->assertSame('80.00', $entry->base_pay);
        $this->assertSame('1.00', $entry->paid_leave_days);
        $this->assertSame('0.00', $entry->unpaid_leave_days);
        $this->assertSame([$first->id, $last->id], $entry->calculation_snapshot['attendance_session_ids']);
        $this->assertSame('LOCAL-PAID', data_get($entry->calculation_snapshot, 'leave_requests.0.type_code'));
        $this->assertSame('request_snapshot', data_get($entry->calculation_snapshot, 'leave_requests.0.paid_source'));
        $this->assertSame('request_snapshot', data_get($entry->calculation_snapshot, 'leave_requests.0.day_count_source'));
        $this->assertSame('2026-10-16 21:00:00', data_get($entry->calculation_snapshot, 'period.attendance_start_utc'));
        $this->assertSame('2026-10-21 21:00:00', data_get($entry->calculation_snapshot, 'period.attendance_end_exclusive_utc'));
        $this->assertFalse(data_get($entry->calculation_snapshot, 'policy.paid_leave_auto_pay'));

        $this->actingAs($worker)->get(route('admin.workforce.payroll.my-payslip', $entry))->assertNotFound();
        $this->get(route('admin.workforce.payroll.my-payslip', $otherEntry))->assertForbidden();
        $this->actingAs($manager)->get(route('admin.workforce.payroll.runs.show', $run))->assertForbidden();

        $service->addAdjustment($entry, [
            'type' => PayrollAdjustment::TYPE_ALLOWANCE, 'label' => 'Reviewed adjustment',
            'amount' => '0.25', 'reason' => 'Synthetic reconciliation',
        ], $finance);
        $totals = $service->totalsByCurrency($run)->keyBy('currency');
        $this->assertSame('80.25', $totals['EGP']['net']);
        $this->assertSame('100.00', $totals['USD']['net']);
        $this->actingAs($finance)->get(route('admin.workforce.payroll.runs.show', $run))->assertOk();
        $service->approveRun($run, $finance);
        $this->actingAs($worker)->get(route('admin.workforce.payroll.my-payslip', $entry))->assertOk();
        $this->get(route('admin.workforce.payroll.my-payslip', $otherEntry))->assertForbidden();
        $this->assertSame(PayrollRun::STATUS_PAID, $service->markPaid($run->fresh(), $finance)->status);
        $this->assertSame('80.25', $entry->fresh()->net_pay);
    }

    public function test_corrected_attendance_outside_raw_period_and_draft_drift(): void
    {
        config(['workforce.timezone' => 'UTC']);
        Carbon::setTestNow(Carbon::parse('2026-10-25 12:00:00', 'UTC'));
        app(AuthorizationService::class)->syncDefaults();
        $finance = $this->staffWithRole('finance_manager');
        $worker = $this->staffWithRole('cashier');
        $employee = $this->employeeFor($worker, 'EMP-CORRECTED');
        $this->compensation($employee, EmployeeCompensation::BASIS_HOURLY, 60, 'EGP');
        $session = EmployeeAttendanceSession::query()->create([
            'employee_profile_id' => $employee->id, 'source' => 'admin',
            'clock_in_at' => '2026-10-01 09:00:00', 'clock_out_at' => '2026-10-01 10:00:00',
        ]);
        $correction = $session->corrections()->create([
            'employee_profile_id' => $employee->id,
            'previous_clock_in_at' => '2026-10-01 09:00:00',
            'previous_clock_out_at' => '2026-10-01 10:00:00',
            'requested_clock_in_at' => '2026-10-20 09:00:00',
            'requested_clock_out_at' => '2026-10-20 10:00:00',
            'reason' => 'Synthetic date correction', 'status' => 'pending',
        ]);
        $service = app(PayrollService::class);
        $period = $service->createPeriod([
            'name' => 'Corrected period', 'starts_on' => '2026-10-20', 'ends_on' => '2026-10-21',
        ], $finance);
        $this->assertValidationError(fn () => $service->generateRun($period, $finance), 'payroll');
        $correction->update(['status' => 'approved']);
        $run = $service->generateRun($period, $finance);
        $entry = $run->entries()->firstOrFail();
        $this->assertSame(60, $entry->net_work_minutes);
        $this->assertSame('60.00', $entry->base_pay);
        EmployeeAttendanceBreak::query()->create([
            'employee_attendance_session_id' => $session->id,
            'starts_at' => '2026-10-20 09:15:00', 'ends_at' => '2026-10-20 09:30:00',
        ]);
        $this->assertValidationError(fn () => $service->approveRun($run, $finance), 'payroll');
        $this->assertSame(PayrollRun::STATUS_DRAFT, $run->fresh()->status);
        $this->assertSame('60.00', $entry->fresh()->base_pay);
        $service->addAdjustment($entry, ['type' => PayrollAdjustment::TYPE_ALLOWANCE, 'label' => 'Review', 'amount' => '5.00', 'reason' => 'Synthetic'], $finance);
        $this->actingAs($worker)->patch(route('admin.workforce.payroll.runs.refresh', $run))->assertForbidden();
        $this->actingAs($finance)->patch(route('admin.workforce.payroll.runs.refresh', $run))->assertRedirect();
        $this->assertSame('45.00', $entry->fresh()->base_pay);
        $this->assertSame('50.00', $entry->fresh()->net_pay);
        $this->assertSame(1, $entry->adjustments()->count());
        $service->approveRun($run, $finance);
        $this->assertValidationError(fn () => $service->refreshDraft($run, $finance), 'payroll');
    }

    public function test_late_attendance_correction_records_finance_review_without_mutating_paid_payroll(): void
    {
        config(['workforce.timezone' => 'UTC']);
        Carbon::setTestNow(Carbon::parse('2026-10-25 12:00:00', 'UTC'));
        app(AuthorizationService::class)->syncDefaults();
        $finance = $this->staffWithRole('finance_manager');
        $manager = $this->staffWithRole('operations_manager');
        $worker = $this->staffWithRole('cashier');
        $employee = $this->employeeFor($worker, 'EMP-LATE-PAY');
        $managerProfile = $this->employeeFor($manager, 'EMP-LATE-MGR');
        $employee->update(['manager_employee_profile_id' => $managerProfile->id]);
        $this->compensation($employee, EmployeeCompensation::BASIS_HOURLY, 60, 'EGP');
        $session = EmployeeAttendanceSession::query()->create([
            'employee_profile_id' => $employee->id, 'source' => 'admin',
            'clock_in_at' => '2026-10-20 09:00:00', 'clock_out_at' => '2026-10-20 10:00:00',
        ]);
        $payroll = app(PayrollService::class);
        $period = $payroll->createPeriod(['name' => 'Late correction', 'starts_on' => '2026-10-20', 'ends_on' => '2026-10-21'], $finance);
        $run = $payroll->generateRun($period, $finance);
        $entry = $run->entries()->firstOrFail();
        $payroll->approveRun($run, $finance);
        $payroll->markPaid($run->fresh(), $finance);
        $corrections = app(\App\Services\Workforce\AttendanceCorrectionService::class);
        $this->assertValidationError(fn () => $corrections->request($worker, $session, '2026-10-20 11:00:00', null, 'Invalid fallback'), 'requested_clock_out_at');
        $correction = $corrections->request($worker, $session, '2026-10-20 08:30:00', '2026-10-20 10:00:00', 'Late correction');
        $corrections->approve($correction, $manager);
        $this->assertSame('60.00', $entry->fresh()->net_pay);
        $this->assertSame(PayrollRun::STATUS_PAID, $run->fresh()->status);
        $event = \App\Models\AdminActivityLog::query()->where('action', 'payroll_attendance_review_required')->sole();
        $this->assertSame($run->id, (int) $event->subject_id);
        $this->assertSame($correction->id, (int) $event->meta['correction_id']);
        $this->actingAs($finance)->get(route('admin.workforce.payroll.runs.show', $run))->assertOk()
            ->assertSee('Attendance changed after payroll approval. Financial review is required.');
        $this->actingAs($manager)->get(route('admin.workforce.payroll.runs.show', $run))->assertForbidden();
        $this->actingAs($worker)->get(route('admin.workforce.payroll.my-payslip', $entry))->assertOk()
            ->assertDontSee('Attendance changed after payroll approval. Financial review is required.');
    }

    public function test_late_leave_and_compensation_require_finance_review_without_rewriting_paid_snapshot(): void
    {
        config(['workforce.timezone' => 'UTC']);
        Carbon::setTestNow(Carbon::parse('2026-10-25 12:00:00', 'UTC'));
        app(AuthorizationService::class)->syncDefaults();
        $finance = $this->staffWithRole('finance_manager');
        $manager = $this->staffWithRole('operations_manager');
        $worker = $this->staffWithRole('cashier');
        $employee = $this->employeeFor($worker, 'EMP-LATE-INPUT');
        $employee->update(['manager_employee_profile_id' => $this->employeeFor($manager, 'EMP-LATE-SUP')->id]);
        $this->compensation($employee, EmployeeCompensation::BASIS_SALARY, 100, 'EGP');
        $payroll = app(PayrollService::class);
        $period = $payroll->createPeriod(['name'=>'Late inputs','starts_on'=>'2026-10-20','ends_on'=>'2026-10-21'], $finance);
        $run = $payroll->generateRun($period, $finance);
        $entry = $run->entries()->firstOrFail();
        $payroll->approveRun($run, $finance);
        $payroll->markPaid($run->fresh(), $finance);
        $type = EmployeeLeaveType::query()->create(['code'=>'LATE-INPUT','name'=>'Late leave','is_paid'=>true,'is_active'=>true,'default_annual_entitlement_days'=>20]);
        $leave = app(\App\Services\Workforce\LeaveRequestService::class);
        $request = $leave->request($worker, $type, '2026-10-20', '2026-10-20');
        $leave->approve($request, $manager);
        $comp = app(CompensationService::class);
        $comp->save($employee, ['pay_basis'=>'salary','base_rate'=>'120.00','currency'=>'EGP','effective_from'=>'2026-01-01'], $finance);
        $comp->save($employee, ['pay_basis'=>'salary','base_rate'=>'120.00','currency'=>'EGP','effective_from'=>'2026-01-01','notes'=>'Metadata only'], $finance);
        $this->assertSame('100.00', $entry->fresh()->net_pay);
        $this->assertSame('0.00', $entry->fresh()->paid_leave_days);
        $this->assertSame(PayrollRun::STATUS_PAID, $run->fresh()->status);
        $this->assertSame(2, \App\Models\AdminActivityLog::query()->where('subject_type', $run->getMorphClass())->where('subject_id',$run->id)->whereIn('action',['payroll_leave_review_required','payroll_compensation_review_required'])->count());
        $this->actingAs($finance)->get(route('admin.workforce.payroll.runs.show',$run))->assertOk()->assertSee('Leave changed after payroll approval.')->assertSee('Compensation changed after payroll approval.');
        $this->actingAs($worker)->get(route('admin.workforce.payroll.my-payslip',$entry))->assertOk()->assertDontSee('Finalized payroll: financial review required');
    }

    private function assertValidationError(callable $callback, string $field): void
    {
        try {
            $callback();
            $this->fail('Expected payroll domain validation to reject invalid input.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors());
        }
    }

    private function assertLogicException(callable $callback): void
    {
        try {
            $callback();
            $this->fail('Expected payroll history mutation to be blocked.');
        } catch (\LogicException) {
            $this->assertTrue(true);
        }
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
            'hire_date' => '2026-01-01',
        ]);
    }

    private function compensation(
        EmployeeProfile $employee,
        string $basis,
        float $rate,
        string $currency,
        bool $overtimeEligible = false,
    ): EmployeeCompensation {
        return EmployeeCompensation::query()->create([
            'employee_profile_id' => $employee->id,
            'pay_basis' => $basis,
            'base_rate' => $rate,
            'currency' => $currency,
            'effective_from' => '2026-01-01',
            'overtime_eligible' => $overtimeEligible,
            'overtime_rate_multiplier' => $overtimeEligible ? 1.5 : null,
        ]);
    }
}
