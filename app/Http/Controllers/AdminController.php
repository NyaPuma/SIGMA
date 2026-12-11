<?php

namespace App\Http\Controllers;

use App\Actions\ApproveBudgetAction;
use App\Actions\CreatePreventiveTicketAction;
use App\DTOs\BudgetDecisionData;
use App\Enums\BudgetStatusEnum;
use App\Http\Requests\BudgetDecisionRequest;
use App\Http\Requests\StorePreventiveRequest;
use App\Http\Resources\TicketResource;
use App\Models\Ticket;
use Illuminate\Http\JsonResponse;
use OpenApi\Attributes as OA;

final class AdminController extends Controller
{
    public function __construct(
        private readonly ApproveBudgetAction $approveBudgetAction,
        private readonly CreatePreventiveTicketAction $createPreventiveAction,
    ) {}

    /**
     * Approves or rejects the budget associated with a ticket.
     */
    public function approveBudget(BudgetDecisionRequest $request, Ticket $ticket): JsonResponse
    {
        // 1. Authorization via Policy
        $this->authorize('approveBudget', $ticket);

        $admin = $this->authenticatedUser($request);

        // 2. Execute the budget approval/rejection action
        $updatedTicket = $this->approveBudgetAction->execute(
            $ticket,
            $admin,
            BudgetDecisionData::fromRequest($request->validated())
        );

        // 3. Validate status and set the formatted message with i18n
        $isApproved = BudgetStatusEnum::normalize($updatedTicket->budget_status) === BudgetStatusEnum::Approved;
        $message = $isApproved
            ? __('tickets.budget_approved_ticket_unlocked_for_intervention')
            : __('common.budget_rejected_repair_aborted');

        $updatedTicket->loadMissing(['equipment', 'room', 'technician', 'status']);

        return response()->json([
            'message' => $message,
            'ticket' => new TicketResource($updatedTicket),
        ]);
    }

    /**
     * Creates a new preventive maintenance ticket.
     */
    #[OA\Post(
        path: '/admin/preventive',
        tags: ['Admin'],
        summary: 'Create preventive maintenance ticket',
        security: [['X-Auth-Token' => []], ['BearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['title', 'scheduled_at'],
                properties: [
                    new OA\Property(property: 'title', type: 'string'),
                    new OA\Property(property: 'description', type: 'string'),
                    new OA\Property(property: 'scheduled_at', type: 'string', format: 'date-time'),
                    new OA\Property(property: 'technician_id', type: 'integer'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Preventive ticket created'),
            new OA\Response(response: 422, description: 'Validation error'),
        ]
    )]
    public function storePreventive(StorePreventiveRequest $request): JsonResponse
    {
        // 1. Authorization via Policy (verification in Model class)
        $this->authorize('createPreventive', Ticket::class);

        $admin = $this->authenticatedUser($request);

        // 2. Execute the preventive ticket creation with validated data
        /** @var array{title: string, description?: string|null, technician_id?: int|string|null} $data */
        $data = $request->validated();
        $technicianId = $data['technician_id'] ?? null;

        $ticket = $this->createPreventiveAction->execute(
            admin: $admin,
            title: $data['title'],
            description: $data['description'] ?? null,
            technician: is_numeric($technicianId) ? (int) $technicianId : null,
            scheduledAt: $request->date('scheduled_at')
        );

        $ticket->loadMissing(['equipment', 'room', 'technician', 'status']);

        return response()->json([
            'message' => __('messages.preventive_ticket_created_successfully'),
            'ticket' => new TicketResource($ticket),
        ], 201);
    }
}
