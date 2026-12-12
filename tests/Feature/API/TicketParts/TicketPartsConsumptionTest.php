<?php

declare(strict_types=1);

namespace Tests\Feature\API\TicketParts;

use App\Enums\StockMovementTypeEnum;
use App\Enums\TicketStatusEnum;
use App\Models\Part;
use App\Models\StockMovement;
use App\Models\Ticket;
use App\Models\TicketStatus;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use Tests\Base\FeatureTestCase;
use Tests\Concerns\CreatesTickets;

final class TicketPartsConsumptionTest extends FeatureTestCase
{
    use CreatesTickets;

    private User $technician;

    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();

        $this->technician = $this->createTechnician();
        $this->ticket = $this->createTicket(['assigned_to' => $this->technician->id]);
        $this->ticket->update([
            'status_id' => TicketStatus::where('name', TicketStatusEnum::InProgress->value)->value('id'),
        ]);
        $this->ticket->refresh();
    }

    /**
     * @param  array<int, array{part_id: int, quantity: int}>  $items
     */
    private function consume(array $items, string $key = 'key-1', ?User $user = null): TestResponse
    {
        return $this->withHeader('X-Auth-Token', (string) ($user ?? $this->technician)->api_token)
            ->postJson("/tickets/{$this->ticket->id}/parts/consume", [
                'items' => $items,
                'idempotency_key' => $key,
            ]);
    }

    private function returnPart(int $partId, int $quantity, string $key = 'ret-1'): TestResponse
    {
        return $this->withHeader('X-Auth-Token', (string) $this->technician->api_token)
            ->postJson("/tickets/{$this->ticket->id}/parts/return", [
                'part_id' => $partId,
                'quantity' => $quantity,
                'idempotency_key' => $key,
            ]);
    }

    public function test_consumption_reduces_stock_and_records_a_traceable_out_movement(): void
    {
        $part = Part::factory()->create(['current_stock' => 10, 'cost_price' => 7.5]);

        $this->consume([['part_id' => $part->id, 'quantity' => 3]])
            ->assertCreated()
            ->assertJsonPath('total_cost', 22.5);

        $this->assertSame(7, $part->fresh()->current_stock);

        $movement = StockMovement::where('ticket_id', $this->ticket->id)->sole();
        $this->assertSame(StockMovementTypeEnum::Out->value, $movement->movement_type);
        $this->assertSame(3, (int) $movement->quantity);
        $this->assertSame($part->id, (int) $movement->part_id);
        $this->assertSame($this->ticket->equipment_id, $movement->equipment_id);
        $this->assertSame($this->technician->id, (int) $movement->user_id);
        $this->assertSame(7.5, (float) $movement->unit_price_snapshot);
    }

    public function test_a_batch_is_atomic_and_one_invalid_item_rolls_back_everything(): void
    {
        $valid = Part::factory()->create(['current_stock' => 10]);
        $short = Part::factory()->create(['current_stock' => 1]);

        $this->consume([
            ['part_id' => $valid->id, 'quantity' => 2],
            ['part_id' => $short->id, 'quantity' => 5],
        ])->assertUnprocessable();

        $this->assertSame(10, $valid->fresh()->current_stock);
        $this->assertSame(1, $short->fresh()->current_stock);
        $this->assertSame(0, StockMovement::where('ticket_id', $this->ticket->id)->count());
    }

    public function test_stock_can_never_go_negative(): void
    {
        $part = Part::factory()->create(['current_stock' => 2]);

        $this->consume([['part_id' => $part->id, 'quantity' => 3]])->assertUnprocessable();

        $this->assertSame(2, $part->fresh()->current_stock);
    }

    public function test_an_inactive_part_is_rejected(): void
    {
        $part = Part::factory()->create(['current_stock' => 10, 'active' => false]);

        $this->consume([['part_id' => $part->id, 'quantity' => 1]])->assertUnprocessable();

        $this->assertSame(10, $part->fresh()->current_stock);
    }

    public function test_the_same_idempotency_key_never_consumes_twice(): void
    {
        $part = Part::factory()->create(['current_stock' => 10]);

        $this->consume([['part_id' => $part->id, 'quantity' => 4]], 'same-key')->assertCreated();
        $this->consume([['part_id' => $part->id, 'quantity' => 4]], 'same-key')->assertCreated();

        $this->assertSame(6, $part->fresh()->current_stock);
        $this->assertSame(1, StockMovement::where('ticket_id', $this->ticket->id)->count());
    }

    public function test_a_different_key_consumes_again(): void
    {
        $part = Part::factory()->create(['current_stock' => 10]);

        $this->consume([['part_id' => $part->id, 'quantity' => 2]], 'key-a')->assertCreated();
        $this->consume([['part_id' => $part->id, 'quantity' => 2]], 'key-b')->assertCreated();

        $this->assertSame(6, $part->fresh()->current_stock);
        $this->assertSame(2, StockMovement::where('ticket_id', $this->ticket->id)->count());
    }

    public function test_return_restores_stock_and_keeps_the_original_movement(): void
    {
        $part = Part::factory()->create(['current_stock' => 10, 'cost_price' => 5]);

        $this->consume([['part_id' => $part->id, 'quantity' => 4]])->assertCreated();
        $this->returnPart($part->id, 2)->assertOk();

        $this->assertSame(8, $part->fresh()->current_stock);

        $types = StockMovement::where('ticket_id', $this->ticket->id)->orderBy('id')->pluck('movement_type')->all();
        $this->assertSame([StockMovementTypeEnum::Out->value, StockMovementTypeEnum::Return->value], $types);

        // The effective parts cost is reduced by the returned value.
        $summary = $this->withHeader('X-Auth-Token', (string) $this->technician->api_token)
            ->getJson("/tickets/{$this->ticket->id}/parts")
            ->assertOk()
            ->json();
        $this->assertSame(10.0, (float) $summary['total_cost']);
    }

    public function test_a_return_cannot_exceed_the_remaining_consumed_quantity(): void
    {
        $part = Part::factory()->create(['current_stock' => 10]);

        $this->consume([['part_id' => $part->id, 'quantity' => 3]])->assertCreated();

        $this->returnPart($part->id, 2, 'ret-a')->assertOk();
        $this->returnPart($part->id, 2, 'ret-b')->assertUnprocessable();

        // 10 - 3 consumed + 2 returned
        $this->assertSame(9, $part->fresh()->current_stock);
    }

    public function test_a_repeated_return_does_not_return_stock_twice(): void
    {
        $part = Part::factory()->create(['current_stock' => 10]);

        $this->consume([['part_id' => $part->id, 'quantity' => 4]])->assertCreated();
        $this->returnPart($part->id, 2, 'ret-same')->assertOk();
        $this->returnPart($part->id, 2, 'ret-same')->assertOk();

        $this->assertSame(8, $part->fresh()->current_stock);
        $this->assertSame(1, StockMovement::where('ticket_id', $this->ticket->id)->where('movement_type', StockMovementTypeEnum::Return->value)->count());
    }

    public function test_duplicate_part_ids_in_one_batch_are_rejected_by_validation(): void
    {
        $part = Part::factory()->create(['current_stock' => 10]);

        $this->consume([
            ['part_id' => $part->id, 'quantity' => 1],
            ['part_id' => $part->id, 'quantity' => 2],
        ])->assertUnprocessable()->assertJsonValidationErrors('items.0.part_id');

        $this->assertSame(10, $part->fresh()->current_stock);
    }
}
