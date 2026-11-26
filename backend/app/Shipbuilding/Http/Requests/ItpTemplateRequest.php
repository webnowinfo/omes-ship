<?php

namespace App\Shipbuilding\Http\Requests;

use App\Shipbuilding\Models\ItpTemplate;
use App\Shipbuilding\Models\WorkPackage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** An inspection and test plan for a stage and discipline. */
class ItpTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        /** @var ItpTemplate|null $template */
        $template = $this->route('itp_template');

        return [
            'code' => ['required', 'string', 'max:50', Rule::unique('sb_itp_templates', 'code')->ignore($template)],
            'name' => ['required', 'string', 'max:255'],
            'stage' => ['required', Rule::in(WorkPackage::STAGES)],
            'discipline' => ['required', Rule::in(WorkPackage::DISCIPLINES)],
            'is_active' => ['boolean'],
        ];
    }
}
