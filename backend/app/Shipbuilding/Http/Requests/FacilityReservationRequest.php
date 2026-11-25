<?php

namespace App\Shipbuilding\Http\Requests;

use App\Shipbuilding\Models\Facility;
use App\Shipbuilding\Models\FacilityReservation;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Services\FacilityBookingService;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Book a facility for a project over whole days. Once the fields are valid,
 * the booking is checked against the facility (FacilityBookingService):
 * vessel fit, lifting capacity, and — when confirmed — clashes.
 */
class FacilityReservationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'facility_id' => ['required', 'integer', Rule::exists('sb_facilities', 'id')],
            'project_id' => ['required', 'integer', Rule::exists('sb_projects', 'id')],
            'starts_at' => ['required', 'date_format:Y-m-d'],
            'ends_at' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_at'],
            'status' => ['required', Rule::in(FacilityReservation::STATUSES)],
            'area_m2' => ['nullable', 'numeric', 'gt:0', 'max:99999999'],
            'load_t' => ['nullable', 'numeric', 'gt:0', 'max:99999999'],
            'purpose' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $data = $validator->validated();
            /** @var FacilityReservation|null $existing */
            $existing = $this->route('reservation');

            $problems = app(FacilityBookingService::class)->problems(
                Facility::findOrFail($data['facility_id']),
                Project::with('vessel')->findOrFail($data['project_id']),
                Carbon::parse($data['starts_at'])->startOfDay()->toDateTimeString(),
                Carbon::parse($data['ends_at'])->endOfDay()->toDateTimeString(),
                $data['status'],
                isset($data['area_m2']) ? (float) $data['area_m2'] : null,
                isset($data['load_t']) ? (float) $data['load_t'] : null,
                $existing?->id,
            );

            foreach ($problems as $field => $message) {
                $validator->errors()->add($field, $message);
            }
        }];
    }

    /** Whole days: from the start of the first to the end of the last. */
    public function bookingData(): array
    {
        $data = $this->validated();
        $data['starts_at'] = Carbon::parse($data['starts_at'])->startOfDay();
        $data['ends_at'] = Carbon::parse($data['ends_at'])->endOfDay();

        return $data;
    }
}
