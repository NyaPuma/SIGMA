<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Telemetry simulation (development utility)
    |--------------------------------------------------------------------------
    |
    | `telemetry:simulate` fabricates equipment anomalies. It is NOT equipment
    | monitoring: it never runs automatically and it refuses to run unless it
    | is explicitly enabled AND the application is in one of the allowed
    | environments. Production and staging always refuse it.
    |
    */

    'simulation' => [
        'enabled' => (bool) env('TELEMETRY_SIMULATION_ENABLED', false),

        'allowed_environments' => ['local', 'testing'],
    ],

];
