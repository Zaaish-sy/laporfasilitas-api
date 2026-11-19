<?php

namespace App\Services\Reports;

use App\Jobs\AnalyzeReportImage;
use App\Models\AiAnalysis;
use App\Models\MediaFile;
use App\Models\Report;
use App\Services\ReportStatusContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateReportService
{
    public function __construct(private readonly ReportStatusContext $statusContext) {}

    public function handle(array $data, string $userId): Report
    {
        $images = collect($data['images']);
        $mediaIds = $images->pluck('media_file_id')->all();

        try {
            $report = DB::transaction(function () use ($data, $userId, $images, $mediaIds) {
                $this->statusContext->set($userId, 'Initial report submission');

                // Media must belong to the caller and cannot be attached elsewhere.
                $ownedMedia = MediaFile::query()
                    ->whereIn('id', $mediaIds)
                    ->where('uploaded_by', $userId)
                    ->whereDoesntHave('reportImages')
                    ->whereDoesntHave('evidenceImages')
                    ->get()
                    ->keyBy('id');

                if ($ownedMedia->count() !== count(array_unique($mediaIds))) {
                    throw ValidationException::withMessages([
                        'images' => 'Satu atau lebih media tidak valid, bukan milik akun ini, atau sudah digunakan.',
                    ]);
                }

                $report = Report::create([
                    'user_id' => $userId,
                    'category_id' => $data['category_id'],
                    'title' => $data['title'],
                    'description' => $data['description'],
                    'latitude' => $data['location']['latitude'],
                    'longitude' => $data['location']['longitude'],
                    'address' => $data['location']['address'] ?? null,
                    // Status are server-owned fields. Never read them from request input.
                    'moderation_status' => 'pending_review',
                    'publication_status' => 'unpublished',
                    'resolution_status' => 'not_started',
                ]);

                foreach ($images as $image) {
                    $report->images()->create([
                        'media_file_id' => $image['media_file_id'],
                        'display_order' => $image['display_order'],
                        'is_primary' => filter_var($image['is_primary'], FILTER_VALIDATE_BOOLEAN),
                    ]);
                }

                $primaryImage = $report->images()->where('is_primary', true)->firstOrFail();
                $analysis = AiAnalysis::create([
                    'report_image_id' => $primaryImage->id,
                    'processing_status' => 'queued',
                    'result_details' => [],
                    'requested_at' => now(),
                ]);

                return $report->load(['category', 'images.mediaFile'])->setRelation('initialAiAnalysis', $analysis);
            });
        } catch (QueryException $exception) {
            // Translate the unique report-image attachment race into a safe client error.
            if ($exception->getCode() === '23505') {
                throw ValidationException::withMessages([
                    'images' => 'Satu atau lebih foto sudah digunakan pada laporan lain.',
                ]);
            }
            throw $exception;
        }

        $analysis = $report->getRelation('initialAiAnalysis');
        // The AI row is persisted for traceability. Dispatch stays disabled on Vercel Hobby
        // until a durable queue worker/inference service is deployed.
        if (config('laporfasilitas.ai.dispatch_enabled')) {
            AnalyzeReportImage::dispatch($analysis->id)->afterCommit();
        }

        return $report;
    }
}
