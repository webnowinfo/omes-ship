<?php

namespace App\Shipbuilding\Importers;

use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\ShipSystem;
use App\Shipbuilding\Models\WorkPackage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/** Systems and subsystems (SFI) by project and code; parents first. */
class ShipSystemImporter extends ShipbuildingImporter
{
    public function key(): string
    {
        return 'sb_systems';
    }

    public function label(): string
    {
        return __('Systems (shipbuilding)');
    }

    public function description(): string
    {
        return __('The functional breakdown (SFI): systems and subsystems with discipline and commissioning order. A parent must come earlier in the file or exist already.');
    }

    public function fields(): array
    {
        return [
            'project' => ['label' => __('Project'), 'required' => true, 'type' => 'text'],
            'code' => ['label' => __('Code'), 'required' => true, 'type' => 'text', 'aliases' => ['sfi', 'system', 'system code']],
            'name' => ['label' => __('Name'), 'required' => true, 'type' => 'text'],
            'discipline' => ['label' => __('Discipline'), 'required' => false, 'type' => 'text'],
            'parent' => ['label' => __('Parent code'), 'required' => false, 'type' => 'text'],
            'commissioning_order' => ['label' => __('Commissioning order'), 'required' => false, 'type' => 'integer'],
        ];
    }

    public function sample(): array
    {
        return [
            'headers' => ['project', 'code', 'name', 'discipline', 'parent', 'commissioning_order'],
            'rows' => [
                ['NB-118', '72', 'Fuel oil systems', 'piping', '', '30'],
                ['NB-118', '721', 'Fuel oil transfer system', 'piping', '72', '31'],
            ],
        ];
    }

    protected function rowRules(): array
    {
        return [
            'project' => ['required', 'string'],
            'code' => ['required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:255'],
            'discipline' => ['nullable', Rule::in(WorkPackage::DISCIPLINES)],
            'commissioning_order' => ['nullable', 'integer', 'min:1'],
        ];
    }

    protected function find(array $row): ?Model
    {
        $projectId = Project::where('code', $row['project'])->value('id');

        return $projectId ? ShipSystem::where('project_id', $projectId)->where('code', $row['code'])->first() : null;
    }

    protected function write(array $row, ?Model $existing): void
    {
        $project = Project::where('code', $row['project'])->first() ?? $this->fail('project', __('No project ":value".', ['value' => $row['project']]));
        $data = $this->present($row, ['code', 'name', 'discipline', 'commissioning_order']);
        if (! empty($row['parent'])) {
            $data['parent_id'] = ShipSystem::where('project_id', $project->id)->where('code', $row['parent'])->value('id')
                ?? $this->fail('parent', __('No system ":value" in :project. List parents first.', ['value' => $row['parent'], 'project' => $project->code]));
        }
        $existing ? $existing->update($data) : ShipSystem::create([...$data, 'project_id' => $project->id, 'discipline' => $data['discipline'] ?? 'machinery']);
    }
}
