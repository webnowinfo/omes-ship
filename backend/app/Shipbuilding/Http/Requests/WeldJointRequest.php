<?php

namespace App\Shipbuilding\Http\Requests;

use App\Shipbuilding\Models\WeldJoint;
use App\Shipbuilding\Models\Wps;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A joint on the weld map. NDT requirements come as a list, or as the text
 * the form and imports use: `UT 10, VT 100` (method and extent in %).
 */
class WeldJointRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('ndt') && ! $this->has('ndt_requirements')) {
            $this->merge(['ndt_requirements' => self::parseNdt((string) $this->input('ndt'))]);
        }
    }

    public function rules(): array
    {
        /** @var WeldJoint|null $joint */
        $joint = $this->route('weld_joint');
        $projectId = $joint?->project_id ?? $this->route('project')?->id;
        $part = Rule::exists('sb_parts', 'id')->where('project_id', $projectId)->whereNull('deleted_at');

        return [
            'joint_no' => ['required', 'string', 'max:80', Rule::unique('sb_weld_joints', 'joint_no')->where('project_id', $projectId)->ignore($joint)],
            'hull_unit_id' => ['required', 'integer', Rule::exists('sb_hull_units', 'id')->where('project_id', $projectId)->whereNull('deleted_at')],
            // Phase 4b: a pipe weld belongs to its spool (on the weld map of the spool's hull unit).
            'spool_id' => ['nullable', 'integer', Rule::exists('sb_pipe_spools', 'id')->where('project_id', $projectId)->whereNull('deleted_at')],
            'drawing_no' => ['nullable', 'string', 'max:80'],
            'drawing_revision' => ['nullable', 'string', 'max:20'],
            'joint_type' => ['required', Rule::in(Wps::JOINT_TYPES)],
            'part_a_id' => ['nullable', 'integer', $part],
            'part_b_id' => ['nullable', 'integer', $part, 'different:part_a_id'],
            'material_group' => ['nullable', 'string', 'max:10', 'regex:/^\d+(\.\d+)?$/'],
            'thickness_mm' => ['nullable', 'numeric', 'gt:0', 'max:500'],
            'length_mm' => ['nullable', 'numeric', 'gt:0', 'max:999999'],
            'position' => ['nullable', Rule::in(Wps::POSITIONS)],
            'wps_id' => ['nullable', 'integer', Rule::exists('sb_wps', 'id')->where('status', 'approved')->whereNull('deleted_at')],
            'ndt_requirements' => ['nullable', 'array'],
            'ndt_requirements.*.method' => ['required', Rule::in(WeldJoint::NDT_METHODS)],
            'ndt_requirements.*.extent_pct' => ['required', 'numeric', 'min:0', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return ['wps_id.exists' => __('Only an approved WPS can be assigned to a joint.')];
    }

    /** `UT 10, VT 100` or `UT:10; VT:100` → [['method' => 'UT', 'extent_pct' => 10], …] */
    public static function parseNdt(string $text): array
    {
        $out = [];
        foreach (preg_split('/[,;]+/', $text) as $item) {
            if (preg_match('/^\s*([A-Za-z]+)\s*[: ]\s*(\d+(?:[.,]\d+)?)\s*%?\s*$/', $item, $m)) {
                $out[] = ['method' => strtoupper($m[1]), 'extent_pct' => (float) str_replace(',', '.', $m[2])];
            } elseif (trim($item) !== '') {
                $out[] = ['method' => strtoupper(trim($item)), 'extent_pct' => 100.0];
            }
        }

        return $out;
    }
}
