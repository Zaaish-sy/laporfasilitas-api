<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiAnalysis extends Model
{
    use HasUuids;

    protected $table = 'ai_analyses';
    public $timestamps = false;
    public $incrementing = false;
    protected $keyType = 'string';
    protected $fillable = [
        'report_image_id', 'predicted_class', 'confidence_score', 'category_match',
        'image_quality', 'processing_status', 'model_version', 'result_details',
        'error_message', 'requested_at', 'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'confidence_score' => 'decimal:5',
            'category_match' => 'boolean',
            'result_details' => 'array',
            'requested_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
        ];
    }

    public function reportImage(): BelongsTo
    {
        return $this->belongsTo(ReportImage::class, 'report_image_id');
    }
}
