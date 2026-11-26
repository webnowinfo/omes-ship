<?php

namespace App\Shipbuilding\Services;

use App\Models\Tool;
use App\Models\User;
use App\Shipbuilding\Models\DimensionalCheck;
use App\Shipbuilding\Models\DimensionalPoint;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Dimensional control (docs/shipbuilding §5.2). The instrument must not be
 * overdue for calibration on the measuring day (the tool's next service date)
 * nor out of service. Points are typed or pasted from the total-station CSV;
 * completing the check derives its result, and a rejected check raises a
 * DIM_DEVIATION issue that blocks the unit's erection package (or, before
 * one is planned, its open package).
 */
class DimensionalService
{
    public function __construct(private PackageIssues $issues) {}

    /** Why this tool may not be used on that day, or null. */
    public function toolProblem(?Tool $tool, CarbonInterface $on): ?string
    {
        if (! $tool) {
            return null;
        }
        if (in_array($tool->status, [Tool::STATUS_MAINTENANCE, Tool::STATUS_RETIRED], true)) {
            return __(':tool is out of service (:status).', ['tool' => $tool->code, 'status' => mb_strtolower(__(ucfirst($tool->status)))]);
        }
        if ($tool->next_service_at && $tool->next_service_at->copy()->endOfDay()->lt($on)) {
            return __(':tool was due for calibration on :date.', ['tool' => $tool->code, 'date' => $tool->next_service_at->toDateString()]);
        }

        return null;
    }

    /**
     * Points from a total-station export: one per line, `name;nominal;measured;tol-;tol+`
     * (comma, semicolon or tab). Lines that do not parse — a header — are skipped and counted.
     *
     * @return array{added: int, skipped: int}
     */
    public function import(DimensionalCheck $check, string $csv): array
    {
        $this->assertOpen($check);
        $added = 0;
        $skipped = 0;
        DB::transaction(function () use ($check, $csv, &$added, &$skipped) {
            foreach (preg_split('/\R/', trim($csv)) as $line) {
                $cells = array_map('trim', preg_split('/[;\t,]/', $line));
                $numbers = array_slice($cells, 1, 4);
                if (count($cells) < 5 || $cells[0] === '' || count(array_filter($numbers, fn ($v) => is_numeric(str_replace(',', '.', $v)))) < 4) {
                    $skipped++;

                    continue;
                }
                [$nominal, $measured, $minus, $plus] = array_map(fn ($v) => (float) str_replace(',', '.', $v), $numbers);
                DimensionalPoint::create([
                    'dimensional_check_id' => $check->id, 'name' => mb_substr($cells[0], 0, 80), 'nominal_mm' => $nominal,
                    'measured_mm' => $measured, 'tolerance_minus_mm' => abs($minus), 'tolerance_plus_mm' => abs($plus),
                ]);
                $added++;
            }
        });

        return ['added' => $added, 'skipped' => $skipped];
    }

    public function complete(DimensionalCheck $check, ?User $by): DimensionalCheck
    {
        $this->assertOpen($check);
        $points = $check->points()->get();
        if ($points->isEmpty()) {
            throw ValidationException::withMessages(['points' => __('Add the measured points before completing the check.')]);
        }
        $out = $points->where('is_within', false);

        return DB::transaction(function () use ($check, $by, $out) {
            $check->forceFill(['result' => $out->isEmpty() ? 'accepted' : 'rejected', 'completed_at' => now()])->save();
            if ($out->isNotEmpty() && ($unit = $check->hullUnit)) {
                $package = $this->issues->openPackage($unit, 'erection') ?? $this->issues->openPackage($unit);
                if ($package) {
                    $this->issues->raise('DIM_DEVIATION', $package,
                        __('Dimensional check of :unit (:stage): :n points out of tolerance', ['unit' => $unit->code, 'stage' => __(str_replace('_', ' ', ucfirst($check->stage))), 'n' => $out->count()]),
                        __('Out of tolerance: :points. Correct the unit or have the deviation accepted before it is erected.', [
                            'points' => $out->map(fn ($p) => sprintf('%s %+0.1f mm', $p->name, (float) $p->deviation_mm))->implode(', '),
                        ]),
                        $by,
                        ['hull_unit_id' => $unit->id],
                    );
                }
            }

            return $check;
        });
    }

    public function assertOpen(DimensionalCheck $check): void
    {
        if (! $check->isOpen()) {
            throw ValidationException::withMessages(['check' => __('The check is completed; its points are the record.')]);
        }
    }
}
