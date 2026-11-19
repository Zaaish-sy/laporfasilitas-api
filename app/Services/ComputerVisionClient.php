<?php

namespace App\Services;

use App\Models\AiAnalysis;
use App\Models\ReportImage;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class ComputerVisionClient
{
    /**
     * Expected service response: predicted_class, confidence_score, category_match,
     * image_quality, model_version, and optional result_details.
     * This contract must be agreed with the Python inference service.
     */
    public function analyze(AiAnalysis $analysis): array
    {
        $endpoint = config('laporfasilitas.ai.endpoint');
        if (!$endpoint) {
            throw new RuntimeException('Computer Vision endpoint has not been configured.');
        }

        $image = ReportImage::with(['mediaFile', 'report.category'])->findOrFail($analysis->report_image_id);
        if (!$image->report->category->ai_supported || !$image->report->category->ai_class_code) {
            throw new RuntimeException('AI is not enabled for this category yet.');
        }
        $media = $image->mediaFile;
        $disk = Storage::disk(config('laporfasilitas.media_disk', 'local'));
        $contents = $disk->get($media->storage_key);

        $request = Http::timeout((int) config('laporfasilitas.ai.timeout', 45));
        $token = config('laporfasilitas.ai.token');
        if ($token) {
            $request = $request->withToken($token);
        }

        $response = $request
            ->attach('image', $contents, basename($media->storage_key))
            ->post(rtrim($endpoint, '/') . '/analyze', [
                'report_image_id' => $image->id,
                'expected_category_code' => $image->report->category->ai_class_code,
            ])
            ->throw();

        $data = $response->json();
        if (!is_array($data) || !isset($data['predicted_class'], $data['confidence_score'], $data['image_quality'], $data['model_version'])) {
            throw new RuntimeException('Computer Vision service returned an invalid payload.');
        }

        $score = (float) $data['confidence_score'];
        if ($score < 0 || $score > 1) {
            throw new RuntimeException('Computer Vision confidence_score must be between 0 and 1.');
        }

        return $data;
    }
}
