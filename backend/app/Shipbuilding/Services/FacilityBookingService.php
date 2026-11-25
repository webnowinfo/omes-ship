<?php

namespace App\Shipbuilding\Services;

use App\Shipbuilding\Models\Facility;
use App\Shipbuilding\Models\FacilityReservation;
use App\Shipbuilding\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * What a facility booking is checked against.
 *
 * Hard rules — a booking that breaks them is not saved:
 *   - a vessel must fit a dock, berth, slipway, quay or shiplift (length, beam,
 *     design draft; a limit or dimension that is not recorded is not checked);
 *   - a load may not exceed a crane's, shiplift's or floating dock's capacity
 *     (a shiplift with no load stated lifts the vessel's lightship weight);
 *   - a CONFIRMED booking may not overlap another confirmed booking of a
 *     vessel facility, nor push a shared assembly area past its floor area.
 *
 * Tentative bookings are the planner's sketch: they may clash, and the planner
 * shows the clash as a warning (`warnings()`) instead of refusing it.
 */
class FacilityBookingService
{
    /**
     * @return array<string, string> field => message; empty when the booking may be saved
     */
    public function problems(Facility $facility, Project $project, string $from, string $to, string $status, ?float $area, ?float $load, ?int $ignoreId = null): array
    {
        $problems = [];
        $vessel = $project->vessel;

        if ($facility->holdsVessels() && $vessel) {
            foreach ([
                ['loa_m', 'max_length_m', 'The vessel is :vessel m long; :facility takes at most :limit m.'],
                ['beam_m', 'max_beam_m', 'The vessel is :vessel m wide; :facility takes at most :limit m.'],
                ['design_draft_m', 'max_draft_m', 'The vessel draws :vessel m; :facility allows at most :limit m.'],
            ] as [$dimension, $limit, $message]) {
                if ($vessel->{$dimension} !== null && $facility->{$limit} !== null && (float) $vessel->{$dimension} > (float) $facility->{$limit}) {
                    $problems['facility_id'] = __($message, [
                        'vessel' => self::number($vessel->{$dimension}), 'facility' => $facility->code, 'limit' => self::number($facility->{$limit}),
                    ]);
                    break;
                }
            }
        }

        if ($facility->lifts() && $facility->lift_capacity_t !== null) {
            $weight = $load ?? ($facility->kind === 'shiplift' ? $vessel?->lightship_t : null);
            if ($weight !== null && (float) $weight > (float) $facility->lift_capacity_t) {
                $problems['load_t'] = __('The load is :load t; :facility lifts at most :limit t.', [
                    'load' => self::number($weight), 'facility' => $facility->code, 'limit' => self::number($facility->lift_capacity_t),
                ]);
            }
        }

        if ($facility->isSharedArea() && $area === null) {
            $problems['area_m2'] = __('State the floor area this booking takes on :facility.', ['facility' => $facility->code]);
        }

        if ($status === 'confirmed') {
            $others = $this->confirmedOverlapping($facility, $from, $to, $ignoreId);

            if ($facility->holdsVessels() && $others->isNotEmpty()) {
                $clash = $others->first();
                $problems['starts_at'] = __(':facility is already booked for :project from :from to :to.', [
                    'facility' => $facility->code, 'project' => $clash->project?->code,
                    'from' => $clash->starts_at->toDateString(), 'to' => $clash->ends_at->toDateString(),
                ]);
            }

            if ($facility->isSharedArea() && $area !== null && $facility->floor_area_m2 !== null) {
                $peak = self::peakArea($others, $from, $to) + $area;
                if ($peak > (float) $facility->floor_area_m2) {
                    $problems['area_m2'] = __('Together with the other confirmed bookings this needs :peak m² of :facility, which has :limit m².', [
                        'peak' => self::number($peak), 'facility' => $facility->code, 'limit' => self::number($facility->floor_area_m2),
                    ]);
                }
            }
        }

        return $problems;
    }

    /**
     * Clashes among the bookings that still hold a facility, tentative ones
     * included — what the planner flags.
     *
     * @param  Collection<int, FacilityReservation>  $bookings  holding bookings of one facility
     * @return array<int, list<string>> booking id => warnings
     */
    public function warnings(Facility $facility, Collection $bookings): array
    {
        $warnings = [];

        foreach ($bookings as $booking) {
            $from = $booking->starts_at->toDateTimeString();
            $to = $booking->ends_at->toDateTimeString();
            $overlapping = $bookings->filter(fn ($b) => $b->id !== $booking->id
                && $b->starts_at <= $booking->ends_at && $b->ends_at >= $booking->starts_at);

            if ($facility->holdsVessels() && $overlapping->isNotEmpty()) {
                $warnings[$booking->id][] = __('Overlaps :projects.', ['projects' => $overlapping->map(fn ($b) => $b->project?->code)->unique()->implode(', ')]);
            }
            if ($facility->isSharedArea() && $facility->floor_area_m2 !== null) {
                $peak = self::peakArea($overlapping, $from, $to) + (float) $booking->area_m2;
                if ($peak > (float) $facility->floor_area_m2) {
                    $warnings[$booking->id][] = __('Area over capacity: :peak of :limit m².', ['peak' => self::number($peak), 'limit' => self::number($facility->floor_area_m2)]);
                }
            }
        }

        return $warnings;
    }

    /** @return Collection<int, FacilityReservation> */
    private function confirmedOverlapping(Facility $facility, string $from, string $to, ?int $ignoreId): Collection
    {
        return FacilityReservation::with('project:id,code')
            ->where('facility_id', $facility->id)
            ->where('status', 'confirmed')
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->holding($from, $to)
            ->get();
    }

    /**
     * Largest floor area the given bookings take on any day of [from, to]. The
     * peak is always at the start of the range or at a booking's start inside it.
     */
    private static function peakArea(Collection $bookings, string $from, string $to): float
    {
        $start = CarbonImmutable::parse($from);
        $end = CarbonImmutable::parse($to);
        $points = $bookings->map(fn ($b) => CarbonImmutable::parse($b->starts_at))
            ->filter(fn ($p) => $p > $start && $p <= $end)
            ->push($start);

        return (float) $points->map(fn ($p) => $bookings
            ->filter(fn ($b) => $b->starts_at <= $p && $b->ends_at >= $p)
            ->sum(fn ($b) => (float) $b->area_m2))
            ->max();
    }

    private static function number(mixed $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
    }
}
