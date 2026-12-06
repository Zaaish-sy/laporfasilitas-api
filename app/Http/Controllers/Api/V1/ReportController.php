<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\NearbyReportsRequest;
use App\Http\Requests\Reports\ResubmitReportRequest;
use App\Http\Requests\Reports\StoreReportRequest;
use App\Http\Resources\AiAnalysisResource;
use App\Http\Resources\ReportResource;
use App\Http\Resources\StatusHistoryResource;
use App\Models\AiAnalysis;
use App\Models\Report;
use App\Services\Reports\CreateReportService;
use App\Services\Reports\ResubmitReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ReportController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'category_id' => ['sometimes', 'uuid'],
            'resolution_status' => [
                'sometimes',
                Rule::in(['not_started', 'awaiting_action', 'in_progress', 'awaiting_confirmation', 'resolved', 'reopened']),
            ],
            'q' => ['sometimes', 'string', 'max:120'],
            'sort' => ['sometimes', Rule::in(['latest', 'oldest'])],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        $query = Report::query()
            ->where('publication_status', 'published')
            ->with(['category', 'images.mediaFile']);

        if (!empty($filters['category_id'])) {
            $query->where('category_id', $filters['category_id']);
        }

        if (!empty($filters['resolution_status'])) {
            $query->where('resolution_status', $filters['resolution_status']);
        }

        if (!empty($filters['q'])) {
            $term = '%' . $filters['q'] . '%';
            $query->where(function ($builder) use ($term): void {
                $builder->where('title', 'ILIKE', $term)
                    ->orWhere('description', 'ILIKE', $term);
            });
        }

        $sort = $filters['sort'] ?? 'latest';
        $query->orderBy('created_at', $sort === 'oldest' ? 'asc' : 'desc');

        return ReportResource::collection($query->paginate($filters['per_page'] ?? 20));
    }

    /**
     * Nearby lookup without PostGIS. Haversine is evaluated by PostgreSQL;
     * a latitude/longitude bounding box reduces the rows requiring trig math.
     */
    public function nearby(NearbyReportsRequest $request): AnonymousResourceCollection
    {
        $filters = $request->validated();
        $lat = (float) $filters['lat'];
        $lng = (float) $filters['lng'];
        $radius = (int) ($filters['radius_m'] ?? 3000);
        $perPage = (int) ($filters['per_page'] ?? 20);

        $latDelta = $radius / 111320;
        $cosLat = max(cos(deg2rad($lat)), 0.01);
        $lngDelta = min(180, $radius / (111320 * $cosLat));
        $minLat = max(-90, $lat - $latDelta);
        $maxLat = min(90, $lat + $latDelta);
        $minLng = $lng - $lngDelta;
        $maxLng = $lng + $lngDelta;

        $distanceSql = '6371000 * acos(LEAST(1.0, GREATEST(-1.0, ' .
            'cos(radians(?)) * cos(radians(reports.latitude::double precision)) * ' .
            'cos(radians(reports.longitude::double precision) - radians(?)) + ' .
            'sin(radians(?)) * sin(radians(reports.latitude::double precision))' .
            ')))';

        $query = Report::query()
            ->select('reports.*')
            ->selectRaw($distanceSql . ' AS distance_m', [$lat, $lng, $lat])
            ->where('reports.publication_status', 'published')
            ->whereBetween('reports.latitude', [$minLat, $maxLat])
            ->whereRaw($distanceSql . ' <= ?', [$lat, $lng, $lat, $radius])
            ->with(['category', 'images.mediaFile']);

        // Handle a bounding box crossing the antimeridian.
        if ($minLng < -180) {
            $query->where(function ($builder) use ($minLng, $maxLng): void {
                $builder->where('reports.longitude', '>=', $minLng + 360)
                    ->orWhere('reports.longitude', '<=', $maxLng);
            });
        } elseif ($maxLng > 180) {
            $query->where(function ($builder) use ($minLng, $maxLng): void {
                $builder->where('reports.longitude', '>=', $minLng)
                    ->orWhere('reports.longitude', '<=', $maxLng - 360);
            });
        } else {
            $query->whereBetween('reports.longitude', [$minLng, $maxLng]);
        }

        return ReportResource::collection(
            $query->orderBy('distance_m')->paginate($perPage)
        );
    }

    public function store(StoreReportRequest $request, CreateReportService $service): JsonResponse
    {
        Gate::authorize('create', Report::class);
        $report = $service->handle($request->validated(), $request->user()->id);

        return response()->json([
            'data' => [
                'id' => $report->id,
                'title' => $report->title,
                'moderation_status' => $report->moderation_status,
                'publication_status' => $report->publication_status,
                'resolution_status' => $report->resolution_status,
                'ai_processing_status' => 'queued',
                'created_at' => $report->created_at?->toISOString(),
            ],
        ], 202);
    }

    /** The author answers a "needs revision" decision. Authorization lives in the request. */
    public function resubmit(
        ResubmitReportRequest $request,
        Report $report,
        ResubmitReportService $service,
    ): ReportResource {
        $updated = $service->handle($report->id, $request->user(), $request->validated());

        return new ReportResource($updated);
    }

    public function show(Request $request, Report $report): ReportResource
    {
        Gate::authorize('view', $report);
        return new ReportResource($report->load(['category', 'images.mediaFile']));
    }

    public function statusHistory(Request $request, Report $report): AnonymousResourceCollection
    {
        Gate::authorize('view', $report);

        $user = $request->user();
        $canSeeInternal = $user && (
            $user->id === $report->user_id
            || $user->hasRole('admin')
            || $user->hasRole('volunteer')
        );

        $query = $report->statusHistories()->with('report');
        if ($canSeeInternal) {
            $query->with('actor');
        } else {
            // Public timeline omits moderation events and internal review details.
            $query->whereIn('status_type', ['publication', 'resolution']);
        }

        return StatusHistoryResource::collection($query->get());
    }

    public function aiAnalysis(Request $request, Report $report): AnonymousResourceCollection
    {
        Gate::authorize('viewAiAnalysis', $report);

        $analyses = AiAnalysis::query()
            ->whereHas('reportImage', fn ($query) => $query->where('report_id', $report->id))
            ->with('reportImage')
            ->orderByDesc('requested_at')
            ->limit(20)
            ->get();

        return AiAnalysisResource::collection($analyses);
    }

    public function myReports(Request $request): AnonymousResourceCollection
    {
        $perPage = min(max((int) $request->query('per_page', 20), 1), 50);
        $reports = Report::query()->where('user_id', $request->user()->id)
            ->with(['category', 'images.mediaFile'])
            ->latest('created_at')->paginate($perPage);

        return ReportResource::collection($reports);
    }
}
