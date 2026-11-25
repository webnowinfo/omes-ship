<?php

namespace App\Shipbuilding\Http\Controllers;

use App\Http\Controllers\Concerns\StaysOnList;
use App\Http\Controllers\Controller;
use App\Models\Line;
use App\Shipbuilding\Http\Requests\FacilityRequest;
use App\Shipbuilding\Models\Facility;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** The yard's facilities — a short list, shipped whole as a prop. */
class FacilityController extends Controller
{
    use StaysOnList;

    public function index(): Response
    {
        return Inertia::render('shipbuilding/facilities/Index', [
            'facilities' => Facility::withCount(['reservations' => fn ($q) => $q->where('status', '!=', 'released')->where('ends_at', '>=', now())])
                ->orderBy('kind')->orderBy('code')->get()
                ->map(fn (Facility $f) => [
                    ...$f->only(['id', 'code', 'name', 'kind', 'max_length_m', 'max_beam_m', 'max_draft_m', 'lift_capacity_t', 'floor_area_m2', 'line_id', 'is_active']),
                    'upcoming_bookings' => $f->reservations_count,
                ]),
            'kinds' => Facility::KINDS,
            'lines' => Line::where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(FacilityRequest $request): RedirectResponse
    {
        Facility::create($request->validated());

        return $this->saved($request, to_route('admin.shipbuilding.facilities.index'), __('Facility created.'));
    }

    public function update(FacilityRequest $request, Facility $facility): RedirectResponse
    {
        $facility->update($request->validated());

        return $this->saved($request, to_route('admin.shipbuilding.facilities.index'), __('Facility updated.'));
    }

    public function toggleActive(Facility $facility): RedirectResponse
    {
        $facility->update(['is_active' => ! $facility->is_active]);

        return back()->with('success', $facility->is_active ? __('Facility activated.') : __('Facility deactivated.'));
    }

    /** Refused while bookings are still ahead; past ones go to the trash with it. */
    public function destroy(Facility $facility): RedirectResponse
    {
        if ($facility->reservations()->where('status', '!=', 'released')->where('ends_at', '>=', now())->exists()) {
            return back()->with('error', __('This facility has upcoming bookings. Release or move them first, or deactivate the facility.'));
        }

        $facility->delete();

        return back()->with('success', __('Facility deleted.'));
    }
}
