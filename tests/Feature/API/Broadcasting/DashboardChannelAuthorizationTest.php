<?php

declare(strict_types=1);

namespace Tests\Feature\API\Broadcasting;

use App\Models\User;
use Tests\Base\FeatureTestCase;
use Tests\Concerns\ConfiguresBroadcasting;

/**
 * The staff dashboard channel is only for the roles that see its metrics.
 */
final class DashboardChannelAuthorizationTest extends FeatureTestCase
{
    use ConfiguresBroadcasting;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureReverbBroadcaster();
    }

    private function authorize(User $user): int
    {
        return $this->withHeader('X-Auth-Token', (string) $user->api_token)
            ->postJson('/broadcasting/auth', [
                'socket_id' => '1234.5678',
                'channel_name' => 'private-dashboard.staff',
            ])
            ->status();
    }

    public function test_an_admin_can_subscribe(): void
    {
        $this->assertSame(200, $this->authorize($this->createUserWithToken('admin')));
    }

    public function test_a_technician_can_subscribe(): void
    {
        $this->assertSame(200, $this->authorize($this->createUserWithToken('technician')));
    }

    public function test_a_regular_user_is_rejected(): void
    {
        $this->assertSame(403, $this->authorize($this->createUserWithToken('user')));
    }

    public function test_a_guest_is_rejected(): void
    {
        $this->postJson('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-dashboard.staff',
        ])->assertUnauthorized();
    }
}
