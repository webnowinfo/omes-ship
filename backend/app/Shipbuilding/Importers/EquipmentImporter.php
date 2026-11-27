<?php

namespace App\Shipbuilding\Importers;

use App\Models\Company;
use App\Shipbuilding\Models\Equipment;
use App\Shipbuilding\Models\HullUnit;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\ShipSystem;
use App\Shipbuilding\Models\Zone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/** The equipment list by project and tag; system, zone and unit by code, supplier by company code. */
class EquipmentImporter extends ShipbuildingImporter
{
    public function key(): string
    {
        return 'sb_equipment';
    }

    public function label(): string
    {
        return __('Equipment (shipbuilding)');
    }

    public function description(): string
    {
        return __('Tagged equipment with its system, zone, supplier and preservation interval. Import the systems and zones first.');
    }

    public function fields(): array
    {
        return [
            'project' => ['label' => __('Project'), 'required' => true, 'type' => 'text'],
            'tag_no' => ['label' => __('Tag no.'), 'required' => true, 'type' => 'text', 'aliases' => ['tag', 'tag number']],
            'name' => ['label' => __('Name'), 'required' => true, 'type' => 'text', 'aliases' => ['description']],
            'system' => ['label' => __('System'), 'required' => false, 'type' => 'text', 'aliases' => ['sfi']],
            'zone' => ['label' => __('Zone'), 'required' => false, 'type' => 'text'],
            'unit' => ['label' => __('Hull unit'), 'required' => false, 'type' => 'text', 'aliases' => ['block']],
            'supplier' => ['label' => __('Supplier'), 'required' => false, 'type' => 'text', 'description' => __('Code of an existing company.')],
            'purchase_ref' => ['label' => __('Purchase order'), 'required' => false, 'type' => 'text', 'aliases' => ['po']],
            'weight_kg' => ['label' => __('Weight (kg)'), 'required' => false, 'type' => 'number'],
            'owner_supplied' => ['label' => __('Owner supplied'), 'required' => false, 'type' => 'bool'],
            'preservation_interval_days' => ['label' => __('Preservation every (days)'), 'required' => false, 'type' => 'integer'],
            'preservation_task' => ['label' => __('Preservation task'), 'required' => false, 'type' => 'text'],
            'status' => ['label' => __('Status'), 'required' => false, 'type' => 'text'],
        ];
    }

    public function sample(): array
    {
        return [
            'headers' => ['project', 'tag_no', 'name', 'system', 'zone', 'unit', 'supplier', 'purchase_ref', 'weight_kg', 'preservation_interval_days', 'preservation_task'],
            'rows' => [
                ['NB-118', 'P-721-01', 'Fuel oil transfer pump No. 1', '721', 'ER-FL2', 'B110', '', 'PO-4410', '310', '30', 'Turn the shaft by hand'],
            ],
        ];
    }

    protected function rowRules(): array
    {
        return [
            'project' => ['required', 'string'],
            'tag_no' => ['required', 'string', 'max:80'],
            'name' => ['required', 'string', 'max:255'],
            'weight_kg' => ['nullable', 'numeric', 'min:0'],
            'preservation_interval_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'status' => ['nullable', Rule::in(Equipment::STATUSES)],
        ];
    }

    protected function find(array $row): ?Model
    {
        $projectId = Project::where('code', $row['project'])->value('id');

        return $projectId ? Equipment::where('project_id', $projectId)->where('tag_no', $row['tag_no'])->first() : null;
    }

    protected function write(array $row, ?Model $existing): void
    {
        $project = Project::where('code', $row['project'])->first() ?? $this->fail('project', __('No project ":value".', ['value' => $row['project']]));
        $data = $this->present($row, ['tag_no', 'name', 'purchase_ref', 'weight_kg', 'owner_supplied', 'preservation_interval_days', 'preservation_task', 'status']);
        foreach ([['system', 'system_id', ShipSystem::class, 'code'], ['zone', 'zone_id', Zone::class, 'code'], ['unit', 'hull_unit_id', HullUnit::class, 'code']] as [$field, $column, $model, $key]) {
            if (! empty($row[$field])) {
                $data[$column] = $model::where('project_id', $project->id)->where($key, $row[$field])->value('id')
                    ?? $this->fail($field, __('No :what ":value" in :project.', ['what' => __($field), 'value' => $row[$field], 'project' => $project->code]));
            }
        }
        if (! empty($row['supplier'])) {
            $data['supplier_company_id'] = Company::where('code', $row['supplier'])->value('id') ?? $this->fail('supplier', __('No company ":value".', ['value' => $row['supplier']]));
        }
        $existing ? $existing->update($data) : Equipment::create([...$data, 'project_id' => $project->id]);
    }
}
