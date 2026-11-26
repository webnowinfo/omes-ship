<?php

namespace App\Shipbuilding\Services;

use App\Models\MaterialLot;
use App\Models\User;
use App\Shipbuilding\Models\Nest;
use App\Shipbuilding\Models\NestPart;
use App\Shipbuilding\Models\Part;
use App\Shipbuilding\Models\Remnant;
use App\Shipbuilding\Models\SteelSpec;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Nests and the cut at the machine (docs/shipbuilding §4.4, "Cut a nest").
 *
 * Membership: a part goes into a planned nest of its own material, at most
 * the quantity not already placed in another live nest, and its status
 * follows — `nested` while any of it is placed, `cut` once every piece is.
 *
 * The cut: the operator scans the nest, then the plate label (a lot number
 * or a remnant number). The plate must be released, of the nest's grade and
 * thickness, big enough when it is a remnant, and have enough left when it
 * is a full plate. Then the nest is cut, its parts get the plate's lot (and
 * so the heat number), and a full plate's weight is booked off the lot.
 */
class NestingService
{
    /** Steel density, t/m³. */
    private const DENSITY = 7.85;

    public function addPart(Nest $nest, Part $part, int $quantity): NestPart
    {
        $this->assertPlanned($nest);

        if ($part->project_id !== $nest->project_id) {
            $this->refuse('part_id', __(':part is not a part of this project.', ['part' => $part->part_no]));
        }
        if ($part->material_id !== null && $part->material_id !== $nest->material_id) {
            $this->refuse('part_id', __(':part is cut from :material, not from this nest\'s plate.', [
                'part' => $part->part_no, 'material' => $part->material?->code ?? '—',
            ]));
        }

        $placedElsewhere = $this->placedQuantity($part, exceptNestId: $nest->id);
        $remaining = $part->quantity - $placedElsewhere;
        if ($quantity > $remaining) {
            $this->refuse('quantity', $remaining > 0
                ? __('Only :n of :part are still to be nested.', ['n' => $remaining, 'part' => $part->part_no])
                : __('Every piece of :part is already nested.', ['part' => $part->part_no]));
        }

        $nestPart = DB::transaction(function () use ($nest, $part, $quantity) {
            $nestPart = NestPart::updateOrCreate(['nest_id' => $nest->id, 'part_id' => $part->id], ['quantity' => $quantity]);
            $this->syncPartStatus($part);

            return $nestPart;
        });

        return $nestPart;
    }

    public function removePart(NestPart $nestPart): void
    {
        $this->assertPlanned($nestPart->nest);

        DB::transaction(function () use ($nestPart) {
            $nestPart->delete();
            $this->syncPartStatus($nestPart->part);
        });
    }

    public function release(Nest $nest): void
    {
        $this->assertPlanned($nest);
        if (! $nest->nestParts()->exists()) {
            $this->refuse('status', __('Add the parts before releasing the nest.'));
        }

        $nest->forceFill(['status' => 'released', 'released_at' => now()])->save();
    }

    /** Back from the shop floor to planning, e.g. to change the nest. */
    public function reopen(Nest $nest): void
    {
        if ($nest->status !== 'released') {
            $this->refuse('status', __('Only a released nest can go back to planning.'));
        }

        $nest->forceFill(['status' => 'planned', 'released_at' => null])->save();
    }

    public function cancel(Nest $nest): void
    {
        if (! $nest->isOpen()) {
            $this->refuse('status', __('A cut nest cannot be cancelled.'));
        }

        DB::transaction(function () use ($nest) {
            $nest->forceFill(['status' => 'cancelled', 'released_at' => null])->save();
            $nest->nestParts()->with('part')->get()->each(fn (NestPart $np) => $this->syncPartStatus($np->part));
        });
    }

    public function delete(Nest $nest): void
    {
        if ($nest->status === 'cut') {
            $this->refuse('status', __('A cut nest is the record of which plate its parts came from and cannot be deleted.'));
        }

        DB::transaction(function () use ($nest) {
            $parts = $nest->nestParts()->with('part')->get()->pluck('part');
            $nest->delete();
            $parts->each(fn (Part $part) => $this->syncPartStatus($part));
        });
    }

    /**
     * What the scanned plate is and what would stop the cut.
     *
     * @return array{lot: ?MaterialLot, remnant: ?Remnant, consume: ?float, problems: list<string>}
     */
    public function checkPlate(Nest $nest, string $code): array
    {
        $code = trim($code);
        $problems = [];

        if ($nest->status !== 'released') {
            $problems[] = match ($nest->status) {
                'planned' => __('Nest :nest is not released to the shop floor yet.', ['nest' => $nest->nest_no]),
                'cut' => __('Nest :nest is already cut.', ['nest' => $nest->nest_no]),
                default => __('Nest :nest is cancelled.', ['nest' => $nest->nest_no]),
            };
        }

        $remnant = Remnant::with('materialLot')->where('remnant_no', $code)->first();
        $lot = $remnant?->materialLot ?? MaterialLot::where('lot_number', $code)->first();

        if (! $lot) {
            return ['lot' => null, 'remnant' => null, 'consume' => null, 'problems' => [...$problems, __('No plate or remnant ":code".', ['code' => $code])]];
        }

        // On hold, rejected or not yet inspected: no cutting. A remnant's lot
        // may already be used up — the remnant is what is left of it.
        $usable = $remnant ? [MaterialLot::STATUS_RELEASED, MaterialLot::STATUS_CONSUMED] : [MaterialLot::STATUS_RELEASED];
        if (! in_array($lot->status, $usable, true)) {
            $problems[] = __('Lot :lot is :status, not released. It cannot be cut.', ['lot' => $lot->lot_number, 'status' => mb_strtolower(__(ucfirst($lot->status)))]);
        }

        if ($remnant && $remnant->status !== 'available') {
            $problems[] = __('Remnant :remnant is :status.', ['remnant' => $remnant->remnant_no, 'status' => mb_strtolower(__(ucfirst($remnant->status)))]);
        }

        if ($mismatch = $this->specMismatch($nest, $lot)) {
            $problems[] = $mismatch;
        }

        if ($remnant && ! $remnant->fits((float) $nest->plate_length_mm, (float) $nest->plate_width_mm)) {
            $problems[] = __('Remnant :remnant is :rl × :rw mm; the nest needs :nl × :nw mm.', [
                'remnant' => $remnant->remnant_no, 'rl' => $this->mm($remnant->length_mm), 'rw' => $this->mm($remnant->width_mm),
                'nl' => $this->mm($nest->plate_length_mm), 'nw' => $this->mm($nest->plate_width_mm),
            ]);
        }

        $consume = $remnant ? null : $this->plateQuantity($nest, $lot);
        if ($consume !== null && $consume > (float) $lot->quantity_available + 0.00005) {
            $problems[] = __('Lot :lot has :left :unit left; this plate is :need :unit.', [
                'lot' => $lot->lot_number, 'left' => round((float) $lot->quantity_available, 3),
                'need' => round($consume, 3), 'unit' => $this->unit($lot),
            ]);
        }

        return ['lot' => $lot, 'remnant' => $remnant, 'consume' => $consume, 'problems' => $problems];
    }

    public function cut(Nest $nest, string $code, User $by): Nest
    {
        return DB::transaction(function () use ($nest, $code, $by) {
            $nest = Nest::lockForUpdate()->findOrFail($nest->id);
            $check = $this->checkPlate($nest, $code);
            if ($check['problems'] !== []) {
                throw ValidationException::withMessages(['code' => $check['problems']]);
            }

            /** @var MaterialLot $lot */
            $lot = $check['lot'];
            $remnant = $check['remnant'];
            $now = now();

            $nest->forceFill([
                'status' => 'cut', 'material_lot_id' => $lot->id, 'source_remnant_id' => $remnant?->id,
                'cut_at' => $now, 'cut_by_id' => $by->id,
            ])->save();

            if ($remnant) {
                $remnant->forceFill(['status' => 'used', 'used_in_nest_id' => $nest->id])->save();
            } elseif ($check['consume'] !== null && $check['consume'] > 0) {
                $lot->consume(min($check['consume'], (float) $lot->quantity_available));
            }

            foreach ($nest->nestParts()->with('part')->get() as $nestPart) {
                $nestPart->part->forceFill(['material_lot_id' => $lot->id, 'cut_at' => $now])->save();
                $this->syncPartStatus($nestPart->part);
            }

            return $nest;
        });
    }

    /** Register an offcut of a cut nest; it keeps the plate's lot. */
    public function registerRemnant(Nest $nest, array $data): Remnant
    {
        if ($nest->status !== 'cut' || $nest->material_lot_id === null) {
            $this->refuse('length_mm', __('Remnants are registered after the nest is cut.'));
        }
        $plate = $nest->sourceRemnant ?? null;
        $maxL = $plate ? (float) $plate->length_mm : (float) $nest->plate_length_mm;
        $maxW = $plate ? (float) $plate->width_mm : (float) $nest->plate_width_mm;
        $l = (float) $data['length_mm'];
        $w = (float) $data['width_mm'];
        if (! (($l <= $maxL && $w <= $maxW) || ($l <= $maxW && $w <= $maxL))) {
            $this->refuse('length_mm', __('A remnant cannot be bigger than its plate (:l × :w mm).', ['l' => $this->mm($maxL), 'w' => $this->mm($maxW)]));
        }

        $nest->loadMissing('project:id,code');
        $base = 'R-'.str_replace(['-', ' '], '', $nest->project->code).'-'.$nest->nest_no.'-';
        $n = Remnant::withTrashed()->where('nest_id', $nest->id)->count() + 1;
        while (Remnant::where('remnant_no', $base.$n)->exists()) {
            $n++;
        }

        return Remnant::create([
            'remnant_no' => $base.$n, 'nest_id' => $nest->id, 'material_lot_id' => $nest->material_lot_id,
            'length_mm' => $l, 'width_mm' => $w, 'warehouse_id' => $data['warehouse_id'] ?? null, 'status' => 'available',
        ]);
    }

    /**
     * Put the part's status in line with its nests: `cut` once every piece is
     * cut, `nested` while any is placed, back to `planned` when none is.
     * Formed and fitted parts are past nesting and are left alone, and so is
     * a part marked cut by hand that was never nested.
     */
    public function syncPartStatus(Part $part): void
    {
        if (in_array($part->status, ['formed', 'fitted'], true)) {
            return;
        }

        $rows = NestPart::query()
            ->join('sb_nests', 'sb_nests.id', '=', 'sb_nest_parts.nest_id')
            ->whereNull('sb_nests.deleted_at')
            ->where('sb_nest_parts.part_id', $part->id)
            ->selectRaw("COALESCE(SUM(CASE WHEN sb_nests.status = 'cut' THEN sb_nest_parts.quantity ELSE 0 END), 0) AS cut_qty")
            ->selectRaw("COALESCE(SUM(CASE WHEN sb_nests.status IN ('planned', 'released') THEN sb_nest_parts.quantity ELSE 0 END), 0) AS open_qty")
            ->first();
        $cut = (int) $rows->cut_qty;
        $open = (int) $rows->open_qty;

        $status = match (true) {
            $cut >= $part->quantity => 'cut',
            $cut + $open > 0 => 'nested',
            $part->status === 'nested' => 'planned',
            default => $part->status,
        };

        if ($status !== $part->status) {
            $part->forceFill(['status' => $status])->save();
        }
    }

    /** Pieces of the part placed in live (planned, released or cut) nests. */
    public function placedQuantity(Part $part, ?int $exceptNestId = null): int
    {
        return (int) NestPart::query()
            ->join('sb_nests', 'sb_nests.id', '=', 'sb_nest_parts.nest_id')
            ->whereNull('sb_nests.deleted_at')
            ->whereIn('sb_nests.status', ['planned', 'released', 'cut'])
            ->where('sb_nest_parts.part_id', $part->id)
            ->when($exceptNestId, fn ($q) => $q->where('sb_nest_parts.nest_id', '!=', $exceptNestId))
            ->sum('sb_nest_parts.quantity');
    }

    /**
     * Why the plate's material does not do for the nest, or null. The same
     * stock item always does; another one does when it is the same grade and
     * thickness (the same plate bought in another size, say).
     */
    private function specMismatch(Nest $nest, MaterialLot $lot): ?string
    {
        if ($lot->material_id === $nest->material_id) {
            return null;
        }

        $need = SteelSpec::where('material_id', $nest->material_id)->first();
        $have = SteelSpec::where('material_id', $lot->material_id)->first();
        $nest->loadMissing('material:id,code');
        $lot->loadMissing('material:id,code');

        if ($need && $have) {
            if ($need->grade === $have->grade && (float) $need->thickness_mm === (float) $have->thickness_mm) {
                return null;
            }

            return __('The plate is :have; the nest needs :need.', [
                'have' => trim($have->grade.' '.$this->mm($have->thickness_mm).' mm'),
                'need' => trim($need->grade.' '.$this->mm($need->thickness_mm).' mm'),
            ]);
        }

        return __('The plate is :have; the nest needs :need.', ['have' => $lot->material?->code ?? '—', 'need' => $nest->material?->code ?? '—']);
    }

    /**
     * How much of the lot one full plate of the nest is, in the lot's unit:
     * one piece, or its weight in t or kg from the size and nominal
     * thickness. Null when the unit or thickness is unknown — then nothing
     * is booked off the lot.
     */
    private function plateQuantity(Nest $nest, MaterialLot $lot): ?float
    {
        $unit = strtolower($this->unit($lot));
        if (in_array($unit, ['pcs', 'pc', 'ea', 'each', 'plate', 'plates'], true)) {
            return 1.0;
        }

        $thickness = (float) (SteelSpec::where('material_id', $nest->material_id)->value('thickness_mm') ?? 0);
        if ($thickness <= 0) {
            return null;
        }
        $tonnes = (float) $nest->plate_length_mm * (float) $nest->plate_width_mm * $thickness / 1e9 * self::DENSITY;

        return match ($unit) {
            't', 'tonne', 'tonnes' => round($tonnes, 4),
            'kg' => round($tonnes * 1000, 2),
            default => null,
        };
    }

    private function unit(MaterialLot $lot): string
    {
        return (string) ($lot->unit_of_measure ?: $lot->material?->unit_of_measure ?: '');
    }

    private function mm(mixed $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 1, '.', ''), '0'), '.');
    }

    private function assertPlanned(Nest $nest): void
    {
        if ($nest->status !== 'planned') {
            $this->refuse('status', __('Only a planned nest can be changed. Take it back to planning first.'));
        }
    }

    private function refuse(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
