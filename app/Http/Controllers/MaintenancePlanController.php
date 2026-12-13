<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\MaintenancePlanActions;
use App\Enums\MaintenancePlanIntervalTypeEnum;
use App\Http\Requests\StoreMaintenancePlanRequest;
use App\Http\Requests\UpdateMaintenancePlanRequest;
use App\Http\Resources\MaintenancePlanResource;
use App\Models\Equipment;
use App\Models\EquipmentMeterReading;
use App\Models\MaintenancePlan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use OpenApi\Attributes as OA;

final class MaintenancePlanController extends Controller
{
    public function __construct(
        private readonly MaintenancePlanActions $maintenancePlanActions,
    ) {}

    /**
     * Paginated listing of preventive maintenance plans.
     */
    #[OA\Get(
        path: '/admin/maintenance-plans',
        tags: ['Admin Stock'],
        summary: 'List preventive maintenance plans',
        security: [['X-Auth-Token' => []], ['BearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'equipment_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Paginated list of plans'),
        ]
    )]
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', MaintenancePlan::class);

        $query = MaintenancePlan::query()->with(['equipment']);

        if ($request->filled('equipment_id')) {
            $query->where('equipment_id', (int) $request->query('equipment_id'));
        }

        $plans = $query->orderBy('name')->paginate(15);

        $this->attachMeterData($plans->getCollection());

        return response()->json([
            'plans' => MaintenancePlanResource::collection($plans),
            'pagination' => [
                'current_page' => $plans->currentPage(),
                'last_page' => $plans->lastPage(),
                'total' => $plans->total(),
            ],
        ]);
    }

    /**
     * Plan detail with associated parts.
     */
    #[OA\Get(
        path: '/admin/maintenance-plans/{plan}',
        tags: ['Admin Stock'],
        summary: 'Maintenance plan detail',
        security: [['X-Auth-Token' => []], ['BearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'plan', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Plan with associated equipment and parts'),
            new OA\Response(response: 404, description: 'Plan not found'),
        ]
    )]
    public function show(MaintenancePlan $plan): JsonResponse
    {
        $this->authorize('view', $plan);

        $this->attachMeterData(collect([$plan]));

        return response()->json([
            'plan' => new MaintenancePlanResource(
                $plan->load('equipment')
                    ->loadParts()
                    ->load([
                        'occurrences' => fn ($query) => $query->latest('due_date')->limit(20),
                        'meterOccurrences' => fn ($query) => $query->limit(20),
                    ])
            ),
        ]);
    }

    /**
     * Attaches the current meter value (and derived fields) to usage-based
     * plans with one assets query for the whole collection - no N+1.
     *
     * @param  Collection<int, MaintenancePlan>  $plans
     * @return Collection<int, MaintenancePlan>
     */
    private function attachMeterData(Collection $plans): Collection
    {
        $meterPlans = $plans->filter(fn (MaintenancePlan $plan): bool => $plan->requiresMeterReading());

        if ($meterPlans->isNotEmpty()) {
            $readings = EquipmentMeterReading::query()
                ->whereIn('equipment_id', $meterPlans->pluck('equipment_id')->unique()->values()->all())
                ->orderBy('recorded_at')
                ->orderBy('id')
                ->get()
                ->keyBy(static fn (EquipmentMeterReading $reading): string => $reading->equipment_id.':'.$reading->meter_type);

            foreach ($meterPlans as $plan) {
                $meterType = $plan->meterType();
                $reading = $meterType !== null ? $readings->get($plan->equipment_id.':'.$meterType->value) : null;

                if (! $reading instanceof EquipmentMeterReading) {
                    continue;
                }

                // Logical cumulative usage: continuous across meter replacements.
                $current = (string) ($reading->cumulative_value ?? $reading->value);
                $due = $plan->next_due_value;
                $plan->setAttribute('current_meter_value', $current);

                if (is_numeric($current) && is_numeric($due)) {
                    $remaining = bcsub($due, $current, 2);
                    $plan->setAttribute('remaining_value', bccomp($remaining, '0', 2) > 0 ? $remaining : '0.00');
                    $plan->setAttribute('is_meter_overdue', bccomp($current, $due, 2) >= 0 ? 1 : 0);
                }
            }
        }

        return $plans;
    }

    /**
     * Creates a new preventive maintenance plan.
     */
    #[OA\Post(
        path: '/admin/maintenance-plans',
        tags: ['Admin Stock'],
        summary: 'Create preventive maintenance plan',
        security: [['X-Auth-Token' => []], ['BearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['equipment_id', 'name', 'interval_type', 'interval_value'],
                properties: [
                    new OA\Property(property: 'equipment_id', type: 'integer'),
                    new OA\Property(property: 'name', type: 'string'),
                    new OA\Property(property: 'interval_type', type: 'string', enum: ['days', 'usage_hours', 'cycles']),
                    new OA\Property(property: 'interval_value', type: 'integer'),
                    new OA\Property(property: 'description', type: 'string'),
                    new OA\Property(property: 'active', type: 'boolean'),
                    new OA\Property(
                        property: 'parts',
                        type: 'array',
                        description: 'Plan parts',
                        items: new OA\Items(
                            type: 'object',
                            properties: [
                                new OA\Property(property: 'part_id', type: 'integer'),
                                new OA\Property(property: 'expected_quantity', type: 'integer'),
                            ]
                        )
                    ),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Plan created successfully'),
            new OA\Response(response: 422, description: 'Invalid data'),
        ]
    )]
    public function store(StoreMaintenancePlanRequest $request): JsonResponse
    {
        $this->authorize('create', MaintenancePlan::class);

        /** @var array{equipment_id: int|string, name: string, interval_type: string, interval_value: int|string, description?: string|null, active?: bool|int|string} $validated */
        $validated = $request->validated();

        $equipment = Equipment::query()->findOrFail((int) $validated['equipment_id']);

        $intervalType = MaintenancePlanIntervalTypeEnum::normalize($validated['interval_type'])
            ?? MaintenancePlanIntervalTypeEnum::Days;

        $plan = $this->maintenancePlanActions->create(
            equipment: $equipment,
            name: $validated['name'],
            intervalType: $intervalType,
            intervalValue: (int) $validated['interval_value'],
            description: $validated['description'] ?? null,
            active: (bool) ($validated['active'] ?? true),
            parts: $this->partsPayload($request),
        );

        return response()->json([
            'message' => __('messages.maintenance_plan_created_successfully'),
            'plan' => new MaintenancePlanResource($plan),
        ], 201);
    }

    /**
     * Updates a preventive maintenance plan.
     */
    #[OA\Patch(
        path: '/admin/maintenance-plans/{plan}',
        tags: ['Admin Stock'],
        summary: 'Update preventive maintenance plan',
        security: [['X-Auth-Token' => []], ['BearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'plan', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['equipment_id', 'name', 'interval_type', 'interval_value'],
                properties: [
                    new OA\Property(property: 'equipment_id', type: 'integer'),
                    new OA\Property(property: 'name', type: 'string'),
                    new OA\Property(property: 'interval_type', type: 'string', enum: ['days', 'usage_hours', 'cycles']),
                    new OA\Property(property: 'interval_value', type: 'integer'),
                    new OA\Property(property: 'description', type: 'string'),
                    new OA\Property(property: 'active', type: 'boolean'),
                    new OA\Property(
                        property: 'parts',
                        type: 'array',
                        items: new OA\Items(
                            type: 'object',
                            properties: [
                                new OA\Property(property: 'part_id', type: 'integer'),
                                new OA\Property(property: 'expected_quantity', type: 'integer'),
                            ]
                        )
                    ),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Plan updated successfully'),
            new OA\Response(response: 422, description: 'Invalid data'),
        ]
    )]
    public function update(UpdateMaintenancePlanRequest $request, MaintenancePlan $plan): JsonResponse
    {
        $this->authorize('update', $plan);

        /** @var array{equipment_id?: int|string|null, name: string, interval_type: string, interval_value: int|string, description?: string|null, active?: bool|int|string} $validated */
        $validated = $request->validated();

        $intervalType = MaintenancePlanIntervalTypeEnum::normalize($validated['interval_type'])
            ?? MaintenancePlanIntervalTypeEnum::Days;

        $plan = $this->maintenancePlanActions->update(
            plan: $plan,
            name: $validated['name'],
            intervalType: $intervalType,
            intervalValue: (int) $validated['interval_value'],
            description: $validated['description'] ?? null,
            active: (bool) ($validated['active'] ?? true),
            parts: $this->partsPayload($request),
        );

        return response()->json([
            'message' => __('messages.successfully_updated_maintenance_plan'),
            'plan' => new MaintenancePlanResource($plan),
        ]);
    }

    /**
     * Soft-deletes a plan.
     */
    #[OA\Delete(
        path: '/admin/maintenance-plans/{plan}',
        tags: ['Admin Stock'],
        summary: 'Delete preventive maintenance plan',
        security: [['X-Auth-Token' => []], ['BearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'plan', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Plan deleted successfully'),
            new OA\Response(response: 404, description: 'Plan not found'),
        ]
    )]
    public function destroy(MaintenancePlan $plan): JsonResponse
    {
        $this->authorize('delete', $plan);

        $plan->delete();

        return response()->json([
            'message' => __('messages.maintenance_plan_successfully_deleted'),
        ]);
    }

    /**
     * Converts the parts list [id, expected_quantity] into a part_id => quantity map.
     *
     * @return array<int, int>
     */
    private function partsPayload(Request $request): array
    {
        $payload = [];

        if (! $request->filled('parts')) {
            return $payload;
        }

        foreach ((array) $request->input('parts') as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $partIdRaw = $entry['part_id'] ?? $entry['id'] ?? 0;
            $quantityRaw = $entry['expected_quantity'] ?? 1;
            $partId = is_numeric($partIdRaw) ? (int) $partIdRaw : 0;
            $quantity = is_numeric($quantityRaw) ? (int) $quantityRaw : 1;

            if ($partId > 0) {
                $payload[$partId] = max(1, $quantity);
            }
        }

        return $payload;
    }
}
