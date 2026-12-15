<?php

namespace Tests\Feature\Web\Controllers;

use App\Models\Room;
use PHPUnit\Framework\Attributes\Test;
use Tests\Base\FeatureTestCase;

class RoomControllerTest extends FeatureTestCase
{
    #[Test]
    public function admin_can_list_rooms(): void
    {
        Room::factory()->count(2)->create();
        $admin = $this->createAdmin();

        $response = $this->withHeader('X-Auth-Token', $admin->api_token)
            ->getJson('/api/admin/rooms');

        $response->assertOk()
            ->assertJsonStructure(['rooms']);

        $this->assertCount(2, $response->json('rooms'));
    }

    #[Test]
    public function admin_can_search_rooms_by_name_code_and_location(): void
    {
        Room::factory()->create(['name' => 'Battery Charging Station', 'code' => 'ROOM-BAT', 'location' => 'North Pavilion']);
        Room::factory()->create(['name' => 'Archive Room', 'code' => 'ROOM-ARC', 'location' => 'South Pavilion']);
        $admin = $this->createAdmin();

        $byName = $this->withHeader('X-Auth-Token', $admin->api_token)
            ->getJson('/api/rooms?q=Battery');
        $byName->assertOk()->assertJsonCount(1, 'rooms')
            ->assertJsonPath('rooms.0.name', 'Battery Charging Station');

        $byCode = $this->withHeader('X-Auth-Token', $admin->api_token)
            ->getJson('/api/rooms?q=ROOM-ARC');
        $byCode->assertOk()->assertJsonCount(1, 'rooms')
            ->assertJsonPath('rooms.0.name', 'Archive Room');

        $byLocation = $this->withHeader('X-Auth-Token', $admin->api_token)
            ->getJson('/api/rooms?location=North');
        $byLocation->assertOk()->assertJsonCount(1, 'rooms')
            ->assertJsonPath('rooms.0.name', 'Battery Charging Station');
    }

    #[Test]
    public function room_search_treats_like_wildcards_literally(): void
    {
        Room::factory()->create(['name' => 'Plain Room']);
        $admin = $this->createAdmin();

        $this->withHeader('X-Auth-Token', $admin->api_token)
            ->getJson('/api/rooms?q=%25')
            ->assertOk()
            ->assertJsonCount(0, 'rooms');
    }

    #[Test]
    public function admin_creates_room_with_auto_generated_code(): void
    {
        $admin = $this->createAdmin();

        $response = $this->withHeader('X-Auth-Token', $admin->api_token)
            ->postJson('/api/admin/rooms', [
                'name' => 'Physics Laboratory',
                'location' => 'Bloco A',
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('room.name', 'Physics Laboratory')
            ->assertJsonPath('room.location', 'Bloco A');

        $code = $response->json('room.code');
        $this->assertNotNull($code);
        $this->assertNotEquals('', $code);
        $this->assertStringStartsWith('RM-', $code);
    }

    #[Test]
    public function admin_cannot_create_room_with_duplicate_name(): void
    {
        Room::factory()->create(['name' => 'Single Room']);
        $admin = $this->createAdmin();

        $response = $this->withHeader('X-Auth-Token', $admin->api_token)
            ->postJson('/api/admin/rooms', [
                'name' => 'Single Room',
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['name']);
    }

    #[Test]
    public function admin_can_update_room_keeping_own_name(): void
    {
        $room = Room::factory()->create(['name' => 'Sala Original']);
        $admin = $this->createAdmin();

        $response = $this->withHeader('X-Auth-Token', $admin->api_token)
            ->patchJson("/api/admin/rooms/{$room->id}", [
                'name' => 'Sala Original',
                'location' => 'Novo Local',
            ]);

        $response->assertOk()
            ->assertJsonPath('room.name', 'Sala Original')
            ->assertJsonPath('room.location', 'Novo Local');
    }

    #[Test]
    public function admin_can_inactivate_room(): void
    {
        $room = Room::factory()->create(['active' => true]);
        $admin = $this->createAdmin();

        $response = $this->withHeader('X-Auth-Token', $admin->api_token)
            ->patchJson("/api/admin/rooms/{$room->id}/inactive");

        $response->assertOk();
        $this->assertFalse($room->fresh()->active);
    }

    #[Test]
    public function technician_can_list_but_not_create_rooms(): void
    {
        $technician = $this->createTechnician();

        $this->withHeader('X-Auth-Token', $technician->api_token)
            ->getJson('/api/rooms')
            ->assertOk();

        $this->withHeader('X-Auth-Token', $technician->api_token)
            ->postJson('/api/rooms', ['name' => 'Technician Room'])
            ->assertForbidden();
    }

    #[Test]
    public function regular_user_cannot_list_rooms(): void
    {
        $user = $this->createRegularUser();

        $this->withHeader('X-Auth-Token', $user->api_token)
            ->getJson('/api/rooms')
            ->assertForbidden();
    }

    #[Test]
    public function guest_cannot_access_room_endpoints(): void
    {
        $this->getJson('/api/admin/rooms')->assertUnauthorized();
        $this->postJson('/api/admin/rooms', ['name' => 'Room'])->assertUnauthorized();
    }
}
