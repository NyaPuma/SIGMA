<?php

namespace Database\Seeders;

use App\Enums\TicketStatusEnum;
use App\Models\TicketStatus;
use App\Models\TicketType;
use Illuminate\Database\Seeder;

class TicketLookupSeeder extends Seeder
{
    public function run(): void
    {
        $hardware = $this->ensureType('HARDWARE', 'Hardware', 'Physical problems in computers, printers, peripherals or components.');
        $software = $this->ensureType('SOFTWARE', 'Software', 'Problems with the operating system, applications, licenses or slow software.');
        $network = $this->ensureType('NETWORK', 'Network / Internet', 'Connection failures, cabling, Wi-Fi, routers or local server access.');

        $this->ensureStatus('OPEN', TicketStatusEnum::Open->value, 'Ticket registered successfully and awaiting triage or technician assignment.', null);
        $this->ensureStatus('IN_PROGRESS', TicketStatusEnum::InProgress->value, 'The fault is being analyzed or repaired by the responsible technician.', null);
        $this->ensureStatus('CLOSED', TicketStatusEnum::Closed->value, 'The intervention is complete and the problem is considered resolved.', null);
        $this->ensureStatus('WAITING_PARTS', 'waiting_parts', 'The physical repair is on hold until the required components arrive.', $hardware->id);
        $this->ensureStatus('CANCELLED', TicketStatusEnum::Cancelled->value, 'The user cancelled the ticket before the intervention started.', null);
        $this->ensureStatus('PENDING_BUDGET', TicketStatusEnum::PendingBudget->value, 'The repair is awaiting budget approval from management.', null);
        $this->ensureStatus('REJECTED', TicketStatusEnum::Rejected->value, 'The budget request was rejected and the process did not continue.', null);

        $this->ensureStatus('UNDER_REVIEW', 'under_review', 'Supplementary validation state for tickets with incomplete information.', $software->id);
        $this->ensureStatus('NO_NETWORK', 'no_network', 'State used to report temporary connectivity failures.', $network->id);
    }

    private function ensureType(string $code, string $name, string $description): TicketType
    {
        return TicketType::updateOrCreate(
            ['name' => $name],
            ['code' => $code, 'description' => $description]
        );
    }

    private function ensureStatus(string $code, string $name, string $description, ?int $typeId): TicketStatus
    {
        return TicketStatus::updateOrCreate(
            ['name' => $name],
            ['code' => $code, 'description' => $description, 'type_id' => $typeId]
        );
    }
}
