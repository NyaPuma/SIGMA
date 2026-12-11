<?php

declare(strict_types=1);

namespace App\Http\Controllers\Ticket;

use App\Http\Controllers\Controller;
use App\Http\Requests\ConsumeTicketPartsRequest;
use App\Http\Requests\ReturnTicketPartRequest;
use App\Http\Resources\PartResource;
use App\Models\Part;
use App\Models\Ticket;
use App\Services\TicketPartsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use OpenApi\Attributes as OA;

final class TicketPartsController extends Controller
{
    public function __construct(
        private readonly TicketPartsService $partsService,
    ) {}

    /**
     * Lists the parts consumed on this ticket and their cost.
     */
    #[OA\Get(
        path: '/tickets/{ticket}/parts',
        tags: ['Tickets'],
        summary: 'List the parts consumed on a ticket',
        security: [['X-Auth-Token' => []], ['BearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'ticket', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Consumed parts, recent movements, total cost and whether the user may register more'),
            new OA\Response(response: 403, description: 'Forbidden'),
        ]
    )]
    public function index(Request $request, Ticket $ticket): JsonResponse
    {
        $this->authorize('viewParts', $ticket);

        $summary = $this->partsService->summary($ticket);

        return response()->json([
            'parts' => $summary['parts'],
            'movements' => $summary['movements'],
            'total_cost' => $summary['total_cost'],
            'can_handle' => Gate::forUser($this->authenticatedUser($request))->allows('handleParts', $ticket),
        ]);
    }

    /**
     * Searches the parts catalogue for the consumption form.
     */
    #[OA\Get(
        path: '/tickets/{ticket}/parts/catalog',
        tags: ['Tickets'],
        summary: 'Search parts available to consume on a ticket',
        security: [['X-Auth-Token' => []], ['BearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'ticket', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'q', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Matching active parts'),
            new OA\Response(response: 403, description: 'Forbidden'),
        ]
    )]
    public function catalog(Request $request, Ticket $ticket): JsonResponse
    {
        $this->authorize('handleParts', $ticket);

        $search = trim((string) $request->query('q', ''));

        $parts = Part::query()
            ->where('active', true)
            ->when($search !== '', static function ($query) use ($search): void {
                $like = '%'.$search.'%';
                $query->where(static function ($inner) use ($like): void {
                    $inner->where('sku', 'like', $like)
                        ->orWhere('name', 'like', $like)
                        ->orWhere('brand', 'like', $like);
                });
            })
            ->orderBy('name')
            ->limit(20)
            ->get();

        return response()->json(['parts' => PartResource::collection($parts)]);
    }

    /**
     * Registers consumed parts for this ticket (one atomic stock batch).
     */
    #[OA\Post(
        path: '/tickets/{ticket}/parts/consume',
        tags: ['Tickets'],
        summary: 'Register parts consumed on a ticket',
        security: [['X-Auth-Token' => []], ['BearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'ticket', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['items', 'idempotency_key'],
                properties: [
                    new OA\Property(property: 'items', type: 'array', items: new OA\Items(
                        properties: [
                            new OA\Property(property: 'part_id', type: 'integer'),
                            new OA\Property(property: 'quantity', type: 'integer', minimum: 1),
                        ],
                        type: 'object'
                    )),
                    new OA\Property(property: 'idempotency_key', type: 'string', maxLength: 64),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Parts registered; returns the updated summary'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 422, description: 'Validation error or insufficient stock'),
        ]
    )]
    public function consume(ConsumeTicketPartsRequest $request, Ticket $ticket): JsonResponse
    {
        $this->authorize('handleParts', $ticket);

        /** @var array<int, array{part_id: mixed, quantity: mixed}> $items */
        $items = $request->validated('items');
        /** @var string $key */
        $key = $request->validated('idempotency_key');

        $summary = $this->partsService->consume($ticket, $items, $this->authenticatedUser($request), $key);

        return response()->json([
            'message' => __('messages.stock_movement_registered_successfully'),
            ...$summary,
        ], 201);
    }

    /**
     * Returns unused parts of this ticket to stock.
     */
    #[OA\Post(
        path: '/tickets/{ticket}/parts/return',
        tags: ['Tickets'],
        summary: 'Return parts consumed on a ticket',
        security: [['X-Auth-Token' => []], ['BearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'ticket', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['part_id', 'quantity', 'idempotency_key'],
                properties: [
                    new OA\Property(property: 'part_id', type: 'integer'),
                    new OA\Property(property: 'quantity', type: 'integer', minimum: 1),
                    new OA\Property(property: 'idempotency_key', type: 'string', maxLength: 64),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Part returned; returns the updated summary'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 422, description: 'Validation error or quantity above the consumed amount'),
        ]
    )]
    public function returnPart(ReturnTicketPartRequest $request, Ticket $ticket): JsonResponse
    {
        $this->authorize('handleParts', $ticket);

        /** @var int $partId */
        $partId = $request->validated('part_id');
        /** @var int $quantity */
        $quantity = $request->validated('quantity');
        /** @var string $key */
        $key = $request->validated('idempotency_key');

        $summary = $this->partsService->returnPart($ticket, $partId, $quantity, $this->authenticatedUser($request), $key);

        return response()->json([
            'message' => __('messages.stock_movement_registered_successfully'),
            ...$summary,
        ]);
    }
}
