<?php

namespace App\Shipbuilding\Importers;

use App\Models\Material;
use App\Models\Workstation;
use App\Shipbuilding\Models\Nest;
use App\Shipbuilding\Models\NestPart;
use App\Shipbuilding\Models\Part;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Services\NestingService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * Nests and their parts from the nesting software's export: one row per part
 * on a nest, the nest's own columns repeated on each row (as most nesting
 * programs export them). Identified by project, nest number and part number.
 *
 * Only a planned nest is changed; one already released or cut is reported
 * and left alone, so re-importing a file never rewrites what the shop floor
 * has done.
 */
class NestImporter extends ShipbuildingImporter
{
    public function key(): string
    {
        return 'sb_nests';
    }

    public function label(): string
    {
        return __('Nests (shipbuilding)');
    }

    public function description(): string
    {
        return __('Cutting plans from the nesting software: one row per part on a nest, with the nest\'s plate, program and machine repeated on each row. Import the parts first.');
    }

    public function chunkSize(): ?int
    {
        return 500;
    }

    public function fields(): array
    {
        return [
            'project' => ['label' => __('Project'), 'required' => true, 'type' => 'text', 'description' => __('Code of an existing project.'), 'aliases' => ['project code']],
            'nest_no' => ['label' => __('Nest no.'), 'required' => true, 'type' => 'text', 'aliases' => ['nest', 'nest number', 'sheet']],
            'material' => ['label' => __('Plate material'), 'required' => false, 'type' => 'text', 'description' => __('Code of an existing material. Required for a new nest.'), 'aliases' => ['material code', 'stock', 'plate']],
            'plate_length_mm' => ['label' => __('Plate length (mm)'), 'required' => false, 'type' => 'number', 'aliases' => ['plate length', 'sheet length']],
            'plate_width_mm' => ['label' => __('Plate width (mm)'), 'required' => false, 'type' => 'number', 'aliases' => ['plate width', 'sheet width']],
            'utilisation_pct' => ['label' => __('Utilisation (%)'), 'required' => false, 'type' => 'number', 'aliases' => ['utilisation', 'utilization', 'yield']],
            'program_ref' => ['label' => __('CNC program'), 'required' => false, 'type' => 'text', 'aliases' => ['program', 'nc program', 'cnc']],
            'machine' => ['label' => __('Cutting machine'), 'required' => false, 'type' => 'text', 'description' => __('Code of an existing workstation.'), 'aliases' => ['workstation', 'machine code']],
            'part_no' => ['label' => __('Part no.'), 'required' => false, 'type' => 'text', 'aliases' => ['part', 'part number', 'pos']],
            'quantity' => ['label' => __('Quantity'), 'required' => false, 'type' => 'integer', 'description' => __('Pieces of the part on this nest. Defaults to 1.'), 'aliases' => ['qty', 'pcs']],
        ];
    }

    public function sample(): array
    {
        return [
            'headers' => ['project', 'nest_no', 'material', 'plate_length_mm', 'plate_width_mm', 'utilisation_pct', 'program_ref', 'machine', 'part_no', 'quantity'],
            'rows' => [
                ['NB-118', 'N-4471', 'MAT-PL-AH36-12', '10000', '2500', '82.5', 'N4471.NC', 'SY-PLASMA-1', '210-02-001', '1'],
                ['NB-118', 'N-4471', 'MAT-PL-AH36-12', '10000', '2500', '82.5', 'N4471.NC', 'SY-PLASMA-1', '210-02-002', '1'],
            ],
        ];
    }

    protected function rowRules(): array
    {
        return [
            'project' => ['required', 'string'],
            'nest_no' => ['required', 'string', 'max:50'],
            'plate_length_mm' => ['nullable', 'numeric', 'gt:0'],
            'plate_width_mm' => ['nullable', 'numeric', 'gt:0'],
            'utilisation_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'program_ref' => ['nullable', 'string', 'max:100'],
            'part_no' => ['nullable', 'string', 'max:80'],
            'quantity' => ['nullable', 'integer', 'min:1'],
        ];
    }

    protected function find(array $row): ?Model
    {
        $projectId = Project::where('code', $row['project'])->value('id');
        $nestId = $projectId ? Nest::where('project_id', $projectId)->where('nest_no', $row['nest_no'])->value('id') : null;
        if (! $nestId) {
            return null;
        }
        if (empty($row['part_no'])) {
            return Nest::find($nestId);
        }
        $partId = Part::where('project_id', $projectId)->where('part_no', $row['part_no'])->value('id');

        return $partId ? NestPart::where('nest_id', $nestId)->where('part_id', $partId)->first() : null;
    }

    protected function write(array $row, ?Model $existing): void
    {
        $project = Project::where('code', $row['project'])->first()
            ?? $this->fail('project', __('No project ":value".', ['value' => $row['project']]));

        $nest = Nest::where('project_id', $project->id)->where('nest_no', $row['nest_no'])->first() ?? new Nest(['project_id' => $project->id, 'nest_no' => $row['nest_no']]);
        if ($nest->exists && $nest->status !== 'planned') {
            $this->fail('nest_no', __('Nest :nest is :status; only a planned nest is changed by an import.', ['nest' => $nest->nest_no, 'status' => mb_strtolower(__(ucfirst($nest->status)))]));
        }

        $data = $this->present($row, ['plate_length_mm', 'plate_width_mm', 'utilisation_pct', 'program_ref']);
        if (! empty($row['material'])) {
            $data['material_id'] = Material::where('code', $row['material'])->value('id')
                ?? $this->fail('material', __('No material ":value".', ['value' => $row['material']]));
        }
        if (! empty($row['machine'])) {
            $data['workstation_id'] = Workstation::where('code', $row['machine'])->value('id')
                ?? $this->fail('machine', __('No workstation ":value".', ['value' => $row['machine']]));
        }
        $nest->fill($data);
        foreach (['material_id' => 'material', 'plate_length_mm' => 'plate_length_mm', 'plate_width_mm' => 'plate_width_mm'] as $attribute => $field) {
            if ($nest->{$attribute} === null) {
                $this->fail($field, __('A new nest needs its plate material, length and width.'));
            }
        }
        if ($nest->exists && $nest->isDirty('material_id') && $nest->nestParts()->exists()) {
            $this->fail('material', __('Remove the parts before changing the plate material.'));
        }
        $nest->save();

        if (empty($row['part_no'])) {
            return;
        }
        $part = Part::where('project_id', $project->id)->where('part_no', $row['part_no'])->first()
            ?? $this->fail('part_no', __('No part ":value" in :project. Import the parts first.', ['value' => $row['part_no'], 'project' => $project->code]));

        try {
            app(NestingService::class)->addPart($nest, $part, (int) ($row['quantity'] ?? 1));
        } catch (ValidationException $e) {
            $field = array_key_first($e->errors());
            $this->fail($field === 'part_id' ? 'part_no' : (string) $field, $e->errors()[$field][0]);
        }
    }
}
