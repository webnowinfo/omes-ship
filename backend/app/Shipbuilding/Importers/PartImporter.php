<?php

namespace App\Shipbuilding\Importers;

use App\Models\Material;
use App\Shipbuilding\Models\HullUnit;
use App\Shipbuilding\Models\Part;
use App\Shipbuilding\Models\Project;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/**
 * Parts from the CAD part list, identified by project and part number. The
 * hull unit must exist; the material is matched by its code.
 */
class PartImporter extends ShipbuildingImporter
{
    public function key(): string
    {
        return 'sb_parts';
    }

    public function label(): string
    {
        return __('Parts (shipbuilding)');
    }

    public function description(): string
    {
        return __('Fabricated parts from the CAD part list, identified by project and part number. Import the hull units first.');
    }

    public function chunkSize(): ?int
    {
        return 500; // a hull has tens of thousands of parts
    }

    public function fields(): array
    {
        return [
            'project' => ['label' => __('Project'), 'required' => true, 'type' => 'text', 'description' => __('Code of an existing project.'), 'aliases' => ['project code']],
            'part_no' => ['label' => __('Part no.'), 'required' => true, 'type' => 'text', 'aliases' => ['part', 'part number', 'pos', 'position']],
            'unit' => ['label' => __('Hull unit'), 'required' => true, 'type' => 'text', 'description' => __('Code of the lowest unit the part is assembled into.'), 'aliases' => ['unit code', 'block', 'panel', 'assembly']],
            'drawing_no' => ['label' => __('Drawing no.'), 'required' => false, 'type' => 'text', 'aliases' => ['drawing', 'dwg']],
            'drawing_revision' => ['label' => __('Drawing revision'), 'required' => false, 'type' => 'text', 'aliases' => ['revision', 'rev']],
            'part_type' => ['label' => __('Type'), 'required' => false, 'type' => 'text', 'description' => __('plate, profile, bracket, pipe or other. Defaults to plate.')],
            'material' => ['label' => __('Material'), 'required' => false, 'type' => 'text', 'description' => __('Code of an existing material.'), 'aliases' => ['material code', 'grade', 'stock']],
            'thickness_mm' => ['label' => __('Thickness (mm)'), 'required' => false, 'type' => 'number', 'aliases' => ['thickness', 't']],
            'length_mm' => ['label' => __('Length (mm)'), 'required' => false, 'type' => 'number', 'aliases' => ['length', 'l']],
            'width_mm' => ['label' => __('Width (mm)'), 'required' => false, 'type' => 'number', 'aliases' => ['width', 'b']],
            'net_weight_kg' => ['label' => __('Net weight each (kg)'), 'required' => false, 'type' => 'number', 'aliases' => ['weight', 'weight kg']],
            'quantity' => ['label' => __('Quantity'), 'required' => false, 'type' => 'integer', 'aliases' => ['qty', 'pcs']],
            'needs_forming' => ['label' => __('Needs forming'), 'required' => false, 'type' => 'bool', 'aliases' => ['forming', 'curved']],
        ];
    }

    public function sample(): array
    {
        return [
            'headers' => ['project', 'part_no', 'unit', 'drawing_no', 'drawing_revision', 'part_type', 'material', 'thickness_mm', 'length_mm', 'width_mm', 'net_weight_kg', 'quantity'],
            'rows' => [
                ['NB-118', '210-03-017', 'P210-03', 'H-210-03', 'C', 'plate', 'MAT-PL-AH36-12', '12', '6000', '1800', '1017.4', '1'],
                ['NB-118', '210-03-021', 'P210-03', 'H-210-03', 'C', 'profile', 'MAT-HP200-10', '10', '5400', '', '128.9', '6'],
            ],
        ];
    }

    protected function rowRules(): array
    {
        return [
            'project' => ['required', 'string'],
            'part_no' => ['required', 'string', 'max:80'],
            'unit' => ['required', 'string'],
            'part_type' => ['nullable', Rule::in(Part::TYPES)],
            'thickness_mm' => ['nullable', 'numeric', 'gt:0'],
            'length_mm' => ['nullable', 'numeric', 'gt:0'],
            'width_mm' => ['nullable', 'numeric', 'gt:0'],
            'net_weight_kg' => ['nullable', 'numeric', 'min:0'],
            'quantity' => ['nullable', 'integer', 'min:1'],
        ];
    }

    protected function find(array $row): ?Model
    {
        $projectId = Project::where('code', $row['project'])->value('id');

        return $projectId ? Part::where('project_id', $projectId)->where('part_no', $row['part_no'])->first() : null;
    }

    protected function write(array $row, ?Model $existing): void
    {
        $project = Project::where('code', $row['project'])->first()
            ?? $this->fail('project', __('No project ":value".', ['value' => $row['project']]));
        $unitId = HullUnit::where('project_id', $project->id)->where('code', $row['unit'])->value('id')
            ?? $this->fail('unit', __('No unit ":value" in :project. Import the hull units first.', ['value' => $row['unit'], 'project' => $project->code]));

        $data = [
            ...$this->present($row, ['part_no', 'drawing_no', 'drawing_revision', 'thickness_mm', 'length_mm', 'width_mm', 'net_weight_kg', 'quantity', 'needs_forming']),
            'hull_unit_id' => $unitId,
            'part_type' => $row['part_type'] ?? $existing?->part_type ?? 'plate',
        ];
        if (! empty($row['material'])) {
            $data['material_id'] = Material::where('code', $row['material'])->value('id')
                ?? $this->fail('material', __('No material ":value".', ['value' => $row['material']]));
        }

        $existing ? $existing->update($data) : Part::create([...$data, 'project_id' => $project->id, 'status' => 'planned']);
    }
}
