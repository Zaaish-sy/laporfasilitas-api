<?php

namespace App\Services\Reports;

use App\Exceptions\InvalidStatusTransitionException;
use App\Exceptions\VersionConflictException;
use App\Models\AuditLog;
use App\Models\MediaFile;
use App\Models\Report;
use App\Models\ReportImage;
use App\Models\User;
use App\Services\ReportStatusContext;
use App\Support\ReportLimits;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ResubmitReportService
{
    public const FIXED_REASON = 'Pelapor memperbaiki laporan dan mengajukannya kembali.';

    public function __construct(
        private readonly ChangeReportStatusService $changeStatus,
        private readonly ReportStatusContext $statusContext,
    ) {}

    /**
     * The author fixes a report that was sent back and puts it in the review queue again.
     * Content, new photos, the status change (with its history, written by database triggers)
     * and the audit entry are committed or rolled back together. Authorization is the
     * caller's responsibility; the owner check below only guards the lock-protected read.
     *
     * @param  array<string, mixed>  $data  validated request data, including expected_version
     */
    public function handle(string $reportId, User $owner, array $data): Report
    {
        try {
            $reportId = DB::transaction(function () use ($reportId, $owner, $data) {
                $report = Report::query()->lockForUpdate()->findOrFail($reportId);

                if ($report->user_id !== $owner->id) {
                    abort(403);
                }

                if ((int) $report->version !== (int) $data['expected_version']) {
                    throw new VersionConflictException();
                }

                if ($report->moderation_status !== 'needs_revision') {
                    throw new InvalidStatusTransitionException();
                }

                $mediaIds = collect($data['images'] ?? [])->pluck('media_file_id')->unique()->values()->all();
                $displayOrders = $this->planNewPhotos($report, $owner, $mediaIds);

                $reason = self::historyReason($data['note'] ?? null);
                $originalVersion = (int) $report->version;
                $changes = $this->contentChanges($report, $data);

                $before = array_intersect_key($report->only(array_keys($changes)), $changes);

                // Content first. The trigger raises the version, so the status change below
                // must be handed the version we read back, not the one the client sent.
                if ($changes !== []) {
                    $this->statusContext->set($owner->id, $reason);
                    Report::query()->whereKey($report->id)->update($changes);
                }

                foreach ($mediaIds as $index => $mediaId) {
                    ReportImage::create([
                        'report_id' => $report->id,
                        'media_file_id' => $mediaId,
                        'display_order' => $displayOrders[$index],
                        'is_primary' => false,
                    ]);
                }

                $current = Report::query()->findOrFail($report->id);
                $this->changeStatus->handle(
                    $current->id,
                    $owner,
                    ['moderation_status' => 'pending_review'],
                    $reason,
                    (int) $current->version,
                );

                // Written last so a failure here rolls the whole resubmission back.
                // Status changes are already audited by ChangeReportStatusService.
                if ($changes !== [] || $mediaIds !== []) {
                    AuditLog::create([
                        'actor_id' => $owner->id,
                        'action' => 'report.revised',
                        'entity_type' => 'report',
                        'entity_id' => $report->id,
                        'before_data' => $before + ['version' => $originalVersion],
                        'after_data' => $changes + ['added_media_file_ids' => $mediaIds],
                    ]);
                }

                return $report->id;
            });
        } catch (QueryException $exception) {
            // The unique attachment race (same media on two reports) is a client error.
            if ($exception->getCode() === '23505') {
                throw ValidationException::withMessages([
                    'images' => 'Satu atau lebih foto sudah digunakan pada laporan lain.',
                ]);
            }
            throw $exception;
        }

        return Report::query()->with(['category', 'images.mediaFile'])->findOrFail($reportId);
    }

    /** Notes are the reason when the author wrote one; otherwise a fixed sentence. */
    public static function historyReason(?string $note = null): string
    {
        $note = trim((string) $note);

        return $note === '' ? self::FIXED_REASON : $note;
    }

    /**
     * Lowest free display_order slots (0..MAX_IMAGES-1) for photos being added.
     *
     * @param  list<int>  $used  display_order values already taken on the report
     * @return list<int>
     */
    public static function freeDisplayOrders(array $used, int $needed): array
    {
        $free = array_values(array_diff(range(0, ReportLimits::MAX_IMAGES - 1), $used));

        return array_slice($free, 0, $needed);
    }

    /**
     * Checks the new photos and returns the display_order for each, in order.
     *
     * @param  list<string>  $mediaIds
     * @return list<int>
     */
    private function planNewPhotos(Report $report, User $owner, array $mediaIds): array
    {
        if ($mediaIds === []) {
            return [];
        }

        $used = ReportImage::query()->where('report_id', $report->id)->pluck('display_order')
            ->map(fn ($order) => (int) $order)->all();

        if (count($used) + count($mediaIds) > ReportLimits::MAX_IMAGES) {
            throw ValidationException::withMessages([
                'images' => 'Satu laporan paling banyak memiliki ' . ReportLimits::MAX_IMAGES . ' foto.',
            ]);
        }

        // Media must belong to the caller and cannot be attached elsewhere.
        $usable = MediaFile::query()
            ->whereIn('id', $mediaIds)
            ->where('uploaded_by', $owner->id)
            ->whereDoesntHave('reportImages')
            ->whereDoesntHave('evidenceImages')
            ->count();

        if ($usable !== count($mediaIds)) {
            throw ValidationException::withMessages([
                'images' => 'Satu atau lebih media tidak valid, bukan milik akun ini, atau sudah digunakan.',
            ]);
        }

        return self::freeDisplayOrders($used, count($mediaIds));
    }

    /**
     * Columns that really differ from the stored report, ready for an UPDATE.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function contentChanges(Report $report, array $data): array
    {
        $candidate = [];

        foreach (['category_id', 'title', 'description'] as $field) {
            if (array_key_exists($field, $data)) {
                $candidate[$field] = $data[$field];
            }
        }

        if (isset($data['location'])) {
            $candidate['latitude'] = $this->coordinate($data['location']['latitude']);
            $candidate['longitude'] = $this->coordinate($data['location']['longitude']);
            // A moved pin invalidates the old address, so an omitted address is cleared.
            $candidate['address'] = $data['location']['address'] ?? null;
        }

        return array_filter(
            $candidate,
            fn ($value, $field) => $this->normalise($field, $report->{$field}) !== $this->normalise($field, $value),
            ARRAY_FILTER_USE_BOTH,
        );
    }

    private function coordinate(mixed $value): string
    {
        return number_format((float) $value, 7, '.', '');
    }

    private function normalise(string $field, mixed $value): ?string
    {
        if (in_array($field, ['latitude', 'longitude'], true)) {
            return $this->coordinate($value);
        }

        return $value === null ? null : (string) $value;
    }
}
