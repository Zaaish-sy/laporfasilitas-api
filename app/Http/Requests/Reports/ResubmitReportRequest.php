<?php

namespace App\Http\Requests\Reports;

use App\Models\Report;
use App\Support\ReportLimits;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * The author's answer to a "needs revision" decision. Every content field is optional: only
 * what is sent is changed. Status fields are not accepted at all; the server owns them.
 */
class ResubmitReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $report = $this->route('report');

        return $user !== null
            && $report instanceof Report
            && Gate::forUser($user)->allows('resubmit', $report);
    }

    public function rules(): array
    {
        return [
            'expected_version' => ['required', 'integer', 'min:1'],
            'note' => ['nullable', 'string', 'max:' . ReportLimits::NOTE_MAX],
            'category_id' => ['sometimes', 'uuid', Rule::exists('categories', 'id')->where('is_active', true)],
            'title' => ['sometimes', 'required', 'string', 'max:140'],
            'description' => ['sometimes', 'required', 'string', 'max:3000'],
            'location' => ['sometimes', 'array'],
            'location.latitude' => ['required_with:location', 'numeric', 'between:-90,90'],
            'location.longitude' => ['required_with:location', 'numeric', 'between:-180,180'],
            'location.address' => ['nullable', 'string', 'max:1000'],
            // Photos can only be added. The first one stays the primary photo.
            'images' => ['sometimes', 'array', 'max:' . (ReportLimits::MAX_IMAGES - 1)],
            'images.*.media_file_id' => ['required', 'uuid', 'distinct'],
        ];
    }
}
