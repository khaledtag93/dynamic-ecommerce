<?php

namespace App\Console\Commands;

use App\Services\Commerce\AdminActivityLogService;
use App\Services\Commerce\NotificationAutomationService;
use Illuminate\Console\Command;

class RunNotificationEscalationScannerCommand extends Command
{
    protected $signature = 'notifications:scan-escalations {--manual : Mark this run as a manual scan} {--limit=100 : Max stale logs to scan}';

    protected $description = 'Review stale pending notification logs without resending.';

    public function handle(NotificationAutomationService $notificationAutomationService, AdminActivityLogService $adminActivityLogService): int
    {
        $isManual = (bool) $this->option('manual');

        $result = $notificationAutomationService->scanStalePending(
            $isManual,
            max(1, (int) $this->option('limit'))
        );

        $adminActivityLogService->log(
            'notification_automation',
            $isManual ? 'manual_scanner_run' : 'scheduled_scanner_run',
            $isManual ? __('Manual stale pending scanner run completed.') : __('Scheduled stale pending scanner run completed.'),
            null,
            null,
            \App\Support\NotificationActionFeedback::scanner($result)
        );

        $this->info(__('Scanned: :scanned | Matched: :matched | Recovered: :recovered', [
            'scanned' => (int) ($result['scanned'] ?? 0),
            'matched' => (int) ($result['matched'] ?? 0),
            'recovered' => (int) ($result['recovered'] ?? 0),
        ]));

        $this->info(__('Needs review: :reviewed (no resend)', ['reviewed' => (int) ($result['reviewed'] ?? 0)]));

        return self::SUCCESS;
    }
}
