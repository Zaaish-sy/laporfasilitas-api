<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReportStatusHistory extends Model
{
    use HasUuids;

    protected $table = 'report_status_histories';
    public $timestamps = false;
    public $incrementing = false;
    protected $keyType = 'string';
    protected $fillable = ['report_id', 'changed_by', 'status_type', 'old_status', 'new_status', 'reason'];

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
    }

    public function report(): BelongsTo { return $this->belongsTo(Report::class, 'report_id'); }
    public function actor(): BelongsTo { return $this->belongsTo(User::class, 'changed_by'); }
}
