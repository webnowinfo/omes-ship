<?php

namespace App\Shipbuilding\Http\Requests;

use App\Shipbuilding\Models\Zone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A zone, compartment, room or tank; its parent is in the project and not inside it. */
class ZoneRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        /** @var Zone|null $zone */
        $zone = $this->route('zone');
        $projectId = $zone?->project_id ?? $this->route('project')?->id;

        return [
            'code' => ['required', 'string', 'max:50', Rule::unique('sb_zones', 'code')->where('project_id', $projectId)->ignore($zone)],
            'name' => ['nullable', 'string', 'max:255'],
            'kind' => ['required', Rule::in(Zone::KINDS)],
            'parent_id' => ['nullable', 'integer', Rule::exists('sb_zones', 'id')->where('project_id', $projectId)->whereNull('deleted_at'),
                function (string $attribute, mixed $value, \Closure $fail) use ($zone) {
                    for ($id = (int) $value, $guard = 0; $zone && $id && $guard < 100; $guard++) {
                        if ($id === $zone->id) {
                            $fail(__('A zone cannot sit inside itself.'));

                            return;
                        }
                        $id = (int) Zone::whereKey($id)->value('parent_id');
                    }
                }],
            'deck' => ['nullable', 'string', 'max:50'],
            'frame_from' => ['nullable', 'string', 'max:20'],
            'frame_to' => ['nullable', 'string', 'max:20'],
            'hull_unit_ids' => ['nullable', 'array'],
            'hull_unit_ids.*' => ['integer', Rule::exists('sb_hull_units', 'id')->where('project_id', $projectId)->whereNull('deleted_at')],
        ];
    }
}
