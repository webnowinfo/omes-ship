<?php

namespace App\Shipbuilding\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\ServerTableRequest;
use App\Shipbuilding\Models\Part;
use App\Shipbuilding\Models\Project;
use App\Support\ServerTable\ServerTableQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The plate-forming station's queue: curved shell plates and bent profiles
 * that are cut and still have to be rolled or pressed before assembly.
 */
class FormingController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('shipbuilding/forming/Index', [
            'projects' => Project::orderBy('code')->get(['id', 'code', 'name']),
        ]);
    }

    public function rows(ServerTableRequest $request): JsonResponse
    {
        $query = Part::query()
            ->where('sb_parts.needs_forming', true)
            ->join('sb_projects', 'sb_projects.id', '=', 'sb_parts.project_id')
            ->join('sb_hull_units', 'sb_hull_units.id', '=', 'sb_parts.hull_unit_id')
            ->leftJoin('materials', 'materials.id', '=', 'sb_parts.material_id')
            ->leftJoin('material_lots', 'material_lots.id', '=', 'sb_parts.material_lot_id')
            ->leftJoin('sb_steel_lot_details', 'sb_steel_lot_details.material_lot_id', '=', 'sb_parts.material_lot_id')
            ->select([
                'sb_parts.*', 'sb_projects.code as project_code', 'sb_hull_units.code as unit_code', 'materials.code as material_code',
                'sb_steel_lot_details.heat_no',
            ]);

        return ServerTableQuery::for($query)
            ->columns([
                'part_no' => ['column' => 'sb_parts.part_no'],
                'project_code' => ['column' => 'sb_projects.code'],
                'project' => ['type' => 'number', 'column' => 'sb_parts.project_id', 'search' => false, 'sort' => false],
                'unit_code' => ['column' => 'sb_hull_units.code'],
                'drawing_no' => ['column' => 'sb_parts.drawing_no'],
                'material_code' => ['column' => 'materials.code'],
                'thickness_mm' => ['type' => 'number', 'column' => 'sb_parts.thickness_mm'],
                'heat_no' => ['column' => 'sb_steel_lot_details.heat_no'],
                'status' => ['type' => 'enum', 'column' => 'sb_parts.status'],
                'cut_at' => ['type' => 'date', 'column' => 'sb_parts.cut_at'],
            ])
            ->defaultSort('cut_at')
            ->respond($request, fn (Part $p) => [
                ...$p->only(['id', 'project_id', 'part_no', 'drawing_no', 'drawing_revision', 'part_type', 'thickness_mm', 'length_mm', 'width_mm', 'quantity', 'status']),
                'project_code' => $p->project_code,
                'unit_code' => $p->unit_code,
                'material_code' => $p->material_code,
                'heat_no' => $p->heat_no,
                'cut_at' => $p->cut_at?->toDateString(),
            ]);
    }

    public function markFormed(Part $part): RedirectResponse
    {
        if (! $part->needs_forming || $part->status !== 'cut') {
            return back()->with('error', __(':part is :status; only a cut part that needs forming can be marked formed.', [
                'part' => $part->part_no, 'status' => mb_strtolower(__(ucfirst($part->status))),
            ]));
        }
        $part->forceFill(['status' => 'formed'])->save();

        return back()->with('success', __(':part formed.', ['part' => $part->part_no]));
    }
}
