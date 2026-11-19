<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MediaFile extends Model
{
    use HasUuids;

    protected $table = 'media_files';
    public $timestamps = false;
    public $incrementing = false;
    protected $keyType = 'string';
    protected $fillable = ['uploaded_by', 'storage_key', 'mime_type', 'file_size', 'checksum_sha256'];

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function reportImages(): HasMany
    {
        return $this->hasMany(ReportImage::class, 'media_file_id');
    }

    public function evidenceImages(): HasMany
    {
        return $this->hasMany(EvidenceImage::class, 'media_file_id');
    }
}
