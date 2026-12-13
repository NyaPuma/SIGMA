<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\RecordEquipmentMeterReadingAction;
use App\Enums\EquipmentMeterTypeEnum;
use App\Http\Requests\StoreEquipmentMeterReadingRequest;
use App\Http\Resources\EquipmentMeterReadingResource;
use App\Models\Equipment;
use App\Models\EquipmentMeterReading;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

/**
 * Cumulative equipment meter readings (operating hours / cycles).
 *
 * Append-only: readings are listed and recorded, never updated or deleted.
 */
final class EquipmentMeterReadingController extends Controller
{
    public function __construct(
        private readonly RecordEquipmentMeterReadingAction $recordReading,
    ) {}

    /**
     * Latest reading of each meter type plus the paginated history.
     */
    #[OA\Get(
        path: '/equipments/{equipment}/meter-readings',
        tags: ['Equipment'],
        summary: 'List an equipment item meter readings',
        security: [['X-Auth-Token' => []], ['BearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'equipment', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'meter_type', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['usage_hours', 'cycles'])),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Latest readings, paginated history and whether the user may record'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 404, description: 'Equipment not found'),
        ]
    )]
    public function index(Request $request, Equipment $equipment): JsonResponse
    {
        $this->authorize('viewMeterReadings', $equipment);

        $meterTypeFilter = EquipmentMeterTypeEnum::normalize($request->query('meter_type'));

        $readingsQuery = EquipmentMeterReading::query()->where('equipment_id', $equipment->id);

        if ($meterTypeFilter !== null) {
            $readingsQuery->where('meter_type', $meterTypeFilter->value);
        }

        $readings = $readingsQuery
            ->orderByDesc('recorded_at')
            ->orderByDesc('id')
            ->paginate(10);

        $latest = [];

        foreach (EquipmentMeterTypeEnum::cases() as $meterType) {
            $reading = EquipmentMeterReading::query()
                ->where('equipment_id', $equipment->id)
                ->where('meter_type', $meterType->value)
                ->orderByDesc('recorded_at')
                ->orderByDesc('id')
                ->first();

            $latest[$meterType->value] = $reading instanceof EquipmentMeterReading
                ? (new EquipmentMeterReadingResource($reading))->resolve()
                : null;
        }

        // One batched core lookup for every user shown on this page.
        $userIds = collect($latest)->pluck('recorded_by')
            ->merge($readings->pluck('recorded_by'))
            ->filter()
            ->unique()
            ->values()
            ->all();

        /** @var array<int, string> $names */
        $names = User::query()->whereIn('id', $userIds)->pluck('name', 'id')->all();

        foreach ($latest as $type => $reading) {
            if ($reading === null) {
                continue;
            }

            $recordedBy = $reading['recorded_by'] ?? null;

            if (is_int($recordedBy) && isset($names[$recordedBy])) {
                $latest[$type]['recorded_by_name'] = $names[$recordedBy];
            }
        }

        $readings->through(function (EquipmentMeterReading $reading) use ($names): EquipmentMeterReading {
            $userId = $reading->recorded_by;
            $reading->setAttribute('recorded_by_name', $userId !== null ? ($names[$userId] ?? null) : null);

            return $reading;
        });

        return response()->json([
            'current' => $latest,
            'readings' => EquipmentMeterReadingResource::collection($readings)->response()->getData(true),
            'can_record' => $request->user()?->can('recordMeterReading', $equipment) ?? false,
        ]);
    }

    /**
     * Records a new cumulative reading.
     */
    #[OA\Post(
        path: '/equipments/{equipment}/meter-readings',
        tags: ['Equipment'],
        summary: 'Record an equipment meter reading',
        security: [['X-Auth-Token' => []], ['BearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'equipment', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['meter_type', 'value'],
                properties: [
                    new OA\Property(property: 'meter_type', type: 'string', enum: ['usage_hours', 'cycles']),
                    new OA\Property(property: 'value', type: 'string', example: '1250.50', description: 'Cumulative value: up to two decimals for usage_hours, a whole number for cycles'),
                    new OA\Property(property: 'notes', type: 'string', maxLength: 500),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Reading recorded'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 422, description: 'Validation error or a reading lower than the previous one'),
        ]
    )]
    public function store(StoreEquipmentMeterReadingRequest $request, Equipment $equipment): JsonResponse
    {
        $this->authorize('recordMeterReading', $equipment);

        /** @var string $meterType */
        $meterType = $request->validated('meter_type');
        /** @var string $value */
        $value = $request->validated('value');
        /** @var string|null $notes */
        $notes = $request->validated('notes');

        $reading = $this->recordReading->execute(
            $equipment,
            EquipmentMeterTypeEnum::from($meterType),
            $value,
            $this->authenticatedUser($request),
            $notes,
        );

        $reading->setAttribute('recorded_by_name', $this->authenticatedUser($request)->name);

        return response()->json([
            'message' => __('messages.meter_reading_recorded_successfully'),
            'reading' => new EquipmentMeterReadingResource($reading),
        ], 201);
    }
}
