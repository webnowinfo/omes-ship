<?php

namespace App\Shipbuilding\Services;

use App\Models\Issue;
use App\Models\User;
use App\Shipbuilding\Models\Drawing;
use App\Shipbuilding\Models\HullUnit;
use App\Shipbuilding\Models\Part;
use App\Shipbuilding\Models\WorkPackage;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Drawing change impact (docs/shipbuilding §4.8). Releasing a revision:
 *
 *  1. supersedes the drawing's earlier released revision;
 *  2. flags the project's parts of that drawing still on an older revision (natural order: A < B, 01 < 02; none counts as older)
 *     (`revision_flag_at`, `revision_flag_rev`);
 *  3. for flagged parts already cut, formed or fitted — steel that may have to
 *     be scrapped or modified — raises one blocking DRAWING_REV issue on the
 *     open work package of each affected unit (the unit's own package, else
 *     the nearest unit above it with one).
 *
 * A flag clears when the part reaches the new revision (re-imported or edited)
 * or an engineer confirms the change does not affect it.
 */
class DrawingChangeService
{
    public const ISSUE_TYPE = 'DRAWING_REV';

    public function __construct(private PackageIssues $packageIssues) {}

    /** @return array{flagged: int, issues: int} */
    public function release(Drawing $drawing, User $by): array
    {
        if ($drawing->status !== 'draft') {
            throw ValidationException::withMessages(['status' => __('Only a draft revision can be released.')]);
        }

        return DB::transaction(function () use ($drawing, $by) {
            Drawing::where('project_id', $drawing->project_id)->where('drawing_no', $drawing->drawing_no)
                ->where('status', 'released')->where('id', '!=', $drawing->id)
                ->get()->each(fn (Drawing $old) => $old->forceFill(['status' => 'superseded'])->save());
            $drawing->forceFill(['status' => 'released', 'released_at' => now(), 'released_by_id' => $by->id])->save();

            $ofDrawing = Part::where('project_id', $drawing->project_id)->where('drawing_no', $drawing->drawing_no)->get();

            // Parts already at this revision are current: a stale flag from an earlier release goes.
            $ofDrawing->filter(fn (Part $p) => $p->drawing_revision === $drawing->revision && $p->revision_flag_at !== null)
                ->each(fn (Part $p) => $p->forceFill(['revision_flag_at' => null, 'revision_flag_rev' => null])->save());

            // Parts on an older revision (or none) are flagged; one already on a later revision is not.
            $parts = $ofDrawing->filter(fn (Part $p) => $p->drawing_revision === null || $p->drawing_revision === ''
                || strnatcasecmp($p->drawing_revision, $drawing->revision) < 0)->values();
            foreach ($parts as $part) {
                $part->forceFill(['revision_flag_at' => now(), 'revision_flag_rev' => $drawing->revision])->save();
            }

            $cut = $parts->whereIn('status', ['cut', 'formed', 'fitted']);
            $raised = 0;
            foreach ($cut->groupBy('hull_unit_id') as $unitId => $unitParts) {
                $unit = HullUnit::find($unitId);
                $package = $unit ? $this->openPackage($unit) : null;
                if (! $package) {
                    continue;
                }
                $this->raise($drawing, $unit, $package, $unitParts, $by);
                $raised++;
            }

            return ['flagged' => $parts->count(), 'issues' => $raised];
        });
    }

    /** The engineer's "no change for this part": it moves to the new revision as it is. */
    public function confirmNoChange(Part $part): void
    {
        if ($part->revision_flag_at === null) {
            throw ValidationException::withMessages(['part' => __(':part is not flagged.', ['part' => $part->part_no])]);
        }

        $part->forceFill(['drawing_revision' => $part->revision_flag_rev])->save(); // the saving hook clears the flag
    }

    private function openPackage(HullUnit $unit): ?WorkPackage
    {
        return $this->packageIssues->openPackage($unit);
    }

    /** @param Collection<int, Part> $parts */
    private function raise(Drawing $drawing, HullUnit $unit, WorkPackage $package, Collection $parts, User $by): Issue
    {
        return $this->packageIssues->raise(self::ISSUE_TYPE, $package,
            __('Drawing :drawing rev :rev released: :n parts of :unit already cut', [
                'drawing' => $drawing->drawing_no, 'rev' => $drawing->revision, 'n' => $parts->count(), 'unit' => $unit->code,
            ]),
            __('Check each part against the new revision: modify or scrap it, or confirm it is unchanged on the Parts page. Parts: :parts', [
                'parts' => $parts->pluck('part_no')->sort(SORT_NATURAL)->implode(', '),
            ]),
            $by,
            ['hull_unit_id' => $unit->id],
        );
    }
}
