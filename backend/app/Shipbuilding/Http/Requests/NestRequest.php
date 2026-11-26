<?php

namespace App\Shipbuilding\Http\Requests;

use App\Shipbuilding\Models\Nest;
use App\Shipbuilding\Models\NestPart;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create or update a nest (cutting plan). */
class NestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        /** @var Nest|null $nest */
        $nest = $this->route('nest');
        $projectId = $nest?->project_id ?? $this->route('project')?->id;

        return [
            'nest_no' => ['required', 'string', 'max:50', Rule::unique('sb_nests', 'nest_no')->where('project_id', $projectId)->ignore($nest)],
            'material_id' => ['required', 'integer', Rule::exists('materials', 'id'), function ($attribute, $value, $fail) use ($nest) {
                // The parts already on the nest are cut from its material.
                if ($nest && (int) $value !== $nest->material_id && NestPart::where('nest_id', $nest->id)->exists()) {
                    $fail(__('Remove the parts before changing the plate material.'));
                }
            }],
            'workstation_id' => ['nullable', 'integer', Rule::exists('workstations', 'id')],
            'plate_length_mm' => ['required', 'numeric', 'gt:0', 'max:99999'],
            'plate_width_mm' => ['required', 'numeric', 'gt:0', 'max:99999'],
            'utilisation_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'program_ref' => ['nullable', 'string', 'max:100'],
        ];
    }
}
