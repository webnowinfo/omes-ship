<?php

namespace App\Shipbuilding\Http\Controllers;

use App\Http\Controllers\Concerns\StaysOnList;
use App\Http\Controllers\Controller;
use App\Shipbuilding\Http\Requests\VesselTypeRequest;
use App\Shipbuilding\Models\VesselType;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** Vessel types — a small dictionary, shipped whole as a prop. */
class VesselTypeController extends Controller
{
    use StaysOnList;

    public function index(): Response
    {
        return Inertia::render('shipbuilding/vessel-types/Index', [
            'vesselTypes' => VesselType::withCount('vessels')->orderBy('name')->get()
                ->map(fn (VesselType $t) => $t->only('id', 'code', 'name', 'is_active', 'vessels_count')),
        ]);
    }

    public function store(VesselTypeRequest $request): RedirectResponse
    {
        VesselType::create($request->validated());

        return $this->saved($request, to_route('admin.shipbuilding.vessel-types.index'), __('Vessel type created.'));
    }

    public function update(VesselTypeRequest $request, VesselType $vesselType): RedirectResponse
    {
        $vesselType->update($request->validated());

        return $this->saved($request, to_route('admin.shipbuilding.vessel-types.index'), __('Vessel type updated.'));
    }

    public function toggleActive(VesselType $vesselType): RedirectResponse
    {
        $vesselType->update(['is_active' => ! $vesselType->is_active]);

        return back()->with('success', $vesselType->is_active ? __('Vessel type activated.') : __('Vessel type deactivated.'));
    }

    /** Refused while vessels of this type exist: deactivate it instead. */
    public function destroy(VesselType $vesselType): RedirectResponse
    {
        if ($vesselType->vessels()->exists()) {
            return back()->with('error', __('Vessels of this type exist. Deactivate the type instead.'));
        }

        $vesselType->delete();

        return back()->with('success', __('Vessel type deleted.'));
    }
}
