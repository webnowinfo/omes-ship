<?php

namespace App\Shipbuilding\Http\Requests;

use App\Shipbuilding\Models\Drawing;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A revision in the project's drawing register. */
class DrawingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        /** @var Drawing|null $drawing */
        $drawing = $this->route('drawing');
        $projectId = $drawing?->project_id ?? $this->route('project')?->id;

        return [
            'drawing_no' => ['required', 'string', 'max:80'],
            'revision' => ['required', 'string', 'max:20',
                Rule::unique('sb_drawings', 'revision')->where('project_id', $projectId)->where('drawing_no', (string) $this->input('drawing_no'))->ignore($drawing)],
            'title' => ['nullable', 'string', 'max:255'],
            'hull_unit_id' => ['nullable', 'integer', Rule::exists('sb_hull_units', 'id')->where('project_id', $projectId)->whereNull('deleted_at')],
        ];
    }

    public function messages(): array
    {
        return ['revision.unique' => __('This drawing already has that revision.')];
    }
}
