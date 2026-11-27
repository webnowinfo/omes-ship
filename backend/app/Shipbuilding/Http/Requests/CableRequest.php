<?php

namespace App\Shipbuilding\Http\Requests;

use App\Shipbuilding\Models\Cable;
use App\Shipbuilding\Models\Zone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A cable of the cable schedule. Its route is the zones it passes, in order,
 * entered as codes ("ER, ER-FL2, CR"); each must be a zone of the project.
 * Pulled length and status are recorded through the pulling, termination and
 * test steps, not edited here.
 */
class CableRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $route = $this->input('route');
        if (is_string($route)) {
            $this->merge(['route' => self::parseRoute($route)]);
        }
    }

    /** "ER, ER-FL2 > CR" → ['ER', 'ER-FL2', 'CR'] */
    public static function parseRoute(?string $route): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/[,;>\s]+/', (string) $route) ?: []), 'strlen'));
    }

    public function rules(): array
    {
        /** @var Cable|null $cable */
        $cable = $this->route('cable');
        $projectId = $cable?->project_id ?? $this->route('project')?->id;
        $inProject = fn (string $table) => Rule::exists($table, 'id')->where('project_id', $projectId)->whereNull('deleted_at');

        return [
            'cable_no' => ['required', 'string', 'max:80', Rule::unique('sb_cables', 'cable_no')->where('project_id', $projectId)->ignore($cable)],
            'cable_type' => ['required', 'string', 'max:50'],
            'material_id' => ['nullable', 'integer', Rule::exists('materials', 'id')],
            'system_id' => ['nullable', 'integer', $inProject('sb_systems')],
            'from_equipment_id' => ['nullable', 'integer', $inProject('sb_equipment')],
            'to_equipment_id' => ['nullable', 'integer', $inProject('sb_equipment'), 'different:from_equipment_id'],
            'from_location' => ['nullable', 'string', 'max:100', 'required_without:from_equipment_id'],
            'to_location' => ['nullable', 'string', 'max:100', 'required_without:to_equipment_id'],
            'design_length_m' => ['required', 'numeric', 'gt:0', 'max:99999'],
            'route' => ['nullable', 'array', 'max:50'],
            'route.*' => ['string', 'max:40', 'distinct'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $codes = $this->input('route') ?? [];
            if (! is_array($codes) || $codes === [] || $validator->errors()->has('route') || $validator->errors()->has('route.*')) {
                return;
            }
            $projectId = $this->route('cable')?->project_id ?? $this->route('project')?->id;
            $known = Zone::where('project_id', $projectId)->whereIn('code', $codes)->pluck('code')->all();
            $unknown = array_diff($codes, $known);
            if ($unknown !== []) {
                $validator->errors()->add('route', __('No zone :codes in this project.', ['codes' => implode(', ', $unknown)]));
            }
        }];
    }
}
