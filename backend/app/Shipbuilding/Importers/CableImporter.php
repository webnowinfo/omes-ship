<?php

namespace App\Shipbuilding\Importers;

use App\Shipbuilding\Http\Requests\CableRequest;
use App\Shipbuilding\Models\Cable;
use App\Shipbuilding\Models\Equipment;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\ShipSystem;
use App\Shipbuilding\Models\Zone;
use Illuminate\Database\Eloquent\Model;

/**
 * The cable schedule by project and cable number. Each end is an equipment
 * tag when one matches, else kept as a free-text location; the route is the
 * zone codes in order ("ER > ER-FL2 > CR"), each a zone of the project.
 */
class CableImporter extends ShipbuildingImporter
{
    public function key(): string
    {
        return 'sb_cables';
    }

    public function label(): string
    {
        return __('Cable schedule (shipbuilding)');
    }

    public function description(): string
    {
        return __('Cables with their type, ends, design length and route through the zones. Import the zones, systems and equipment first.');
    }

    public function fields(): array
    {
        return [
            'project' => ['label' => __('Project'), 'required' => true, 'type' => 'text'],
            'cable_no' => ['label' => __('Cable no.'), 'required' => true, 'type' => 'text', 'aliases' => ['cable', 'cable number']],
            'cable_type' => ['label' => __('Cable type'), 'required' => true, 'type' => 'text', 'aliases' => ['type']],
            'system' => ['label' => __('System'), 'required' => false, 'type' => 'text', 'aliases' => ['sfi']],
            'from' => ['label' => __('From'), 'required' => true, 'type' => 'text', 'description' => __('An equipment tag, or a location.')],
            'to' => ['label' => __('To'), 'required' => true, 'type' => 'text', 'description' => __('An equipment tag, or a location.')],
            'design_length_m' => ['label' => __('Design length (m)'), 'required' => true, 'type' => 'number', 'aliases' => ['length']],
            'route' => ['label' => __('Route'), 'required' => false, 'type' => 'text', 'description' => __('Zone codes in order, separated by > or commas.')],
        ];
    }

    public function sample(): array
    {
        return [
            'headers' => ['project', 'cable_no', 'cable_type', 'system', 'from', 'to', 'design_length_m', 'route'],
            'rows' => [
                ['NB-118', 'C-721-001', 'MGCG 3x2.5', '721', 'MSB-1', 'P-721-01', '38', 'ER > ER-FL2'],
            ],
        ];
    }

    protected function rowRules(): array
    {
        return [
            'project' => ['required', 'string'],
            'cable_no' => ['required', 'string', 'max:80'],
            'cable_type' => ['required', 'string', 'max:50'],
            'from' => ['required', 'string', 'max:100'],
            'to' => ['required', 'string', 'max:100'],
            'design_length_m' => ['required', 'numeric', 'gt:0'],
        ];
    }

    protected function find(array $row): ?Model
    {
        $projectId = Project::where('code', $row['project'])->value('id');

        return $projectId ? Cable::where('project_id', $projectId)->where('cable_no', $row['cable_no'])->first() : null;
    }

    protected function write(array $row, ?Model $existing): void
    {
        $project = Project::where('code', $row['project'])->first() ?? $this->fail('project', __('No project ":value".', ['value' => $row['project']]));
        $data = $this->present($row, ['cable_no', 'cable_type', 'design_length_m']);
        if (! empty($row['system'])) {
            $data['system_id'] = ShipSystem::where('project_id', $project->id)->where('code', $row['system'])->value('id')
                ?? $this->fail('system', __('No :what ":value" in :project.', ['what' => __('system'), 'value' => $row['system'], 'project' => $project->code]));
        }
        foreach (['from', 'to'] as $end) {
            $tagId = Equipment::where('project_id', $project->id)->where('tag_no', $row[$end])->value('id');
            $data["{$end}_equipment_id"] = $tagId;
            $data["{$end}_location"] = $tagId ? null : $row[$end];
        }
        if (array_key_exists('route', $row)) {
            $codes = CableRequest::parseRoute($row['route']);
            $unknown = array_diff($codes, Zone::where('project_id', $project->id)->whereIn('code', $codes)->pluck('code')->all());
            if ($unknown !== []) {
                $this->fail('route', __('No zone :codes in this project.', ['codes' => implode(', ', $unknown)]));
            }
            $data['route'] = $codes ?: null;
        }
        $existing ? $existing->update($data) : Cable::create([...$data, 'project_id' => $project->id]);
    }
}
