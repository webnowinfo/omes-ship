<?php

namespace App\Shipbuilding\Http\Requests;

use App\Shipbuilding\Models\HullUnit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Create or update a hull unit. Its code is unique within the project; that
 * the parent belongs to the same project and is not inside the unit's own
 * subtree is checked by HullUnitService.
 */
class HullUnitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        /** @var HullUnit|null $unit */
        $unit = $this->route('hull_unit');
        $projectId = $unit?->project_id ?? $this->route('project')?->id;

        return [
            'code' => ['required', 'string', 'max:50', Rule::unique('sb_hull_units', 'code')->where('project_id', $projectId)->ignore($unit)],
            'name' => ['nullable', 'string', 'max:255'],
            'parent_id' => ['nullable', 'integer', Rule::exists('sb_hull_units', 'id')],
            'level_id' => ['required', 'integer', Rule::exists('sb_unit_levels', 'id')],
            'frame_from' => ['nullable', 'string', 'max:20'],
            'frame_to' => ['nullable', 'string', 'max:20'],
            'deck' => ['nullable', 'string', 'max:50'],
            'side' => ['nullable', Rule::in(HullUnit::SIDES)],
            'net_weight_t' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            // Not `gte:net_weight_t`: that rule fails whenever the net weight is empty.
            'gross_weight_t' => ['nullable', 'numeric', 'min:0', 'max:9999999', function (string $attribute, mixed $value, \Closure $fail) {
                $net = $this->input('net_weight_t');
                if (is_numeric($net) && (float) $value < (float) $net) {
                    $fail(__('The gross weight includes outfitting and lifting gear, so it cannot be below the net weight.'));
                }
            }],
            'cog_x_m' => ['nullable', 'numeric', 'between:-9999,9999'],
            'cog_y_m' => ['nullable', 'numeric', 'between:-9999,9999'],
            'cog_z_m' => ['nullable', 'numeric', 'between:-9999,9999'],
            // Erecting through the form follows the erection rule (waits for its predecessors, crane can lift it).
            'status' => ['required', Rule::in(HullUnit::STATUSES), function (string $attribute, mixed $value, \Closure $fail) use ($unit) {
                if ($value === 'erected' && $unit && $unit->status !== 'erected'
                    && ($problems = app(\App\Shipbuilding\Services\ErectionService::class)->problems($unit))) {
                    $fail(implode(' ', $problems));
                }
            }],
        ];
    }
}
