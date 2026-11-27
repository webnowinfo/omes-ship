<?php

namespace App\Shipbuilding\Http\Requests;

use App\Shipbuilding\Models\WorkPackage;
use App\Shipbuilding\Services\QuantityFeedService;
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
        $projectId = $package?->project_id ?? $this->route('project')?->id;
        // Typed quantities need their unit and plan; a fed quantity brings both.
        $manualQuantity = fn () => $this->input('progress_method') === 'quantity' && blank($this->input('quantity_source'));

        return [
            'order_no' => ['required', 'string', 'max:100', Rule::unique('work_orders', 'order_no')->ignore($package?->work_order_id)],
            'description' => ['nullable', 'string', 'max:2000'],
            'line_id' => ['required', 'integer', Rule::exists('lines', 'id')],
            'product_type_id' => [$package ? 'nullable' : 'required', 'integer', Rule::exists('product_types', 'id')],
            'hull_unit_id' => [
                'nullable', 'integer',
                Rule::exists('sb_hull_units', 'id')->where('project_id', $projectId)->whereNull('deleted_at'),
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
            'quantity_unit' => ['nullable', Rule::requiredIf($manualQuantity), Rule::in(WorkPackage::QUANTITY_UNITS)],
            'planned_quantity' => ['nullable', Rule::requiredIf($manualQuantity), 'numeric', 'gt:0'],
            'done_quantity' => ['nullable', 'numeric', 'min:0'],
            // Phase 4b: a quantity fed from the outfitting records, scoped to a zone and/or system.
            'quantity_source' => ['nullable', Rule::in(array_keys(QuantityFeedService::SOURCES))],
            'zone_id' => ['nullable', 'integer', Rule::exists('sb_zones', 'id')->where('project_id', $projectId)->whereNull('deleted_at')],
            'system_id' => ['nullable', 'integer', Rule::exists('sb_systems', 'id')->where('project_id', $projectId)->whereNull('deleted_at')],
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

        // A quantity source only means something for quantity-measured packages; when
        // set, the feed fills unit, done quantity and progress after saving.
        if (($data['progress_method'] ?? null) !== 'quantity') {
            $data['quantity_source'] = null;
        }
        // A fed package left without a planned quantity plans the whole scope, and keeps
        // following it as spools, cables or equipment are added.
        $data['quantity_auto_planned'] = ! empty($data['quantity_source']) && (float) ($data['planned_quantity'] ?? 0) <= 0;
        if (! empty($data['quantity_source'])) {
            $data['quantity_unit'] = QuantityFeedService::SOURCES[$data['quantity_source']];
            unset($data['done_quantity']);
        }

        match ($data['progress_method'] ?? null) {
            'manual' => $data['progress_pct'] = (float) ($data['progress_pct'] ?? 0),
            'quantity' => $data['progress_pct'] = (float) ($data['planned_quantity'] ?? 0) > 0
                ? round(min(100, 100 * (float) ($data['done_quantity'] ?? 0) / (float) $data['planned_quantity']), 2)
                : 0,
            default => null,
        };
        if (! in_array($data['progress_method'] ?? null, ['manual', 'quantity'], true)) {
            unset($data['progress_pct']);
        }

        return $data;
    }
}
