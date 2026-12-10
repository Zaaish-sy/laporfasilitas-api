<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ModerationDecision;
use App\Http\Controllers\Controller;
use App\Models\Report;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class DashboardController extends Controller
{
    private const PAGE_SIZE = 20;

    /** Reports waiting for a decision, oldest first. */
    public function queue(): View
    {
        return view('admin.reports.index', [
            'tab' => 'queue',
            'heading' => 'Antrean review',
            'empty' => 'Tidak ada laporan yang menunggu review.',
            'reports' => Report::query()
                ->with(['category', 'images'])
                ->where('moderation_status', 'pending_review')
                ->orderBy('created_at')
                ->paginate(self::PAGE_SIZE),
        ]);
    }

    /** Published reports, newest first, so that one can be hidden. */
    public function published(): View
    {
        return view('admin.reports.index', [
            'tab' => 'published',
            'heading' => 'Laporan terbit',
            'empty' => 'Belum ada laporan yang terbit.',
            'reports' => Report::query()
                ->with(['category', 'images'])
                ->where('publication_status', 'published')
                ->orderByDesc('published_at')
                ->paginate(self::PAGE_SIZE),
        ]);
    }

    /** Hidden reports, most recently changed first, so one can be restored. */
    public function hidden(): View
    {
        return view('admin.reports.index', [
            'tab' => 'hidden',
            'heading' => 'Laporan disembunyikan',
            'empty' => 'Tidak ada laporan yang disembunyikan.',
            'reports' => Report::query()
                ->with(['category', 'images'])
                ->where('publication_status', 'hidden')
                ->orderByDesc('updated_at')
                ->paginate(self::PAGE_SIZE),
        ]);
    }

    public function show(Request $request, Report $report): View
    {
        $report->load([
            'category',
            'images',
            'owner',
            'moderationReviews' => fn ($query) => $query->orderByDesc('created_at'),
            'moderationReviews.reviewer',
        ]);

        return view('admin.reports.show', [
            'report' => $report,
            'decisions' => $this->availableDecisions($report, $request->user()),
        ]);
    }

    /**
     * The decisions this person may take on this report right now. Admins decide; volunteers
     * only recommend. A decision the report's status does not allow is not offered at all.
     *
     * @return list<array{value: string, label: string, notes_required: bool}>
     */
    private function availableDecisions(Report $report, User $user): array
    {
        $canDecide = Gate::forUser($user)->allows('publish', Report::class);

        // A list of pairs, not an array keyed by the enum: PHP does not allow enum cases as keys.
        $candidates = $canDecide
            ? [
                [ModerationDecision::Approve, 'Setujui dan terbitkan'],
                [ModerationDecision::Reject, 'Tolak'],
                [ModerationDecision::RequestRevision, 'Minta revisi'],
                [ModerationDecision::Hide, 'Sembunyikan dari publik'],
                [ModerationDecision::Unhide, 'Pulihkan ke publik'],
            ]
            : [
                [ModerationDecision::RecommendApprove, 'Rekomendasikan setujui'],
                [ModerationDecision::RecommendReject, 'Rekomendasikan tolak'],
            ];

        $available = [];
        foreach ($candidates as [$decision, $label]) {
            if ($decision->isAllowedFor($report)) {
                $available[] = [
                    'value' => $decision->value,
                    'label' => $label,
                    'notes_required' => $decision->requiresNotes(),
                ];
            }
        }

        return $available;
    }
}
