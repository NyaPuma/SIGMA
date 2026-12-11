<?php

declare(strict_types=1);

namespace Tests\Concerns;

use Illuminate\Support\Facades\Broadcast;

/**
 * Points the broadcasting subsystem at the Reverb (Pusher protocol) driver
 * with throwaway credentials for one test.
 */
trait ConfiguresBroadcasting
{
    protected function configureReverbBroadcaster(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => 'test-app',
        ]);

        // routes/channels.php was registered on the null driver at boot; register
        // the same channels on the Reverb driver this test authenticates against.
        Broadcast::purge('reverb');
        require base_path('routes/channels.php');
    }
}
