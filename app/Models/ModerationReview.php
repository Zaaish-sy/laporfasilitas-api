<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ModerationReview extends Model
{
    use HasUuids;

    protected $table = 'moderation_reviews';
    public $timestamps = false;
    public $incrementing = false;
    protected $keyType = 'string';
    protected $fillable = ['report_id', 'reviewer_id', 'decision', 'notes'];

    public function report(): BelongsTo { return $this->belongsTo(Report::class, 'report_id'); }
    public function reviewer(): BelongsTo { return $this->belongsTo(User::class, 'reviewer_id'); }
}
