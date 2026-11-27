<?php

namespace App\Shipbuilding\Http\Requests;

use App\Shipbuilding\Models\ShipSystem;
use App\Shipbuilding\Models\WorkPackage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A system or subsystem (SFI); its parent is in the project and not below it. */
class ShipSystemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        /** @var ShipSystem|null $system */
        $system = $this->route('system');
        $projectId = $system?->project_id ?? $this->route('project')?->id;

        return [
            'code' => ['required', 'string', 'max:50', Rule::unique('sb_systems', 'code')->where('project_id', $projectId)->ignore($system)],
            'name' => ['required', 'string', 'max:255'],
            'discipline' => ['required', Rule::in(WorkPackage::DISCIPLINES)],
            'commissioning_order' => ['nullable', 'integer', 'min:1', 'max:9999'],
            'parent_id' => ['nullable', 'integer', Rule::exists('sb_systems', 'id')->where('project_id', $projectId)->whereNull('deleted_at'),
                function (string $attribute, mixed $value, \Closure $fail) use ($system) {
                    if ($system && in_array((int) $value, $system->subtreeIds(), true)) {
                        $fail(__('A system cannot sit inside itself.'));
                    }
                }],
        ];
    }
}
