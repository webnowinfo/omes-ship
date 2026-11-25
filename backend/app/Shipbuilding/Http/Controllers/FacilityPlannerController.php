<?php

namespace App\Shipbuilding\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Shipbuilding\Http\Requests\FacilityReservationRequest;
use App\Shipbuilding\Http\Requests\PlannerWindowRequest;
use App\Shipbuilding\Models\Facility;
use App\Shipbuilding\Models\FacilityReservation;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Services\FacilityBookingService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The facility planner: one row per facility, the bookings in the chosen
 * window as bars, and the clashes among them as warnings.
 */
class FacilityPlannerController extends Controller
{
    private const DEFAULT_WEEKS = 16;

    public function __construct(private FacilityBookingService $bookings) {}

    public function index(PlannerWindowRequest $request): Response
    {
        $weeks = (int) ($request->input('weeks') ?? self::DEFAULT_WEEKS);
        $from = $request->filled('from')
            ? CarbonImmutable::parse($request->input('from'))->startOfDay()
            : CarbonImmutable::today()->subWeeks(2)->startOfWeek();
        $to = $from->addWeeks($weeks)->subSecond();

        $facilities = Facility::where('is_active', true)->orderBy('kind')->orderBy('code')->get();
        $bookings = FacilityReservation::with('project:id,code,name')
            ->whereIn('facility_id', $facilities->pluck('id'))
            ->holding($from->toDateTimeString(), $to->toDateTimeString())
            ->orderBy('starts_at')
            ->get()
            ->groupBy('facility_id');

        return Inertia::render('shipbuilding/facility-planner/Index', [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'weeks' => $weeks,
            'highlightProject' => $request->integer('project') ?: null,
            'facilities' => $facilities->map(function (Facility $f) use ($bookings) {
                $own = $bookings->get($f->id, collect());
                $warnings = $this->bookings->warnings($f, $own);

                return [
                    ...$f->only(['id', 'code', 'name', 'kind', 'max_length_m', 'max_beam_m', 'max_draft_m', 'lift_capacity_t', 'floor_area_m2']),
                    'bookings' => $own->map(fn (FacilityReservation $r) => [
                        ...$r->only(['id', 'facility_id', 'project_id', 'status', 'area_m2', 'load_t', 'purpose', 'notes']),
                        'starts_at' => $r->starts_at->toDateString(),
                        'ends_at' => $r->ends_at->toDateString(),
                        'project_code' => $r->project?->code,
                        'project_name' => $r->project?->name,
                        'warnings' => $warnings[$r->id] ?? [],
                    ])->values(),
                ];
            })->values(),
            'projects' => Project::whereNotIn('status', ['completed', 'cancelled'])->orderBy('code')->get(['id', 'code', 'name']),
            'statuses' => FacilityReservation::STATUSES,
        ]);
    }

    public function store(FacilityReservationRequest $request): RedirectResponse
    {
        FacilityReservation::create($request->bookingData());

        return back()->with('success', __('Booking saved.'));
    }

    public function update(FacilityReservationRequest $request, FacilityReservation $reservation): RedirectResponse
    {
        $reservation->update($request->bookingData());

        return back()->with('success', __('Booking updated.'));
    }

    public function destroy(FacilityReservation $reservation): RedirectResponse
    {
        $reservation->delete();

        return back()->with('success', __('Booking deleted.'));
    }
}
