<?php

declare(strict_types=1);

namespace Tests\Feature\API\Controllers;

use App\Enums\UserRoleEnum;
use App\Models\Notification;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The badge must use the authoritative unread aggregate, not the current page.
 */
final class NotificationUnreadCountTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $profile = UserProfile::firstOrCreate(['name' => UserRoleEnum::User->value]);

        $this->user = User::factory()->create([
            'profile_id' => $profile->id,
            'api_token' => Str::random(60),
        ]);
    }

    private function notification(int $userId, bool $read = false): Notification
    {
        return Notification::create([
            'user_id' => $userId,
            'title' => 'Fault updated',
            'message' => 'The ticket was updated.',
            'type' => 'ticket_updated',
            'is_read' => $read,
            'link' => '/ui/tickets/1',
        ]);
    }

    public function test_the_aggregate_counts_unread_rows_outside_the_current_page(): void
    {
        foreach (range(1, 55) as $i) {
            $this->notification($this->user->id);
        }

        $response = $this->withHeader('X-Auth-Token', $this->user->api_token)
            ->getJson('/api/notifications')
            ->assertOk();

        $this->assertCount(50, $response->json('notifications.data'));
        $this->assertSame(55, $response->json('unread_count'));
    }

    public function test_another_users_notifications_are_never_counted(): void
    {
        $other = User::factory()->create();

        $this->notification($this->user->id);
        $this->notification($other->id);
        $this->notification($other->id);

        $this->withHeader('X-Auth-Token', $this->user->api_token)
            ->getJson('/api/notifications')
            ->assertOk()
            ->assertJsonPath('unread_count', 1);
    }

    public function test_soft_deleted_notifications_are_excluded(): void
    {
        $this->notification($this->user->id);
        $deleted = $this->notification($this->user->id);
        $deleted->delete();

        $this->withHeader('X-Auth-Token', $this->user->api_token)
            ->getJson('/api/notifications')
            ->assertOk()
            ->assertJsonPath('unread_count', 1);
    }

    public function test_marking_as_read_updates_the_aggregate(): void
    {
        $notification = $this->notification($this->user->id);
        $this->notification($this->user->id);

        $this->withHeader('X-Auth-Token', $this->user->api_token)
            ->getJson('/api/notifications')
            ->assertJsonPath('unread_count', 2);

        $this->withHeader('X-Auth-Token', $this->user->api_token)
            ->patchJson('/api/notifications/'.$notification->id)
            ->assertOk();

        $this->withHeader('X-Auth-Token', $this->user->api_token)
            ->getJson('/api/notifications')
            ->assertJsonPath('unread_count', 1);
    }
}
