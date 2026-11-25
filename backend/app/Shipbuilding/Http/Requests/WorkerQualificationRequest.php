<?php

namespace App\Shipbuilding\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Record or correct a qualification. An empty expiry is filled from the type's
 * default validity by the controller, so the form can leave it blank.
 */
class WorkerQualificationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'worker_id' => ['required', 'integer', Rule::exists('workers', 'id')],
            'qualification_type_id' => ['required', 'integer', Rule::exists('sb_qualification_types', 'id')],
            'certificate_no' => ['nullable', 'string', 'max:100'],
            'issued_by' => ['nullable', 'string', 'max:255'],
            'issued_at' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'expires_at' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:issued_at'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
