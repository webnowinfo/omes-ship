<?php

namespace App\Shipbuilding\Http\Controllers;

use App\Http\Controllers\Concerns\StaysOnList;
use App\Http\Controllers\Controller;
use App\Http\Requests\ServerTableRequest;
use App\Models\Company;
use App\Shipbuilding\Http\Requests\VesselRequest;
use App\Shipbuilding\Models\Vessel;
use App\Shipbuilding\Models\VesselType;
use App\Support\ServerTable\ServerTableQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The vessel register: the yard's newbuilds and the ships that come in for
 * repair. A repair yard sees hundreds of ships over the years, so the list is
 * served page by page.
 */
class VesselController extends Controller
{
    use StaysOnList;

    public function index(): Response
    {
        return Inertia::render('shipbuilding/vessels/Index', [
            'vesselTypes' => VesselType::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'owners' => Company::where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function rows(ServerTableRequest $request): JsonResponse
    {
        $query = Vessel::query()
            ->join('sb_vessel_types', 'sb_vessel_types.id', '=', 'sb_vessels.vessel_type_id')
            ->leftJoin('companies', 'companies.id', '=', 'sb_vessels.owner_company_id')
            // select() before withCount(): select() replaces the column list,
            // so the other way round would drop the count.
            ->select(['sb_vessels.*', 'sb_vessel_types.name as type_name', 'companies.name as owner_name'])
            ->withCount('projects');

        return ServerTableQuery::for($query)
            ->columns([
                'hull_no' => ['column' => 'sb_vessels.hull_no'],
                'name' => ['column' => 'sb_vessels.name'],
                'imo_no' => ['column' => 'sb_vessels.imo_no'],
                'type_name' => ['column' => 'sb_vessel_types.name'],
                'owner_name' => ['column' => 'companies.name'],
                'class_society' => ['column' => 'sb_vessels.class_society'],
                'flag' => ['type' => 'enum', 'column' => 'sb_vessels.flag'],
                'loa_m' => ['type' => 'number', 'column' => 'sb_vessels.loa_m'],
                'dwt_t' => ['type' => 'number', 'column' => 'sb_vessels.dwt_t'],
                'built_by_us' => ['type' => 'bool', 'column' => 'sb_vessels.built_by_us'],
                'delivered_at' => ['type' => 'date', 'column' => 'sb_vessels.delivered_at'],
            ])
            ->defaultSort('hull_no')
            ->respond($request, fn (Vessel $v) => [
                ...$v->only([
                    'id', 'name', 'hull_no', 'imo_no', 'vessel_type_id', 'owner_company_id', 'class_society', 'class_notation',
                    'flag', 'loa_m', 'beam_m', 'depth_m', 'design_draft_m', 'lightship_t', 'dwt_t', 'gt', 'built_by_us',
                ]),
                'delivered_at' => $v->delivered_at?->toDateString(),
                'type_name' => $v->type_name,
                'owner_name' => $v->owner_name,
                'projects_count' => $v->projects_count,
                'display_name' => $v->displayName(),
            ]);
    }

    public function store(VesselRequest $request): RedirectResponse
    {
        Vessel::create($request->validated());

        return $this->saved($request, to_route('admin.shipbuilding.vessels.index'), __('Vessel registered.'));
    }

    public function update(VesselRequest $request, Vessel $vessel): RedirectResponse
    {
        $vessel->update($request->validated());

        return $this->saved($request, to_route('admin.shipbuilding.vessels.index'), __('Vessel updated.'));
    }

    /** Refused while projects reference the vessel. */
    public function destroy(Vessel $vessel): RedirectResponse
    {
        if ($vessel->projects()->exists()) {
            return back()->with('error', __('This vessel has projects. Delete or reassign them first.'));
        }

        $vessel->delete();

        return back()->with('success', __('Vessel deleted.'));
    }
}
