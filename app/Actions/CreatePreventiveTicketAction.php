<?php

namespace App\Actions;

use App\Enums\TicketPriorityEnum;
use App\Enums\TicketStatusEnum;
use App\Models\Ticket;
use App\Models\User;
use App\Services\TicketStatusService;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final readonly class CreatePreventiveTicketAction
{
    public function __construct(
        private TicketStatusService $statusService,
    ) {}

    /**
     * @param  User|int|null  $admin  creator; null for system-generated tickets
     *                                (the tickets table accepts a null reporter,
     *                                like public QR tickets)
     */
    public function execute(
        User|int|null $admin,
        string $title,
        ?string $description = null,
        User|int|null $technician = null,
        CarbonInterface|string|null $scheduledAt = null,
        ?int $equipmentId = null,
        ?string $source = null,
    ): Ticket {
        $openStatusId = $this->statusService->getByName(TicketStatusEnum::Open);

        $resolvedTechnician = $this->resolveTechnician($technician);
        $creator = $this->resolveCreator($admin);

        return DB::connection('maintenance')->transaction(function () use ($creator, $title, $description, $resolvedTechnician, $openStatusId, $scheduledAt, $equipmentId, $source) {
            $ticket = Ticket::create([
                'user_id' => $creator?->id,
                'equipment_id' => $equipmentId,
                'assigned_to' => $resolvedTechnician?->id,
                'title' => trim($title),
                'description' => $description ? trim($description) : 'Scheduled preventive maintenance.',
                'priority' => TicketPriorityEnum::Medium->value,
                'status_id' => $openStatusId,
                'opened_at' => now(),
                'scheduled_at' => $scheduledAt ? Carbon::parse($scheduledAt) : now(),
                'scheduled' => true,
                'source' => $source ?? 'web',
            ]);

            return $ticket->load(['technician', 'status', 'user']);
        });
    }

    /**
     * A configured creator must exist and be an active administrator; it is
     * never silently replaced by an arbitrary user.
     */
    private function resolveCreator(User|int|null $admin): ?User
    {
        if ($admin === null) {
            return null;
        }

        $user = $admin instanceof User ? $admin : User::find($admin);

        if (! $user instanceof User || ! $user->active || ! $user->isAdmin()) {
            throw new \InvalidArgumentException('The preventive ticket creator must be an active administrator.');
        }

        return $user;
    }

    private function resolveTechnician(User|int|null $technician): ?User
    {
        if ($technician === null) {
            return null;
        }

        if ($technician instanceof User) {
            return $technician->isTechnician() ? $technician : null;
        }

        $user = User::find($technician);

        return ($user && $user->isTechnician()) ? $user : null;
    }
}
