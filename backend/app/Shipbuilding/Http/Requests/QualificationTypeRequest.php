<?php

namespace App\Shipbuilding\Http\Requests;

use App\Shipbuilding\Models\QualificationType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create or update a qualification type. Access is the `shipbuilding` tab. */
class QualificationTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:50', Rule::unique('sb_qualification_types', 'code')->ignore($this->route('qualification_type'))],
            'name' => ['required', 'string', 'max:255'],
            'category' => ['required', Rule::in(QualificationType::CATEGORIES)],
            'default_validity_months' => ['nullable', 'integer', 'min:1', 'max:240'],
            'warning_days' => ['required', 'integer', 'min:0', 'max:365'],
            'requires_document' => ['boolean'],
            'is_active' => ['boolean'],
        ];
    }
}
