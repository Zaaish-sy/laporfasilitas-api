<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ModerationDecision;
use App\Exceptions\InvalidStatusTransitionException;
use App\Exceptions\VersionConflictException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\DashboardDecisionRequest;
use App\Models\Report;
use App\Services\Reports\ModerateReportService;
use Illuminate\Http\RedirectResponse;

/** Takes a decision from the dashboard form. The rules live in ModerateReportService, same as the API. */
class ReportDecisionController extends Controller
{
    public function store(
        DashboardDecisionRequest $request,
        Report $report,
        ModerateReportService $service,
    ): RedirectResponse {
        $decision = $request->decision();

        try {
            $service->handle(
                $report->id,
                $request->user(),
                $decision,
                $request->validated('notes'),
                $request->expectedVersion(),
            );
        } catch (VersionConflictException) {
            return redirect()
                ->route('admin.reports.show', $report)
                ->with('error', 'Laporan sudah berubah sejak halaman ini dibuka. Halaman dimuat ulang, periksa lagi sebelum memutuskan.');
        } catch (InvalidStatusTransitionException) {
            return redirect()
                ->route('admin.reports.show', $report)
                ->with('error', 'Keputusan itu tidak cocok dengan status laporan sekarang.');
        }

        return redirect()
            ->route(in_array($decision, [ModerationDecision::Hide, ModerationDecision::Unhide], true) ? 'admin.published' : 'admin.queue')
            ->with('status', $this->successMessage($decision));
    }

    private function successMessage(ModerationDecision $decision): string
    {
        return match ($decision) {
            ModerationDecision::Approve => 'Laporan disetujui dan diterbitkan.',
            ModerationDecision::Reject => 'Laporan ditolak.',
            ModerationDecision::RequestRevision => 'Laporan dikembalikan kepada pelapor untuk direvisi.',
            ModerationDecision::Hide => 'Laporan disembunyikan dari publik.',
            ModerationDecision::Unhide => 'Laporan dipulihkan ke publik.',
            ModerationDecision::RecommendApprove, ModerationDecision::RecommendReject => 'Rekomendasi Anda tercatat.',
        };
    }
}
