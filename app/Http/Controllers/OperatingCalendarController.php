<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\SaveOperatingCalendarAction;
use App\Http\Requests\StoreOperatingCalendarRequest;
use App\Http\Requests\StoreOperatingCalendarRevisionRequest;
use App\Http\Requests\UpdateOperatingCalendarRequest;
use App\Http\Resources\OperatingCalendarResource;
use App\Models\Operating\OperatingCalendar;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

/**
 * Administrative management of operating calendars.
 *
 * Metadata is editable; the operating pattern (timezone, weekly shifts, dated
 * exceptions) is append-only through immutable revisions.
 */
final class OperatingCalendarController extends Controller
{
    public function __construct(
        private readonly SaveOperatingCalendarAction $saveCalendar,
    ) {}

    #[OA\Get(
        path: '/admin/operating-calendars',
        tags: ['Admin'],
        summary: 'List operating calendars',
        security: [['X-Auth-Token' => []], ['BearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'q', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'active', in: 'query', required: false, schema: new OA\Schema(type: 'boolean')),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Paginated calendars'),
            new OA\Response(response: 403, description: 'Forbidden'),
        ]
    )]
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', OperatingCalendar::class);

        $query = OperatingCalendar::query()->withCount('revisions');
        $search = $request->query('q');
        $active = $request->query('active');

        if (is_string($search) && trim($search) !== '') {
            $query->where('name', 'like', '%'.trim($search).'%');
        }

        if (is_string($active) && $active !== '') {
            $query->where('active', filter_var($active, FILTER_VALIDATE_BOOLEAN));
        }

        $calendars = $query->orderBy('name')->paginate(15);

        return response()->json([
            'calendars' => OperatingCalendarResource::collection($calendars)->response()->getData(true),
        ]);
    }

    #[OA\Get(
        path: '/admin/operating-calendars/{operatingCalendar}',
        tags: ['Admin'],
        summary: 'Operating calendar detail with revisions and assignments',
        security: [['X-Auth-Token' => []], ['BearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'operatingCalendar', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Calendar detail'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 404, description: 'Not found'),
        ]
    )]
    public function show(OperatingCalendar $operatingCalendar): JsonResponse
    {
        $this->authorize('view', $operatingCalendar);

        $operatingCalendar->load([
            'revisions.shifts',
            'revisions.exceptions.intervals',
            'assignments' => fn ($query) => $query->orderByDesc('effective_from')->limit(50),
        ]);

        return response()->json(['calendar' => new OperatingCalendarResource($operatingCalendar)]);
    }

    #[OA\Post(
        path: '/admin/operating-calendars',
        tags: ['Admin'],
        summary: 'Create an operating calendar (first revision)',
        security: [['X-Auth-Token' => []], ['BearerAuth' => []]],
        responses: [
            new OA\Response(response: 201, description: 'Calendar created'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 422, description: 'Validation error'),
        ]
    )]
    public function store(StoreOperatingCalendarRequest $request): JsonResponse
    {
        $this->authorize('manage', OperatingCalendar::class);

        $calendar = $this->saveCalendar->create(
            $this->stringInput($request->validated('name')),
            $this->stringInput($request->validated('timezone')),
            $this->arrayInput($request->validated('shifts')),
            $this->arrayInput($request->validated('exceptions')),
            $this->authenticatedUser($request),
            $this->stringOrNull($request->validated('description')),
            $this->stringOrNull($request->validated('effective_from')),
        );

        return response()->json([
            'message' => __('ui.saved_success'),
            'calendar' => new OperatingCalendarResource($calendar),
        ], 201);
    }

    #[OA\Patch(
        path: '/admin/operating-calendars/{operatingCalendar}',
        tags: ['Admin'],
        summary: 'Update calendar metadata (name, description)',
        security: [['X-Auth-Token' => []], ['BearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'operatingCalendar', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Metadata updated'),
            new OA\Response(response: 403, description: 'Forbidden'),
        ]
    )]
    public function update(UpdateOperatingCalendarRequest $request, OperatingCalendar $operatingCalendar): JsonResponse
    {
        $this->authorize('manage', OperatingCalendar::class);

        $data = $request->validated();

        if (array_key_exists('name', $data)) {
            $operatingCalendar->name = is_string($data['name']) ? $data['name'] : $operatingCalendar->name;
        }

        if (array_key_exists('description', $data)) {
            $operatingCalendar->description = $this->stringOrNull($data['description']);
        }

        $operatingCalendar->updated_by = $this->authenticatedUser($request)->id;
        $operatingCalendar->save();

        return response()->json([
            'message' => __('ui.saved_success'),
            'calendar' => new OperatingCalendarResource($operatingCalendar),
        ]);
    }

    #[OA\Patch(
        path: '/admin/operating-calendars/{operatingCalendar}/active',
        tags: ['Admin'],
        summary: 'Activate or deactivate a calendar',
        security: [['X-Auth-Token' => []], ['BearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'operatingCalendar', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'State updated'),
            new OA\Response(response: 403, description: 'Forbidden'),
        ]
    )]
    public function toggleActive(Request $request, OperatingCalendar $operatingCalendar): JsonResponse
    {
        $this->authorize('manage', OperatingCalendar::class);

        $raw = $request->input('active');
        $active = is_bool($raw) ? $raw : filter_var($raw, FILTER_VALIDATE_BOOLEAN);

        $operatingCalendar->update([
            'active' => $active,
            'updated_by' => $this->authenticatedUser($request)->id,
        ]);

        return response()->json([
            'message' => __('ui.saved_success'),
            'calendar' => new OperatingCalendarResource($operatingCalendar),
        ]);
    }

    #[OA\Post(
        path: '/admin/operating-calendars/{operatingCalendar}/revisions',
        tags: ['Admin'],
        summary: 'Create an immutable revision effective from a date',
        security: [['X-Auth-Token' => []], ['BearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'operatingCalendar', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 201, description: 'Revision created'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 422, description: 'Validation error'),
        ]
    )]
    public function storeRevision(StoreOperatingCalendarRevisionRequest $request, OperatingCalendar $operatingCalendar): JsonResponse
    {
        $this->authorize('manage', OperatingCalendar::class);

        $calendar = $this->saveCalendar->createRevision(
            $operatingCalendar,
            $this->stringInput($request->validated('timezone')),
            $this->arrayInput($request->validated('shifts')),
            $this->arrayInput($request->validated('exceptions')),
            $this->authenticatedUser($request),
            $this->stringInput($request->validated('effective_from')),
        );

        return response()->json([
            'message' => __('ui.saved_success'),
            'calendar' => new OperatingCalendarResource($calendar),
        ], 201);
    }

    /**
     * @return array<int, mixed>
     */
    private function arrayInput(mixed $value): array
    {
        return is_array($value) ? array_values($value) : [];
    }

    private function stringOrNull(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    private function stringInput(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
