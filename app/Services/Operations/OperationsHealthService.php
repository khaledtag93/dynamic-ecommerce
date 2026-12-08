<?php

namespace App\Services\Operations;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class OperationsHealthService
{
    public function __construct(private HeartbeatService $heartbeats) {}

    public function inspect(int $maxAge = 180, bool $strict = false): array
    {
        $maxAge = max(30, $maxAge);
        $queueConnection = (string) config('queue.default');
        $queueDriver = (string) config("queue.connections.{$queueConnection}.driver", $queueConnection);

        $hasHeartbeats = Schema::hasTable('operations_heartbeats');
        $scheduler = $this->heartbeatState($hasHeartbeats ? $this->heartbeats->get('scheduler') : null, $maxAge);
        $queue = $this->heartbeatState(
            $hasHeartbeats ? $this->heartbeats->get('queue') : null,
            $maxAge,
            $queueConnection,
        );

        $pendingJobs = null;
        if ($queueDriver === 'database' && Schema::hasTable('jobs')) {
            $pendingJobs = DB::table('jobs')->count();
        }

        $failedJobs = Schema::hasTable('failed_jobs')
            ? DB::table('failed_jobs')->count()
            : null;

        $healthy = $scheduler['healthy'] && $queue['healthy'];

        if ($strict) {
            $healthy = $healthy
                && ! in_array($queueDriver, ['sync', 'null'], true)
                && $failedJobs === 0
                && ($queueDriver !== 'database' || $pendingJobs !== null);
        }

        return [
            'healthy' => $healthy,
            'strict' => $strict,
            'max_age_seconds' => $maxAge,
            'queue_connection' => $queueConnection,
            'queue_driver' => $queueDriver,
            'scheduler' => $scheduler,
            'queue' => $queue,
            'pending_jobs' => $pendingJobs,
            'failed_jobs' => $failedJobs,
        ];
    }

    private function heartbeatState(
        ?object $heartbeat,
        int $maxAge,
        ?string $expectedQueueConnection = null,
    ): array {
        if (! $heartbeat || ! $heartbeat->last_seen_at) {
            return [
                'healthy' => false,
                'age_seconds' => null,
                'last_seen_at' => null,
                'detail' => 'missing heartbeat',
            ];
        }

        try {
            $lastSeen = Carbon::parse($heartbeat->last_seen_at);
        } catch (\Throwable) {
            return ['healthy'=>false, 'age_seconds'=>null, 'last_seen_at'=>null, 'detail'=>'invalid heartbeat timestamp'];
        }
        $future = $lastSeen->gt(now()->addSeconds(5));
        $age = max(0, (int) now()->diffInSeconds($lastSeen, true));
        $context = json_decode((string) ($heartbeat->context ?? ''), true) ?: [];
        $connectionMatches = $expectedQueueConnection === null
            || ($context['connection'] ?? null) === $expectedQueueConnection;
        $healthy = ! $future && $age <= $maxAge && $connectionMatches;

        $detail = $age <= $maxAge
            ? "last seen {$age}s ago"
            : "stale: last seen {$age}s ago";

        if ($future) {
            $detail = 'heartbeat timestamp is in the future';
        }

        if (! $connectionMatches) {
            $actual = (string) ($context['connection'] ?? 'unknown');
            $detail .= "; connection mismatch: {$actual}";
        }

        return [
            'healthy' => $healthy,
            'age_seconds' => $age,
            'last_seen_at' => $lastSeen->toIso8601String(),
            'connection_matches' => $connectionMatches,
            'detail' => $detail,
        ];
    }
}
