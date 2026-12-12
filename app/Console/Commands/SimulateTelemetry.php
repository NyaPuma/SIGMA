<?php

namespace App\Console\Commands;

use App\Enums\TicketPriorityEnum;
use App\Enums\TicketStatusEnum;
use App\Enums\UserRoleEnum;
use App\Models\Equipment;
use App\Models\Ticket;
use App\Models\User;
use App\Services\TicketStatusService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Telemetry simulation command for preventive maintenance.
 * Generates automatic fault tickets based on random equipment anomalies.
 */
class SimulateTelemetry extends Command
{
    protected $signature = 'telemetry:simulate
                            {--equipments=3 : Maximum number of equipment to check per run}
                            {--probability=30 : Probability percentage of an anomaly (0-100)}
                            {--dry-run : Runs the simulation without persisting tickets to the database}';

    protected $description = 'Development-only telemetry simulation: fabricates equipment anomalies to exercise the maintenance workflow (never scheduled).';

    /** @var list<array{title: string, description: string, priority: string}> */
    private array $anomalyTypes = [
        [
            'title' => 'Temperature above operational limit',
            'description' => 'The equipment temperature sensor recorded values above 85°C over a prolonged period. Inspection of the cooling system is recommended.',
            'priority' => TicketPriorityEnum::High->value,
        ],
        [
            'title' => 'Abnormal vibration detected',
            'description' => 'The accelerometer recorded vibration patterns outside normal parameters. This may indicate bearing wear or mechanical misalignment.',
            'priority' => TicketPriorityEnum::Medium->value,
        ],
        [
            'title' => 'High energy consumption',
            'description' => 'The monitoring system recorded electrical consumption 40% above expected over the last 6 hours. Possible motor fault or overheating.',
            'priority' => TicketPriorityEnum::Medium->value,
        ],
        [
            'title' => 'Pressure outside safety limits',
            'description' => 'The pressure sensor reported anomalous values. Immediate verification is required to avoid operational risks.',
            'priority' => TicketPriorityEnum::High->value,
        ],
        [
            'title' => 'Scheduled preventive maintenance alert',
            'description' => 'The equipment has reached the manufacturer-recommended preventive-maintenance interval (500 operating hours). Perform routine inspection.',
            'priority' => TicketPriorityEnum::Low->value,
        ],
    ];

    public function handle(TicketStatusService $statusService): int
    {
        if (! $this->simulationAllowed()) {
            $this->error('Telemetry simulation refused: it is a development utility that fabricates equipment anomalies.');
            $this->line('It never represents real equipment monitoring.');
            $this->line('Enable it with TELEMETRY_SIMULATION_ENABLED=true and run it in local or testing.');

            return self::FAILURE;
        }

        $maxEquipments = (int) $this->option('equipments');
        $probability = (int) $this->option('probability');
        $dryRun = (bool) $this->option('dry-run');

        $this->info('Starting telemetry simulation...');

        // Find the system administrator user
        $systemUser = User::whereHas('profile', fn ($q) => $q->where('name', UserRoleEnum::Admin->value))->first();

        if (! $systemUser) {
            $this->error('No administrator user found to attribute as the ticket author.');

            return self::FAILURE;
        }

        // Pre-fetch the Open status ID (resolves N+1)
        $openStatusId = $statusService->getByName(TicketStatusEnum::Open);

        // A ticket that is already being worked on still counts as unresolved: matching
        // only the Open status made the command open a second ticket for equipment whose
        // first one was In Progress or waiting on a budget.
        $activeStatusIds = array_map(
            fn (TicketStatusEnum $status) => $statusService->getByName($status),
            array_filter(TicketStatusEnum::cases(), fn (TicketStatusEnum $status) => $status->isActive()),
        );

        // Resolve unresolved-ticket equipment ids on the maintenance connection:
        // a withExists subquery would run from assets against maintenance.tickets.
        $equipmentIdsWithActiveTicket = Ticket::query()
            ->whereIn('status_id', $activeStatusIds)
            ->whereNotNull('equipment_id')
            ->distinct()
            ->pluck('equipment_id')
            ->all();

        $equipments = Equipment::where('active', true)
            ->inRandomOrder()
            ->limit($maxEquipments)
            ->get()
            ->each(fn (Equipment $equipment) => $equipment->setAttribute(
                'has_open_ticket',
                in_array($equipment->id, $equipmentIdsWithActiveTicket)
            ));

        if ($equipments->isEmpty()) {
            $this->warn('No active equipment found in the database.');

            return self::SUCCESS;
        }

        $ticketsCreated = 0;

        foreach ($equipments as $equipment) {
            // Avoids duplication by consulting the pre-loaded Eloquent attribute
            if ((bool) $equipment->getAttribute('has_open_ticket')) {
                $this->line("  ⏭  Equipment #{$equipment->id} ({$equipment->name}) already has an active ticket. Skipping.");

                continue;
            }

            // Anomaly probability test (0 to 100)
            if (random_int(1, 100) > $probability) {
                $this->line("  Equipment #{$equipment->id} ({$equipment->name}) without detected anomalies.");

                continue;
            }

            $anomaly = $this->anomalyTypes[random_int(0, count($this->anomalyTypes) - 1)];

            if ($dryRun) {
                $this->info("  [DRY-RUN] Would create Ticket for equip. #{$equipment->id} ({$equipment->name}): {$anomaly['title']}");
                $ticketsCreated++;

                continue;
            }

            DB::connection('maintenance')->transaction(function () use ($systemUser, $equipment, $anomaly, $openStatusId, &$ticketsCreated) {
                $ticket = Ticket::create([
                    'user_id' => $systemUser->id,
                    'equipment_id' => $equipment->id,
                    'room_id' => $equipment->room_id ?? null,
                    'title' => "[TELEMETRIA] {$anomaly['title']} — {$equipment->name}",
                    'description' => $anomaly['description']."\n\n".
                                     "Equipment: {$equipment->name}\n".
                                     "Equipment ID: #{$equipment->id}\n".
                                     'Anomaly date: '.now()->format('d/m/Y H:i:s')."\n".
                                     'Automatically generated by the telemetry system.',
                    'priority' => $anomaly['priority'],
                    'status_id' => $openStatusId,
                    'opened_at' => now(),
                ]);

                $ticketsCreated++;
                $this->info("  Ticket #{$ticket->id} created for equip. #{$equipment->id} ({$equipment->name}): {$anomaly['title']}");
            });
        }

        $prefix = $dryRun ? '[DRY-RUN] ' : '';
        $this->info("Simulation completed. {$prefix}{$ticketsCreated} maintenance ticket(s) generated.");

        return self::SUCCESS;
    }

    /**
     * The simulation needs an explicit opt-in and a development environment.
     * Production and staging are always refused, even with the flag set.
     */
    private function simulationAllowed(): bool
    {
        $allowed = config('telemetry.simulation.allowed_environments', ['local', 'testing']);
        $environments = is_array($allowed)
            ? array_values(array_filter($allowed, 'is_string'))
            : ['local', 'testing'];

        if ($environments === [] || ! app()->environment($environments)) {
            return false;
        }

        return (bool) config('telemetry.simulation.enabled', false);
    }
}
