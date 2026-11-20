<?php

namespace App\Http\Requests\Media;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\File;

class StoreMediaRequest extends FormRequest
{
    public function authorize(): bool { return $this->user() !== null; }

    public function rules(): array
    {
        return [
            'file' => ['required', File::image()->types(['jpg', 'jpeg', 'png', 'webp'])->max(config('laporfasilitas.media_max_kb'))],
        ];
    }
}
