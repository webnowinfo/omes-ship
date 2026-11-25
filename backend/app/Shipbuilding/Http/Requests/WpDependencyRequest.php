<?php

namespace App\Shipbuilding\Http\Requests;

use App\Shipbuilding\Models\WpDependency;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Make the package in the route wait for another one. Same project, no
 * duplicates and no loops are checked by WorkPackageService::link().
 */
class WpDependencyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'predecessor_id' => ['required', 'integer', Rule::exists('sb_work_packages', 'id')],
            'type' => ['required', Rule::in(WpDependency::TYPES)],
            'lag_days' => ['nullable', 'numeric', 'min:-365', 'max:365'],
        ];
    }
}
