<?php

namespace App\Shipbuilding\Services;

use App\Models\MaterialLot;
use App\Shipbuilding\Models\HullUnit;
use App\Shipbuilding\Models\Nest;
use App\Shipbuilding\Models\NestPart;
use App\Shipbuilding\Models\Part;
use App\Shipbuilding\Models\Remnant;
use App\Shipbuilding\Models\SteelLotDetail;
use App\Shipbuilding\Models\SteelSpec;
use Illuminate\Support\Collection;

/**
 * The steel traceability chain (docs/shipbuilding §4.3):
 *
 *   heat → plates (lots) → nests cut from them (directly or from a remnant)
 *        → parts on those nests → the hull units the parts are built into
 *
 * Forward, from a suspect heat or plate: which blocks contain its steel.
 * Backward, from a hull unit or part: every heat and certificate in it — the
 * certificate package for the class surveyor.
 *
 * A part's lots are the lots of the cut nests it was placed on, plus the lot
 * on the part itself (set by the last cut, or by hand for a part cut before
 * nesting was recorded), so a part split over two plates shows both heats.
 */
class SteelTraceabilityService
{
    /** Forward from a heat number. */
    public function forHeat(string $heat): array
    {
        $lotIds = SteelLotDetail::where('heat_no', $heat)->pluck('material_lot_id');

        return ['heat' => $heat, ...$this->forward($lotIds)];
    }

    /** Forward from one plate (lot number). */
    public function forLot(MaterialLot $lot): array
    {
        return ['heat' => SteelLotDetail::where('material_lot_id', $lot->id)->value('heat_no'), ...$this->forward(collect([$lot->id]))];
    }

    /** Backward from a hull unit and everything under it. */
    public function forUnit(HullUnit $unit): array
    {
        $parts = Part::where('project_id', $unit->project_id)
            ->whereIn('hull_unit_id', HullUnit::inSubtreeOf($unit)->select('id'))
            ->get(['id', 'part_no', 'hull_unit_id', 'material_lot_id', 'net_weight_kg', 'quantity', 'status']);

        return ['unit' => $this->unitRow($unit), ...$this->backward($parts)];
    }

    /** Backward from one part. */
    public function forPart(Part $part): array
    {
        return ['part' => ['id' => $part->id, 'part_no' => $part->part_no, 'status' => $part->status, 'unit' => $this->unitRow($part->hullUnit)], ...$this->backward(collect([$part]))];
    }

    /**
     * The lots of the heats a unit contains, for the certificate package.
     *
     * @return Collection<int, MaterialLot>
     */
    public function lotsInUnit(HullUnit $unit): Collection
    {
        $parts = Part::where('project_id', $unit->project_id)
            ->whereIn('hull_unit_id', HullUnit::inSubtreeOf($unit)->select('id'))->get(['id', 'material_lot_id']);

        return MaterialLot::with('material:id,code')->whereIn('id', $this->lotsOfParts($parts)->flatten()->unique())->orderBy('lot_number')->get();
    }

    /** @param Collection<int, int> $lotIds */
    private function forward(Collection $lotIds): array
    {
        $lots = MaterialLot::with('material:id,code')->whereIn('id', $lotIds)->orderBy('lot_number')->get();
        $nests = Nest::with('project:id,code', 'sourceRemnant:id,remnant_no')->whereIn('material_lot_id', $lotIds)->where('status', 'cut')->orderBy('cut_at')->get();

        $partIds = NestPart::whereIn('nest_id', $nests->pluck('id'))->pluck('part_id')
            ->merge(Part::whereIn('material_lot_id', $lotIds)->pluck('id'))->unique();
        $parts = Part::with(['project:id,code', 'hullUnit:id,project_id,code,name,path'])->whereIn('id', $partIds)->get();
        $nestOfPart = NestPart::whereIn('nest_id', $nests->pluck('id'))->get()->groupBy('part_id')
            ->map(fn ($rows) => $rows->map(fn ($np) => $nests->firstWhere('id', $np->nest_id)?->nest_no)->filter()->implode(', '));

        // The blocks: each part's unit and the erection unit above it.
        $units = $parts->groupBy('hull_unit_id')->map(function (Collection $unitParts) {
            $unit = $unitParts->first()->hullUnit;

            return [
                ...$this->unitRow($unit),
                'project_code' => $unitParts->first()->project?->code,
                'parts' => $unitParts->count(),
                'weight_t' => round($unitParts->sum(fn ($p) => (float) $p->net_weight_kg * $p->quantity) / 1000, 3),
            ];
        })->sortBy(fn ($u) => $u['project_code'].' '.$u['code'])->values();

        return [
            'lots' => $this->lotRows($lots),
            'nests' => $nests->map(fn (Nest $n) => [
                'id' => $n->id, 'nest_no' => $n->nest_no, 'project_code' => $n->project?->code,
                'cut_at' => $n->cut_at?->toDateString(), 'remnant_no' => $n->sourceRemnant?->remnant_no,
            ])->values(),
            'parts' => $parts->sortBy(fn ($p) => $p->project?->code.' '.$p->part_no, SORT_NATURAL)->map(fn (Part $p) => [
                'id' => $p->id, 'part_no' => $p->part_no, 'project_code' => $p->project?->code, 'project_id' => $p->project_id,
                'unit_code' => $p->hullUnit?->code, 'status' => $p->status, 'nests' => $nestOfPart[$p->id] ?? null,
            ])->values(),
            'units' => $units,
            'remnants' => Remnant::whereIn('material_lot_id', $lotIds)->orderBy('remnant_no')->get(['id', 'remnant_no', 'status', 'length_mm', 'width_mm']),
        ];
    }

    /** @param Collection<int, Part> $parts */
    private function backward(Collection $parts): array
    {
        $lotsOfPart = $this->lotsOfParts($parts);
        $lots = MaterialLot::with('material:id,code')->whereIn('id', $lotsOfPart->flatten()->unique())->get()->keyBy('id');
        $details = SteelLotDetail::whereIn('material_lot_id', $lots->keys())->get()->keyBy('material_lot_id');

        $heats = $lots->groupBy(fn (MaterialLot $lot) => $details[$lot->id]->heat_no ?? '—')->map(function (Collection $heatLots, string $heat) use ($lotsOfPart, $parts, $details) {
            $ids = $heatLots->pluck('id')->all();
            $heatParts = $parts->filter(fn ($p) => array_intersect($lotsOfPart[$p->id] ?? [], $ids) !== []);
            $detail = $details[$heatLots->first()->id] ?? null;

            return [
                'heat_no' => $heat === '—' ? null : $heat,
                'certificate_type' => $detail?->certificate_type,
                'certificate_no' => $detail?->certificate_no,
                'class_stamp' => $detail?->class_stamp,
                'lots' => $this->lotRows($heatLots),
                'parts' => $heatParts->count(),
                'weight_t' => round($heatParts->sum(fn ($p) => (float) $p->net_weight_kg * $p->quantity) / 1000, 3),
            ];
        })->sortBy('heat_no')->values();

        $untraced = $parts->filter(fn ($p) => ($lotsOfPart[$p->id] ?? []) === []);

        return [
            'heats' => $heats,
            'parts_total' => $parts->count(),
            'parts_untraced' => $untraced->count(),
            'untraced_cut' => $untraced->whereIn('status', ['cut', 'formed', 'fitted'])->pluck('part_no')->take(50)->values(),
        ];
    }

    /**
     * Lot ids per part id.
     *
     * @param  Collection<int, Part>  $parts
     * @return Collection<int, list<int>>
     */
    private function lotsOfParts(Collection $parts): Collection
    {
        $fromNests = NestPart::query()
            ->join('sb_nests', 'sb_nests.id', '=', 'sb_nest_parts.nest_id')
            ->whereNull('sb_nests.deleted_at')
            ->where('sb_nests.status', 'cut')
            ->whereNotNull('sb_nests.material_lot_id')
            ->whereIn('sb_nest_parts.part_id', $parts->pluck('id'))
            ->get(['sb_nest_parts.part_id', 'sb_nests.material_lot_id'])
            ->groupBy('part_id')->map(fn ($rows) => $rows->pluck('material_lot_id')->all());

        return $parts->mapWithKeys(fn ($p) => [$p->id => array_values(array_unique(array_filter([
            ...($fromNests[$p->id] ?? []), $p->material_lot_id,
        ])))]);
    }

    /** @param Collection<int, MaterialLot> $lots */
    private function lotRows(Collection $lots): Collection
    {
        $details = SteelLotDetail::whereIn('material_lot_id', $lots->pluck('id'))->get()->keyBy('material_lot_id');
        $grades = SteelSpec::whereIn('material_id', $lots->pluck('material_id'))->get()->keyBy('material_id');

        return $lots->map(fn (MaterialLot $lot) => [
            'id' => $lot->id,
            'lot_number' => $lot->lot_number,
            'material_code' => $lot->material?->code,
            'grade' => $grades[$lot->material_id]->grade ?? null,
            'thickness_mm' => $grades[$lot->material_id]->thickness_mm ?? null,
            'status' => $lot->status,
            'heat_no' => $details[$lot->id]->heat_no ?? null,
            'certificate_type' => $details[$lot->id]->certificate_type ?? null,
            'certificate_no' => $details[$lot->id]->certificate_no ?? null,
            'class_stamp' => $details[$lot->id]->class_stamp ?? null,
            'has_certificate' => ($details[$lot->id]->certificate_attachment_id ?? null) !== null,
        ])->values();
    }

    /** A unit with the codes above it, root first: HULL › R3 › B210. */
    private function unitRow(?HullUnit $unit): ?array
    {
        if (! $unit) {
            return null;
        }
        $ids = array_map('intval', array_filter(explode('/', trim($unit->path, '/'))));
        $codes = HullUnit::withTrashed()->whereIn('id', $ids)->pluck('code', 'id');

        return [
            'id' => $unit->id,
            'project_id' => $unit->project_id,
            'code' => $unit->code,
            'name' => $unit->name,
            'trail' => collect($ids)->map(fn ($id) => $codes[$id] ?? null)->filter()->implode(' › '),
        ];
    }
}
