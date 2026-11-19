<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends Model
{
    use HasUuids;

    protected $table = 'categories';
    public $incrementing = false;
    protected $keyType = 'string';
    protected $fillable = ['name', 'slug', 'description', 'ai_class_code', 'ai_supported', 'is_active'];

    protected function casts(): array
    {
        return ['ai_supported' => 'boolean', 'is_active' => 'boolean'];
    }

    public function reports(): HasMany
    {
        return $this->hasMany(Report::class, 'category_id');
    }
}
