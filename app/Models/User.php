<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\SoftDeletes;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, HasUuids, Notifiable, SoftDeletes;

    // Resolves through PostgreSQL search_path=laporfasilitas,public.
    protected $table = 'users';

    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'name', 'email', 'password_hash', 'phone', 'avatar_url', 'account_status',
    ];

    protected $hidden = [
        'password_hash', 'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'deleted_at' => 'immutable_datetime',
        ];
    }

    /** Laravel authentication must read the existing password_hash column. */
    public function getAuthPasswordName(): string
    {
        return 'password_hash';
    }

    public function getAuthPassword(): string
    {
        return (string) $this->password_hash;
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_roles', 'user_id', 'role_id')
            ->withPivot(['assigned_by', 'assigned_at']);
    }

    public function hasRole(string $roleCode): bool
    {
        return $this->roles()->where('role_code', $roleCode)->exists();
    }

    public function assignRole(string $roleCode, ?string $assignedBy = null): void
    {
        $role = Role::query()->where('role_code', $roleCode)->firstOrFail();

        $this->roles()->syncWithoutDetaching([
            $role->id => ['assigned_by' => $assignedBy],
        ]);
    }

    public function reports(): HasMany
    {
        return $this->hasMany(Report::class, 'user_id');
    }

    public function mediaFiles(): HasMany
    {
        return $this->hasMany(MediaFile::class, 'uploaded_by');
    }

    public function confirmations(): HasMany
    {
        return $this->hasMany(CommunityConfirmation::class, 'user_id');
    }

    public function actionClaims(): HasMany
    {
        return $this->hasMany(ActionClaim::class, 'contributor_id');
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(Notification::class, 'user_id');
    }

    public function moderationReviews(): HasMany
    {
        return $this->hasMany(ModerationReview::class, 'reviewer_id');
    }

    public function submittedEvidences(): HasMany
    {
        return $this->hasMany(ResolutionEvidence::class, 'submitted_by');
    }

    public function reviewedEvidences(): HasMany
    {
        return $this->hasMany(ResolutionEvidence::class, 'reviewed_by');
    }
}
