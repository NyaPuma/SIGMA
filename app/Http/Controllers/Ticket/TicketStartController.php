<?php

namespace App\Http\Controllers\Ticket;

use App\Concerns\NotifiesTicketStatusChange;
use App\Enums\TicketStatusEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\StartTicketRequest;
use App\Http\Resources\TicketResource;
use App\Models\Ticket;
use App\Services\NotificationService;
use App\Services\TicketWorkflowService;
use Illuminate\Http\JsonResponse;

final class TicketStartController extends Controller
{
    use NotifiesTicketStatusChange;

    public function __construct(
        private readonly TicketWorkflowService $workflowService,
        private readonly NotificationService $notificationService,
    ) {}

    /**
     * Starts the intervention on a ticket (changes status to In Progress).
     */
    public function __invoke(StartTicketRequest $request, Ticket $ticket): JsonResponse
    {
        // 1. Centralized authorization via Laravel Policy
        $this->authorize('start', $ticket);

        $user = $this->authenticatedUser($request);

        // 2. Eligible state validation for starting
        if (! $ticket->hasStatus(TicketStatusEnum::Open)) {
            return response()->json([
                'message' => __('tickets.only_tickets_in_the_open_state_can_be_started_2'),
            ], 422);
        }

        $oldStatus = $ticket->status;
        $force = $request->boolean('force');
        $higherPriority = $this->workflowService->findHigherPriorityTickets($ticket);

        // 3. Check for higher priority pending tickets
        if ($higherPriority['has_higher'] && ! $force) {
            $msg = __('tickets.there_are_total_higher_priority_ticket_s_to_be_answered', [
                'total' => $higherPriority['total'],
            ]);

            if ($higherPriority['assigned_to_user'] > 0) {
                $msg .= ' '.__('common.of_these_assigned_are_assigned_to_you', [
                    'assigned' => $higherPriority['assigned_to_user'],
                ]);
            }

            $msg .= ' '.__('common.it_is_recommended_to_resolve_the_most_urgent_ones_first');

            return response()->json([
                'warning' => true,
                'message' => $msg,
                'urgent_tickets_count' => $higherPriority['total'],
                'my_urgent_tickets_count' => $higherPriority['assigned_to_user'],
                'current_priority' => $ticket->priority,
                'can_force' => true,
            ], 409);
        }

        // 4. Delegate assignment and repair start to the workflow service
        $this->workflowService->startRepair($ticket, $user);

        // 5. Notify about priority override if applicable
        if ($force && $higherPriority['has_higher']) {
            $this->notificationService->notifyPriorityOverride(
                $ticket,
                $user,
                max($higherPriority['total'], $higherPriority['assigned_to_user'])
            );
        }

        // 6. Notify the owner and the technician about the status change
        $this->notifyStatusChange($ticket, $oldStatus, TicketStatusEnum::InProgress);

        $ticket->loadMissing(['equipment', 'room', 'technician', 'status']);

        return response()->json([
            'message' => __('messages.intervention_started_successfully'),
            'overridden' => $force && $higherPriority['has_higher'],
            'ticket' => new TicketResource($ticket),
        ]);
    }
}
