<?php

namespace App\Http\Controllers;

use App\Http\Requests\PreviewOperatingScheduleRequest;
use App\Jobs\ExportCsvJob;
use App\Jobs\ExportExcelJob;
use App\Jobs\ExportPdfJob;
use App\Models\Ticket;
use App\Services\AnalyticsService;
use App\Services\PortfolioEquipmentAvailabilityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use OpenApi\Attributes as OA;

final class AnalyticsController extends Controller
{
    public function __construct(
        private readonly AnalyticsService $analyticsService,
    ) {}

    /**
     * Returns the dashboard's analytical data and metrics.
     */
    #[OA\Get(
        path: '/analytics/stats',
        tags: ['Analytics'],
        summary: 'Dashboard statistics',
        description: 'Returns the aggregated analytical payload for the dashboard.',
        security: [['X-Auth-Token' => []], ['BearerAuth' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Metrics and analytical data'),
        ]
    )]
    public function stats(Request $request): JsonResponse
    {
        // 1. Authorization via Policy
        $this->authorize('viewAnalytics', Ticket::class);

        return response()->json(
            $this->analyticsService->getDashboardPayload()
        );
    }

    /**
     * Returns the portfolio equipment availability aggregation for a date range.
     *
     * The percentage is weighted by planned operating minutes
     * ((sum of available) / (sum of planned) * 100) over the equipment whose
     * individual status is `calculated` only; the response reports how many
     * active equipment items were calculated and how many were
     * not_configured, partially_configured or without planned time, so the
     * measured subset is never confused with the full active portfolio. The
     * percentage is null when no equipment could be calculated.
     *
     * `lowest_availability_equipment` contains at most ten `calculated`
     * equipment items (including legitimate 0% and 100% results) ordered by
     * availability percentage ascending, with equipment id ascending as the
     * stable tie-break. Each entry carries rank (one-based), equipment_id,
     * name, serial (null when the stored value is null), the individual
     * availability_percentage, and planned, downtime-within-planned and
     * available minutes. It is an empty array when no equipment could be
     * calculated; non-calculated statuses never enter the ranking.
     */
    #[OA\Get(
        path: '/analytics/equipment-availability',
        tags: ['Analytics'],
        summary: 'Portfolio equipment availability aggregation',
        description: 'Weighted portfolio availability over active equipment. Only fully calculated equipment contributes to the percentage; coverage and per-status counts report the full active scope. Null percentage means no valid denominator. Also returns lowest_availability_equipment: at most ten calculated equipment items ordered by availability percentage ascending (equipment id ascending breaks ties), each with one-based rank, equipment_id, name, serial (nullable), availability_percentage and planned/downtime/available minutes; empty array when no equipment could be calculated.',
        security: [['X-Auth-Token' => []], ['BearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'from', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'to', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Status counts, coverage, total planned/downtime/available minutes, weighted availability percentage (null unless calculated equipment exists) and lowest_availability_equipment (max ten entries, calculated status only, percentage ascending with equipment id tie-break, empty when nothing could be calculated)'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 422, description: 'Invalid or too large range'),
        ]
    )]
    public function equipmentAvailability(PreviewOperatingScheduleRequest $request, PortfolioEquipmentAvailabilityService $service): JsonResponse
    {
        $this->authorize('viewAnalytics', Ticket::class);

        $fromInput = $request->validated('from');
        $toInput = $request->validated('to');
        $from = Carbon::parse(is_string($fromInput) ? $fromInput : 'now');
        $to = Carbon::parse(is_string($toInput) ? $toInput : 'now');

        try {
            $result = $service->aggregate($from, $to);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages([
                'to' => __('validation.the_date_range_cannot_exceed_400_days'),
            ]);
        }

        return response()->json($result);
    }

    /**
     * Dispatches asynchronous processing for CSV export.
     */
    #[OA\Get(
        path: '/analytics/export/csv',
        tags: ['Analytics'],
        summary: 'Export CSV',
        security: [['X-Auth-Token' => []], ['BearerAuth' => []]],
        responses: [
            new OA\Response(response: 200, description: 'CSV export in progress'),
        ]
    )]
    public function exportCsv(Request $request): JsonResponse
    {
        // 1. Authorization via Policy
        $this->authorize('exportAnalytics', Ticket::class);

        $user = $this->authenticatedUser($request);

        // 2. Dispatch the asynchronous background job
        ExportCsvJob::dispatch($user->id);

        return response()->json([
            'message' => __('common.csv_export_in_processing_you_will_receive_a_notification_whe'),
        ]);
    }

    /**
     * Dispatches asynchronous processing for PDF export.
     */
    #[OA\Get(
        path: '/analytics/export/pdf',
        tags: ['Analytics'],
        summary: 'Export PDF',
        security: [['X-Auth-Token' => []], ['BearerAuth' => []]],
        responses: [
            new OA\Response(response: 200, description: 'PDF export in progress'),
        ]
    )]
    public function exportPdf(Request $request): JsonResponse
    {
        // 1. Authorization via Policy
        $this->authorize('exportAnalytics', Ticket::class);

        $user = $this->authenticatedUser($request);

        // 2. Dispatch the asynchronous background job
        ExportPdfJob::dispatch($user->id);

        return response()->json([
            'message' => __('common.pdf_export_in_processing_you_will_receive_a_notification_whe'),
        ]);
    }

    /**
     * Dispatches asynchronous processing for Excel export.
     */
    #[OA\Get(
        path: '/analytics/export/excel',
        tags: ['Analytics'],
        summary: 'Export Excel',
        security: [['X-Auth-Token' => []], ['BearerAuth' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Excel export in progress'),
        ]
    )]
    public function exportExcel(Request $request): JsonResponse
    {
        // 1. Authorization via Policy
        $this->authorize('exportAnalytics', Ticket::class);

        $user = $this->authenticatedUser($request);

        // 2. Dispatch the asynchronous background job
        ExportExcelJob::dispatch($user->id);

        return response()->json([
            'message' => __('common.excel_export_in_processing_you_will_receive_a_notification_w'),
        ]);
    }
}
