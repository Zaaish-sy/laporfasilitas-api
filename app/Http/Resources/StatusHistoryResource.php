<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StatusHistoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $viewer = $request->user();
        $canSeeInternal = $viewer && (
            $viewer->id === $this->report?->user_id
            || $viewer->hasRole('admin')
            || $viewer->hasRole('volunteer')
        );

        return [
            'id' => $this->id,
            'status_type' => $this->status_type,
            'old_status' => $this->old_status,
            'new_status' => $this->new_status,
            // Internal moderation reasons/actor identities are not public.
            'reason' => $this->when($canSeeInternal, $this->reason),
            'actor' => $this->when(
                $canSeeInternal && $this->relationLoaded('actor'),
                fn () => $this->actor ? [
                    'id' => $this->actor->id,
                    'name' => $this->actor->name,
                ] : null
            ),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
