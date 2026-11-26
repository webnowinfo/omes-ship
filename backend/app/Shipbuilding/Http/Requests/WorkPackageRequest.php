<?php

namespace App\Shipbuilding\Http\Requests;

use App\Shipbuilding\Models\WorkPackage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Create or update a work package. `order_no`, `description`, line, routing and
 * planned dates go to its work order; the rest to the package itself.
 */
class WorkPackageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        /** @var WorkPackage|null $package */
        $package = $this->route('work_package');

        return [
            'order_no' => ['required', 'string', 'max:100', Rule::unique('work_orders', 'order_no')->ignore($package?->work_order_id)],
            'description' => ['nullable', 'string', 'max:2000'],
            'line_id' => ['required', 'integer', Rule::exists('lines', 'id')],
            'product_type_id' => [$package ? 'nullable' : 'required', 'integer', Rule::exists('product_types', 'id')],
            'hull_unit_id' => [
                'nullable', 'integer',
                Rule::exists('sb_hull_units', 'id')->where('project_id', $package?->project_id ?? $this->route('project')?->id)->whereNull('deleted_at'),
            ],
            'stage' => ['required', Rule::in(WorkPackage::STAGES)],
            'discipline' => ['required', Rule::in(WorkPackage::DISCIPLINES)],
            'contractor_company_id' => ['nullable', 'integer', Rule::exists('companies', 'id')],
            'planned_start_at' => ['required', 'date_format:Y-m-d'],
            'planned_end_at' => ['required', 'date_format:Y-m-d', 'after_or_equal:planned_start_at'],
            'budget_hours' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'steel_weight_t' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'progress_method' => ['required', Rule::in(WorkPackage::PROGRESS_METHODS)],
            'progress_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'quantity_unit' => ['nullable', 'required_if:progress_method,quantity', Rule::in(WorkPackage::QUANTITY_UNITS)],
            'planned_quantity' => ['nullable', 'required_if:progress_method,quantity', 'numeric', 'gt:0'],
            'done_quantity' => ['nullable', 'numeric', 'min:0'],
        ];
    }

    /**
     * Progress per method: entered by hand for `manual`, done ÷ planned
     * quantity for `quantity` (capped at 100 %); for `steps` and `milestone`
     * it is left to the progress calculation (Phase 1d), so a typed value is
     * dropped rather than stored as if it meant something.
     */
    public function validated($key = null, $default = null)
    {
        $data = parent::validated($key, $default);
        if ($key !== null) {
            return $data;
        }

        match ($data['progress_method'] ?? null) {
            'manual' => $data['progress_pct'] = (float) ($data['progress_pct'] ?? 0),
            'quantity' => $data['progress_pct'] = round(min(100, 100 * (float) ($data['done_quantity'] ?? 0) / (float) $data['planned_quantity']), 2),
            default => null,
        };
        if (! in_array($data['progress_method'] ?? null, ['manual', 'quantity'], true)) {
            unset($data['progress_pct']);
        }

        return $data;
    }
}
