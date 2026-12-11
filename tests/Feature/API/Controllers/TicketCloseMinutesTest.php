<?php

declare(strict_types=1);

namespace Tests\Feature\API\Controllers;

use App\Enums\TicketStatusEnum;
use App\Models\TicketStatus;
use Tests\Base\FeatureTestCase;
use Tests\Concerns\CreatesTickets;

/**
 * The technician completion form records the intervention duration.
 */
final class TicketCloseMinutesTest extends FeatureTestCase
{
    use CreatesTickets;

    private function inProgressTicketForTechnician(): array
    {
        $technician = $this->createTechnician();
        $ticket = $this->createTicket(['assigned_to' => $technician->id]);
        $ticket->update([
            'status_id' => TicketStatus::where('name', TicketStatusEnum::InProgress->value)->value('id'),
        ]);

        return [$technician, $ticket->refresh()];
    }

    public function test_the_simple_close_persists_minutes_spent(): void
    {
        [$technician, $ticket] = $this->inProgressTicketForTechnician();

        $this->withHeader('X-Auth-Token', (string) $technician->api_token)
            ->putJson("/technician/tickets/{$ticket->id}/close", [
                'minutes_spent' => 90,
                'cost' => 25,
                'technical_report' => 'Replaced the pump seal.',
            ])
            ->assertOk();

        $this->assertSame(90, (int) $ticket->fresh()->minutes_spent);
        $this->assertSame(25.0, (float) $ticket->fresh()->actual_cost);
    }

    public function test_the_final_close_persists_minutes_spent(): void
    {
        [$technician, $ticket] = $this->inProgressTicketForTechnician();

        $this->withHeader('X-Auth-Token', (string) $technician->api_token)
            ->postJson("/tickets/{$ticket->id}/close", [
                'actual_cost' => 40,
                'minutes_spent' => 45,
                'report' => 'Aligned the conveyor.',
                'force' => true,
            ])
            ->assertOk();

        $this->assertSame(45, (int) $ticket->fresh()->minutes_spent);
    }

    public function test_negative_minutes_are_rejected(): void
    {
        [$technician, $ticket] = $this->inProgressTicketForTechnician();

        $this->withHeader('X-Auth-Token', (string) $technician->api_token)
            ->putJson("/technician/tickets/{$ticket->id}/close", [
                'minutes_spent' => -5,
                'technical_report' => 'Report.',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('minutes_spent');
    }
}
