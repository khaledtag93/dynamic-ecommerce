<?php

namespace App\Services\Workforce;

use App\Models\EmployeeAttendanceBreak;
use App\Models\EmployeeAttendanceSession;
use App\Models\EmployeeCompensation;
use App\Models\EmployeeLeaveRequest;
use App\Models\EmployeeProfile;
use App\Models\PayrollAdjustment;
use App\Models\PayrollEntry;
use App\Models\PayrollPeriod;
use App\Models\PayrollRun;
use App\Models\User;
use App\Services\Commerce\AdminActivityLogService;
use App\Support\WorkforceClock;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PayrollService
{
    public function __construct(protected AdminActivityLogService $activityLogService)
    {
    }

    public function createPeriod(array $data, User $actor): PayrollPeriod
    {
        return DB::transaction(function () use ($data, $actor) {
            $start = Carbon::parse($data['starts_on'])->startOfDay();
            $end = Carbon::parse($data['ends_on'])->startOfDay();

            if ($end->lt($start)) {
                throw ValidationException::withMessages([
                    'ends_on' => __('Payroll period end date must be on or after the start date.'),
                ]);
            }

            $overlap = PayrollPeriod::query()
                ->where('starts_on', '<=', $end->toDateString())
                ->where('ends_on', '>=', $start->toDateString())
                ->lockForUpdate()
                ->exists();

            if ($overlap) {
                throw ValidationException::withMessages([
                    'starts_on' => __('This payroll period overlaps an existing payroll period.'),
                ]);
            }

            $period = PayrollPeriod::query()->create([
                'name' => trim((string) $data['name']),
                'starts_on' => $start->toDateString(),
                'ends_on' => $end->toDateString(),
                'pay_date' => $data['pay_date'] ?? null,
                'status' => PayrollPeriod::STATUS_OPEN,
                'notes' => $this->nullableTrim($data['notes'] ?? null),
            ]);

            $this->activityLogService->log(
                'workforce',
                'payroll_period_created',
                __('Payroll period created.'),
                $actor->id,
                $period,
                [
                    'starts_on' => $period->starts_on->toDateString(),
                    'ends_on' => $period->ends_on->toDateString(),
                ]
            );

            return $period;
        });
    }

    public function generateRun(PayrollPeriod $period, User $actor): PayrollRun
    {
        return DB::transaction(function () use ($period, $actor) {
            $this->lockWorkforceInputs();
            $lockedPeriod = PayrollPeriod::query()->whereKey($period->id)->lockForUpdate()->firstOrFail();

            if (! $lockedPeriod->isOpen()) {
                throw ValidationException::withMessages([
                    'payroll' => __('Only open payroll periods can generate a payroll run.'),
                ]);
            }

            [, $endExclusive] = $this->attendanceBounds($lockedPeriod);
            if (now()->lt($endExclusive)) {
                throw ValidationException::withMessages([
                    'payroll' => __('Wait until the payroll period has ended before generating its payroll snapshot.'),
                ]);
            }

            if ($lockedPeriod->payrollRun()->exists()) {
                throw ValidationException::withMessages([
                    'payroll' => __('This payroll period already has a payroll run.'),
                ]);
            }

            $resolvedCompensations = $this->resolveCompensations($lockedPeriod);

            $employeeIds = $resolvedCompensations->pluck('employee_profile_id')->unique()->values()->all();
            $this->guardStableInputs($lockedPeriod, $employeeIds);

            $run = PayrollRun::query()->create([
                'payroll_period_id' => $lockedPeriod->id,
                'status' => PayrollRun::STATUS_DRAFT,
                'created_by_user_id' => $actor->id,
                'notes' => null,
            ]);

            foreach ($resolvedCompensations as $compensation) {
                $this->createEntrySnapshot($run, $lockedPeriod, $compensation)->save();
            }

            $this->activityLogService->log(
                'workforce',
                'payroll_run_generated',
                __('Payroll run generated.'),
                $actor->id,
                $run,
                [
                    'payroll_period_id' => $lockedPeriod->id,
                    'entry_count' => $run->entries()->count(),
                ]
            );

            return $run->fresh();
        });
    }

    public function addAdjustment(PayrollEntry $entry, array $data, User $actor): PayrollAdjustment
    {
        return DB::transaction(function () use ($entry, $data, $actor) {
            $run = PayrollRun::query()->whereKey($entry->payroll_run_id)->lockForUpdate()->firstOrFail();

            if (! $run->isDraft()) {
                throw ValidationException::withMessages([
                    'payroll' => __('Payroll adjustments can only be changed while the run is Draft.'),
                ]);
            }

            $lockedEntry = PayrollEntry::query()->whereKey($entry->id)->lockForUpdate()->firstOrFail();

            $type = (string) $data['type'];
            if ($type === PayrollAdjustment::TYPE_OVERTIME
                && ! (bool) data_get($lockedEntry->calculation_snapshot, 'compensation.overtime_eligible', false)) {
                throw ValidationException::withMessages([
                    'type' => __('This employee is not marked as overtime eligible in the payroll snapshot.'),
                ]);
            }

            $amountText = trim((string) $data['amount']);
            if (! preg_match('/^\d{1,12}(?:\.\d{1,2})?$/', $amountText)) {
                throw ValidationException::withMessages([
                    'amount' => __('Enter a payroll amount with up to two decimal places within the supported amount limit.'),
                ]);
            }

            $amountCents = $this->moneyToCents($amountText);
            if ($amountCents < 1) {
                throw ValidationException::withMessages([
                    'amount' => __('Payroll adjustment amount must be greater than zero.'),
                ]);
            }

            $amount = $this->centsToMoney($amountCents);

            $adjustment = PayrollAdjustment::query()->create([
                'payroll_entry_id' => $lockedEntry->id,
                'type' => $type,
                'label' => trim((string) $data['label']),
                'amount' => $amount,
                'quantity' => $data['quantity'] ?? null,
                'rate' => $data['rate'] ?? null,
                'reason' => trim((string) $data['reason']),
                'created_by_user_id' => $actor->id,
            ]);

            $this->recalculateEntry($lockedEntry);

            $this->activityLogService->log(
                'workforce',
                'payroll_adjustment_added',
                __('Payroll adjustment added.'),
                $actor->id,
                $adjustment,
                [
                    'payroll_entry_id' => $lockedEntry->id,
                    'type' => $type,
                    'amount' => $amount,
                ]
            );

            return $adjustment->fresh();
        });
    }

    public function removeAdjustment(PayrollAdjustment $adjustment, User $actor): void
    {
        DB::transaction(function () use ($adjustment, $actor) {
            $entrySnapshot = PayrollEntry::query()->whereKey($adjustment->payroll_entry_id)->firstOrFail();
            $run = PayrollRun::query()->whereKey($entrySnapshot->payroll_run_id)->lockForUpdate()->firstOrFail();

            if (! $run->isDraft()) {
                throw ValidationException::withMessages([
                    'payroll' => __('Payroll adjustments can only be changed while the run is Draft.'),
                ]);
            }

            $entry = PayrollEntry::query()->whereKey($entrySnapshot->id)->lockForUpdate()->firstOrFail();
            $lockedAdjustment = PayrollAdjustment::query()->whereKey($adjustment->id)->lockForUpdate()->firstOrFail();
            $meta = [
                'payroll_entry_id' => $entry->id,
                'type' => $lockedAdjustment->type,
                'amount' => (float) $lockedAdjustment->amount,
            ];

            $lockedAdjustment->delete();
            $this->recalculateEntry($entry);

            $this->activityLogService->log(
                'workforce',
                'payroll_adjustment_removed',
                __('Payroll adjustment removed.'),
                $actor->id,
                null,
                $meta
            );
        });
    }

    /** Lock the employee roster in deterministic order before reading payroll inputs.
     * Attendance, leave, shift and compensation writers use the same employee row.
     * The organization-wide lock also covers employees newly eligible for this run.
     */
    private function lockWorkforceInputs(): void
    {
        EmployeeProfile::query()->orderBy('id')->lockForUpdate()->pluck('id');
    }

    private function resolveCompensations(PayrollPeriod $period): Collection
    {
        $compensations = EmployeeCompensation::query()
            ->with('employee.user')
            ->where('effective_from', '<=', $period->ends_on)
            ->where(function ($query) use ($period) {
                $query->whereNull('effective_to')
                    ->orWhere('effective_to', '>=', $period->starts_on);
            })
            ->whereHas('employee', function ($query) use ($period) {
                $query->where(function ($hire) use ($period) {
                    $hire->whereNull('hire_date')
                        ->orWhere('hire_date', '<=', $period->ends_on);
                })->where(function ($termination) use ($period) {
                    $termination->whereNull('termination_date')
                        ->orWhere('termination_date', '>=', $period->starts_on);
                });
            })
            ->orderBy('employee_profile_id')
            ->lockForUpdate()
            ->get();

        if ($compensations->isEmpty()) {
            throw ValidationException::withMessages([
                'payroll' => __('No employees with effective compensation were found for this payroll period.'),
            ]);
        }

        $resolvedCompensations = collect();

        foreach ($compensations->groupBy('employee_profile_id') as $employeeCompensations) {
            $employee = $employeeCompensations->first()->employee;
            $employmentStart = $period->starts_on->copy();
            $employmentEnd = $period->ends_on->copy();

            if ($employee->hire_date && $employee->hire_date->gt($employmentStart)) {
                $employmentStart = $employee->hire_date->copy();
            }

            if ($employee->termination_date && $employee->termination_date->lt($employmentEnd)) {
                $employmentEnd = $employee->termination_date->copy();
            }

            $coveringCompensations = $employeeCompensations->filter(
                fn (EmployeeCompensation $item) => $item->effective_from->lte($employmentStart)
                    && (! $item->effective_to || $item->effective_to->gte($employmentEnd))
            );

            if ($coveringCompensations->count() !== 1) {
                throw ValidationException::withMessages([
                    'payroll' => __('Each employee must have one compensation record covering their full employment span inside the payroll period. Split compensation periods require an explicit payroll proration policy before generation.'),
                ]);
            }

            $resolvedCompensations->push($coveringCompensations->first());
        }


        return $resolvedCompensations;
    }

    public function refreshDraft(PayrollRun $run, User $actor): PayrollRun
    {
        return DB::transaction(function () use ($run, $actor) {
            $this->lockWorkforceInputs();
            $lockedRun = PayrollRun::query()->whereKey($run->id)->lockForUpdate()->firstOrFail();
            if (! $lockedRun->isDraft()) {
                throw ValidationException::withMessages(['payroll' => __('Only Draft payroll runs can be refreshed.')]);
            }
            $period = PayrollPeriod::query()->whereKey($lockedRun->payroll_period_id)->lockForUpdate()->firstOrFail();
            $compensations = $this->resolveCompensations($period)->keyBy('employee_profile_id');
            $this->guardStableInputs($period, $compensations->keys()->all());
            $entries = $lockedRun->entries()->lockForUpdate()->get()->keyBy('employee_profile_id');
            $previousEmployeeIds = $entries->keys();
            foreach ($entries as $id => $entry) {
                if (! $compensations->has($id)) {
                    if ($entry->adjustments()->exists()) {
                        throw ValidationException::withMessages(['payroll' => __('Remove or review adjustments for ineligible employees before refreshing payroll.')]);
                    }
                    $entry->delete();
                }
            }
            foreach ($compensations as $id => $compensation) {
                $current = $this->createEntrySnapshot($lockedRun, $period, $compensation);
                $entry = $entries->get($id);
                if (! $entry) {
                    $current->save();
                    continue;
                }
                if ($entry->adjustments()->exists() && ($entry->currency_snapshot !== $current->currency_snapshot
                    || ($entry->adjustments()->where('type', PayrollAdjustment::TYPE_OVERTIME)->exists()
                        && ! data_get($current->calculation_snapshot, 'compensation.overtime_eligible')))) {
                    throw ValidationException::withMessages(['payroll' => __('Review incompatible adjustments before refreshing payroll.')]);
                }
                $entry->fill(collect($current->getAttributes())->except('calculation_snapshot')->all());
                $entry->calculation_snapshot = $current->calculation_snapshot;
                $entry->save();
                $this->recalculateEntry($entry);
            }
            $this->activityLogService->log('workforce', 'payroll_draft_refreshed', __('Payroll draft refreshed.'), $actor->id, $lockedRun, [
                'payroll_period_id' => $period->id,
                'added_employee_ids' => $compensations->keys()->diff($previousEmployeeIds)->values()->all(),
                'removed_employee_ids' => $previousEmployeeIds->diff($compensations->keys())->values()->all(),
                'retained_employee_ids' => $previousEmployeeIds->intersect($compensations->keys())->values()->all(),
            ]);
            return $lockedRun->fresh();
        });
    }

    public function approveRun(PayrollRun $run, User $actor): PayrollRun
    {
        return DB::transaction(function () use ($run, $actor) {
            $this->lockWorkforceInputs();
            $lockedRun = PayrollRun::query()->whereKey($run->id)->lockForUpdate()->firstOrFail();

            if (! $lockedRun->isDraft()) {
                throw ValidationException::withMessages([
                    'payroll' => __('Only Draft payroll runs can be approved.'),
                ]);
            }

            $period = PayrollPeriod::query()->whereKey($lockedRun->payroll_period_id)->lockForUpdate()->firstOrFail();

            $entries = $lockedRun->entries()->lockForUpdate()->get();
            $compensations = $this->resolveCompensations($period)->keyBy('employee_profile_id');
            if ($entries->pluck('employee_profile_id')->sort()->values()->all() !== $compensations->keys()->sort()->values()->all()) {
                throw ValidationException::withMessages(['payroll' => __('Payroll inputs changed after generation. Review the draft before approval.')]);
            }
            $this->guardStableInputs($period, $compensations->keys()->all());

            foreach ($entries as $entry) {
                $compensation = $compensations->get($entry->employee_profile_id);

                if (! $compensation) {
                    throw ValidationException::withMessages([
                        'payroll' => __('Payroll inputs changed after generation. Review the draft before approval.'),
                    ]);
                }

                $current = $this->createEntrySnapshot($lockedRun, $period, $compensation);
                $fields = ['net_work_minutes', 'attendance_session_count', 'paid_leave_days',
                    'unpaid_leave_days', 'base_pay', 'currency_snapshot', 'pay_basis_snapshot', 'base_rate_snapshot'];

                foreach ($fields as $field) {
                    if ((string) $entry->{$field} !== (string) $current->{$field}) {
                        throw ValidationException::withMessages([
                            'payroll' => __('Payroll inputs changed after generation. Review the draft before approval.'),
                        ]);
                    }
                }

                if ($entry->calculation_snapshot != $current->calculation_snapshot) {
                    throw ValidationException::withMessages(['payroll' => __('Payroll inputs changed after generation. Review the draft before approval.')]);
                }
                $this->recalculateEntry($entry);
            }

            $lockedRun->update([
                'status' => PayrollRun::STATUS_APPROVED,
                'approved_by_user_id' => $actor->id,
                'approved_at' => now(),
            ]);

            $period->update(['status' => PayrollPeriod::STATUS_CLOSED]);

            $this->activityLogService->log(
                'workforce',
                'payroll_run_approved',
                __('Payroll run approved.'),
                $actor->id,
                $lockedRun,
                ['payroll_period_id' => $period->id]
            );

            return $lockedRun->fresh();
        });
    }

    public function markPaid(PayrollRun $run, User $actor): PayrollRun
    {
        return DB::transaction(function () use ($run, $actor) {
            $lockedRun = PayrollRun::query()->whereKey($run->id)->lockForUpdate()->firstOrFail();

            if (! $lockedRun->isApproved()) {
                throw ValidationException::withMessages([
                    'payroll' => __('Only Approved payroll runs can be marked Paid.'),
                ]);
            }

            $lockedRun->update([
                'status' => PayrollRun::STATUS_PAID,
                'paid_by_user_id' => $actor->id,
                'paid_at' => now(),
            ]);

            $this->activityLogService->log(
                'workforce',
                'payroll_run_paid',
                __('Payroll run marked Paid.'),
                $actor->id,
                $lockedRun,
                ['payroll_period_id' => $lockedRun->payroll_period_id]
            );

            return $lockedRun->fresh();
        });
    }

    public function totalsByCurrency(PayrollRun $run): Collection
    {
        $run->loadMissing('entries');

        return $run->entries
            ->groupBy('currency_snapshot')
            ->map(function (Collection $entries, string $currency): array {
                $sumCents = fn (string $field): int => $entries->sum(
                    fn (PayrollEntry $entry) => $this->moneyToCents($entry->{$field})
                );

                $baseCents = $sumCents('base_pay');
                $overtimeCents = $sumCents('overtime_pay');
                $allowancesCents = $sumCents('allowances_total');
                $bonusesCents = $sumCents('bonuses_total');
                $deductionsCents = $sumCents('deductions_total');
                $grossCents = $sumCents('gross_pay');
                $netCents = $sumCents('net_pay');

                return [
                    'currency' => $currency,
                    'employees' => $entries->count(),
                    'base' => $this->centsToMoney($baseCents),
                    'overtime' => $this->centsToMoney($overtimeCents),
                    'allowances' => $this->centsToMoney($allowancesCents),
                    'bonuses' => $this->centsToMoney($bonusesCents),
                    'credits' => $this->centsToMoney($overtimeCents + $allowancesCents + $bonusesCents),
                    'deductions' => $this->centsToMoney($deductionsCents),
                    'gross' => $this->centsToMoney($grossCents),
                    'net' => $this->centsToMoney($netCents),
                ];
            })
            ->values();
    }

    /** Date-only payroll periods use the same local calendar as attendance and shifts. */
    private function attendanceBounds(PayrollPeriod $period): array
    {
        [$start] = WorkforceClock::localDayUtcBounds($period->starts_on->toDateString());
        [$endExclusive] = WorkforceClock::localDayUtcBounds($period->ends_on->copy()->addDay()->toDateString());

        return [Carbon::parse($start, 'UTC'), Carbon::parse($endExclusive, 'UTC')];
    }

    private function guardStableInputs(PayrollPeriod $period, array $employeeIds): void
    {
        [$start, $endExclusive] = $this->attendanceBounds($period);

        $openAttendance = EmployeeAttendanceSession::query()
            ->whereNull('voided_at')
            ->whereIn('employee_profile_id', $employeeIds)
            ->whereNull('clock_out_at')
            ->where('clock_in_at', '<', $endExclusive)
            ->exists();

        if ($openAttendance) {
            throw ValidationException::withMessages([
                'payroll' => __('Close all attendance sessions touching this payroll period before generating payroll.'),
            ]);
        }

        $openBreak = EmployeeAttendanceBreak::query()
            ->whereNull('ends_at')
            ->where('starts_at', '<', $endExclusive)
            ->whereHas('attendanceSession', function ($query) use ($start, $employeeIds) {
                $query->whereNull('voided_at')
                    ->whereIn('employee_profile_id', $employeeIds)
                    ->where(function ($session) use ($start) {
                    $session->whereNull('clock_out_at')
                        ->orWhere('clock_out_at', '>=', $start)
                        ->orWhereHas('approvedCorrection', fn ($correction) => $correction->where('requested_clock_out_at', '>', $start));
                });
            })
            ->exists();

        if ($openBreak) {
            throw ValidationException::withMessages([
                'payroll' => __('End all attendance breaks touching this payroll period before generating payroll.'),
            ]);
        }

        $pendingCorrection = EmployeeAttendanceSession::query()
            ->whereNull('voided_at')
            ->whereIn('employee_profile_id', $employeeIds)
            ->whereHas('pendingCorrection')
            ->where(function ($query) use ($start, $endExclusive) {
                $query->where(function ($raw) use ($start, $endExclusive) {
                    $raw->where('clock_in_at', '<', $endExclusive)
                        ->where('clock_out_at', '>', $start);
                })->orWhereHas('approvedCorrection', function ($corrected) use ($start, $endExclusive) {
                    $corrected->where('requested_clock_in_at', '<', $endExclusive)
                        ->where(function ($end) use ($start) {
                            $end->whereNull('requested_clock_out_at')->orWhere('requested_clock_out_at', '>', $start);
                        });
                })->orWhereHas('pendingCorrection', function ($pending) use ($start, $endExclusive) {
                    $pending->where('requested_clock_in_at', '<', $endExclusive)
                        ->where(function ($end) use ($start) {
                            $end->whereNull('requested_clock_out_at')->orWhere('requested_clock_out_at', '>', $start);
                        });
                });
            })
            ->exists();

        if ($pendingCorrection) {
            throw ValidationException::withMessages([
                'payroll' => __('Resolve pending attendance corrections touching this payroll period before generating payroll.'),
            ]);
        }

        $pendingLeave = EmployeeLeaveRequest::query()
            ->whereIn('employee_profile_id', $employeeIds)
            ->where('status', EmployeeLeaveRequest::STATUS_PENDING)
            ->where('starts_on', '<=', $period->ends_on)
            ->where('ends_on', '>=', $period->starts_on)
            ->exists();

        if ($pendingLeave) {
            throw ValidationException::withMessages([
                'payroll' => __('Resolve pending leave requests touching this payroll period before generating payroll.'),
            ]);
        }
    }

    private function createEntrySnapshot(
        PayrollRun $run,
        PayrollPeriod $period,
        EmployeeCompensation $compensation,
    ): PayrollEntry {
        $employee = $compensation->employee;
        [$start, $endExclusive] = $this->attendanceBounds($period);

        $sessions = EmployeeAttendanceSession::query()
            ->whereNull('voided_at')
            ->with(['breaks', 'approvedCorrection'])
            ->where('employee_profile_id', $employee->id)
            ->where(function ($query) use ($start, $endExclusive) {
                $query->where(function ($raw) use ($start, $endExclusive) {
                    $raw->where('clock_in_at', '<', $endExclusive)
                        ->where('clock_out_at', '>', $start);
                })->orWhereHas('approvedCorrection', function ($corrected) use ($start, $endExclusive) {
                    $corrected->where('requested_clock_in_at', '<', $endExclusive)
                        ->where(function ($end) use ($start) {
                            $end->whereNull('requested_clock_out_at')
                                ->orWhere('requested_clock_out_at', '>', $start);
                        });
                });
            })
            ->orderBy('clock_in_at')->orderBy('id')
            ->get();

        $netMinutes = 0;
        $sessionIds = [];

        foreach ($sessions as $session) {
            $minutes = $this->sessionNetMinutesWithin($session, $start, $endExclusive);

            if ($minutes <= 0) {
                continue;
            }

            $netMinutes += $minutes;
            $sessionIds[] = $session->id;
        }

        $leaves = EmployeeLeaveRequest::query()
            ->with('leaveType')
            ->where('employee_profile_id', $employee->id)
            ->where('status', EmployeeLeaveRequest::STATUS_APPROVED)
            ->where('starts_on', '<=', $period->ends_on)
            ->where('ends_on', '>=', $period->starts_on)
            ->orderBy('starts_on')->orderBy('id')
            ->get();

        $paidLeaveDays = 0.0;
        $unpaidLeaveDays = 0.0;
        $leaveSnapshots = [];

        foreach ($leaves as $leave) {
            $leaveStart = $leave->starts_on->copy()->max($period->starts_on);
            $leaveEnd = $leave->ends_on->copy()->min($period->ends_on);
            $policy = $leave->policy_snapshot ?? [];
            $days = app(LeavePolicyService::class)->countSnapshotDays(
                $leaveStart->toDateString(), $leaveEnd->toDateString(), $policy
            );
            // Old requests lack some historical inputs. Preserve the existing
            // fallback, but record its provenance rather than invent history.
            $hasPaidSnapshot = is_bool($policy['is_paid'] ?? null);
            $paid = $hasPaidSnapshot ? $policy['is_paid'] : (bool) $leave->leaveType?->is_paid;

            if ($paid) {
                $paidLeaveDays += $days;
            } else {
                $unpaidLeaveDays += $days;
            }

            $leaveSnapshots[] = [
                'id' => $leave->id,
                'type_code' => $policy['type_code'] ?? $leave->leaveType?->code,
                'paid' => $paid,
                'days_in_period' => $days,
                'day_count_source' => isset($policy['counting_mode']) ? 'request_snapshot' : 'legacy_calendar_fallback',
                'paid_source' => $hasPaidSnapshot ? 'request_snapshot' : 'live_type_legacy_fallback',
            ];
        }

        $baseRate = (float) $compensation->base_rate;

        if ($compensation->pay_basis === EmployeeCompensation::BASIS_SALARY) {
            $partialCompensation = $compensation->effective_from->gt($period->starts_on)
                || ($compensation->effective_to && $compensation->effective_to->lt($period->ends_on));

            $partialEmployment = ($employee->hire_date && $employee->hire_date->gt($period->starts_on))
                || ($employee->termination_date && $employee->termination_date->lt($period->ends_on));

            if ($partialCompensation || $partialEmployment) {
                throw ValidationException::withMessages([
                    'payroll' => __('Salary compensation must cover the full payroll period in V1. Configure an explicit proration policy before processing partial-period salary.'),
                ]);
            }
        }

        $basePay = $compensation->pay_basis === EmployeeCompensation::BASIS_HOURLY
            ? round(($netMinutes / 60) * $baseRate, 2)
            : round($baseRate, 2);

        $entry = new PayrollEntry([
            'payroll_run_id' => $run->id,
            'employee_profile_id' => $employee->id,
            'employee_code_snapshot' => $employee->employee_code,
            'employee_name_snapshot' => $employee->user?->name ?: $employee->employee_code,
            'pay_basis_snapshot' => $compensation->pay_basis,
            'base_rate_snapshot' => $baseRate,
            'currency_snapshot' => $compensation->currency,
            'attendance_session_count' => count($sessionIds),
            'net_work_minutes' => $netMinutes,
            'paid_leave_days' => $paidLeaveDays,
            'unpaid_leave_days' => $unpaidLeaveDays,
            'base_pay' => $basePay,
            'gross_pay' => $basePay,
            'net_pay' => $basePay,
            'calculation_snapshot' => [
                'version' => 1,
                'period' => [
                    'starts_on' => $period->starts_on->toDateString(),
                    'ends_on' => $period->ends_on->toDateString(),
                    'pay_date' => $period->pay_date?->toDateString(),
                    'workforce_timezone' => WorkforceClock::timezone(),
                    'attendance_start_utc' => $start->toDateTimeString(),
                    'attendance_end_exclusive_utc' => $endExclusive->toDateTimeString(),
                ],
                'compensation' => [
                    'id' => $compensation->id,
                    'pay_basis' => $compensation->pay_basis,
                    'base_rate' => $baseRate,
                    'currency' => $compensation->currency,
                    'overtime_eligible' => (bool) $compensation->overtime_eligible,
                    'overtime_rate_multiplier' => $compensation->overtime_rate_multiplier !== null
                        ? (float) $compensation->overtime_rate_multiplier
                        : null,
                ],
                'attendance_session_ids' => $sessionIds,
                'leave_requests' => $leaveSnapshots,
                'policy' => [
                    'salary_basis' => 'fixed_amount_per_payroll_period',
                    'salary_proration_auto_calculation' => false,
                    'hourly_basis' => 'effective_net_attendance_minutes',
                    'paid_leave_auto_pay' => false,
                    'unpaid_leave_auto_deduction' => false,
                    'overtime_auto_calculation' => false,
                    'statutory_tax_auto_calculation' => false,
                ],
            ],
        ]);

        return $entry;
    }

    private function sessionNetMinutesWithin(
        EmployeeAttendanceSession $session,
        CarbonInterface $start,
        CarbonInterface $endExclusive,
    ): int {
        $sessionStart = $session->effectiveClockInAt();
        $sessionEnd = $session->effectiveClockOutAt();

        if (! $sessionStart || ! $sessionEnd) {
            return 0;
        }

        $clippedStart = $sessionStart->greaterThan($start) ? $sessionStart->copy() : $start->copy();
        $clippedEnd = $sessionEnd->lessThan($endExclusive) ? $sessionEnd->copy() : $endExclusive->copy();

        if ($clippedEnd->lte($clippedStart)) {
            return 0;
        }

        $gross = $clippedStart->diffInMinutes($clippedEnd);
        $breakMinutes = 0;

        foreach ($session->breaks as $break) {
            if (! $break->starts_at || ! $break->ends_at) {
                continue;
            }

            $breakStart = $break->starts_at->greaterThan($clippedStart)
                ? $break->starts_at->copy()
                : $clippedStart->copy();
            $breakEnd = $break->ends_at->lessThan($clippedEnd)
                ? $break->ends_at->copy()
                : $clippedEnd->copy();

            if ($breakEnd->gt($breakStart)) {
                $breakMinutes += $breakStart->diffInMinutes($breakEnd);
            }
        }

        return max(0, $gross - $breakMinutes);
    }

    private function recalculateEntry(PayrollEntry $entry): PayrollEntry
    {
        $adjustments = PayrollAdjustment::query()
            ->where('payroll_entry_id', $entry->id)
            ->get();

        $sumCents = fn (string $type): int => $adjustments
            ->where('type', $type)
            ->sum(fn (PayrollAdjustment $adjustment) => $this->moneyToCents($adjustment->amount));

        $overtimeCents = $sumCents(PayrollAdjustment::TYPE_OVERTIME);
        $allowancesCents = $sumCents(PayrollAdjustment::TYPE_ALLOWANCE);
        $bonusesCents = $sumCents(PayrollAdjustment::TYPE_BONUS);
        $deductionsCents = $sumCents(PayrollAdjustment::TYPE_DEDUCTION);
        $grossCents = $this->moneyToCents($entry->base_pay)
            + $overtimeCents
            + $allowancesCents
            + $bonusesCents;
        $netCents = $grossCents - $deductionsCents;

        if ($netCents < 0) {
            throw ValidationException::withMessages([
                'amount' => __('Payroll deductions cannot make net pay negative.'),
            ]);
        }

        $entry->update([
            'overtime_pay' => $this->centsToMoney($overtimeCents),
            'allowances_total' => $this->centsToMoney($allowancesCents),
            'bonuses_total' => $this->centsToMoney($bonusesCents),
            'deductions_total' => $this->centsToMoney($deductionsCents),
            'gross_pay' => $this->centsToMoney($grossCents),
            'net_pay' => $this->centsToMoney($netCents),
        ]);

        return $entry->fresh();
    }

    private function moneyToCents(mixed $value): int
    {
        $money = trim((string) ($value ?? '0'));
        [$whole, $fraction] = array_pad(explode('.', $money, 2), 2, '');
        $fraction = str_pad(substr($fraction, 0, 2), 2, '0');

        return ((int) $whole * 100) + (int) $fraction;
    }

    private function centsToMoney(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private function nullableTrim(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
