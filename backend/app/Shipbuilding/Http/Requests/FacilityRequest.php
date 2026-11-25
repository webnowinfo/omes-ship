<?php

namespace App\Shipbuilding\Http\Requests;

use App\Shipbuilding\Models\Facility;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create or update a facility. Access is the `shipbuilding` tab. */
class FacilityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:50', Rule::unique('sb_facilities', 'code')->ignore($this->route('facility'))],
            'name' => ['required', 'string', 'max:255'],
            'kind' => ['required', Rule::in(Facility::KINDS)],
            'max_length_m' => ['nullable', 'numeric', 'gt:0', 'max:999999'],
            'max_beam_m' => ['nullable', 'numeric', 'gt:0', 'max:999999'],
            'max_draft_m' => ['nullable', 'numeric', 'gt:0', 'max:999999'],
            'lift_capacity_t' => ['nullable', 'numeric', 'gt:0', 'max:99999999'],
            'floor_area_m2' => ['nullable', 'numeric', 'gt:0', 'max:99999999', 'required_if:kind,assembly_area'],
            'line_id' => ['nullable', 'integer', Rule::exists('lines', 'id')],
            'is_active' => ['boolean'],
        ];
    }
}
