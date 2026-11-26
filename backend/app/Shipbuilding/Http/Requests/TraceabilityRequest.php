<?php

namespace App\Shipbuilding\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A traceability search: a heat number or a plate lot number (forward), or a
 * part or hull unit of a project (backward).
 */
class TraceabilityRequest extends FormRequest
{
    public const TYPES = ['heat', 'lot', 'part', 'unit'];

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'type' => ['nullable', Rule::in(self::TYPES)],
            'q' => ['nullable', 'string', 'max:100'],
            'project' => ['nullable', 'integer', Rule::exists('sb_projects', 'id')->whereNull('deleted_at'),
                Rule::requiredIf(fn () => in_array($this->input('type'), ['part', 'unit'], true) && filled($this->input('q')))],
        ];
    }
}
