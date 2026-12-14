<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\AssignOperatingCalendarAction;
use App\Http\Requests\AssignOperatingCalendarRequest;
use App\Models\Equipment;
use App\Models\Operating\EquipmentOperatingCalendarAssignment;
use App\Models\Operating\OperatingCalendar;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

/**
 * Operating calendar assignments of one equipment item.
 *
 * Administrators assign; technicians and administrators read. History is
 * never rewritten.
 */
final class EquipmentOperatingCalendarController extends Controller
{
    /**
     * @return array<string, mixed>
     */
    private function serialize(EquipmentOperatingCalendarAssignment $assignment): array
    {
        return [
            'id' => $assignment->id,
            'equipment_id' => $assignment->equipment_id,
            'operating_calendar_id' => $assignment->operating_calendar_id,
            'calendar_name' => $assignment->calendar?->name,
            'effective_from' => $assignment->effective_from->toDateString(),
            'effective_to' => $assignment->effective_to?->toDateString(),
            'assigned_by' => $assignment->assigned_by,
            'created_at' => $assignment->created_at?->toIso8601String(),
        ];
    }

    #[OA\Get(
        path: '/equipments/{equipment}/operating-calendar',
        tags: ['Equipment'],
        summary: 'Current operating calendar assignment and history',
        security: [['X-Auth-Token' => []], ['BearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'equipment', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Current assignment, history and whether the user may manage'),
            new OA\Response(response: 403, description: 'Forbidden'),
        ]
    )]
    public function show(Request $request, Equipment $equipment): JsonResponse
    {
        $this->authorize('view', $equipment);

        $current = $equipment->operatingCalendarAssignmentOn(today()->toDateString());

        $history = $equipment->operatingCalendarAssignments()
            ->with('calendar')
            ->reorder()
            ->orderByDesc('effective_from')
            ->limit(50)
            ->get();

        return response()->json([
            'equipment_id' => $equipment->id,
            'configured' => $current !== null,
            'current' => $current !== null ? $this->serialize($current->load('calendar')) : null,
            'history' => $history->map(fn (EquipmentOperatingCalendarAssignment $assignment): array => $this->serialize($assignment))->values(),
            'can_manage' => $request->user()?->can('manage', OperatingCalendar::class) ?? false,
        ]);
    }

    #[OA\Post(
        path: '/equipments/{equipment}/operating-calendar',
        tags: ['Equipment'],
        summary: 'Assign an operating calendar (now or future-effective)',
        security: [['X-Auth-Token' => []], ['BearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'equipment', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 201, description: 'Assignment created'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 422, description: 'Validation error or overlapping assignment'),
        ]
    )]
    public function assign(AssignOperatingCalendarRequest $request, Equipment $equipment): JsonResponse
    {
        $this->authorize('manage', OperatingCalendar::class);

        $calendarId = $request->validated('operating_calendar_id');
        $calendar = OperatingCalendar::query()->findOrFail(is_numeric($calendarId) ? (int) $calendarId : 0);

        $assignment = app(AssignOperatingCalendarAction::class)->execute(
            $equipment,
            $calendar,
            is_string($request->validated('effective_from')) ? $request->validated('effective_from') : now()->toDateString(),
            $this->authenticatedUser($request),
        );

        return response()->json([
            'message' => __('ui.saved_success'),
            'assignment' => $this->serialize($assignment->load('calendar')),
        ], 201);
    }
}
