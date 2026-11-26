<?php

namespace App\Shipbuilding\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A call for inspection: the ITP item, what is inspected, where and when. */
class InspectionRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $projectId = $this->route('project')?->id;
        $inProject = fn (string $table) => Rule::exists($table, 'id')->where('project_id', $projectId)->whereNull('deleted_at');

        return [
            'itp_item_id' => ['required', 'integer', Rule::exists('sb_itp_items', 'id')->whereNull('deleted_at')],
            'work_package_id' => ['nullable', 'integer', $inProject('sb_work_packages')],
            'hull_unit_id' => ['nullable', 'integer', $inProject('sb_hull_units')],
            'weld_joint_id' => ['nullable', 'integer', $inProject('sb_weld_joints')],
            'location' => ['nullable', 'string', 'max:255'],
            'requested_for' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
