<?php

namespace App\Shipbuilding\Importers;

use App\Shipbuilding\Models\HullUnit;
use App\Shipbuilding\Models\PipeSpool;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\ShipSystem;
use App\Shipbuilding\Models\Zone;
use Illuminate\Database\Eloquent\Model;

/**
 * The spool list from the piping isometrics, by project and spool number;
 * system, zone and hull unit by code. Status is not imported: it moves
 * through the yard's own steps.
 */
class SpoolImporter extends ShipbuildingImporter
{
    public function key(): string
    {
        return 'sb_pipe_spools';
    }

    public function label(): string
    {
        return __('Pipe spools (shipbuilding)');
    }

    public function description(): string
    {
        return __('The spool list from the piping isometrics. Import the systems and zones first.');
    }

    public function fields(): array
    {
        return [
            'project' => ['label' => __('Project'), 'required' => true, 'type' => 'text'],
            'spool_no' => ['label' => __('Spool no.'), 'required' => true, 'type' => 'text', 'aliases' => ['spool', 'spool number']],
            'system' => ['label' => __('System'), 'required' => false, 'type' => 'text', 'aliases' => ['sfi']],
            'zone' => ['label' => __('Zone'), 'required' => false, 'type' => 'text'],
            'unit' => ['label' => __('Hull unit'), 'required' => false, 'type' => 'text', 'aliases' => ['block']],
            'iso_drawing_no' => ['label' => __('Isometric'), 'required' => false, 'type' => 'text', 'aliases' => ['iso', 'isometric']],
            'iso_revision' => ['label' => __('Isometric revision'), 'required' => false, 'type' => 'text', 'aliases' => ['rev']],
            'line_class' => ['label' => __('Piping class'), 'required' => false, 'type' => 'text', 'aliases' => ['class']],
            'nominal_diameter' => ['label' => __('Nominal diameter'), 'required' => true, 'type' => 'text', 'aliases' => ['dn']],
            'length_m' => ['label' => __('Length (m)'), 'required' => false, 'type' => 'number'],
            'weight_kg' => ['label' => __('Weight (kg)'), 'required' => false, 'type' => 'number'],
            'test_pressure_bar' => ['label' => __('Test pressure (bar)'), 'required' => false, 'type' => 'number'],
            'coating_spec' => ['label' => __('Coating'), 'required' => false, 'type' => 'text'],
        ];
    }

    public function sample(): array
    {
        return [
            'headers' => ['project', 'spool_no', 'system', 'zone', 'unit', 'iso_drawing_no', 'iso_revision', 'line_class', 'nominal_diameter', 'length_m', 'weight_kg', 'test_pressure_bar', 'coating_spec'],
            'rows' => [
                ['NB-118', '721-FO-001-S01', '721', 'ER-FL2', 'B110', 'ISO-721-001', 'B', 'P2', 'DN80', '4.2', '38', '16', 'Painted'],
            ],
        ];
    }

    protected function rowRules(): array
    {
        return [
            'project' => ['required', 'string'],
            'spool_no' => ['required', 'string', 'max:80'],
            'nominal_diameter' => ['required', 'string', 'max:20'],
            'length_m' => ['nullable', 'numeric', 'min:0'],
            'weight_kg' => ['nullable', 'numeric', 'min:0'],
            'test_pressure_bar' => ['nullable', 'numeric', 'gt:0'],
        ];
    }

    protected function find(array $row): ?Model
    {
        $projectId = Project::where('code', $row['project'])->value('id');

        return $projectId ? PipeSpool::where('project_id', $projectId)->where('spool_no', $row['spool_no'])->first() : null;
    }

    protected function write(array $row, ?Model $existing): void
    {
        $project = Project::where('code', $row['project'])->first() ?? $this->fail('project', __('No project ":value".', ['value' => $row['project']]));
        $data = $this->present($row, ['spool_no', 'iso_drawing_no', 'iso_revision', 'line_class', 'nominal_diameter', 'length_m', 'weight_kg', 'test_pressure_bar', 'coating_spec']);
        foreach ([['system', 'system_id', ShipSystem::class], ['zone', 'zone_id', Zone::class], ['unit', 'hull_unit_id', HullUnit::class]] as [$field, $column, $model]) {
            if (! empty($row[$field])) {
                $data[$column] = $model::where('project_id', $project->id)->where('code', $row[$field])->value('id')
                    ?? $this->fail($field, __('No :what ":value" in :project.', ['what' => __($field), 'value' => $row[$field], 'project' => $project->code]));
            }
        }
        $existing ? $existing->update($data) : PipeSpool::create([...$data, 'project_id' => $project->id]);
    }
}
