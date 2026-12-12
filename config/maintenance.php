<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Recurring preventive maintenance
    |--------------------------------------------------------------------------
    |
    | `actor_id` is the optional administrator attributed as the creator of
    | automatically generated tickets. When it is empty the ticket is created
    | as a system ticket without a reporter. `limit` caps how many due plans
    | one scheduler run processes (oldest due date first).
    |
    */

    'scheduler' => [
        'actor_id' => env('MAINTENANCE_SCHEDULER_ACTOR_ID'),
        'limit' => (int) env('MAINTENANCE_SCHEDULER_LIMIT', 50),
    ],

];
