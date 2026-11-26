<?php

namespace App\Shipbuilding\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Shipbuilding\Http\Requests\ErectionMoveRequest;
use App\Shipbuilding\Http\Requests\ErectionPlanRequest;
use App\Shipbuilding\Http\Requests\ErectRequest;
use App\Shipbuilding\Models\Facility;
use App\Shipbuilding\Models\HullUnit;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Services\ErectionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/** A project's erection sequence: units in order per berth, the crane check and "mark erected". */
class ErectionController extends Controller
{
    public function __construct(private ErectionService $erection) {}

    public function index(Project $project): Response
    {
        $units = $this->erection->sequence($project);

        return Inertia::render('shipbuilding/projects/Erection', [
            'project' => ProjectController::header($project),
            'units' => $units->map(function (HullUnit $u) {
                $window = $this->erection->plannedWindow($u);
                $waits = $this->erection->waitsFor($u);

                return [
                    ...$u->only(['id', 'code', 'name', 'status', 'erection_seq', 'erection_facility_id', 'erection_crane_id', 'net_weight_t', 'gross_weight_t']),
                    'level' => $u->level?->name,
                    'facility_code' => $u->erectionFacility?->code,
                    'crane_code' => $u->erectionCrane?->code,
                    'crane_capacity_t' => $u->erectionCrane?->lift_capacity_t,
                    'planned_start' => $window['start']?->toDateString(),
                    'planned_end' => $window['end']?->toDateString(),
                    'erected_at' => $u->erected_at?->toDateString(),
                    'late' => $u->status !== 'erected' && $window['end'] !== null && $window['end']->isPast(),
                    'waits_for' => $waits->map(fn (HullUnit $w) => ['code' => $w->code, 'erected' => $w->status === 'erected'])->values(),
                    'problems' => $u->status === 'erected' ? [] : $this->erection->problems($u),
                ];
            }),
            'facilities' => Facility::where('is_active', true)->whereIn('kind', Facility::VESSEL_KINDS)->orderBy('code')->get(['id', 'code', 'name']),
            'cranes' => Facility::where('is_active', true)->whereIn('kind', Facility::LIFTING_KINDS)->orderBy('code')->get(['id', 'code', 'name', 'lift_capacity_t']),
        ]);
    }

    public function update(ErectionPlanRequest $request, HullUnit $hullUnit): RedirectResponse
    {
        $hullUnit->forceFill($request->validated())->save();

        return back()->with('success', __('Erection plan of :unit saved.', ['unit' => $hullUnit->code]));
    }

    public function move(ErectionMoveRequest $request, HullUnit $hullUnit): RedirectResponse
    {
        $this->erection->move($hullUnit, $request->integer('direction'));

        return back();
    }

    public function erect(ErectRequest $request, HullUnit $hullUnit): RedirectResponse
    {
        $hullUnit->load('level');
        $this->erection->erect($hullUnit, $request->filled('erected_at') ? Carbon::parse($request->validated('erected_at')) : null);

        return back()->with('success', __(':unit erected.', ['unit' => $hullUnit->code]));
    }
}
