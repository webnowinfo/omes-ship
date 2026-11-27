<?php

namespace App\Shipbuilding\Importers;

use App\Shipbuilding\Http\Requests\WeldJointRequest;
use App\Shipbuilding\Models\HullUnit;
use App\Shipbuilding\Models\Part;
use App\Shipbuilding\Models\PipeSpool;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\WeldJoint;
use App\Shipbuilding\Models\Wps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/**
 * The weld map from the design system's weld list, identified by project and
 * joint number. The WPS is matched by code (its approved revision); NDT as
 * `UT 10, VT 100`. A joint already welded keeps its status — re-importing
 * never resets work done.
 */
class WeldJointImporter extends ShipbuildingImporter
{
    public function key(): string
    {
        return 'sb_weld_joints';
    }

    public function label(): string
    {
        return __('Weld joints (shipbuilding)');
    }

    public function description(): string
    {
        return __('The weld map: joints per hull unit with type, thickness, position, WPS and NDT extent. Import the hull units and parts first.');
    }

    public function chunkSize(): ?int
    {
        return 500;
    }

    public function fields(): array
    {
        return [
            'project' => ['label' => __('Project'), 'required' => true, 'type' => 'text', 'aliases' => ['project code']],
            'joint_no' => ['label' => __('Joint no.'), 'required' => true, 'type' => 'text', 'aliases' => ['joint', 'weld', 'weld no']],
            'unit' => ['label' => __('Hull unit'), 'required' => true, 'type' => 'text', 'aliases' => ['unit code', 'block', 'panel']],
            'joint_type' => ['label' => __('Joint type'), 'required' => true, 'type' => 'text', 'description' => __('BW (butt) or FW (fillet).'), 'aliases' => ['type']],
            'spool' => ['label' => __('Spool no.'), 'required' => false, 'type' => 'text', 'description' => __('For a pipe weld: the spool it belongs to.')],
            'drawing_no' => ['label' => __('Drawing no.'), 'required' => false, 'type' => 'text', 'aliases' => ['drawing', 'dwg']],
            'drawing_revision' => ['label' => __('Drawing revision'), 'required' => false, 'type' => 'text', 'aliases' => ['rev']],
            'part_a' => ['label' => __('Part A'), 'required' => false, 'type' => 'text', 'aliases' => ['part 1']],
            'part_b' => ['label' => __('Part B'), 'required' => false, 'type' => 'text', 'aliases' => ['part 2']],
            'material_group' => ['label' => __('Material group (ISO/TR 15608)'), 'required' => false, 'type' => 'text', 'aliases' => ['group']],
            'thickness_mm' => ['label' => __('Thickness (mm)'), 'required' => false, 'type' => 'number', 'aliases' => ['thickness', 't']],
            'length_mm' => ['label' => __('Length (mm)'), 'required' => false, 'type' => 'number', 'aliases' => ['length']],
            'position' => ['label' => __('Position'), 'required' => false, 'type' => 'text', 'description' => __('ISO 6947, e.g. PA, PF.')],
            'wps' => ['label' => __('WPS'), 'required' => false, 'type' => 'text', 'description' => __('Code of an approved WPS.')],
            'ndt' => ['label' => __('NDT'), 'required' => false, 'type' => 'text', 'description' => __('Method and extent in %, e.g. UT 10, VT 100.')],
        ];
    }

    public function sample(): array
    {
        return [
            'headers' => ['project', 'joint_no', 'unit', 'joint_type', 'drawing_no', 'drawing_revision', 'part_a', 'part_b', 'thickness_mm', 'length_mm', 'position', 'wps', 'ndt'],
            'rows' => [
                ['NB-118', 'W-210-02-001', 'P210-02', 'BW', 'H-210-02', 'C', '210-02-001', '210-02-002', '12', '6000', 'PA', 'WPS-135-BW-01', 'UT 10, VT 100'],
                ['NB-118', 'W-210-02-101', 'P210-02', 'FW', 'H-210-02', 'C', '210-02-001', '210-02-005', '10', '5400', 'PB', 'WPS-135-FW-01', 'MT 10, VT 100'],
            ],
        ];
    }

    protected function rowRules(): array
    {
        return [
            'project' => ['required', 'string'],
            'joint_no' => ['required', 'string', 'max:80'],
            'unit' => ['required', 'string'],
            'joint_type' => ['required', Rule::in(Wps::JOINT_TYPES)],
            'material_group' => ['nullable', 'string', 'regex:/^\d+(\.\d+)?$/'],
            'thickness_mm' => ['nullable', 'numeric', 'gt:0'],
            'length_mm' => ['nullable', 'numeric', 'gt:0'],
            'position' => ['nullable', Rule::in(Wps::POSITIONS)],
        ];
    }

    protected function find(array $row): ?Model
    {
        $projectId = Project::where('code', $row['project'])->value('id');

        return $projectId ? WeldJoint::where('project_id', $projectId)->where('joint_no', $row['joint_no'])->first() : null;
    }

    protected function write(array $row, ?Model $existing): void
    {
        $project = Project::where('code', $row['project'])->first()
            ?? $this->fail('project', __('No project ":value".', ['value' => $row['project']]));
        $unitId = HullUnit::where('project_id', $project->id)->where('code', $row['unit'])->value('id')
            ?? $this->fail('unit', __('No unit ":value" in :project. Import the hull units first.', ['value' => $row['unit'], 'project' => $project->code]));

        $data = [
            ...$this->present($row, ['joint_no', 'joint_type', 'drawing_no', 'drawing_revision', 'material_group', 'thickness_mm', 'length_mm', 'position']),
            'hull_unit_id' => $unitId,
        ];
        foreach (['part_a' => 'part_a_id', 'part_b' => 'part_b_id'] as $field => $column) {
            if (! empty($row[$field])) {
                $data[$column] = Part::where('project_id', $project->id)->where('part_no', $row[$field])->value('id')
                    ?? $this->fail($field, __('No part ":value" in :project. Import the parts first.', ['value' => $row[$field], 'project' => $project->code]));
            }
        }
        if (! empty($row['spool'])) {
            $data['spool_id'] = PipeSpool::where('project_id', $project->id)->where('spool_no', $row['spool'])->value('id')
                ?? $this->fail('spool', __('No spool ":value" in :project. Import the spools first.', ['value' => $row['spool'], 'project' => $project->code]));
        }
        if (! empty($row['wps'])) {
            $data['wps_id'] = Wps::where('code', $row['wps'])->where('status', 'approved')->value('id')
                ?? $this->fail('wps', __('No approved WPS ":value".', ['value' => $row['wps']]));
        }
        if (! empty($row['ndt'])) {
            $data['ndt_requirements'] = WeldJointRequest::parseNdt($row['ndt']);
            foreach ($data['ndt_requirements'] as $r) {
                if (! in_array($r['method'], WeldJoint::NDT_METHODS, true)) {
                    $this->fail('ndt', __('Unknown NDT method ":value".', ['value' => $r['method']]));
                }
            }
        }

        $existing ? $existing->update($data) : WeldJoint::create([...$data, 'project_id' => $project->id]);
    }
}
