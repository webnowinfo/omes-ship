<?php

namespace App\Shipbuilding\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\ServerTableRequest;
use App\Models\Material;
use App\Shipbuilding\Http\Requests\PartRequest;
use App\Shipbuilding\Models\HullUnit;
use App\Shipbuilding\Models\Part;
use App\Shipbuilding\Models\Project;
use App\Support\ServerTable\ServerTableQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** A project's parts, page by page; `?unit=` narrows to one unit's whole subtree. */
class PartController extends Controller
{
    public function index(Request $request, Project $project): Response
    {
        $unit = $request->integer('unit') ? HullUnit::where('project_id', $project->id)->find($request->integer('unit')) : null;

        return Inertia::render('shipbuilding/projects/Parts', [
            'project' => ProjectController::header($project),
            'unitFilter' => $unit ? ['id' => $unit->id, 'code' => $unit->code] : null,
            'units' => HullUnit::where('project_id', $project->id)->orderBy('code')->get(['id', 'code', 'name']),
            'materials' => Material::where('is_active', true)->orderBy('code')->get(['id', 'code', 'name']),
            'types' => Part::TYPES,
            'statuses' => Part::STATUSES,
        ]);
    }

    public function rows(ServerTableRequest $request, Project $project): JsonResponse
    {
        $query = Part::query()
            ->where('sb_parts.project_id', $project->id)
            ->join('sb_hull_units', 'sb_hull_units.id', '=', 'sb_parts.hull_unit_id')
            ->leftJoin('materials', 'materials.id', '=', 'sb_parts.material_id')
            ->select(['sb_parts.*', 'sb_hull_units.code as unit_code', 'materials.code as material_code']);

        return ServerTableQuery::for($query)
            ->columns([
                'part_no' => ['column' => 'sb_parts.part_no'],
                'unit_code' => ['column' => 'sb_hull_units.code'],
                'drawing_no' => ['column' => 'sb_parts.drawing_no'],
                'drawing_revision' => ['column' => 'sb_parts.drawing_revision', 'search' => false],
                'part_type' => ['type' => 'enum', 'column' => 'sb_parts.part_type'],
                'material_code' => ['column' => 'materials.code'],
                'thickness_mm' => ['type' => 'number', 'column' => 'sb_parts.thickness_mm'],
                'length_mm' => ['type' => 'number', 'column' => 'sb_parts.length_mm'],
                'width_mm' => ['type' => 'number', 'column' => 'sb_parts.width_mm'],
                'net_weight_kg' => ['type' => 'number', 'column' => 'sb_parts.net_weight_kg'],
                'quantity' => ['type' => 'number', 'column' => 'sb_parts.quantity'],
                'status' => ['type' => 'enum', 'column' => 'sb_parts.status'],
                'needs_forming' => ['type' => 'bool', 'column' => 'sb_parts.needs_forming'],
                // The unit's whole subtree, by materialised path.
                'unit' => ['sort' => false, 'search' => false, 'apply' => function ($q, $value) use ($project) {
                    $id = (int) (is_array($value) ? ($value['eq'] ?? 0) : $value);
                    $unit = HullUnit::where('project_id', $project->id)->find($id);
                    $unit
                        ? $q->where('sb_hull_units.path', 'like', $unit->path.'%')
                        : $q->whereIn('sb_parts.id', []);
                }],
            ])
            ->defaultSort('part_no')
            ->respond($request, fn (Part $p) => [
                ...$p->only([
                    'id', 'hull_unit_id', 'part_no', 'drawing_no', 'drawing_revision', 'part_type', 'material_id', 'thickness_mm',
                    'length_mm', 'width_mm', 'net_weight_kg', 'quantity', 'needs_forming', 'status',
                ]),
                'unit_code' => $p->unit_code,
                'material_code' => $p->material_code,
                'flagged' => $p->revision_flag_at !== null,
            ]);
    }

    public function store(PartRequest $request, Project $project): RedirectResponse
    {
        Part::create([...$request->validated(), 'project_id' => $project->id]);

        return back()->with('success', __('Part created.'));
    }

    public function update(PartRequest $request, Part $part): RedirectResponse
    {
        $part->update($request->validated());

        return back()->with('success', __('Part updated.'));
    }

    public function destroy(Part $part): RedirectResponse
    {
        $part->delete();

        return back()->with('success', __('Part deleted.'));
    }
}
