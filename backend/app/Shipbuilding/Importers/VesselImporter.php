<?php

namespace App\Shipbuilding\Importers;

use App\Models\Company;
use App\Shipbuilding\Models\Vessel;
use App\Shipbuilding\Models\VesselType;
use Illuminate\Database\Eloquent\Model;

/** Vessels, identified by hull number or IMO number. */
class VesselImporter extends ShipbuildingImporter
{
    public function key(): string
    {
        return 'sb_vessels';
    }

    public function label(): string
    {
        return __('Vessels (shipbuilding)');
    }

    public function description(): string
    {
        return __('The vessel register, identified by hull number or IMO number. Existing vessels are updated, new ones created.');
    }

    public function fields(): array
    {
        return [
            'hull_no' => ['label' => __('Hull no.'), 'required' => false, 'type' => 'text', 'aliases' => ['hull', 'hull number', 'newbuilding no', 'nb', 'nr budowy']],
            'imo_no' => ['label' => __('IMO no.'), 'required' => false, 'type' => 'text', 'aliases' => ['imo', 'imo number']],
            'name' => ['label' => __('Name'), 'required' => false, 'type' => 'text', 'aliases' => ['vessel name', 'ship name', 'nazwa']],
            'vessel_type' => ['label' => __('Vessel type'), 'required' => true, 'type' => 'text', 'description' => __('Code or name of an existing vessel type.'), 'aliases' => ['type', 'ship type', 'typ']],
            'owner' => ['label' => __('Owner'), 'required' => false, 'type' => 'text', 'description' => __('Code or name of an existing company.'), 'aliases' => ['owner company', 'armator']],
            'class_society' => ['label' => __('Class society'), 'required' => false, 'type' => 'text', 'aliases' => ['class']],
            'class_notation' => ['label' => __('Class notation'), 'required' => false, 'type' => 'text', 'aliases' => ['notation']],
            'flag' => ['label' => __('Flag'), 'required' => false, 'type' => 'text', 'description' => __('Two-letter country code, e.g. PL.')],
            'loa_m' => ['label' => __('Length overall (m)'), 'required' => false, 'type' => 'number', 'aliases' => ['loa', 'length']],
            'beam_m' => ['label' => __('Beam (m)'), 'required' => false, 'type' => 'number', 'aliases' => ['beam', 'breadth']],
            'depth_m' => ['label' => __('Depth (m)'), 'required' => false, 'type' => 'number', 'aliases' => ['depth']],
            'design_draft_m' => ['label' => __('Design draft (m)'), 'required' => false, 'type' => 'number', 'aliases' => ['draft', 'draught']],
            'lightship_t' => ['label' => __('Lightship (t)'), 'required' => false, 'type' => 'number', 'aliases' => ['lightship']],
            'dwt_t' => ['label' => __('Deadweight (t)'), 'required' => false, 'type' => 'number', 'aliases' => ['dwt', 'deadweight']],
            'gt' => ['label' => __('Gross tonnage'), 'required' => false, 'type' => 'integer', 'aliases' => ['gross tonnage']],
            'built_by_us' => ['label' => __('Built by this yard'), 'required' => false, 'type' => 'bool', 'aliases' => ['own newbuild']],
            'delivered_at' => ['label' => __('Delivered on'), 'required' => false, 'type' => 'date', 'aliases' => ['delivery date', 'delivered']],
        ];
    }

    public function identifierGroups(): array
    {
        return [['hull_no'], ['imo_no']];
    }

    public function sample(): array
    {
        return [
            'headers' => ['hull_no', 'name', 'imo_no', 'vessel_type', 'class_society', 'flag', 'loa_m', 'beam_m', 'dwt_t', 'built_by_us'],
            'rows' => [
                ['NB-118', 'Nordic Trader', '9074729', 'GEN_CARGO', 'DNV', 'MT', '89.95', '15.40', '4500', 'yes'],
                ['', 'Baltic Tern', '9321483', 'TUG', 'BV', 'PL', '32.00', '11.80', '', 'no'],
            ],
        ];
    }

    protected function rowRules(): array
    {
        return [
            'hull_no' => ['nullable', 'string', 'max:50', 'required_without:imo_no'],
            'imo_no' => ['nullable', 'string', function ($a, $value, $fail) {
                if (! Vessel::isValidImo(preg_replace('/^IMO\s*/i', '', (string) $value))) {
                    $fail(__('The IMO number must be 7 digits with a valid check digit.'));
                }
            }],
            'name' => ['nullable', 'string', 'max:255'],
            'vessel_type' => ['required', 'string'],
            'flag' => ['nullable', 'string', 'regex:/^[A-Za-z]{2}$/'],
            'loa_m' => ['nullable', 'numeric', 'min:0'],
            'beam_m' => ['nullable', 'numeric', 'min:0'],
            'depth_m' => ['nullable', 'numeric', 'min:0'],
            'design_draft_m' => ['nullable', 'numeric', 'min:0'],
            'lightship_t' => ['nullable', 'numeric', 'min:0'],
            'dwt_t' => ['nullable', 'numeric', 'min:0'],
            'gt' => ['nullable', 'integer', 'min:0'],
        ];
    }

    protected function find(array $row): ?Model
    {
        $imo = isset($row['imo_no']) ? preg_replace('/^IMO\s*/i', '', $row['imo_no']) : null;

        return Vessel::query()
            ->when($row['hull_no'] ?? null, fn ($q, $hull) => $q->where('hull_no', $hull), fn ($q) => $q->where('imo_no', $imo))
            ->first();
    }

    protected function write(array $row, ?Model $existing): void
    {
        $type = VesselType::where('code', $row['vessel_type'])->orWhere('name', $row['vessel_type'])->first()
            ?? $this->fail('vessel_type', __('No vessel type ":value".', ['value' => $row['vessel_type']]));

        $data = $this->present($row, [
            'hull_no', 'name', 'class_society', 'class_notation', 'loa_m', 'beam_m', 'depth_m', 'design_draft_m',
            'lightship_t', 'dwt_t', 'gt', 'built_by_us', 'delivered_at',
        ]);
        $data['vessel_type_id'] = $type->id;

        if (! empty($row['imo_no'])) {
            $data['imo_no'] = preg_replace('/^IMO\s*/i', '', $row['imo_no']);
        }
        if (! empty($row['flag'])) {
            $data['flag'] = strtoupper($row['flag']);
        }
        if (! empty($row['owner'])) {
            $owner = Company::where('code', $row['owner'])->orWhere('name', $row['owner'])->first()
                ?? $this->fail('owner', __('No company ":value".', ['value' => $row['owner']]));
            $data['owner_company_id'] = $owner->id;
        }

        $existing ? $existing->update($data) : Vessel::create($data);
    }
}
