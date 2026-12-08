<?php

namespace App\Services\Workforce;

use App\Models\PayrollRun;
use App\Models\User;
use App\Services\Commerce\AdminActivityLogService;

final class FinalizedPayrollReviewService
{
    public function __construct(private AdminActivityLogService $activityLog) {}

    /** Called inside the employee-locked writer transaction. No financial history is changed. */
    public function record(int $employeeId, User $actor, string $action, string $description,
        string $from, ?string $through, array $reference): void
    {
        $runs = PayrollRun::query()->whereIn('status', [PayrollRun::STATUS_APPROVED, PayrollRun::STATUS_PAID])
            ->whereHas('entries', fn ($q) => $q->where('employee_profile_id', $employeeId))
            ->whereHas('period', fn ($q) => $q->where('ends_on', '>=', $from)
                ->when($through !== null, fn ($q) => $q->where('starts_on', '<=', $through)))
            ->get();
        foreach ($runs as $run) {
            $this->activityLog->log('workforce', $action, __($description), $actor->id, $run, [
                'employee_profile_id' => $employeeId, 'starts_on' => $from, 'ends_on' => $through,
            ] + $reference);
        }
    }
}
