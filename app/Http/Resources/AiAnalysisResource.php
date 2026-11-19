<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AiAnalysisResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $viewer = $request->user();
        $isAdmin = $viewer && $viewer->hasRole('admin');

        return [
            'id' => $this->id,
            'report_image_id' => $this->report_image_id,
            'processing_status' => $this->processing_status,
            'predicted_class' => $this->predicted_class,
            'confidence_score' => $this->confidence_score === null
                ? null
                : (float) $this->confidence_score,
            'category_match' => $this->category_match,
            'image_quality' => $this->image_quality,
            'model_version' => $this->model_version,
            'requested_at' => $this->requested_at?->toISOString(),
            'completed_at' => $this->completed_at?->toISOString(),
            // Raw model payload and internal exception details are admin-only.
            'result_details' => $this->when($isAdmin, $this->result_details),
            'error_message' => $this->when($isAdmin, $this->error_message),
        ];
    }
}
