<?php

namespace App\Shipbuilding\Importers;

use App\Models\Customer;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\Vessel;
use App\Support\CurrencyRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/** Projects, identified by project code; the vessel must already be registered. */
class ProjectImporter extends ShipbuildingImporter
{
    public function key(): string
    {
        return 'sb_projects';
    }

    public function label(): string
    {
        return __('Projects (shipbuilding)');
    }

    public function description(): string
    {
        return __('Newbuild, repair and conversion projects, identified by code. The vessel is matched by hull number, IMO number or name.');
    }

    public function fields(): array
    {
        return [
            'code' => ['label' => __('Code'), 'required' => true, 'type' => 'text', 'aliases' => ['project', 'project code', 'project no', 'nr projektu']],
            'name' => ['label' => __('Name'), 'required' => true, 'type' => 'text', 'aliases' => ['project name', 'title', 'nazwa']],
            'vessel' => ['label' => __('Vessel'), 'required' => true, 'type' => 'text', 'description' => __('Hull number, IMO number or name of a registered vessel.'), 'aliases' => ['hull', 'hull no', 'ship', 'imo']],
            'type' => ['label' => __('Type'), 'required' => false, 'type' => 'text', 'description' => __('newbuild, repair or conversion. Defaults to newbuild.')],
            'status' => ['label' => __('Status'), 'required' => false, 'type' => 'text', 'description' => __('planning, active, on_hold, completed or cancelled. Defaults to planning.')],
            'customer' => ['label' => __('Customer'), 'required' => false, 'type' => 'text', 'description' => __('Code or name of an existing customer.'), 'aliases' => ['client', 'owner', 'klient']],
            'series_code' => ['label' => __('Series (sister ships)'), 'required' => false, 'type' => 'text', 'aliases' => ['series']],
            'contract_signed_at' => ['label' => __('Contract signed on'), 'required' => false, 'type' => 'date', 'aliases' => ['contract date']],
            'planned_start_date' => ['label' => __('Planned start'), 'required' => true, 'type' => 'date', 'aliases' => ['start', 'start date']],
            'planned_end_date' => ['label' => __('Planned end'), 'required' => true, 'type' => 'date', 'aliases' => ['end', 'end date', 'delivery date']],
            'budget_hours' => ['label' => __('Budget (man-hours)'), 'required' => false, 'type' => 'number', 'aliases' => ['budget', 'man-hours', 'hours']],
            'contract_value' => ['label' => __('Contract value'), 'required' => false, 'type' => 'number', 'aliases' => ['value', 'price']],
            'currency' => ['label' => __('Currency'), 'required' => false, 'type' => 'text'],
        ];
    }

    public function sample(): array
    {
        return [
            'headers' => ['code', 'name', 'vessel', 'type', 'status', 'customer', 'series_code', 'planned_start_date', 'planned_end_date', 'budget_hours', 'contract_value', 'currency'],
            'rows' => [
                ['NB-118', 'Coastal cargo ship 4,500 dwt', 'NB-118', 'newbuild', 'active', 'CUST-NORDCARGO', 'CC-4500', '2026-01-05', '2027-03-31', '185000', '24500000', 'EUR'],
                ['RP-2026-031', 'Tug Baltic Tern — docking and repairs', '9321483', 'repair', 'planning', '', '', '2026-12-01', '2026-12-20', '2400', '', ''],
            ],
        ];
    }

    protected function rowRules(): array
    {
        return [
            'code' => ['required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:255'],
            'vessel' => ['required', 'string'],
            'type' => ['nullable', Rule::in(Project::TYPES)],
            'status' => ['nullable', Rule::in(Project::STATUSES)],
            'planned_start_date' => ['required', 'date_format:Y-m-d'],
            'planned_end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:planned_start_date'],
            'budget_hours' => ['nullable', 'numeric', 'min:0'],
            'contract_value' => ['nullable', 'numeric', 'min:0'],
            'currency' => ['nullable', function ($a, $value, $fail) {
                if (! CurrencyRegistry::isValid(strtoupper((string) $value))) {
                    $fail(__('Unknown currency ":value".', ['value' => $value]));
                }
            }],
        ];
    }

    protected function find(array $row): ?Model
    {
        return Project::where('code', $row['code'])->first();
    }

    protected function write(array $row, ?Model $existing): void
    {
        $vessel = Vessel::where('hull_no', $row['vessel'])
            ->orWhere('imo_no', preg_replace('/^IMO\s*/i', '', $row['vessel']))
            ->orWhere('name', $row['vessel'])
            ->first()
            ?? $this->fail('vessel', __('No vessel ":value". Import the vessel first.', ['value' => $row['vessel']]));

        $data = $this->present($row, [
            'code', 'name', 'series_code', 'contract_signed_at', 'planned_start_date', 'planned_end_date', 'budget_hours', 'contract_value',
        ]);
        $data['vessel_id'] = $vessel->id;
        $data['type'] = $row['type'] ?? $existing?->type ?? 'newbuild';
        $data['status'] = $row['status'] ?? $existing?->status ?? 'planning';

        if (! empty($row['currency'])) {
            $data['currency'] = strtoupper($row['currency']);
        }
        if (! empty($row['customer'])) {
            $customer = Customer::where('code', $row['customer'])->orWhere('name', $row['customer'])->first()
                ?? $this->fail('customer', __('No customer ":value".', ['value' => $row['customer']]));
            $data['customer_id'] = $customer->id;
        }

        $existing ? $existing->update($data) : Project::create($data);
    }
}
