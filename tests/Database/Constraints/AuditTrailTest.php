<?php

namespace Tests\Database\Constraints;

use App\Enums\TicketStatusEnum;
use App\Enums\UserRoleEnum;
use App\Models\Audit;
use App\Models\Ticket;
use App\Models\TicketStatus;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditTrailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedLookupData();
    }

    protected function seedLookupData(): void
    {
        TicketStatus::firstOrCreate(['name' => TicketStatusEnum::Open->value], ['code' => 'OPEN', 'description' => 'Open']);
        TicketStatus::firstOrCreate(['name' => TicketStatusEnum::InProgress->value], ['code' => 'IN_PROGRESS', 'description' => 'Em curso']);
        TicketStatus::firstOrCreate(['name' => TicketStatusEnum::Closed->value], ['code' => 'CLOSED', 'description' => 'Closed']);
        TicketStatus::firstOrCreate(['name' => TicketStatusEnum::Cancelled->value], ['code' => 'CANCELLED', 'description' => 'Canceled']);
        TicketStatus::firstOrCreate(['name' => TicketStatusEnum::PendingBudget->value], ['code' => 'PENDING_BUDGET', 'description' => 'Pending']);
        TicketStatus::firstOrCreate(['name' => TicketStatusEnum::Rejected->value], ['code' => 'REJECTED', 'description' => 'Refused']);
    }

    protected function createCommonUser(): User
    {
        $profile = UserProfile::firstOrCreate(['name' => UserRoleEnum::User->value]);
        $token = 'user-persist-token-'.uniqid();
        $user = User::factory()->create([
            'profile_id' => $profile->id,
            'api_token' => $token,
        ]);
        $user->raw_token = $token;

        return $user;
    }

    protected function asUserWithToken(User $user): static
    {
        return $this->withHeader('X-Auth-Token', $user->api_token)
            ->withHeader('Accept', 'application/json');
    }

    // ==========================================
    // SECTION 6: AUDIT TRAIL INTEGRITY
    // ==========================================

    public function test_ticket_creation_generates_audit_record(): void
    {
        $user = $this->createCommonUser();
        $this->asUserWithToken($user);

        $response = $this->postJson('/tickets', [
            'title' => 'Audit Trail Test',
            'description' => 'Should create audit',
            'priority' => 'low',
        ]);
        $ticketId = $response->json('ticket.id');

        $audit = Audit::where('auditable_type', Ticket::class)
            ->where('auditable_id', $ticketId)
            ->where('event', 'created')
            ->first();

        $this->assertNotNull($audit, 'Audit record should be created for ticket creation');
        $this->assertNotNull($audit->new_values);
    }

    public function test_ticket_update_generates_audit_record(): void
    {
        $user = $this->createCommonUser();
        $this->asUserWithToken($user);

        $response = $this->postJson('/tickets', [
            'title' => 'Audit Update Test',
            'description' => 'Will update',
            'priority' => 'low',
        ]);
        $ticketId = $response->json('ticket.id');

        $ticket = Ticket::find($ticketId);
        $ticket->update(['title' => 'Updated Title for Audit']);

        $audit = Audit::where('auditable_type', Ticket::class)
            ->where('auditable_id', $ticketId)
            ->where('event', 'updated')
            ->latest('id')
            ->first();

        $this->assertNotNull($audit, 'Audit record should be created for ticket update');
        $this->assertArrayHasKey('title', $audit->new_values);
    }
}
