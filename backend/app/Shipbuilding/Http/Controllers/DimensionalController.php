<?php

namespace App\Shipbuilding\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Tool;
use App\Models\Worker;
use App\Shipbuilding\Http\Requests\DimensionalCheckRequest;
use App\Shipbuilding\Http\Requests\DimensionalImportRequest;
use App\Shipbuilding\Http\Requests\DimensionalPointRequest;
use App\Shipbuilding\Models\DimensionalCheck;
use App\Shipbuilding\Models\DimensionalPoint;
use App\Shipbuilding\Models\HullUnit;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Services\DimensionalService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** Dimensional control of one hull unit: its checks, their points, completion. */
class DimensionalController extends Controller
{
    public function __construct(private DimensionalService $dimensions) {}

    public function index(HullUnit $hullUnit): Response
    {
        $project = Project::findOrFail($hullUnit->project_id);

        return Inertia::render('shipbuilding/dimensional/Index', [
            'project' => ProjectController::header($project),
            'unit' => $hullUnit->only(['id', 'code', 'name']),
            'checks' => DimensionalCheck::with(['points', 'measuredBy:id,name', 'tool:id,code,name'])->where('hull_unit_id', $hullUnit->id)
                ->orderByDesc('measured_at')->get()
                ->map(fn (DimensionalCheck $c) => [
                    ...$c->only(['id', 'stage', 'result', 'report_ref', 'notes', 'measured_by_worker_id', 'tool_id']),
                    'measured_at' => $c->measured_at?->format('Y-m-d H:i'),
                    'completed_at' => $c->completed_at?->format('Y-m-d H:i'),
                    'measured_by' => $c->measuredBy?->name,
                    'tool' => $c->tool ? "{$c->tool->code} — {$c->tool->name}" : null,
                    'points' => $c->points->map(fn (DimensionalPoint $p) => $p->only(['id', 'name', 'nominal_mm', 'measured_mm', 'tolerance_minus_mm', 'tolerance_plus_mm', 'deviation_mm', 'is_within'])),
                ]),
            'stages' => DimensionalCheck::STAGES,
            'workers' => Worker::where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']),
            'tools' => Tool::orderBy('code')->get(['id', 'code', 'name', 'status', 'next_service_at'])
                ->map(fn (Tool $t) => ['id' => $t->id, 'label' => "{$t->code} — {$t->name}", 'problem' => $this->dimensions->toolProblem($t, now())]),
        ]);
    }

    public function store(DimensionalCheckRequest $request, HullUnit $hullUnit): RedirectResponse
    {
        DimensionalCheck::create([...$request->validated(), 'project_id' => $hullUnit->project_id, 'hull_unit_id' => $hullUnit->id]);

        return back()->with('success', __('Dimensional check of :unit added. Enter or paste its points.', ['unit' => $hullUnit->code]));
    }

    public function destroy(DimensionalCheck $dimensionalCheck): RedirectResponse
    {
        $this->dimensions->assertOpen($dimensionalCheck);
        $dimensionalCheck->delete();

        return back()->with('success', __('Dimensional check deleted.'));
    }

    public function storePoint(DimensionalPointRequest $request, DimensionalCheck $dimensionalCheck): RedirectResponse
    {
        $this->dimensions->assertOpen($dimensionalCheck);
        DimensionalPoint::create([...$request->validated(), 'dimensional_check_id' => $dimensionalCheck->id]);

        return back();
    }

    public function destroyPoint(DimensionalPoint $dimensionalPoint): RedirectResponse
    {
        $this->dimensions->assertOpen($dimensionalPoint->check);
        $dimensionalPoint->delete();

        return back();
    }

    public function import(DimensionalImportRequest $request, DimensionalCheck $dimensionalCheck): RedirectResponse
    {
        $result = $this->dimensions->import($dimensionalCheck, $request->validated('csv'));

        return back()->with('success', __(':added points imported, :skipped lines skipped.', $result));
    }

    public function complete(DimensionalCheck $dimensionalCheck): RedirectResponse
    {
        $check = $this->dimensions->complete($dimensionalCheck, request()->user());

        return back()->with($check->result === 'accepted' ? 'success' : 'error', $check->result === 'accepted'
            ? __('Check completed: every point is within tolerance.')
            : __('Check completed: points out of tolerance. A dimensional-deviation issue blocks the erection package.'));
    }
}
