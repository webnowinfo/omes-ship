<?php

namespace App\Shipbuilding\Http\Requests;

use App\Shipbuilding\Models\Milestone;
use App\Shipbuilding\Models\Project;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Create or update a milestone of the project in the route. Payment shares
 * across the project's milestones may not add up to more than 100 %.
 */
class MilestoneRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(Milestone::TYPES)],
            'name' => ['nullable', 'string', 'max:255', 'required_if:type,custom'],
            'planned_date' => ['nullable', 'date_format:Y-m-d'],
            'forecast_date' => ['nullable', 'date_format:Y-m-d'],
            'actual_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'is_contractual' => ['boolean'],
            'payment_pct' => [
                'nullable', 'numeric', 'min:0', 'max:100',
                function (string $attribute, mixed $value, \Closure $fail) {
                    /** @var Project $project */
                    $project = $this->route('project');
                    $others = $project->milestones()
                        ->when($this->route('milestone'), fn ($q, $m) => $q->whereKeyNot($m->getKey()))
                        ->sum('payment_pct');

                    if ((float) $others + (float) $value > 100.0001) {
                        $fail(__('Payment shares of this project would add up to :total %, more than 100 %.', [
                            'total' => rtrim(rtrim(number_format((float) $others + (float) $value, 2, '.', ''), '0'), '.'),
                        ]));
                    }
                },
            ],
            'invoiced_at' => ['nullable', 'date_format:Y-m-d'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ];
    }
}
