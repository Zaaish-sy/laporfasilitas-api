<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CommunityConfirmation extends Model
{
    use HasUuids;

    protected $table = 'community_confirmations';
    public $incrementing = false;
    protected $keyType = 'string';
    protected $fillable = ['report_id', 'user_id', 'confirmation_type', 'note'];

    public function report(): BelongsTo { return $this->belongsTo(Report::class, 'report_id'); }
    public function user(): BelongsTo { return $this->belongsTo(User::class, 'user_id'); }
}
