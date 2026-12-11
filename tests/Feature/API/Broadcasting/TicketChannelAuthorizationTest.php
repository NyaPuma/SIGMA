<?php

declare(strict_types=1);

namespace Tests\Feature\API\Broadcasting;

use App\Models\Ticket;
use App\Models\User;
use Tests\Base\FeatureTestCase;
use Tests\Concerns\ConfiguresBroadcasting;
use Tests\Concerns\CreatesTickets;

/**
 * The ticket channel must authorize exactly like the HTTP ticket page:
 * through TicketPolicy, never from a browser-supplied id.
 */
final class TicketChannelAuthorizationTest extends FeatureTestCase
{
    use ConfiguresBroadcasting;
    use CreatesTickets;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureReverbBroadcaster();
    }

    /**
     * @return array<string, mixed>
     */
    private function authorize(User $user, Ticket $ticket): array
    {
        $response = $this->withHeader('X-Auth-Token', (string) $user->api_token)
            ->postJson('/broadcasting/auth', [
                'socket_id' => '1234.5678',
                'channel_name' => 'private-tickets.'.$ticket->id,
            ]);

        return ['status' => $response->status(), 'body' => $response->json()];
    }

    public function test_the_reporter_can_subscribe_to_their_ticket(): void
    {
        $reporter = $this->createUserWithToken('user');
        $ticket = $this->createTicket(['user_id' => $reporter->id]);

        $result = $this->authorize($reporter, $ticket);

        $this->assertSame(200, $result['status']);
        $this->assertArrayHasKey('auth', $result['body']);
    }

    public function test_the_assigned_technician_can_subscribe(): void
    {
        $technician = $this->createUserWithToken('technician');
        $ticket = $this->createTicket(['assigned_to' => $technician->id]);

        $this->assertSame(200, $this->authorize($technician, $ticket)['status']);
    }

    public function test_an_admin_can_subscribe(): void
    {
        $admin = $this->createUserWithToken('admin');
        $ticket = $this->createTicket();

        $this->assertSame(200, $this->authorize($admin, $ticket)['status']);
    }

    public function test_an_unrelated_user_is_rejected(): void
    {
        $stranger = $this->createUserWithToken('user');
        $ticket = $this->createTicket();

        $result = $this->authorize($stranger, $ticket);

        $this->assertSame(403, $result['status']);
        $this->assertArrayNotHasKey('auth', $result['body']);
    }

    public function test_a_guest_is_rejected(): void
    {
        $ticket = $this->createTicket();

        $this->postJson('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-tickets.'.$ticket->id,
        ])->assertUnauthorized();
    }
}
