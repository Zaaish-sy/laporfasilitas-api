<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EvidenceImage extends Model
{
    use HasUuids;

    protected $table = 'evidence_images';
    public $timestamps = false;
    public $incrementing = false;
    protected $keyType = 'string';
    protected $fillable = ['evidence_id', 'media_file_id', 'image_type', 'display_order'];

    public function evidence(): BelongsTo { return $this->belongsTo(ResolutionEvidence::class, 'evidence_id'); }
    public function mediaFile(): BelongsTo { return $this->belongsTo(MediaFile::class, 'media_file_id'); }
}
