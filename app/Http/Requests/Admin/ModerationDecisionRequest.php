<?php

namespace App\Http\Requests\Admin;

use App\Enums\ModerationDecision;
use App\Models\Report;
use App\Support\ReportLimits;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ModerationDecisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null || Gate::forUser($user)->denies('review', Report::class)) {
            return false;
        }

        // Volunteers may only recommend. Decisions that change status are admin-only.
        return ! $this->requestedDecision()?->changesStatus()
            || Gate::forUser($user)->allows('publish', Report::class);
    }

    public function rules(): array
    {
        return [
            'decision' => ['required', Rule::enum(ModerationDecision::class)],
            'notes' => [
                Rule::requiredIf(fn () => $this->requestedDecision()?->requiresNotes() ?? false),
                'nullable',
                'string',
                'max:' . ReportLimits::NOTE_MAX,
            ],
            'expected_version' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function decision(): ModerationDecision
    {
        return ModerationDecision::from($this->validated('decision'));
    }

    public function expectedVersion(): ?int
    {
        $version = $this->validated('expected_version');

        return $version === null ? null : (int) $version;
    }

    private function requestedDecision(): ?ModerationDecision
    {
        return ModerationDecision::tryFrom((string) $this->input('decision'));
    }
}
