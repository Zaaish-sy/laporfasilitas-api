<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ResolutionEvidence extends Model
{
    use HasUuids;

    protected $table = 'resolution_evidences';
    public $timestamps = false;
    public $incrementing = false;
    protected $keyType = 'string';
    protected $fillable = [
        'report_id', 'action_claim_id', 'submitted_by', 'reviewed_by',
        'action_description', 'review_status', 'review_note', 'submitted_at', 'reviewed_at',
    ];

    protected function casts(): array
    {
        return ['submitted_at' => 'immutable_datetime', 'reviewed_at' => 'immutable_datetime'];
    }

    public function report(): BelongsTo { return $this->belongsTo(Report::class, 'report_id'); }
    public function actionClaim(): BelongsTo { return $this->belongsTo(ActionClaim::class, 'action_claim_id'); }
    public function submitter(): BelongsTo { return $this->belongsTo(User::class, 'submitted_by'); }
    public function reviewer(): BelongsTo { return $this->belongsTo(User::class, 'reviewed_by'); }
    public function images(): HasMany { return $this->hasMany(EvidenceImage::class, 'evidence_id'); }
}
