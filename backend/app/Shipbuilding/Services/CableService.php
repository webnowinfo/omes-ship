<?php

namespace App\Shipbuilding\Services;

use App\Shipbuilding\Models\Cable;
use Illuminate\Validation\ValidationException;

/**
 * A cable's way from the schedule to a live connection (docs/shipbuilding §6.1):
 *
 *   pulled             with the metres actually pulled (may be re-entered)
 *   terminated_from/to one end, then both — each end timed on its own
 *   insulation_tested  both ends terminated and at least 1 MΩ; a lower
 *                      reading is refused and nothing is stored
 *   connected          after the insulation test
 */
class CableService
{
    public function pull(Cable $cable, float $metres): Cable
    {
        if ($cable->atLeast('terminated_from')) {
            throw ValidationException::withMessages(['pulled_length_m' => __('Cable :cable is already terminated — its pulled length can no longer change.', ['cable' => $cable->cable_no])]);
        }
        $cable->forceFill([
            'pulled_length_m' => $metres, 'status' => 'pulled',
            'pulled_at' => $cable->pulled_at ?? now(),
        ])->save();

        return $cable;
    }

    /** @param  'from'|'to'  $end */
    public function terminate(Cable $cable, string $end): Cable
    {
        if (! $cable->atLeast('pulled')) {
            throw ValidationException::withMessages(['end' => __('Cable :cable is not pulled yet.', ['cable' => $cable->cable_no])]);
        }
        $column = $end === 'from' ? 'from_terminated_at' : 'to_terminated_at';
        if ($cable->{$column}) {
            throw ValidationException::withMessages(['end' => __('That end of cable :cable is already terminated.', ['cable' => $cable->cable_no])]);
        }
        $cable->{$column} = now();
        if (! $cable->atLeast('insulation_tested')) {
            $cable->status = $cable->endsTerminated() === 2 ? 'terminated_to' : 'terminated_from';
        }
        $cable->save();

        return $cable;
    }

    public function test(Cable $cable, float $mohm): Cable
    {
        if ($cable->endsTerminated() < 2) {
            throw ValidationException::withMessages(['insulation_resistance_mohm' => __('Cable :cable needs both ends terminated before the insulation test.', ['cable' => $cable->cable_no])]);
        }
        if ($mohm < Cable::MIN_INSULATION_MOHM) {
            throw ValidationException::withMessages(['insulation_resistance_mohm' => __('Insulation resistance :value MΩ is below the minimum of :min MΩ — find the fault and test again.', ['value' => $mohm, 'min' => Cable::MIN_INSULATION_MOHM])]);
        }
        $cable->forceFill([
            'insulation_resistance_mohm' => $mohm, 'tested_at' => now(),
            'status' => $cable->status === 'connected' ? 'connected' : 'insulation_tested',
        ])->save();

        return $cable;
    }

    public function connect(Cable $cable): Cable
    {
        if (! $cable->atLeast('insulation_tested')) {
            throw ValidationException::withMessages(['status' => __('Cable :cable needs a passed insulation test before it is connected.', ['cable' => $cable->cable_no])]);
        }
        if ($cable->status === 'connected') {
            throw ValidationException::withMessages(['status' => __('Cable :cable is already connected.', ['cable' => $cable->cable_no])]);
        }
        $cable->forceFill(['status' => 'connected', 'connected_at' => now()])->save();

        return $cable;
    }
}
