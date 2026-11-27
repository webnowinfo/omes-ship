<?php

namespace App\Shipbuilding\Http\Requests;

use App\Shipbuilding\Models\TrialCampaign;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A dock trial or sea trials campaign: planned dates, and the actual ones once it runs. */
class TrialCampaignRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::in(TrialCampaign::KINDS)],
            'name' => ['required', 'string', 'max:150'],
            'planned_start' => ['nullable', 'date_format:Y-m-d'],
            'planned_end' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:planned_start'],
            'actual_start' => ['nullable', 'date'],
            'actual_end' => ['nullable', 'date', 'after_or_equal:actual_start'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
