<?php

namespace App\Console\Commands;

use App\Services\Operations\OperationsHealthService;
use Illuminate\Console\Command;

class OperationsHealthCommand extends Command
{
    protected $signature = 'ops:health
                            {--max-age=180 : Maximum heartbeat age in seconds}
                            {--strict : Require an asynchronous queue and zero failed jobs}
                            {--json : Emit machine-readable JSON output}';

    protected $description = 'Check scheduler, queue-worker, pending-job, and failed-job operational health.';

    public function handle(OperationsHealthService $health): int
    {
        $maxAge = max(30, (int) $this->option('max-age'));
        $strict = (bool) $this->option('strict');
        $result = $health->inspect($maxAge, $strict);
        $scheduler = $result['scheduler'];
        $queue = $result['queue'];
        $queueDriver = $result['queue_driver'];
        $queueConnection = $result['queue_connection'];
        $pendingJobs = $result['pending_jobs'];
        $failedJobs = $result['failed_jobs'];
        $healthy = $result['healthy'];

        if ($this->option('json')) {
            $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } else {
            $this->table(
                ['Check', 'Status', 'Details'],
                [
                    ['Scheduler', $scheduler['healthy'] ? 'OK' : 'STALE', $scheduler['detail']],
                    ['Queue worker', $queue['healthy'] ? 'OK' : 'STALE', $queue['detail']],
                    ['Queue driver', $queueDriver, $queueConnection],
                    ['Pending jobs', $pendingJobs ?? 'n/a', 'database driver only'],
                    ['Failed jobs', $failedJobs ?? 'n/a', 'failed_jobs table'],
                ],
            );

            if ($strict && in_array($queueDriver, ['sync', 'null'], true)) {
                $this->warn('Strict mode requires an asynchronous queue driver.');
            }

            if ($strict && ($failedJobs === null || ($queueDriver === 'database' && $pendingJobs === null))) {
                $this->warn('Strict mode requires queue and failed-job telemetry.');
            }

            if ($strict && ($failedJobs ?? 0) > 0) {
                $this->warn('Strict mode requires failed jobs to be reviewed and cleared or resolved.');
            }
        }

        return $healthy ? self::SUCCESS : self::FAILURE;
    }

}
