<?php

namespace Tests\Unit\Models;

use App\Enums\UserRoleEnum;
use App\Models\Ticket;
use App\Models\TicketStatus;
use App\Models\TicketWorkflowHistory;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TicketWorkflowHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_workflow_history_relationships()
    {
        $ticket = Ticket::factory()->create();
        $statusA = TicketStatus::factory()->create(['name' => 'Open']);
        $statusB = TicketStatus::factory()->create(['name' => 'Ongoing']);
        $techProfile = UserProfile::firstOrCreate(['name' => UserRoleEnum::Technician->value]);
        $technician = User::factory()->create(['profile_id' => $techProfile->id]);

        $history = TicketWorkflowHistory::create([
            'ticket_id' => $ticket->id,
            'origin_status_id' => $statusA->id,
            'destination_status_id' => $statusB->id,
            'technician_id' => $technician->id,
            'comment' => 'Work start',
        ]);

        $this->assertEquals($ticket->id, $history->ticket->id);
        $this->assertEquals($statusA->id, $history->originStatus->id);
        $this->assertEquals($statusB->id, $history->destinationStatus->id);
        $this->assertEquals($technician->id, $history->technician->id);
        $this->assertEquals('Work start', $history->comment);
    }
}
