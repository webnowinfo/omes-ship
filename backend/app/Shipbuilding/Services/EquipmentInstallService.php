<?php

namespace App\Shipbuilding\Services;

use App\Models\User;
use App\Shipbuilding\Models\Equipment;
use Illuminate\Validation\ValidationException;

/**
 * The installation checklist of a piece of equipment (docs/shipbuilding §6.3):
 * foundation ready before it is installed, the alignment values before it is
 * aligned, the connections before it is connected. The check holds for the
 * "next status" step that the yard uses; planners editing the record or an
 * import set the status as given.
 */
class EquipmentInstallService
{
    /** Checklist item => the status it opens. */
    public const ITEMS = ['foundation' => 'installed', 'alignment' => 'aligned', 'connection' => 'connected'];

    /** Items whose entry is the measured value itself (alignment readings). */
    public const VALUE_REQUIRED = ['alignment'];

    public function problem(Equipment $equipment, string $to): ?string
    {
        $item = array_search($to, self::ITEMS, true);
        if ($item === false || ! empty(($equipment->install_checklist ?? [])[$item]['done_at'])) {
            return null;
        }

        return match ($item) {
            'foundation' => __('Equipment :tag: confirm the foundation on the installation checklist first.', ['tag' => $equipment->tag_no]),
            'alignment' => __('Equipment :tag: record the alignment values on the installation checklist first.', ['tag' => $equipment->tag_no]),
            default => __('Equipment :tag: confirm the connections on the installation checklist first.', ['tag' => $equipment->tag_no]),
        };
    }

    public function record(Equipment $equipment, string $item, ?string $value, User $by): Equipment
    {
        if (in_array($item, self::VALUE_REQUIRED, true) && blank($value)) {
            throw ValidationException::withMessages(['value' => __('Enter the alignment values.')]);
        }
        $list = $equipment->install_checklist ?? [];
        $list[$item] = ['done_at' => now()->toIso8601String(), 'by' => $by->name, 'value' => filled($value) ? $value : null];
        $equipment->forceFill(['install_checklist' => $list])->save();

        return $equipment;
    }

    public function clear(Equipment $equipment, string $item): Equipment
    {
        $list = $equipment->install_checklist ?? [];
        unset($list[$item]);
        $equipment->forceFill(['install_checklist' => $list ?: null])->save();

        return $equipment;
    }
}
