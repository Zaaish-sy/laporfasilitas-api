<?php

namespace App\Jobs;

use App\Models\AiAnalysis;
use App\Models\ReportImage;
use App\Services\ComputerVisionClient;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class AnalyzeReportImage implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 60;

    public function __construct(public readonly string $analysisId) {}

    public function handle(ComputerVisionClient $client): void
    {
        $analysis = AiAnalysis::query()->findOrFail($this->analysisId);
        $image = ReportImage::with('report.category')->findOrFail($analysis->report_image_id);

        // Categories stay manual until a dataset/model/class mapping is evaluated.
        if (!config('laporfasilitas.ai.endpoint')
            || !$image->report->category->ai_supported
            || !$image->report->category->ai_class_code) {
            $this->markManualReview($analysis, 'AI is not enabled for this category yet.');
            return;
        }

        $analysis->update(['processing_status' => 'running', 'error_message' => null]);

        try {
            $result = $client->analyze($analysis);
            $threshold = (float) config('laporfasilitas.ai.confidence_threshold', 0.80);
            $manualReview = (float) $result['confidence_score'] < $threshold
                || ($result['category_match'] ?? false) !== true;

            $analysis->update([
                'predicted_class' => $result['predicted_class'],
                'confidence_score' => $result['confidence_score'],
                'category_match' => $result['category_match'] ?? null,
                'image_quality' => $result['image_quality'],
                'processing_status' => $manualReview ? 'needs_manual_review' : 'completed',
                'model_version' => $result['model_version'],
                'result_details' => $result['result_details'] ?? [],
                'error_message' => null,
                'completed_at' => now(),
            ]);
        } catch (Throwable $exception) {
            // Throw so the queue can retry transient HTTP/storage failures.
            report($exception);
            throw $exception;
        }
    }

    public function failed(?Throwable $exception): void
    {
        $analysis = AiAnalysis::query()->find($this->analysisId);
        if ($analysis) {
            $this->markManualReview($analysis, 'AI processing failed after retry; manual review required.');
        }
    }

    private function markManualReview(AiAnalysis $analysis, string $message): void
    {
        $analysis->update([
            'processing_status' => 'needs_manual_review',
            'error_message' => $message,
            'completed_at' => now(),
        ]);
    }
}
