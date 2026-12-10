<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Which module connection owns each table.
 *
 * The application is a modular monolith split across six database
 * connections. Code that receives a table name (test assertions, schema
 * checks) resolves the connection here instead of hardcoding it at every
 * call site; tables that are not module-owned (the migrations repository)
 * stay on the default connection.
 */
final class DatabaseModules
{
    /**
     * @var array<string, string>
     */
    private const TABLES = [
        'users' => 'core',
        'user_profiles' => 'core',
        'user_preferences' => 'core',
        'password_reset_tokens' => 'core',
        'equipments' => 'assets',
        'equipment_categories' => 'assets',
        'rooms' => 'assets',
        'tickets' => 'maintenance',
        'ticket_types' => 'maintenance',
        'ticket_statuses' => 'maintenance',
        'ticket_comments' => 'maintenance',
        'ticket_attachments' => 'maintenance',
        'ticket_workflow_history' => 'maintenance',
        'maintenance_plans' => 'maintenance',
        'maintenance_plan_part' => 'maintenance',
        'parts' => 'inventory',
        'part_categories' => 'inventory',
        'suppliers' => 'inventory',
        'part_supplier' => 'inventory',
        'stock_movements' => 'inventory',
        'tax_rates' => 'inventory',
        'notifications' => 'platform',
        'audits' => 'platform',
        'currency_rates' => 'platform',
        'system_settings' => 'platform',
        'theme_settings' => 'platform',
        'sessions' => 'infrastructure',
        'cache' => 'infrastructure',
        'cache_locks' => 'infrastructure',
        'jobs' => 'infrastructure',
        'job_batches' => 'infrastructure',
        'failed_jobs' => 'infrastructure',
    ];

    /**
     * The module connection that owns a table, or null for the default connection.
     */
    public static function connectionFor(string $table): ?string
    {
        return self::TABLES[$table] ?? null;
    }
}
