<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Browser realtime configuration
|--------------------------------------------------------------------------
|
| Values the browser needs to open a WebSocket to Reverb. The server-side
| broadcaster uses REVERB_HOST (often an internal Docker hostname); the
| browser needs a host it can actually reach, so both are configurable.
|
| The Reverb application secret is never part of this configuration.
|
*/

$key = env('REVERB_APP_KEY');
$host = env('REVERB_PUBLIC_HOST', env('REVERB_HOST'));

return [
    'enabled' => is_string($key) && $key !== '' && is_string($host) && $host !== '',

    'key' => is_string($key) ? $key : null,

    'host' => is_string($host) ? $host : null,

    'port' => (int) env('REVERB_PUBLIC_PORT', env('REVERB_PORT', 8080)),

    'scheme' => env('REVERB_PUBLIC_SCHEME', env('REVERB_SCHEME', 'http')),

    // HTTP polling interval used only while the socket is unavailable.
    'fallback_interval_ms' => (int) env('REALTIME_FALLBACK_INTERVAL_MS', 60_000),
];
