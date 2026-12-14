<?php

declare(strict_types=1);

namespace App\Http\Controllers\Ticket;

use App\Actions\RestoreEquipmentServiceAction;
use App\Actions\StartEquipmentDowntimeAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\RestoreEquipmentServiceRequest;
use App\Http\Requests\StoreEquipmentDowntimeRequest;
use App\Models\Equipment;
use App\Models\EquipmentDowntimePeriod;
use App\Models\Ticket;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

/**
 * Explicit equipment downtime periods for one ticket.
 *
 * The actual failure/restoration times are recorded separately from the ticket
 * lifecycle timestamps and from the system recording time.
 */
final class TicketDowntimeController extends Controller
{
    public function __construct(
        private readonly StartEquipmentDowntimeAction $startDowntime,
        private readonly RestoreEquipmentServiceAction $restoreService,
    ) {}

    #[OA\Get(
        path: '/tickets/{ticket}/downtime',
        tags: ['Tickets'],
        summary: 'List the downtime periods of a ticket',
        security: [['X-Auth-Token' => []], ['BearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'ticket', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Downtime periods (active first) and the equipment name'),
            new OA\Response(response: 403, description: 'Forbidden'),
        ]
    )]
    public function index(Request $request, Ticket $ticket): JsonResponse
    {
        $this->authorize('viewDowntime', $ticket);

        $periods = EquipmentDowntimePeriod::query()
            ->where('ticket_id', $ticket->id)
            ->with('events')
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $equipment = $ticket->equipment_id !== null ? Equipment::query()->find($ticket->equipment_id) : null;

        return response()->json([
            'equipment_id' => $ticket->equipment_id,
            'equipment_name' => $equipment?->name,
            'can_manage' => $request->user()?->can('manageDowntime', $ticket) ?? false,
            'active' => ($active = $periods->firstWhere('restored_at', null)) instanceof EquipmentDowntimePeriod
                ? $this->serialize($active)
                : null,
            'periods' => $periods->map(fn (EquipmentDowntimePeriod $period): array => $this->serialize($period))->values(),
        ]);
    }

    #[OA\Post(
        path: '/tickets/{ticket}/downtime',
        tags: ['Tickets'],
        summary: 'Register the start of equipment downtime',
        security: [['X-Auth-Token' => []], ['BearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'ticket', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: false,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'started_at', type: 'string', format: 'date-time', description: 'Actual failure time (defaults to now)'),
                    new OA\Property(property: 'notes', type: 'string', maxLength: 1000),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Downtime started'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 422, description: 'Validation error or an active downtime already exists'),
        ]
    )]
    public function store(StoreEquipmentDowntimeRequest $request, Ticket $ticket): JsonResponse
    {
        $this->authorize('manageDowntime', $ticket);

        $startedAt = $request->validated('started_at');
        $notes = $request->validated('notes');

        $period = $this->startDowntime->execute(
            $ticket,
            is_string($startedAt) ? $startedAt : null,
            $this->authenticatedUser($request),
            is_string($notes) ? $notes : null,
        );

        return response()->json([
            'message' => __('ui.saved_success'),
            'period' => $this->serialize($period->load('events')),
        ], 201);
    }

    #[OA\Post(
        path: '/tickets/{ticket}/downtime/restore',
        tags: ['Tickets'],
        summary: 'Register the restoration of service',
        security: [['X-Auth-Token' => []], ['BearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'ticket', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: false,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'restored_at', type: 'string', format: 'date-time', description: 'Actual restoration time (defaults to now)'),
                    new OA\Property(property: 'notes', type: 'string', maxLength: 1000),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Service restored'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 422, description: 'Validation error or no active downtime'),
        ]
    )]
    public function restore(RestoreEquipmentServiceRequest $request, Ticket $ticket): JsonResponse
    {
        $this->authorize('manageDowntime', $ticket);

        $restoredAt = $request->validated('restored_at');
        $notes = $request->validated('notes');

        $period = $this->restoreService->execute(
            $ticket,
            is_string($restoredAt) ? $restoredAt : null,
            $this->authenticatedUser($request),
            is_string($notes) ? $notes : null,
        );

        return response()->json([
            'message' => __('ui.saved_success'),
            'period' => $this->serialize($period->load('events')),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(EquipmentDowntimePeriod $period): array
    {
        return [
            'id' => $period->id,
            'ticket_id' => $period->ticket_id,
            'equipment_id' => $period->equipment_id,
            'started_at' => $period->started_at->toIso8601String(),
            'restored_at' => $period->restored_at?->toIso8601String(),
            'started_by' => $period->started_by,
            'restored_by' => $period->restored_by,
            'start_notes' => $period->start_notes,
            'restore_notes' => $period->restore_notes,
            'duration_minutes' => $period->durationMinutes(),
            'active' => $period->isActive(),
            'recorded_at' => $period->created_at?->toIso8601String(),
            'events' => $period->events->map(fn ($event): array => [
                'id' => $event->id,
                'event_type' => $event->event_type,
                'occurred_at' => $event->occurred_at->toIso8601String(),
                'recorded_at' => $event->recorded_at->toIso8601String(),
                'actor_id' => $event->actor_id,
                'notes' => $event->notes,
            ])->all(),
        ];
    }
}
