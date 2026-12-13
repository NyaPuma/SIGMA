<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Recurring Preventive Maintenance
|--------------------------------------------------------------------------
| Evaluates active day-based maintenance plans whose next due date has
| arrived and generates their preventive tickets. usage_hours / cycles plans
| are skipped until an equipment usage-meter or cycle-reading subsystem
| exists. Each run generates at most one occurrence per plan, oldest first.
*/
/*
|--------------------------------------------------------------------------
| Usage-Based Preventive Maintenance
|--------------------------------------------------------------------------
| Evaluates active plans measured by equipment meters (operating hours or
| cycles) and generates one ticket per reached threshold. Runs every 15
| minutes because readings can arrive at any time; each run drains at most
| one occurrence per plan, oldest threshold first.
*/
Schedule::command('maintenance:generate-meter-due')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->onFailure(function (): void {
        Log::error('Scheduled usage-based preventive maintenance generation failed', [
            'metric' => 'maintenance.meter_scheduler.failure',
        ]);
    })
    ->appendOutputTo(storage_path('logs/maintenance-scheduler.log'));

Schedule::command('maintenance:generate-due')
    ->daily()
    ->at('03:00')
    ->withoutOverlapping()
    ->onFailure(function (): void {
        Log::error('Scheduled preventive maintenance generation failed', [
            'metric' => 'maintenance.scheduler.failure',
        ]);
    })
    ->appendOutputTo(storage_path('logs/maintenance-scheduler.log'));

/*
|--------------------------------------------------------------------------
| Database Backup Scheduling
|--------------------------------------------------------------------------
| Creates a daily MySQL database backup with 30-day retention.
| Gzip compression is controlled by DB_BACKUP_COMPRESSION (config) and
| retention by DB_BACKUP_RETENTION_DAYS; the --clean option removes backups
| older than the retention period.
*/
Schedule::command('backup:run --clean')
    ->daily()
    ->at('02:00')
    ->withoutOverlapping()
    ->onFailure(function (): void {
        Log::error('Scheduled backup failed', [
            'metric' => 'backup.scheduled_failure',
        ]);

        try {
            \Sentry\captureMessage('Scheduled backup failed');
        } catch (Throwable) {
            // Backup alerting must never interrupt the scheduler.
        }
    })
    ->appendOutputTo(storage_path('logs/backup.log'));

/*
|--------------------------------------------------------------------------
| Audit Partition Scheduling
|--------------------------------------------------------------------------
| Creates monthly partitions for the audit table.
*/
Schedule::command('audit:partition --months=12')
    ->monthly()
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/audit_partitions.log'));

/*
|--------------------------------------------------------------------------
| Export Artifact Retention
|--------------------------------------------------------------------------
| Report jobs write one artifact per run under exports/{user} on the private
| disk. They are regenerated on demand, so `exports:prune` drops anything
| older than filesystems.exports.retention_days and keeps the volume bounded.
*/
Schedule::command('exports:prune')
    ->daily()
    ->at('03:00')
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/exports_prune.log'));

/*
|--------------------------------------------------------------------------
| Currency Exchange Rates Scheduling
|--------------------------------------------------------------------------
| The currency:update-rates command runs twice a day, keeping the exchange
| conversions stored in `currency_rates` reasonably fresh for per-user
| currency preferences.
*/
Schedule::command('currency:update-rates')
    ->twiceDaily()
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/currency_rates.log'));
