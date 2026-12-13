<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\RecordEquipmentMeterReadingAction;
use App\Actions\ResetEquipmentMeterAction;
use App\Enums\EquipmentMeterResetReasonEnum;
use App\Enums\EquipmentMeterTypeEnum;
use App\Http\Requests\ResetEquipmentMeterRequest;
use App\Http\Requests\StoreEquipmentMeterReadingRequest;
use App\Http\Resources\EquipmentMeterReadingResource;
use App\Http\Resources\EquipmentMeterResetResource;
use App\Models\Equipment;
use App\Models\EquipmentMeterReading;
use App\Models\EquipmentMeterReset;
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
        private readonly ResetEquipmentMeterAction $resetMeter,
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

        $resets = EquipmentMeterReset::query()
            ->where('equipment_id', $equipment->id)
            ->orderByDesc('recorded_at')
            ->orderByDesc('id')
            ->limit(20)
            ->get();

        $resetUserIds = $resets->pluck('recorded_by')->filter()->unique()->values()->all();

        if ($resetUserIds !== []) {
            /** @var array<int, string> $resetNames */
            $resetNames = User::query()->whereIn('id', $resetUserIds)->pluck('name', 'id')->all();

            $resets->each(function (EquipmentMeterReset $reset) use ($resetNames): void {
                $recordedBy = $reset->recorded_by;
                $reset->setAttribute('recorded_by_name', $recordedBy !== null ? ($resetNames[$recordedBy] ?? null) : null);
            });
        }

        return response()->json([
            'current' => $latest,
            'readings' => EquipmentMeterReadingResource::collection($readings)->response()->getData(true),
            'resets' => EquipmentMeterResetResource::collection($resets),
            'can_record' => $request->user()?->can('recordMeterReading', $equipment) ?? false,
            'can_reset' => $request->user()?->can('resetMeter', $equipment) ?? false,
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

    /**
     * Resets, replaces or registers a rollover of a physical meter.
     */
    #[OA\Post(
        path: '/equipments/{equipment}/meter-readings/reset',
        tags: ['Equipment'],
        summary: 'Reset, replace or register a rollover of an equipment meter',
        security: [['X-Auth-Token' => []], ['BearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'equipment', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['meter_type', 'baseline_value', 'reason'],
                properties: [
                    new OA\Property(property: 'meter_type', type: 'string', enum: ['usage_hours', 'cycles']),
                    new OA\Property(property: 'baseline_value', type: 'string', example: '0', description: 'Initial value of the new physical meter'),
                    new OA\Property(property: 'reason', type: 'string', enum: ['replacement', 'hardware_reset', 'counter_rollover']),
                    new OA\Property(property: 'notes', type: 'string', maxLength: 500),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Meter generation created; cumulative usage unchanged'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 422, description: 'Validation error or no baseline reading yet'),
        ]
    )]
    public function reset(ResetEquipmentMeterRequest $request, Equipment $equipment): JsonResponse
    {
        $this->authorize('resetMeter', $equipment);

        /** @var string $meterType */
        $meterType = $request->validated('meter_type');
        /** @var string $baseline */
        $baseline = $request->validated('baseline_value');
        /** @var string $reason */
        $reason = $request->validated('reason');
        /** @var string|null $notes */
        $notes = $request->validated('notes');

        $event = $this->resetMeter->execute(
            $equipment,
            EquipmentMeterTypeEnum::from($meterType),
            $baseline,
            EquipmentMeterResetReasonEnum::from($reason),
            $this->authenticatedUser($request),
            $notes,
        );

        $event->setAttribute('recorded_by_name', $this->authenticatedUser($request)->name);

        return response()->json([
            'message' => __('messages.meter_reset_recorded_successfully'),
            'reset' => new EquipmentMeterResetResource($event),
        ], 201);
    }
}
