<?php

namespace App\Shipbuilding\Importers;

use App\Models\MaterialLot;
use App\Shipbuilding\Models\SteelLotDetail;
use App\Shipbuilding\Models\SteelSpec;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/**
 * Heat numbers and mill certificates for received steel, matched to existing
 * lots by lot number — typically the mill's delivery list or certificate
 * index, loaded after the goods receipt.
 */
class SteelLotImporter extends ShipbuildingImporter
{
    public function key(): string
    {
        return 'sb_steel_lots';
    }

    public function label(): string
    {
        return __('Steel lot details (shipbuilding)');
    }

    public function description(): string
    {
        return __('Heat numbers and EN 10204 certificates of received plates and profiles, matched to existing lots by lot number. The lot\'s material must have a steel specification.');
    }

    public function fields(): array
    {
        return [
            'lot_number' => ['label' => __('Lot number'), 'required' => true, 'type' => 'text', 'aliases' => ['lot', 'lot no', 'batch']],
            'heat_no' => ['label' => __('Heat number'), 'required' => false, 'type' => 'text', 'aliases' => ['heat', 'heat no', 'cast', 'melt', 'wytop']],
            'certificate_type' => ['label' => __('Certificate type'), 'required' => false, 'type' => 'text', 'description' => __('EN 10204: 2.2, 3.1 or 3.2.'), 'aliases' => ['certificate', 'cert type', 'en 10204']],
            'certificate_no' => ['label' => __('Certificate no.'), 'required' => false, 'type' => 'text', 'aliases' => ['cert no', 'certificate number']],
            'class_stamp' => ['label' => __('Class stamp'), 'required' => false, 'type' => 'text', 'aliases' => ['stamp', 'class']],
            'plate_no' => ['label' => __('Plate no.'), 'required' => false, 'type' => 'text', 'aliases' => ['plate', 'plate number', 'piece']],
            'actual_thickness_mm' => ['label' => __('Measured thickness (mm)'), 'required' => false, 'type' => 'number', 'aliases' => ['thickness']],
            'actual_width_mm' => ['label' => __('Measured width (mm)'), 'required' => false, 'type' => 'number', 'aliases' => ['width']],
            'actual_length_mm' => ['label' => __('Measured length (mm)'), 'required' => false, 'type' => 'number', 'aliases' => ['length']],
        ];
    }

    public function sample(): array
    {
        return [
            'headers' => ['lot_number', 'heat_no', 'certificate_type', 'certificate_no', 'class_stamp', 'plate_no', 'actual_thickness_mm'],
            'rows' => [
                ['HEAT-AH36-7A2291', '7A2291', '3.2', 'BSM-2026-118734', 'DNV AH36', 'P-55120', '12.1'],
            ],
        ];
    }

    protected function rowRules(): array
    {
        return [
            'lot_number' => ['required', 'string'],
            'certificate_type' => ['nullable', Rule::in(SteelSpec::CERTIFICATES)],
            'actual_thickness_mm' => ['nullable', 'numeric', 'gt:0'],
            'actual_width_mm' => ['nullable', 'numeric', 'gt:0'],
            'actual_length_mm' => ['nullable', 'numeric', 'gt:0'],
        ];
    }

    protected function find(array $row): ?Model
    {
        $lotId = MaterialLot::where('lot_number', $row['lot_number'])->value('id');

        return $lotId ? SteelLotDetail::where('material_lot_id', $lotId)->first() : null;
    }

    protected function write(array $row, ?Model $existing): void
    {
        $lot = MaterialLot::where('lot_number', $row['lot_number'])->first()
            ?? $this->fail('lot_number', __('No lot ":value".', ['value' => $row['lot_number']]));
        if (! SteelSpec::where('material_id', $lot->material_id)->exists()) {
            $this->fail('lot_number', __(':value is not a steel lot: its material has no steel specification.', ['value' => $row['lot_number']]));
        }

        $data = $this->present($row, ['heat_no', 'certificate_type', 'certificate_no', 'class_stamp', 'plate_no', 'actual_thickness_mm', 'actual_width_mm', 'actual_length_mm']);
        $existing ? $existing->update($data) : SteelLotDetail::create([...$data, 'material_lot_id' => $lot->id]);
    }
}
