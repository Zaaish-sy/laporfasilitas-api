<?php

namespace App\Http\Requests\Reports;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->account_status === 'active';
    }

    public function rules(): array
    {
        return [
            'category_id' => ['required', 'uuid', Rule::exists('categories', 'id')->where('is_active', true)],
            'title' => ['required', 'string', 'max:140'],
            'description' => ['required', 'string', 'max:3000'],
            'location' => ['required', 'array'],
            'location.latitude' => ['required', 'numeric', 'between:-90,90'],
            'location.longitude' => ['required', 'numeric', 'between:-180,180'],
            'location.address' => ['nullable', 'string', 'max:1000'],
            'images' => ['required', 'array', 'min:1', 'max:5'],
            'images.*.media_file_id' => ['required', 'uuid', 'distinct'],
            'images.*.display_order' => ['required', 'integer', 'min:0', 'max:4', 'distinct'],
            'images.*.is_primary' => ['required', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $images = $this->input('images', []);
            if (is_array($images) && count(array_filter($images, fn ($item) => ($item['is_primary'] ?? false) === true || ($item['is_primary'] ?? null) === 1 || ($item['is_primary'] ?? null) === '1')) !== 1) {
                $validator->errors()->add('images', 'Tepat satu foto harus ditandai sebagai foto utama.');
            }
        }];
    }
}
