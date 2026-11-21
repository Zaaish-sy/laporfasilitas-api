<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReportResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $viewer = $request->user();
        $canSeeInternal = $viewer && (
            $viewer->id === $this->user_id || $viewer->hasRole('admin') || $viewer->hasRole('volunteer')
        );

        return [
            'id' => $this->id,
            'category' => CategoryResource::make($this->whenLoaded('category')),
            'title' => $this->title,
            'description' => $this->description,
            'location' => [
                'latitude' => (float) $this->latitude,
                'longitude' => (float) $this->longitude,
                'address' => $this->address,
            ],
            'images' => $this->whenLoaded('images', fn () => $this->images->map(fn ($image) => [
                'id' => $image->id,
                'url' => route('api.v1.media.show', ['media' => $image->media_file_id]),
                'is_primary' => (bool) $image->is_primary,
                'display_order' => (int) $image->display_order,
            ])),
            'moderation_status' => $this->when($canSeeInternal, $this->moderation_status),
            'publication_status' => $this->when($canSeeInternal, $this->publication_status),
            'resolution_status' => $this->resolution_status,
            'version' => $this->when($canSeeInternal, fn () => (int) $this->version),
            'distance_m' => $this->when(
                array_key_exists('distance_m', $this->resource->getAttributes()),
                fn () => (int) round((float) $this->distance_m)
            ),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
