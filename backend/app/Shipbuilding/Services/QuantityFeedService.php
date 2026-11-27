<?php

namespace App\Shipbuilding\Services;

use App\Shipbuilding\Models\Cable;
use App\Shipbuilding\Models\Equipment;
use App\Shipbuilding\Models\PipeSpool;
use App\Shipbuilding\Models\ShipSystem;
use App\Shipbuilding\Models\WorkPackage;
use App\Shipbuilding\Models\Zone;
use Illuminate\Support\Collection;

/**
 * Installation work packages measured by quantity take their done quantity
 * from the outfitting records (docs/shipbuilding §6.2), scoped to the
 * package's zone and/or system (each with everything below it):
 *
 *   spools_installed       spools installed or beyond
 *   cable_metres_pulled    pulled metres of cables routed through the zone
 *                          (a cable through three zones counts in each)
 *   cable_ends_terminated  terminated cable ends, two per cable
 *   equipment_installed    equipment installed or beyond
 *
 * The planned quantity, when left empty (`quantity_auto_planned`), is the
 * whole scope and keeps following it: every spool, the design length, two
 * ends per cable, every piece of equipment.
 */
class QuantityFeedService
{
    /** Source => unit of the package's quantity. */
    public const SOURCES = [
        'spools_installed' => 'pcs',
        'cable_metres_pulled' => 'm',
        'cable_ends_terminated' => 'pcs',
        'equipment_installed' => 'pcs',
    ];

    /** Which sources a record type feeds. */
    public const FED_BY = [
        PipeSpool::class => ['spools_installed'],
        Cable::class => ['cable_metres_pulled', 'cable_ends_terminated'],
        Equipment::class => ['equipment_installed'],
    ];

    /** @return array{done: float, total: float} */
    public function measure(WorkPackage $package): array
    {
        $zoneIds = $package->zone_id ? (Zone::find($package->zone_id)?->subtreeIds() ?? [0]) : null;
        $systemIds = $package->system_id ? (ShipSystem::find($package->system_id)?->subtreeIds() ?? [0]) : null;

        return match ($package->quantity_source) {
            'spools_installed' => $this->counted(PipeSpool::query(), $package->project_id, $zoneIds, $systemIds, fn ($s) => $s->atLeast('installed')),
            'equipment_installed' => $this->counted(Equipment::query(), $package->project_id, $zoneIds, $systemIds, fn ($e) => $e->isInstalled()),
            'cable_metres_pulled' => $this->cables($package->project_id, $zoneIds, $systemIds)->pipe(fn (Collection $c) => [
                'done' => (float) $c->filter(fn (Cable $x) => $x->atLeast('pulled'))->sum(fn (Cable $x) => (float) $x->pulled_length_m),
                'total' => (float) $c->sum(fn (Cable $x) => (float) $x->design_length_m),
            ]),
            'cable_ends_terminated' => $this->cables($package->project_id, $zoneIds, $systemIds)->pipe(fn (Collection $c) => [
                'done' => (float) $c->sum(fn (Cable $x) => $x->endsTerminated()),
                'total' => 2.0 * $c->count(),
            ]),
            default => ['done' => (float) $package->done_quantity, 'total' => (float) $package->planned_quantity],
        };
    }

    /** Store the fed quantity (and the planned one, when empty) and the progress that follows. */
    public function refreshPackage(WorkPackage $package): void
    {
        if (! $package->quantity_source || $package->progress_method !== 'quantity') {
            return;
        }
        $m = $this->measure($package);
        $planned = $package->quantity_auto_planned || (float) $package->planned_quantity <= 0 ? $m['total'] : (float) $package->planned_quantity;
        $pct = $planned > 0 ? round(min(100, 100 * $m['done'] / $planned), 2) : 0;
        $package->forceFill([
            'quantity_unit' => self::SOURCES[$package->quantity_source],
            'planned_quantity' => $planned > 0 ? $planned : null,
            'done_quantity' => $m['done'],
            'progress_pct' => $pct,
        ]);
        if ($package->isDirty()) {
            $package->save();
        }
    }

    /** Refresh the fed packages of a project, optionally only those fed by one record type. */
    public function refreshProject(int $projectId, ?string $recordClass = null): void
    {
        WorkPackage::where('project_id', $projectId)
            ->where('progress_method', 'quantity')
            ->when($recordClass, fn ($q) => $q->whereIn('quantity_source', self::FED_BY[$recordClass] ?? []), fn ($q) => $q->whereNotNull('quantity_source'))
            ->get()
            ->each(fn (WorkPackage $p) => $this->refreshPackage($p));
    }

    /** @return array{done: float, total: float} */
    private function counted($query, int $projectId, ?array $zoneIds, ?array $systemIds, callable $done): array
    {
        $rows = $query->where('project_id', $projectId)
            ->when($zoneIds !== null, fn ($q) => $q->whereIn('zone_id', $zoneIds))
            ->when($systemIds !== null, fn ($q) => $q->whereIn('system_id', $systemIds))
            ->get(['id', 'status']);

        return ['done' => (float) $rows->filter($done)->count(), 'total' => (float) $rows->count()];
    }

    /** @return Collection<int, Cable> */
    private function cables(int $projectId, ?array $zoneIds, ?array $systemIds): Collection
    {
        $codes = $zoneIds !== null ? Zone::whereIn('id', $zoneIds)->pluck('code')->all() : null;

        return Cable::where('project_id', $projectId)
            ->when($systemIds !== null, fn ($q) => $q->whereIn('system_id', $systemIds))
            ->get(['id', 'status', 'route', 'design_length_m', 'pulled_length_m', 'from_terminated_at', 'to_terminated_at'])
            ->when($codes !== null, fn (Collection $c) => $c->filter(fn (Cable $x) => array_intersect($x->route ?? [], $codes) !== []))
            ->values();
    }
}
