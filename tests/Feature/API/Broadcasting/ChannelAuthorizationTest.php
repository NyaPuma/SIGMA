<?php

declare(strict_types=1);

namespace Tests\Feature\API\Broadcasting;

use App\Events\NotificationCreated;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Str;
use Tests\Base\FeatureTestCase;

/**
 * The /broadcasting/auth endpoint must authenticate exactly like the rest of
 * the application (CustomAuthMiddleware: header, cookie or session token) and
 * must only authorize a user's own private channel.
 */
final class ChannelAuthorizationTest extends FeatureTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // The suite runs with broadcasting disabled; this test exercises the
        // Reverb (Pusher protocol) broadcaster with throwaway credentials.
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

    /**
     * @param  array<string, mixed>  $headers
     * @return array<string, mixed>
     */
    private function authorize(User $user, ?int $channelUserId = null, array $headers = []): array
    {
        foreach ($headers as $name => $value) {
            $this->withHeader($name, $value);
        }

        $response = $this->postJson('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-App.Models.User.'.($channelUserId ?? $user->id),
        ]);

        return ['status' => $response->status(), 'body' => $response->json()];
    }

    public function test_the_owner_authorizes_their_private_channel_with_the_api_token_header(): void
    {
        $user = $this->createUserWithToken('user');
        $result = $this->authorize($user, headers: ['X-Auth-Token' => $user->api_token]);

        $this->assertSame(200, $result['status']);
        $this->assertArrayHasKey('auth', $result['body']);
        $this->assertStringContainsString('test-key', (string) $result['body']['auth']);
    }

    public function test_the_owner_authorizes_with_the_api_token_cookie(): void
    {
        $user = $this->createUserWithToken('user');
        // JSON requests drop cookies unless credentials are enabled explicitly.
        $response = $this->withCredentials()->withUnencryptedCookie('api_token', (string) $user->api_token)
            ->postJson('/broadcasting/auth', [
                'socket_id' => '1234.5678',
                'channel_name' => 'private-App.Models.User.'.$user->id,
            ]);

        $response->assertOk()->assertJsonStructure(['auth']);
    }

    public function test_another_user_cannot_authorize_someone_elses_channel(): void
    {
        $owner = $this->createUserWithToken('user');
        $attacker = $this->createUserWithToken('user', ['api_token' => Str::random(60)]);

        $result = $this->authorize($attacker, channelUserId: $owner->id, headers: ['X-Auth-Token' => $attacker->api_token]);

        $this->assertSame(403, $result['status']);
        $this->assertArrayNotHasKey('auth', $result['body']);
    }

    public function test_a_guest_is_rejected(): void
    {
        $this->postJson('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-App.Models.User.1',
        ])->assertUnauthorized();
    }

    public function test_an_invalid_token_is_rejected(): void
    {
        $this->withHeader('X-Auth-Token', 'invalid-token')
            ->postJson('/broadcasting/auth', [
                'socket_id' => '1234.5678',
                'channel_name' => 'private-App.Models.User.1',
            ])
            ->assertUnauthorized();
    }

    public function test_an_expired_token_is_rejected(): void
    {
        $user = $this->createUserWithToken('user', [
            'token_created_at' => now()->subDays(40),
        ]);

        $result = $this->authorize($user, headers: ['X-Auth-Token' => $user->api_token]);

        $this->assertSame(401, $result['status']);
    }

    public function test_the_public_channel_scope_is_not_used_for_personal_notifications(): void
    {
        $user = $this->createUserWithToken('user');

        $this->withHeader('X-Auth-Token', $user->api_token)
            ->postJson('/broadcasting/auth', [
                'socket_id' => '1234.5678',
                'channel_name' => 'App.Models.User.'.$user->id,
            ]);

        // A public channel needs no authorization, so the payload must never be
        // addressed there; the event test asserts the private channel name.
        $this->assertSame('private-App.Models.User.'.$user->id, (new NotificationCreated(1, $user->id))->broadcastOn()[0]->name);
    }
}
