<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ActionClaim extends Model
{
    use HasUuids;

    protected $table = 'action_claims';
    public $timestamps = false;
    public $incrementing = false;
    protected $keyType = 'string';
    protected $fillable = [
        'report_id', 'contributor_id', 'reviewed_by', 'action_description',
        'claim_status', 'review_note', 'requested_at', 'reviewed_at',
    ];

    protected function casts(): array
    {
        return ['requested_at' => 'immutable_datetime', 'reviewed_at' => 'immutable_datetime'];
    }

    public function report(): BelongsTo { return $this->belongsTo(Report::class, 'report_id'); }
    public function contributor(): BelongsTo { return $this->belongsTo(User::class, 'contributor_id'); }
    public function reviewer(): BelongsTo { return $this->belongsTo(User::class, 'reviewed_by'); }
    public function evidences(): HasMany { return $this->hasMany(ResolutionEvidence::class, 'action_claim_id'); }
}
