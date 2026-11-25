<?php

namespace App\Shipbuilding\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Shipbuilding\Http\Requests\MilestoneRequest;
use App\Shipbuilding\Models\Milestone;
use App\Shipbuilding\Models\Project;
use Illuminate\Http\RedirectResponse;

/** A project's milestones, edited from the project page. */
class MilestoneController extends Controller
{
    public function store(MilestoneRequest $request, Project $project): RedirectResponse
    {
        $project->milestones()->create($this->withDefaults($request->validated(), $project));

        return back()->with('success', __('Milestone added.'));
    }

    public function update(MilestoneRequest $request, Project $project, Milestone $milestone): RedirectResponse
    {
        abort_unless($milestone->project_id === $project->id, 404);

        $milestone->update($this->withDefaults($request->validated(), $project, $milestone));

        return back()->with('success', __('Milestone updated.'));
    }

    public function destroy(Project $project, Milestone $milestone): RedirectResponse
    {
        abort_unless($milestone->project_id === $project->id, 404);

        $milestone->delete();

        return back()->with('success', __('Milestone deleted.'));
    }

    /**
     * Add the standard newbuild milestones the project does not have yet —
     * contract, steel cutting, keel laying, launching, sea trials, delivery —
     * in that order, dates left for the planner to fill in.
     */
    public function addStandard(Project $project): RedirectResponse
    {
        $existing = $project->milestones()->pluck('type')->all();
        $order = 10;
        $added = 0;

        foreach (Milestone::DEFAULT_NAMES as $type => $name) {
            if (! in_array($type, $existing, true)) {
                $project->milestones()->create([
                    'type' => $type,
                    'name' => __($name),
                    'is_contractual' => in_array($type, ['contract', 'delivery'], true),
                    'sort_order' => $order,
                ]);
                $added++;
            }
            $order += 10;
        }

        return back()->with('success', $added
            ? __(':count standard milestones added.', ['count' => $added])
            : __('The project already has every standard milestone.'));
    }

    /**
     * A blank name takes the type's standard name; a blank order goes last.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function withDefaults(array $data, Project $project, ?Milestone $milestone = null): array
    {
        if (empty($data['name'])) {
            $data['name'] = __(Milestone::DEFAULT_NAMES[$data['type']] ?? 'Milestone');
        }

        if (! isset($data['sort_order'])) {
            $data['sort_order'] = $milestone?->sort_order ?? ((int) $project->milestones()->max('sort_order') + 10);
        }

        return $data;
    }
}
