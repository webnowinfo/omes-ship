<?php

namespace App\Shipbuilding\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Shipbuilding\Http\Requests\HullUnitRequest;
use App\Shipbuilding\Models\HullUnit;
use App\Shipbuilding\Models\Part;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\UnitLevel;
use App\Shipbuilding\Models\WorkPackage;
use App\Shipbuilding\Services\HullUnitService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The hull breakdown explorer. The tree is loaded one level at a time —
 * a large hull has thousands of units — so the page ships only the roots and
 * the browser asks for children as nodes are opened.
 */
class HullController extends Controller
{
    public function __construct(private HullUnitService $units) {}

    public function index(Project $project): Response
    {
        return Inertia::render('shipbuilding/projects/Hull', [
            'project' => ProjectController::header($project),
            'roots' => $this->nodes($project, null),
            'unitCount' => HullUnit::where('project_id', $project->id)->count(),
            'levels' => UnitLevel::orderBy('depth')->get(['id', 'code', 'name', 'depth', 'is_erection_unit']),
            'statuses' => HullUnit::STATUSES,
            'sides' => HullUnit::SIDES,
        ]);
    }

    /** One level of the tree: the children of `?parent=` (the roots without it). */
    public function children(Request $request, Project $project): JsonResponse
    {
        return response()->json(['data' => $this->nodes($project, $request->integer('parent') ?: null)]);
    }

    /** Everything the detail panel shows for one unit. */
    public function show(HullUnit $hullUnit): JsonResponse
    {
        $hullUnit->load('level');
        $ancestorIds = array_filter(explode('/', trim($hullUnit->path, '/')), fn ($id) => (int) $id !== $hullUnit->id);
        $ancestors = HullUnit::whereIn('id', $ancestorIds)->get(['id', 'code'])->sortBy(fn ($u) => array_search((string) $u->id, $ancestorIds, true));

        return response()->json(['data' => [
            ...$this->node($hullUnit),
            ...$hullUnit->only(['frame_from', 'frame_to', 'deck', 'side', 'cog_x_m', 'cog_y_m', 'cog_z_m', 'erected_at']),
            'breadcrumb' => $ancestors->map(fn ($u) => ['id' => $u->id, 'code' => $u->code])->values(),
            'weights' => $this->units->weights($hullUnit),
            'flagged_parts' => Part::where('project_id', $hullUnit->project_id)->whereNotNull('revision_flag_at')
                ->whereIn('hull_unit_id', HullUnit::inSubtreeOf($hullUnit)->select('id'))->count(),
            // Non-conformances of the unit and everything under it (weld defects, deviations, drawing changes), open first.
            'issues' => \App\Shipbuilding\Models\IssueLink::with('issue.issueType:id,code', 'joint:id,joint_no')
                ->whereIn('hull_unit_id', HullUnit::inSubtreeOf($hullUnit)->select('id'))->latest('id')->limit(30)->get()
                ->filter(fn ($l) => $l->issue)
                ->sortBy(fn ($l) => in_array($l->issue->status, [\App\Models\Issue::STATUS_RESOLVED, \App\Models\Issue::STATUS_CLOSED], true) ? 1 : 0)
                ->map(fn ($l) => [
                    'id' => $l->issue->id, 'title' => $l->issue->title, 'status' => $l->issue->status, 'type' => $l->issue->issueType?->code,
                    'joint_no' => $l->joint?->joint_no, 'reported_at' => $l->issue->reported_at?->toDateString(),
                ])->values(),
            'work_packages' => WorkPackage::with('workOrder:id,order_no,description,status')
                ->where('hull_unit_id', $hullUnit->id)->get()
                ->map(fn ($p) => ['id' => $p->id, 'order_no' => $p->workOrder?->order_no, 'description' => $p->workOrder?->description, 'stage' => $p->stage, 'status' => $p->workOrder?->status]),
        ]]);
    }

    public function store(HullUnitRequest $request, Project $project): RedirectResponse
    {
        $unit = $this->units->create($project, $request->validated());

        return back()->with('success', __('Hull unit :code created.', ['code' => $unit->code]));
    }

    public function update(HullUnitRequest $request, HullUnit $hullUnit): RedirectResponse
    {
        $this->units->update($hullUnit, $request->validated());

        return back()->with('success', __('Hull unit :code updated.', ['code' => $hullUnit->code]));
    }

    /** Soft delete; sub-units and parts follow it into the trash. */
    public function destroy(HullUnit $hullUnit): RedirectResponse
    {
        $hullUnit->delete();

        return back()->with('success', __('Hull unit :code deleted with its sub-units and parts.', ['code' => $hullUnit->code]));
    }

    /** @return list<array<string, mixed>> */
    private function nodes(Project $project, ?int $parentId): array
    {
        return HullUnit::with('level:id,code,name,is_erection_unit')
            ->where('project_id', $project->id)
            ->where('parent_id', $parentId)
            ->withCount(['children', 'parts'])
            ->orderBy('code')
            ->get()
            ->map(fn (HullUnit $u) => $this->node($u))
            ->all();
    }

    /** @return array<string, mixed> */
    private function node(HullUnit $u): array
    {
        return [
            ...$u->only(['id', 'project_id', 'parent_id', 'level_id', 'code', 'name', 'status', 'net_weight_t', 'gross_weight_t']),
            'level_name' => $u->level?->name,
            'is_erection_unit' => (bool) $u->level?->is_erection_unit,
            'child_count' => $u->children_count ?? $u->children()->count(),
            'part_count' => $u->parts_count ?? Part::where('hull_unit_id', $u->id)->count(),
        ];
    }
}
