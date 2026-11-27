<?php

namespace App\Shipbuilding\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A trial item of a campaign: a dock- or sea-trial procedure run on a system of the project. */
class TrialTestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $campaign = $this->route('trial_campaign');

        return [
            'system_id' => ['required', 'integer', Rule::exists('sb_systems', 'id')->where('project_id', $campaign?->project_id)->whereNull('deleted_at')],
            'test_procedure_id' => [
                'required', 'integer',
                Rule::exists('sb_test_procedures', 'id')->where('is_active', true)->whereNull('deleted_at')
                    ->whereIn('stage', self::stagesFor((string) $campaign?->kind)),
            ],
            'planned_at' => ['nullable', 'date'],
        ];
    }

    public function messages(): array
    {
        return ['test_procedure_id.exists' => __('Pick an active trial procedure of this campaign\'s kind.')];
    }

    /** The stages a campaign of this kind runs: the inclining test is done at the quay, with the dock trial. @return list<string> */
    public static function stagesFor(string $kind): array
    {
        return $kind === 'dock' ? ['dock_trial', 'inclining'] : ['sea_trial'];
    }
}
