<?php

namespace App\Shipbuilding\Importers;

use App\Shipbuilding\Models\HullUnit;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\UnitLevel;
use App\Shipbuilding\Services\HullUnitService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/**
 * Hull units — the breakdown tree — identified by project and unit code.
 * Rows are read in file order, so a parent must come before its children
 * (or already exist); a changed parent code moves the unit and its subtree.
 */
class HullUnitImporter extends ShipbuildingImporter
{
    public function __construct(private HullUnitService $units) {}

    public function key(): string
    {
        return 'sb_hull_units';
    }

    public function label(): string
    {
        return __('Hull units (shipbuilding)');
    }

    public function description(): string
    {
        return __('The hull breakdown — hull, ring sections, blocks, panels — identified by project and unit code. Parents must come before their children in the file.');
    }

    public function fields(): array
    {
        return [
            'project' => ['label' => __('Project'), 'required' => true, 'type' => 'text', 'description' => __('Code of an existing project.'), 'aliases' => ['project code']],
            'code' => ['label' => __('Code'), 'required' => true, 'type' => 'text', 'aliases' => ['unit', 'unit code', 'block', 'block no']],
            'parent' => ['label' => __('Parent'), 'required' => false, 'type' => 'text', 'description' => __('Code of the unit this one belongs to; empty for the top of the hull.'), 'aliases' => ['parent code', 'parent unit']],
            'level' => ['label' => __('Level'), 'required' => true, 'type' => 'text', 'description' => __('Code or name of a hull breakdown level.'), 'aliases' => ['unit level', 'type']],
            'name' => ['label' => __('Name'), 'required' => false, 'type' => 'text', 'aliases' => ['description']],
            'frame_from' => ['label' => __('From frame'), 'required' => false, 'type' => 'text', 'aliases' => ['fr from']],
            'frame_to' => ['label' => __('To frame'), 'required' => false, 'type' => 'text', 'aliases' => ['fr to']],
            'deck' => ['label' => __('Deck'), 'required' => false, 'type' => 'text'],
            'side' => ['label' => __('Side'), 'required' => false, 'type' => 'text', 'description' => __('P, S or C.')],
            'net_weight_t' => ['label' => __('Net weight (t)'), 'required' => false, 'type' => 'number', 'aliases' => ['net weight', 'weight']],
            'gross_weight_t' => ['label' => __('Gross weight (t)'), 'required' => false, 'type' => 'number', 'aliases' => ['gross weight', 'lift weight']],
            'status' => ['label' => __('Status'), 'required' => false, 'type' => 'text', 'description' => __('planned, in_fabrication, assembled, outfitted, painted or erected. Defaults to planned.')],
        ];
    }

    public function sample(): array
    {
        return [
            'headers' => ['project', 'code', 'parent', 'level', 'name', 'frame_from', 'frame_to', 'net_weight_t', 'gross_weight_t'],
            'rows' => [
                ['NB-118', 'HULL', '', 'HULL', 'Hull NB-118', '', '', '', ''],
                ['NB-118', 'R3', 'HULL', 'RING', 'Ring section 3', '62', '86', '412', '448'],
                ['NB-118', 'B210', 'R3', 'BLOCK', 'Double bottom, hold 2', '62', '74', '96.4', '104'],
            ],
        ];
    }

    protected function rowRules(): array
    {
        return [
            'project' => ['required', 'string'],
            'code' => ['required', 'string', 'max:50'],
            'parent' => ['nullable', 'string', 'different:code'],
            'level' => ['required', 'string'],
            'side' => ['nullable', Rule::in(HullUnit::SIDES)],
            'net_weight_t' => ['nullable', 'numeric', 'min:0'],
            'gross_weight_t' => ['nullable', 'numeric', 'min:0'],
            'status' => ['nullable', Rule::in(HullUnit::STATUSES)],
        ];
    }

    protected function find(array $row): ?Model
    {
        $projectId = Project::where('code', $row['project'])->value('id');

        return $projectId ? HullUnit::where('project_id', $projectId)->where('code', $row['code'])->first() : null;
    }

    protected function write(array $row, ?Model $existing): void
    {
        $project = Project::where('code', $row['project'])->first()
            ?? $this->fail('project', __('No project ":value".', ['value' => $row['project']]));
        $level = UnitLevel::where('code', $row['level'])->orWhere('name', $row['level'])->first()
            ?? $this->fail('level', __('No hull breakdown level ":value".', ['value' => $row['level']]));

        $parentId = null;
        if (! empty($row['parent'])) {
            $parentId = HullUnit::where('project_id', $project->id)->where('code', $row['parent'])->value('id')
                ?? $this->fail('parent', __('No unit ":value" in :project yet. List parents before their children.', ['value' => $row['parent'], 'project' => $project->code]));
        }

        $data = [
            ...$this->present($row, ['code', 'name', 'frame_from', 'frame_to', 'deck', 'side', 'net_weight_t', 'gross_weight_t']),
            'level_id' => $level->id,
            'parent_id' => $parentId,
            'status' => $row['status'] ?? $existing?->status ?? 'planned',
        ];

        $existing ? $this->units->update($existing, $data) : $this->units->create($project, $data);
    }
}
