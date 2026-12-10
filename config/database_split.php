<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Cross-module references
|--------------------------------------------------------------------------
|
| Each module owns its own database connection, so a reference from one
| module to another is a plain indexed column instead of a foreign key the
| database can enforce. `php artisan db:check-integrity` walks this map and
| reports rows whose id no longer exists on the referenced connection.
|
| Format: 'table.column' => [referenced table, referenced connection].
| The connection that owns the table on the left is resolved from
| App\Support\DatabaseModules.
|
*/

return [

    // maintenance -> core
    'tickets.user_id' => ['users', 'core'],
    'tickets.assigned_to' => ['users', 'core'],
    'tickets.resolved_by' => ['users', 'core'],
    'tickets.closed_by' => ['users', 'core'],
    'tickets.budget_approved_by' => ['users', 'core'],
    'tickets.recommended_technician_id' => ['users', 'core'],
    'ticket_comments.user_id' => ['users', 'core'],
    'ticket_attachments.user_id' => ['users', 'core'],
    'ticket_workflow_history.technician_id' => ['users', 'core'],

    // maintenance -> assets
    'tickets.equipment_id' => ['equipments', 'assets'],
    'tickets.room_id' => ['rooms', 'assets'],
    'maintenance_plans.equipment_id' => ['equipments', 'assets'],

    // maintenance -> inventory
    'maintenance_plan_part.part_id' => ['parts', 'inventory'],

    // inventory -> core
    'stock_movements.user_id' => ['users', 'core'],

    // inventory -> maintenance
    'stock_movements.ticket_id' => ['tickets', 'maintenance'],

    // inventory -> assets
    'stock_movements.equipment_id' => ['equipments', 'assets'],

    // platform -> core
    'notifications.user_id' => ['users', 'core'],
    'audits.user_id' => ['users', 'core'],

    // infrastructure -> core
    'sessions.user_id' => ['users', 'core'],

];
