<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MediaFileResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'media_file_id' => $this->id,
            'mime_type' => $this->mime_type,
            'file_size' => (int) $this->file_size,
            'preview_url' => route('api.v1.media.show', ['media' => $this->id]),
        ];
    }
}
