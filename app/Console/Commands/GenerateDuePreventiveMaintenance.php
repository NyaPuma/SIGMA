<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\PreventiveMaintenanceScheduler;
use Illuminate\Console\Command;

final class GenerateDuePreventiveMaintenance extends Command
{
    protected $signature = 'maintenance:generate-due
                            {--dry-run : Show what would be generated without writing anything}
                            {--limit= : Maximum number of due plans processed in this run}';

    protected $description = 'Generates preventive maintenance tickets for due day-based maintenance plans';

    public function handle(PreventiveMaintenanceScheduler $scheduler): int
    {
        $rawLimit = $this->option('limit');
        $configuredLimit = config('maintenance.scheduler.limit', 50);
        $limit = is_numeric($rawLimit) ? (int) $rawLimit : (is_numeric($configuredLimit) ? (int) $configuredLimit : 50);
        $dryRun = (bool) $this->option('dry-run');

        $summary = $scheduler->run($dryRun, $limit);

        $this->table(
            ['Checked', 'Generated', 'Skipped', 'Errors'],
            [[$summary['checked'], $summary['generated'], $summary['skipped'], $summary['errors']]],
        );

        if ($dryRun) {
            $this->warn('Dry run: no ticket, occurrence or due date was written.');
        }

        return $summary['errors'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
