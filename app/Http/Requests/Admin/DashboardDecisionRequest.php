<?php

namespace App\Http\Requests\Admin;

/**
 * The same decision rules as the API, with two differences for the dashboard: the form always
 * carries the report version it was opened at, and the messages are in Indonesian.
 */
class DashboardDecisionRequest extends ModerationDecisionRequest
{
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'expected_version' => ['required', 'integer', 'min:1'],
        ]);
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'decision.required' => 'Pilih salah satu keputusan.',
            'decision.enum' => 'Keputusan tidak dikenal.',
            'notes.required' => 'Catatan wajib diisi untuk keputusan ini.',
            'notes.max' => 'Catatan terlalu panjang.',
            'expected_version.required' => 'Muat ulang halaman ini lalu coba lagi.',
            'expected_version.integer' => 'Muat ulang halaman ini lalu coba lagi.',
            'expected_version.min' => 'Muat ulang halaman ini lalu coba lagi.',
        ];
    }
}
