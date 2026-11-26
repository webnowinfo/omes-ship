<?php

namespace App\Shipbuilding\Services;

use App\Models\MaterialLot;
use App\Shipbuilding\Models\SteelLotDetail;
use App\Shipbuilding\Models\SteelSpec;

/**
 * No certificate, no cutting: a lot of a steel grade that requires an EN 10204
 * certificate may only be released with its heat number and a certificate at
 * least as strong as required (3.2 meets a 3.1 requirement, not the reverse).
 *
 * Hooked onto MaterialLot saving by ShipbuildingServiceProvider, so it holds
 * however the lot is released — the lot form, the API, an inspection
 * disposition or an import. Materials without a steel spec, and grades that
 * require no certificate, are not affected.
 */
class SteelReleaseGuard
{
    /** Why the lot may not be released, or null when it may. */
    public static function problem(MaterialLot $lot): ?string
    {
        $spec = SteelSpec::where('material_id', $lot->material_id)->first();
        if (! $spec || $spec->required_certificate === null) {
            return null;
        }

        $detail = $lot->exists ? SteelLotDetail::where('material_lot_id', $lot->id)->first() : null;

        if (! $detail || blank($detail->heat_no)) {
            return __(':lot has no heat number. Record the heat number and the :cert certificate before releasing it.', [
                'lot' => $lot->lot_number, 'cert' => $spec->required_certificate,
            ]);
        }

        if (! SteelSpec::certificateMeets($detail->certificate_type, $spec->required_certificate)) {
            return __(':grade needs an EN 10204 :cert certificate; :lot has :has.', [
                'grade' => $spec->grade, 'cert' => $spec->required_certificate, 'lot' => $lot->lot_number,
                'has' => $detail->certificate_type ?? __('none'),
            ]);
        }

        return null;
    }
}
