<?php

namespace App\Shipbuilding\Http\Requests;

use App\Shipbuilding\Models\Vessel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Create or update a vessel. A vessel needs a name, a hull number or an IMO
 * number — something a person can find it by.
 */
class VesselRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'flag' => $this->filled('flag') ? strtoupper(trim((string) $this->input('flag'))) : null,
            'imo_no' => $this->filled('imo_no') ? preg_replace('/^IMO\s*/i', '', trim((string) $this->input('imo_no'))) : null,
        ]);
    }

    public function rules(): array
    {
        $vessel = $this->route('vessel');

        return [
            'name' => ['nullable', 'string', 'max:255', 'required_without_all:hull_no,imo_no'],
            'hull_no' => ['nullable', 'string', 'max:50', Rule::unique('sb_vessels', 'hull_no')->ignore($vessel)],
            'imo_no' => [
                'nullable', 'string', Rule::unique('sb_vessels', 'imo_no')->ignore($vessel),
                function (string $attribute, mixed $value, \Closure $fail) {
                    if (! Vessel::isValidImo((string) $value)) {
                        $fail(__('The IMO number must be 7 digits with a valid check digit.'));
                    }
                },
            ],
            'vessel_type_id' => ['required', 'integer', Rule::exists('sb_vessel_types', 'id')],
            'owner_company_id' => ['nullable', 'integer', Rule::exists('companies', 'id')],
            'class_society' => ['nullable', 'string', 'max:50'],
            'class_notation' => ['nullable', 'string', 'max:255'],
            'flag' => ['nullable', 'string', 'regex:/^[A-Z]{2}$/'],
            'loa_m' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'beam_m' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'depth_m' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'design_draft_m' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'lightship_t' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'dwt_t' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'gt' => ['nullable', 'integer', 'min:0', 'max:4000000000'],
            'built_by_us' => ['boolean'],
            'delivered_at' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required_without_all' => __('Give the vessel a name, a hull number or an IMO number.'),
            'flag.regex' => __('The flag must be a two-letter country code, e.g. PL.'),
        ];
    }
}
