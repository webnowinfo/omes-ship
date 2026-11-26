<?php

namespace App\Shipbuilding\Http\Requests;

use App\Shipbuilding\Models\SteelSpec;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create or update a steel spec; one per material. */
class SteelSpecRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'material_id' => ['required', 'integer', Rule::exists('materials', 'id'), Rule::unique('sb_steel_specs', 'material_id')->ignore($this->route('steel_spec'))],
            'form' => ['required', Rule::in(SteelSpec::FORMS)],
            'grade' => ['required', 'string', 'max:30'],
            'thickness_mm' => ['nullable', 'numeric', 'gt:0', 'max:999'],
            'std_width_mm' => ['nullable', 'numeric', 'gt:0', 'max:99999'],
            'std_length_mm' => ['nullable', 'numeric', 'gt:0', 'max:99999'],
            'profile_designation' => ['nullable', 'string', 'max:50', 'required_if:form,profile'],
            'required_certificate' => ['nullable', Rule::in(SteelSpec::CERTIFICATES)],
        ];
    }

    public function messages(): array
    {
        return ['material_id.unique' => __('This material already has a steel specification. Edit that one instead.')];
    }
}
