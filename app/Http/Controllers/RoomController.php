<?php

namespace App\Http\Controllers;

use App\Actions\CreateRoomAction;
use App\Actions\UpdateRoomAction;
use App\DTOs\StoreRoomData;
use App\DTOs\UpdateRoomData;
use App\Http\Requests\StoreRoomRequest;
use App\Http\Requests\UpdateRoomRequest;
use App\Http\Resources\RoomResource;
use App\Models\Room;
use App\Repositories\Contracts\RoomRepositoryInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

final class RoomController extends Controller
{
    public function __construct(
        private readonly RoomRepositoryInterface $roomRepository,
        private readonly CreateRoomAction $createRoomAction,
        private readonly UpdateRoomAction $updateRoomAction,
    ) {}

    /**
     * Lists all rooms registered in the system.
     */
    #[OA\Get(
        path: '/admin/rooms',
        tags: ['Admin'],
        summary: 'List rooms',
        security: [['X-Auth-Token' => []], ['BearerAuth' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Paginated rooms with equipment counts'),
            new OA\Response(response: 403, description: 'Forbidden'),
        ]
    )]
    public function indexRoom(Request $request): JsonResponse
    {
        // 1. Authorization via Policy
        $this->authorize('viewAny', Room::class);

        // 2. Search for rooms via the repository
        $search = $request->query('q');
        $location = $request->query('location');
        $rooms = $this->roomRepository->getAll(
            withCounts: ['equipments'],
            search: is_string($search) && trim($search) !== '' ? trim($search) : null,
            location: is_string($location) && trim($location) !== '' ? trim($location) : null,
        );

        return response()->json([
            'rooms' => RoomResource::collection($rooms),
            'meta' => [
                'current_page' => $rooms->currentPage(),
                'last_page' => $rooms->lastPage(),
                'per_page' => $rooms->perPage(),
                'total' => $rooms->total(),
            ],
        ]);
    }

    /**
     * Creates a new room in the system.
     */
    #[OA\Post(
        path: '/admin/rooms',
        tags: ['Admin'],
        summary: 'Create room',
        security: [['X-Auth-Token' => []], ['BearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name'],
                properties: [
                    new OA\Property(property: 'name', type: 'string'),
                    new OA\Property(property: 'location', type: 'string'),
                    new OA\Property(property: 'code', type: 'string'),
                    new OA\Property(property: 'building', type: 'string'),
                    new OA\Property(property: 'floor', type: 'string'),
                    new OA\Property(property: 'capacity', type: 'integer'),
                    new OA\Property(property: 'description', type: 'string'),
                    new OA\Property(property: 'notes', type: 'string'),
                    new OA\Property(property: 'active', type: 'boolean'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Room created'),
            new OA\Response(response: 422, description: 'Validation error'),
        ]
    )]
    public function storeRoom(StoreRoomRequest $request): JsonResponse
    {
        // 1. Authorization via Policy
        $this->authorize('create', Room::class);

        // 2. Execute DTO and Action for creation
        $data = StoreRoomData::fromRequest($request->validated());
        $room = $this->createRoomAction->execute($data);

        return response()->json([
            'message' => __('messages.room_created_successfully'),
            'room' => new RoomResource($room),
        ], 201);
    }

    /**
     * Updates an existing room's data.
     */
    #[OA\Patch(
        path: '/admin/rooms/{room}',
        tags: ['Admin'],
        summary: 'Update room',
        security: [['X-Auth-Token' => []], ['BearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'room', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: false,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'name', type: 'string'),
                    new OA\Property(property: 'location', type: 'string'),
                    new OA\Property(property: 'code', type: 'string'),
                    new OA\Property(property: 'building', type: 'string'),
                    new OA\Property(property: 'floor', type: 'string'),
                    new OA\Property(property: 'capacity', type: 'integer'),
                    new OA\Property(property: 'active', type: 'boolean'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Room updated'),
            new OA\Response(response: 404, description: 'Room not found'),
            new OA\Response(response: 422, description: 'Validation error'),
        ]
    )]
    public function updateRoom(UpdateRoomRequest $request, Room $room): JsonResponse
    {
        // 1. Authorization via Policy
        $this->authorize('update', $room);

        // 2. Execute DTO and Action for update
        $data = UpdateRoomData::fromRequest($request->validated());
        $updatedRoom = $this->updateRoomAction->execute($room, $data);

        return response()->json([
            'message' => __('messages.room_updated_successfully'),
            'room' => new RoomResource($updatedRoom),
        ]);
    }

    /**
     * Deactivates an existing room in the system.
     */
    #[OA\Patch(
        path: '/admin/rooms/{room}/inactive',
        tags: ['Admin'],
        summary: 'Deactivate room',
        security: [['X-Auth-Token' => []], ['BearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'room', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Room deactivated'),
            new OA\Response(response: 404, description: 'Room not found'),
        ]
    )]
    public function inactivateRoom(Request $request, Room $room): JsonResponse
    {
        // 1. Authorization via Policy
        $this->authorize('update', $room);

        // 2. Deactivation via Repository
        $this->roomRepository->inactivate($room);

        return response()->json([
            'message' => __('messages.room_successfully_inactivated'),
        ]);
    }
}
