<?php

namespace App\Shipbuilding\Http\Requests;

use App\Shipbuilding\Models\Equipment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A tagged piece of equipment of the project. */
class EquipmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        /** @var Equipment|null $equipment */
        $equipment = $this->route('equipment');
        $projectId = $equipment?->project_id ?? $this->route('project')?->id;
        $inProject = fn (string $table) => Rule::exists($table, 'id')->where('project_id', $projectId)->whereNull('deleted_at');

        return [
            'tag_no' => ['required', 'string', 'max:80', Rule::unique('sb_equipment', 'tag_no')->where('project_id', $projectId)->ignore($equipment)],
            'name' => ['required', 'string', 'max:255'],
            'system_id' => ['nullable', 'integer', $inProject('sb_systems')],
            'zone_id' => ['nullable', 'integer', $inProject('sb_zones')],
            'hull_unit_id' => ['nullable', 'integer', $inProject('sb_hull_units')],
            'material_id' => ['nullable', 'integer', Rule::exists('materials', 'id')],
            'supplier_company_id' => ['nullable', 'integer', Rule::exists('companies', 'id')],
            'purchase_ref' => ['nullable', 'string', 'max:80'],
            'serial_no' => ['nullable', 'string', 'max:80'],
            'owner_supplied' => ['boolean'],
            'weight_kg' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'status' => ['required', Rule::in(Equipment::STATUSES)],
            'preservation_interval_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'preservation_task' => ['nullable', 'string', 'max:255'],
        ];
    }
}
