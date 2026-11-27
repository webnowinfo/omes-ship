<?php

namespace App\Shipbuilding\Http\Requests;

use App\Shipbuilding\Models\PipeSpool;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A pipe spool of the project, from its isometric. The status is not edited
 * here: it moves one step at a time through "next status" and the spool
 * station, each step with its check.
 */
class PipeSpoolRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        /** @var PipeSpool|null $spool */
        $spool = $this->route('spool');
        $projectId = $spool?->project_id ?? $this->route('project')?->id;
        $inProject = fn (string $table) => Rule::exists($table, 'id')->where('project_id', $projectId)->whereNull('deleted_at');

        return [
            'spool_no' => ['required', 'string', 'max:80', Rule::unique('sb_pipe_spools', 'spool_no')->where('project_id', $projectId)->ignore($spool)],
            'system_id' => ['nullable', 'integer', $inProject('sb_systems')],
            'zone_id' => ['nullable', 'integer', $inProject('sb_zones')],
            'hull_unit_id' => ['nullable', 'integer', $inProject('sb_hull_units')],
            'iso_drawing_no' => ['nullable', 'string', 'max:80'],
            'iso_revision' => ['nullable', 'string', 'max:20'],
            'line_class' => ['nullable', 'string', 'max:30'],
            'material_id' => ['nullable', 'integer', Rule::exists('materials', 'id')],
            'nominal_diameter' => ['required', 'string', 'max:20'],
            'length_m' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'weight_kg' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'test_pressure_bar' => ['nullable', 'numeric', 'gt:0', 'max:9999'],
            'coating_spec' => ['nullable', 'string', 'max:80'],
            'location' => ['nullable', 'string', 'max:100'],
        ];
    }
}
