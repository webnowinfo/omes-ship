<?php

namespace App\Shipbuilding\Importers;

use App\Shipbuilding\Models\HullUnit;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\Zone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/** Zones, compartments, rooms and tanks by project and code; parents first; `units` the hull units a zone spans. */
class ZoneImporter extends ShipbuildingImporter
{
    public function key(): string
    {
        return 'sb_zones';
    }

    public function label(): string
    {
        return __('Zones (shipbuilding)');
    }

    public function description(): string
    {
        return __('The spatial breakdown for outfitting: zones, compartments, rooms and tanks. A parent must come earlier in the file or exist already.');
    }

    public function fields(): array
    {
        return [
            'project' => ['label' => __('Project'), 'required' => true, 'type' => 'text'],
            'code' => ['label' => __('Code'), 'required' => true, 'type' => 'text', 'aliases' => ['zone', 'zone code']],
            'name' => ['label' => __('Name'), 'required' => false, 'type' => 'text'],
            'kind' => ['label' => __('Kind'), 'required' => false, 'type' => 'text', 'description' => __('zone, compartment, room, tank or void.')],
            'parent' => ['label' => __('Parent code'), 'required' => false, 'type' => 'text', 'aliases' => ['parent zone']],
            'deck' => ['label' => __('Deck'), 'required' => false, 'type' => 'text'],
            'frame_from' => ['label' => __('Frame from'), 'required' => false, 'type' => 'text'],
            'frame_to' => ['label' => __('Frame to'), 'required' => false, 'type' => 'text'],
            'units' => ['label' => __('Hull units'), 'required' => false, 'type' => 'text', 'description' => __('Unit codes the zone spans, separated by commas.')],
        ];
    }

    public function sample(): array
    {
        return [
            'headers' => ['project', 'code', 'name', 'kind', 'parent', 'deck', 'frame_from', 'frame_to', 'units'],
            'rows' => [
                ['NB-118', 'ER', 'Engine room', 'zone', '', '', '-4', '30', 'R1'],
                ['NB-118', 'ER-FL2', 'Engine room, 2nd platform', 'compartment', 'ER', '2nd platform', '8', '24', 'B110'],
            ],
        ];
    }

    protected function rowRules(): array
    {
        return [
            'project' => ['required', 'string'],
            'code' => ['required', 'string', 'max:50'],
            'kind' => ['nullable', Rule::in(Zone::KINDS)],
        ];
    }

    protected function find(array $row): ?Model
    {
        $projectId = Project::where('code', $row['project'])->value('id');

        return $projectId ? Zone::where('project_id', $projectId)->where('code', $row['code'])->first() : null;
    }

    protected function write(array $row, ?Model $existing): void
    {
        $project = Project::where('code', $row['project'])->first() ?? $this->fail('project', __('No project ":value".', ['value' => $row['project']]));
        $data = $this->present($row, ['code', 'name', 'kind', 'deck', 'frame_from', 'frame_to']);
        if (! empty($row['parent'])) {
            $data['parent_id'] = Zone::where('project_id', $project->id)->where('code', $row['parent'])->value('id')
                ?? $this->fail('parent', __('No zone ":value" in :project. List parents first.', ['value' => $row['parent'], 'project' => $project->code]));
        }
        /** @var Zone $zone */
        $zone = $existing ? tap($existing)->update($data) : Zone::create([...$data, 'project_id' => $project->id]);
        if (! empty($row['units'])) {
            $codes = array_filter(array_map('trim', explode(',', $row['units'])));
            $ids = HullUnit::where('project_id', $project->id)->whereIn('code', $codes)->pluck('id', 'code');
            $missing = array_diff($codes, $ids->keys()->all());
            if ($missing) {
                $this->fail('units', __('No unit ":value" in :project.', ['value' => implode(', ', $missing), 'project' => $project->code]));
            }
            $zone->hullUnits()->sync($ids->values());
        }
    }
}
