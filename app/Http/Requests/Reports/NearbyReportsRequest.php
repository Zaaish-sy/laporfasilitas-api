<?php

namespace App\Http\Requests\Reports;

use Illuminate\Foundation\Http\FormRequest;

class NearbyReportsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Published reports are public resources.
    }

    public function rules(): array
    {
        return [
            // ±85° is sufficient for the Samarinda pilot and avoids longitude
            // singularities near the poles in the bounding-box approximation.
            'lat' => ['required', 'numeric', 'between:-85,85'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'radius_m' => ['sometimes', 'integer', 'min:100', 'max:50000'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ];
    }
}
