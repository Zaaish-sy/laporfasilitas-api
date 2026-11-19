<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Report extends Model
{
    use HasUuids, SoftDeletes;

    protected $table = 'reports';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'user_id', 'category_id', 'duplicate_of_report_id', 'title', 'description',
        'latitude', 'longitude', 'address', 'moderation_status',
        'publication_status', 'resolution_status', 'published_at',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'published_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'version' => 'integer',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    public function images(): HasMany
    {
        return $this->hasMany(ReportImage::class, 'report_id')->orderBy('display_order');
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(ReportStatusHistory::class, 'report_id')->orderBy('created_at');
    }

    public function confirmations(): HasMany
    {
        return $this->hasMany(CommunityConfirmation::class, 'report_id');
    }

    public function actionClaims(): HasMany
    {
        return $this->hasMany(ActionClaim::class, 'report_id');
    }

    public function evidences(): HasMany
    {
        return $this->hasMany(ResolutionEvidence::class, 'report_id');
    }

    public function moderationReviews(): HasMany
    {
        return $this->hasMany(ModerationReview::class, 'report_id');
    }
}
