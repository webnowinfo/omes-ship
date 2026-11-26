<?php

namespace App\Shipbuilding\Services;

use App\Shipbuilding\Models\HullUnit;
use App\Shipbuilding\Models\Part;
use App\Shipbuilding\Models\Project;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The hull breakdown tree: creating units, moving them, and rolling weights up.
 *
 * Every unit's `path` is its parent's path plus its own id (`/1/5/22/`).
 * Creating sets it; moving rewrites it for the unit and its whole subtree in
 * one transaction, so a subtree is always one LIKE on `path`.
 */
class HullUnitService
{
    /** @param  array<string, mixed>  $data */
    public function create(Project $project, array $data): HullUnit
    {
        return DB::transaction(function () use ($project, $data) {
            $parent = $this->parentFor($project, $data['parent_id'] ?? null);
            $unit = HullUnit::create([...$data, 'project_id' => $project->id, 'path' => '/']);
            $unit->update(['path' => ($parent?->path ?? '/').$unit->id.'/']);

            return $unit;
        });
    }

    /** @param  array<string, mixed>  $data */
    public function update(HullUnit $unit, array $data): HullUnit
    {
        return DB::transaction(function () use ($unit, $data) {
            if (array_key_exists('parent_id', $data) && (int) $data['parent_id'] !== (int) $unit->parent_id) {
                $this->move($unit, $data['parent_id'] ? (int) $data['parent_id'] : null);
            }
            $unit->update(collect($data)->except(['parent_id', 'project_id', 'path'])->all());

            return $unit;
        });
    }

    /**
     * Re-parent a unit (null = make it a root). Refused across projects and
     * into its own subtree, which would detach it from the hull altogether.
     */
    public function move(HullUnit $unit, ?int $parentId): void
    {
        $project = $unit->project;
        $parent = $this->parentFor($project, $parentId);

        if ($parent && ($parent->is($unit) || str_starts_with($parent->path, $unit->path))) {
            throw ValidationException::withMessages([
                'parent_id' => __(':unit cannot be moved under itself or one of its own sub-units.', ['unit' => $unit->code]),
            ]);
        }

        DB::transaction(function () use ($unit, $parent) {
            $old = $unit->path;
            $new = ($parent?->path ?? '/').$unit->id.'/';

            HullUnit::where('project_id', $unit->project_id)
                ->where('path', 'like', $old.'%')
                ->get(['id', 'path'])
                ->each(fn (HullUnit $u) => HullUnit::whereKey($u->id)->update(['path' => $new.substr($u->path, strlen($old))]));

            HullUnit::whereKey($unit->id)->update(['parent_id' => $parent?->id]);
            $unit->refresh();
        });
    }

    /**
     * Weights of a unit: what was entered, what its parts add up to over the
     * whole subtree, and what its direct children's entered weights add up
     * to — side by side, so a discrepancy stands out.
     *
     * @return array{entered_t: ?float, parts_t: float, children_t: ?float, part_count: int}
     */
    public function weights(HullUnit $unit): array
    {
        $parts = Part::whereIn('hull_unit_id', HullUnit::inSubtreeOf($unit)->select('id'))
            ->get(['net_weight_kg', 'quantity']);
        $children = $unit->children()->get(['net_weight_t']);

        return [
            'entered_t' => $unit->net_weight_t !== null ? (float) $unit->net_weight_t : null,
            'parts_t' => round($parts->sum(fn ($p) => (float) $p->net_weight_kg * $p->quantity) / 1000, 3),
            'children_t' => $children->isEmpty() ? null : round((float) $children->sum('net_weight_t'), 3),
            'part_count' => (int) $parts->sum('quantity'),
        ];
    }

    private function parentFor(Project $project, ?int $parentId): ?HullUnit
    {
        if (! $parentId) {
            return null;
        }

        $parent = HullUnit::find($parentId);
        if (! $parent || $parent->project_id !== $project->id) {
            throw ValidationException::withMessages(['parent_id' => __('The parent unit must belong to the same project.')]);
        }

        return $parent;
    }
}
