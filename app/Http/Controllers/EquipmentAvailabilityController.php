<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\PreviewOperatingScheduleRequest;
use App\Models\Equipment;
use App\Services\EquipmentAvailabilityCalculator;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use OpenApi\Attributes as OA;

/**
 * Equipment availability for a date range, calculated server-side from the
 * operating calendar and recorded downtime (no client-supplied intervals).
 */
final class EquipmentAvailabilityController extends Controller
{
    #[OA\Get(
        path: '/equipments/{equipment}/availability',
        tags: ['Equipment'],
        summary: 'Calculate equipment availability for a date range',
        security: [['X-Auth-Token' => []], ['BearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'equipment', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'from', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'to', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Availability status, planned/downtime/available minutes, percentage (null unless calculated) and intervals'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 422, description: 'Invalid or too large range'),
        ]
    )]
    public function preview(PreviewOperatingScheduleRequest $request, Equipment $equipment, EquipmentAvailabilityCalculator $calculator): JsonResponse
    {
        $this->authorize('view', $equipment);

        $fromInput = $request->validated('from');
        $toInput = $request->validated('to');
        $from = Carbon::parse(is_string($fromInput) ? $fromInput : 'now');
        $to = Carbon::parse(is_string($toInput) ? $toInput : 'now');

        try {
            $result = $calculator->calculate($equipment, $from, $to);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages([
                'to' => __('validation.the_date_range_cannot_exceed_400_days'),
            ]);
        }

        return response()->json([
            'equipment_id' => $equipment->id,
            'from' => $from->toIso8601String(),
            'to' => $to->toIso8601String(),
            ...$result,
        ]);
    }
}
