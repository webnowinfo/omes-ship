<?php

namespace App\Shipbuilding\Http\Requests;

use App\Shipbuilding\Models\Facility;
use App\Shipbuilding\Models\HullUnit;
use App\Shipbuilding\Services\ErectionService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Where an erection unit goes up, which crane lifts it, and its place in the sequence. */
class ErectionPlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        /** @var HullUnit $unit */
        $unit = $this->route('hull_unit');

        return [
            'erection_facility_id' => ['nullable', 'integer', Rule::exists('sb_facilities', 'id')->whereIn('kind', Facility::VESSEL_KINDS)->whereNull('deleted_at')],
            'erection_crane_id' => ['nullable', 'integer', Rule::exists('sb_facilities', 'id')->whereIn('kind', Facility::LIFTING_KINDS)->whereNull('deleted_at'),
                function ($attribute, $value, $fail) use ($unit) {
                    if ($value && ($problem = app(ErectionService::class)->craneProblem($unit, (int) $value))) {
                        $fail($problem);
                    }
                }],
            'erection_seq' => ['nullable', 'integer', 'min:1', 'max:9999'],
        ];
    }
}
