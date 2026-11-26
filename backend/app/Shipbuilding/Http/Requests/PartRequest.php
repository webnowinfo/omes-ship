<?php

namespace App\Shipbuilding\Http\Requests;

use App\Shipbuilding\Models\Part;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create or update a part; its unit must be one of the project's. */
class PartRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        /** @var Part|null $part */
        $part = $this->route('part');
        $projectId = $part?->project_id ?? $this->route('project')?->id;

        return [
            'part_no' => ['required', 'string', 'max:80', Rule::unique('sb_parts', 'part_no')->where('project_id', $projectId)->ignore($part)],
            'hull_unit_id' => ['required', 'integer', Rule::exists('sb_hull_units', 'id')->where('project_id', $projectId)->whereNull('deleted_at')],
            'drawing_no' => ['nullable', 'string', 'max:80'],
            'drawing_revision' => ['nullable', 'string', 'max:20'],
            'part_type' => ['required', Rule::in(Part::TYPES)],
            'material_id' => ['nullable', 'integer', Rule::exists('materials', 'id')],
            'thickness_mm' => ['nullable', 'numeric', 'gt:0', 'max:999'],
            'length_mm' => ['nullable', 'numeric', 'gt:0', 'max:999999'],
            'width_mm' => ['nullable', 'numeric', 'gt:0', 'max:999999'],
            'net_weight_kg' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'needs_forming' => ['boolean'],
            'status' => ['required', Rule::in(Part::STATUSES), function ($attribute, $value, $fail) {
                if ($value === 'formed' && ! $this->boolean('needs_forming')) {
                    $fail(__('Only a part that needs forming can be formed.'));
                }
            }],
        ];
    }
}
