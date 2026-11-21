<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ModerationDecisionRequest;
use App\Http\Resources\ReportResource;
use App\Models\Report;
use App\Services\Reports\ModerateReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class ModerationController extends Controller
{
    private const QUEUE_PAGE_SIZE = 20;

    public function queue(): AnonymousResourceCollection
    {
        Gate::authorize('review', Report::class);

        return ReportResource::collection(
            Report::query()
                ->with(['category', 'images'])
                ->where('moderation_status', 'pending_review')
                ->orderBy('created_at')
                ->paginate(self::QUEUE_PAGE_SIZE)
        );
    }

    public function store(
        ModerationDecisionRequest $request,
        Report $report,
        ModerateReportService $service,
    ): JsonResponse {
        [$updated, $review] = $service->handle(
            $report->id,
            $request->user(),
            $request->decision(),
            $request->validated('notes'),
            $request->expectedVersion(),
        );

        return response()->json([
            'data' => [
                'report' => ReportResource::make($updated->load(['category', 'images'])),
                'review' => ['id' => $review->id, 'decision' => $review->decision],
            ],
        ]);
    }
}
