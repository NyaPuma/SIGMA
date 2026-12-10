<?php

namespace Tests\Feature\Domain;

use App\Domain\Ticket\Queries\TopEntitiesQuery;
use App\Models\Equipment;
use App\Models\Room;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Base\DatabaseTestCase;
use Tests\Concerns\CreatesTickets;

class TopEntitiesQueryTest extends DatabaseTestCase
{
    use CreatesTickets;

    #[Test]
    public function it_returns_top_entities_without_joining_across_connections(): void
    {
        $technicianA = User::factory()->create(['name' => 'Ana Technician']);
        $technicianB = User::factory()->create(['name' => 'Bruno Technician']);

        $roomA = Room::factory()->create(['name' => 'Laboratory A']);
        $roomB = Room::factory()->create(['name' => 'Sala B']);

        $equipmentA = Equipment::factory()->create(['room_id' => $roomA->id, 'name' => 'Impressora A']);
        $equipmentB = Equipment::factory()->create(['room_id' => $roomB->id, 'name' => 'Laptop B']);

        $this->createTicket(['equipment_id' => $equipmentA->id, 'room_id' => $roomA->id, 'assigned_to' => $technicianA->id]);
        $this->createTicket(['equipment_id' => $equipmentA->id, 'room_id' => $roomA->id, 'assigned_to' => $technicianA->id]);
        $this->createTicket(['equipment_id' => $equipmentA->id, 'room_id' => $roomA->id, 'assigned_to' => $technicianA->id]);
        $this->createTicket(['equipment_id' => $equipmentB->id, 'room_id' => $roomB->id, 'assigned_to' => $technicianB->id]);

        $statements = [];
        DB::listen(function ($query) use (&$statements): void {
            $statements[] = ['connection' => $query->connectionName, 'sql' => strtolower($query->sql)];
        });

        $query = new TopEntitiesQuery(Ticket::query()->whereNull('tickets.deleted_at'));

        $equipments = $query->getTopEquipments();
        $rooms = $query->getTopRooms();
        $technicians = $query->getTopTechnicians();

        $this->assertEquals('Impressora A', $equipments->first()['name']);
        $this->assertEquals(3, $equipments->first()['total']);
        $this->assertEquals('interventions', $equipments->first()['subtitle']);

        $this->assertEquals('Laboratory A', $rooms->first()['name']);
        $this->assertEquals(3, $rooms->first()['total']);
        $this->assertEquals('tickets', $rooms->first()['subtitle']);

        $this->assertEquals('Ana Technician', $technicians->first()['name']);
        $this->assertEquals(3, $technicians->first()['total']);
        $this->assertEquals('actions', $technicians->first()['subtitle']);

        $this->assertNotEmpty($statements);

        foreach ($statements as $statement) {
            $this->assertContains($statement['connection'], ['maintenance', 'assets', 'core'], "Unexpected connection for SQL: {$statement['sql']}");
            $this->assertStringNotContainsString(' join ', $statement['sql'], "Cross-connection join: {$statement['sql']}");
        }
    }
}
