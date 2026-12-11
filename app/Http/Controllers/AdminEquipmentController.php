<?php

namespace App\Http\Controllers;

use App\Actions\CreateEquipmentAction;
use App\Actions\UpdateEquipmentAction;
use App\DTOs\StoreEquipmentData;
use App\DTOs\UpdateEquipmentData;
use App\Http\Requests\StoreEquipmentRequest;
use App\Http\Requests\UpdateEquipmentRequest;
use App\Http\Resources\EquipmentResource;
use App\Models\Equipment;
use App\Repositories\Contracts\EquipmentRepositoryInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

final class AdminEquipmentController extends Controller
{
    public function __construct(
        private readonly EquipmentRepositoryInterface $equipmentRepository,
        private readonly CreateEquipmentAction $createEquipmentAction,
        private readonly UpdateEquipmentAction $updateEquipmentAction,
    ) {}

    /**
     * Lists all equipment registered in the system.
     */
    #[OA\Get(
        path: '/admin/equipment',
        tags: ['Admin'],
        summary: 'List equipment',
        security: [['X-Auth-Token' => []], ['BearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'q', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'status', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'category', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Paginated equipment'),
            new OA\Response(response: 403, description: 'Forbidden'),
        ]
    )]
    public function index(Request $request): JsonResponse
    {
        // 1. Authorization via Policy
        $this->authorize('viewAny', Equipment::class);

        // 2. Get filters from request
        $search = $request->query('q');
        $status = $request->query('status');
        $category = $request->query('category');

        $search = is_string($search) ? $search : null;
        $status = is_string($status) ? $status : null;
        $category = is_string($category) ? $category : null;

        // 3. Search for equipment with applied filters
        $equipments = $this->equipmentRepository->getAll(['room', 'category'], $search, $status, $category);

        return response()->json([
            'equipments' => EquipmentResource::collection($equipments),
        ]);
    }

    /**
     * Creates a new equipment in the system.
     */
    #[OA\Post(
        path: '/admin/equipment',
        tags: ['Admin'],
        summary: 'Create equipment',
        security: [['X-Auth-Token' => []], ['BearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name', 'serial'],
                properties: [
                    new OA\Property(property: 'name', type: 'string'),
                    new OA\Property(property: 'serial', type: 'string'),
                    new OA\Property(property: 'room_id', type: 'integer'),
                    new OA\Property(property: 'category_id', type: 'integer'),
                    new OA\Property(property: 'brand', type: 'string'),
                    new OA\Property(property: 'model', type: 'string'),
                    new OA\Property(property: 'manufacturer', type: 'string'),
                    new OA\Property(property: 'status', type: 'string', enum: ['operational', 'maintenance', 'faulty', 'retired']),
                    new OA\Property(property: 'active', type: 'boolean'),
                    new OA\Property(property: 'notes', type: 'string'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Equipment created'),
            new OA\Response(response: 422, description: 'Validation error'),
        ]
    )]
    public function store(StoreEquipmentRequest $request): JsonResponse
    {
        // 1. Authorization via Policy
        $this->authorize('create', Equipment::class);

        // 2. Execute DTO and Action to create the equipment
        $data = StoreEquipmentData::fromRequest($request->validated());
        $equipment = $this->createEquipmentAction->execute($data);

        $equipment->loadMissing('room');

        return response()->json([
            'message' => __('messages.equipment_successfully_created'),
            'equipment' => new EquipmentResource($equipment),
        ], 201);
    }

    /**
     * Updates an existing equipment's data.
     */
    #[OA\Patch(
        path: '/admin/equipment/{equipment}',
        tags: ['Admin'],
        summary: 'Update equipment',
        security: [['X-Auth-Token' => []], ['BearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'equipment', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: false,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'name', type: 'string'),
                    new OA\Property(property: 'serial', type: 'string'),
                    new OA\Property(property: 'room_id', type: 'integer'),
                    new OA\Property(property: 'category_id', type: 'integer'),
                    new OA\Property(property: 'status', type: 'string', enum: ['operational', 'maintenance', 'faulty', 'retired']),
                    new OA\Property(property: 'active', type: 'boolean'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Equipment updated'),
            new OA\Response(response: 404, description: 'Equipment not found'),
            new OA\Response(response: 422, description: 'Validation error'),
        ]
    )]
    public function update(UpdateEquipmentRequest $request, Equipment $equipment): JsonResponse
    {
        // 1. Authorization via Policy
        $this->authorize('update', $equipment);

        // 2. Execute DTO and Action for update
        $data = UpdateEquipmentData::fromRequest($request->validated());
        $updatedEquipment = $this->updateEquipmentAction->execute($equipment, $data);

        $updatedEquipment->loadMissing('room');

        return response()->json([
            'message' => __('messages.equipment_updated_successfully'),
            'equipment' => new EquipmentResource($updatedEquipment),
        ]);
    }

    /**
     * Deletes an equipment from the system.
     */
    #[OA\Delete(
        path: '/admin/equipment/{equipment}',
        tags: ['Admin'],
        summary: 'Delete equipment',
        security: [['X-Auth-Token' => []], ['BearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'equipment', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Equipment deleted'),
            new OA\Response(response: 404, description: 'Equipment not found'),
        ]
    )]
    public function destroy(Request $request, Equipment $equipment): JsonResponse
    {
        // 1. Authorization via Policy
        $this->authorize('delete', $equipment);

        // 2. Execute removal via Repository
        $this->equipmentRepository->delete($equipment);

        return response()->json([
            'message' => __('messages.equipment_successfully_deleted'),
        ]);
    }
}
