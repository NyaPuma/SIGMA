<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\UsageBasedPreventiveMaintenanceScheduler;
use Illuminate\Console\Command;

final class GenerateMeterDuePreventiveMaintenance extends Command
{
    protected $signature = 'maintenance:generate-meter-due
                            {--dry-run : Show what would be generated without writing anything}
                            {--limit= : Maximum number of tickets generated in this run}';

    protected $description = 'Generates preventive maintenance tickets for usage-based plans whose meter threshold has been reached';

    public function handle(UsageBasedPreventiveMaintenanceScheduler $scheduler): int
    {
        $rawLimit = $this->option('limit');
        $configuredLimit = config('maintenance.scheduler.limit', 50);
        $limit = is_numeric($rawLimit) ? (int) $rawLimit : (is_numeric($configuredLimit) ? (int) $configuredLimit : 50);
        $dryRun = (bool) $this->option('dry-run');

        $summary = $scheduler->run($dryRun, $limit);

        $this->table(
            ['Checked', 'Generated', 'Skipped', 'Awaiting baseline', 'Errors'],
            [[$summary['checked'], $summary['generated'], $summary['skipped'], $summary['awaiting_baseline'], $summary['errors']]],
        );

        if ($dryRun) {
            $this->warn('Dry run: no ticket, occurrence or threshold was written.');
        }

        return $summary['errors'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
