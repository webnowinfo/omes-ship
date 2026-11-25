<?php

namespace Tests\Feature\Shipbuilding;

use App\Models\User;
use App\Shipbuilding\Models\Facility;
use App\Shipbuilding\Models\FacilityReservation;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\Vessel;
use App\Shipbuilding\ShipbuildingServiceProvider;
use App\Support\ModuleRegistry;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Phase 1c: facilities, bookings and the facility planner. */
class FacilitiesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-03-01 08:00:00');
        $this->seed(RolesAndPermissionsSeeder::class);
        ModuleRegistry::toggle([ShipbuildingServiceProvider::TAB]);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('Admin');

        $vessel = Vessel::factory()->create(['loa_m' => 89.95, 'beam_m' => 15.4, 'design_draft_m' => 6.1, 'lightship_t' => 1850]);
        $this->project = Project::factory()->create(['code' => 'NB-118', 'vessel_id' => $vessel->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function book(Facility $facility, array $overrides = [], ?Project $project = null)
    {
        return $this->actingAs($this->admin)->post('/admin/shipbuilding/facility-reservations', [
            'facility_id' => $facility->id, 'project_id' => ($project ?? $this->project)->id,
            'starts_at' => '2026-04-01', 'ends_at' => '2026-04-30', 'status' => 'confirmed', ...$overrides,
        ]);
    }

    public function test_facility_crud_and_validation(): void
    {
        $this->actingAs($this->admin)->post('/admin/shipbuilding/facilities', [
            'code' => 'BERTH-1', 'name' => 'Building berth 1', 'kind' => 'building_berth', 'max_length_m' => 120, 'max_beam_m' => 22, 'is_active' => true,
        ])->assertSessionHasNoErrors();

        $this->actingAs($this->admin)->post('/admin/shipbuilding/facilities', [
            'code' => 'BERTH-1', 'name' => 'x', 'kind' => 'volcano', 'max_length_m' => -1,
        ])->assertSessionHasErrors(['code', 'kind', 'max_length_m']);

        $this->actingAs($this->admin)->post('/admin/shipbuilding/facilities', [
            'code' => 'HALL-A', 'name' => 'Assembly hall A', 'kind' => 'assembly_area',
        ])->assertSessionHasErrors('floor_area_m2');

        $this->actingAs($this->admin)->get('/admin/shipbuilding/facilities')->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('shipbuilding/facilities/Index')->has('facilities', 1));
    }

    public function test_a_vessel_must_fit_the_dock(): void
    {
        $small = Facility::factory()->create(['code' => 'SLIP-2', 'kind' => 'slipway', 'max_length_m' => 60, 'max_beam_m' => 20]);
        $narrow = Facility::factory()->create(['code' => 'DOCK-N', 'kind' => 'dry_dock', 'max_length_m' => 120, 'max_beam_m' => 14]);
        $shallow = Facility::factory()->create(['code' => 'QUAY-S', 'kind' => 'quay', 'max_length_m' => 200, 'max_beam_m' => 40, 'max_draft_m' => 5]);
        $unmeasured = Facility::factory()->create(['code' => 'QUAY-U', 'kind' => 'quay', 'max_length_m' => null, 'max_beam_m' => null, 'max_draft_m' => null]);

        $this->book($small)->assertSessionHasErrors(['facility_id' => 'The vessel is 89.95 m long; SLIP-2 takes at most 60 m.']);
        $this->book($narrow)->assertSessionHasErrors('facility_id');
        $this->book($shallow)->assertSessionHasErrors('facility_id');
        // A limit that is not recorded is not checked.
        $this->book($unmeasured)->assertSessionHasNoErrors();
    }

    public function test_confirmed_bookings_of_a_vessel_facility_may_not_overlap(): void
    {
        $berth = Facility::factory()->create(['code' => 'BERTH-1']);
        $other = Project::factory()->create(['code' => 'NB-119', 'vessel_id' => $this->project->vessel_id]);

        $this->book($berth)->assertSessionHasNoErrors();
        $this->book($berth, ['starts_at' => '2026-04-30', 'ends_at' => '2026-05-20'], $other)
            ->assertSessionHasErrors(['starts_at' => 'BERTH-1 is already booked for NB-118 from 2026-04-01 to 2026-04-30.']);

        // Back to back is fine; tentative may overlap; released frees the slot.
        $this->book($berth, ['starts_at' => '2026-05-01', 'ends_at' => '2026-05-20'], $other)->assertSessionHasNoErrors();
        $this->book($berth, ['starts_at' => '2026-04-10', 'ends_at' => '2026-04-20', 'status' => 'tentative'], $other)->assertSessionHasNoErrors();

        FacilityReservation::where('project_id', $this->project->id)->update(['status' => 'released']);
        $this->book($berth, ['starts_at' => '2026-04-05', 'ends_at' => '2026-04-25'], $other)->assertSessionHasNoErrors();
    }

    public function test_editing_a_booking_does_not_clash_with_itself(): void
    {
        $berth = Facility::factory()->create();
        $this->book($berth);
        $booking = FacilityReservation::firstOrFail();

        $this->actingAs($this->admin)->put("/admin/shipbuilding/facility-reservations/{$booking->id}", [
            'facility_id' => $berth->id, 'project_id' => $this->project->id,
            'starts_at' => '2026-04-03', 'ends_at' => '2026-05-03', 'status' => 'confirmed', 'purpose' => 'Hull erection',
        ])->assertSessionHasNoErrors();

        $this->assertSame('2026-05-03', $booking->fresh()->ends_at->toDateString());
        $this->assertSame('23:59:59', $booking->fresh()->ends_at->format('H:i:s'));
    }

    public function test_an_assembly_area_is_shared_up_to_its_floor_area(): void
    {
        $hall = Facility::factory()->create(['code' => 'HALL-A', 'kind' => 'assembly_area', 'floor_area_m2' => 1000, 'max_length_m' => null, 'max_beam_m' => null, 'max_draft_m' => null]);
        $other = Project::factory()->create();

        $this->book($hall, ['area_m2' => null])->assertSessionHasErrors('area_m2');
        $this->book($hall, ['area_m2' => 600])->assertSessionHasNoErrors();
        $this->book($hall, ['area_m2' => 400, 'starts_at' => '2026-04-15', 'ends_at' => '2026-05-15'], $other)->assertSessionHasNoErrors();
        $this->book($hall, ['area_m2' => 50, 'starts_at' => '2026-04-20', 'ends_at' => '2026-04-22'], $other)
            ->assertSessionHasErrors('area_m2');
        // After the first booking ends there is room again.
        $this->book($hall, ['area_m2' => 500, 'starts_at' => '2026-05-01', 'ends_at' => '2026-05-10'], $other)->assertSessionHasNoErrors();
    }

    public function test_lifts_are_limited_by_capacity(): void
    {
        $crane = Facility::factory()->create(['code' => 'GC-300', 'kind' => 'crane', 'lift_capacity_t' => 300, 'max_length_m' => null, 'max_beam_m' => null, 'max_draft_m' => null]);
        $lift = Facility::factory()->create(['code' => 'SL-1', 'kind' => 'shiplift', 'lift_capacity_t' => 1500, 'max_length_m' => 120, 'max_beam_m' => 22]);

        $this->book($crane, ['load_t' => 320, 'status' => 'tentative'])
            ->assertSessionHasErrors(['load_t' => 'The load is 320 t; GC-300 lifts at most 300 t.']);
        $this->book($crane, ['load_t' => 280])->assertSessionHasNoErrors();

        // A shiplift with no load stated lifts the vessel's lightship (1,850 t).
        $this->book($lift)->assertSessionHasErrors('load_t');
    }

    public function test_the_planner_shows_bookings_and_warnings(): void
    {
        $berth = Facility::factory()->create(['code' => 'BERTH-1']);
        $other = Project::factory()->create(['code' => 'NB-119', 'vessel_id' => $this->project->vessel_id]);
        FacilityReservation::factory()->create(['facility_id' => $berth->id, 'project_id' => $this->project->id,
            'starts_at' => '2026-03-10 00:00:00', 'ends_at' => '2026-04-10 23:59:59', 'status' => 'confirmed']);
        FacilityReservation::factory()->create(['facility_id' => $berth->id, 'project_id' => $other->id,
            'starts_at' => '2026-04-01 00:00:00', 'ends_at' => '2026-04-20 23:59:59', 'status' => 'tentative']);
        FacilityReservation::factory()->create(['facility_id' => $berth->id, 'project_id' => $other->id,
            'starts_at' => '2027-01-01 00:00:00', 'ends_at' => '2027-01-20 23:59:59']);

        $this->actingAs($this->admin)->get('/admin/shipbuilding/facility-planner?from=2026-03-02&weeks=16')->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('shipbuilding/facility-planner/Index')
                ->where('from', '2026-03-02')
                ->has('facilities', 1)
                ->has('facilities.0.bookings', 2)   // the 2027 booking is outside the window
                ->where('facilities.0.bookings.0.project_code', 'NB-118')
                ->where('facilities.0.bookings.1.warnings.0', 'Overlaps NB-118.'));

        $this->actingAs($this->admin)->get('/admin/shipbuilding/facility-planner?weeks=500')->assertSessionHasErrors('weeks');
    }

    public function test_deleting_bookings_facilities_and_projects(): void
    {
        $berth = Facility::factory()->create();
        $past = FacilityReservation::factory()->create(['facility_id' => $berth->id, 'project_id' => $this->project->id,
            'starts_at' => '2025-01-01 00:00:00', 'ends_at' => '2025-02-01 23:59:59']);
        $ahead = FacilityReservation::factory()->create(['facility_id' => $berth->id, 'project_id' => $this->project->id]);

        $this->actingAs($this->admin)->delete("/admin/shipbuilding/facilities/{$berth->id}")->assertSessionHas('error');

        $this->actingAs($this->admin)->delete("/admin/shipbuilding/facility-reservations/{$ahead->id}")->assertSessionHas('success');
        $this->assertSoftDeleted('sb_facility_reservations', ['id' => $ahead->id]);

        $this->actingAs($this->admin)->delete("/admin/shipbuilding/facilities/{$berth->id}")->assertSessionHas('success');
        $this->assertSoftDeleted('sb_facilities', ['id' => $berth->id]);
        $this->assertSoftDeleted('sb_facility_reservations', ['id' => $past->id]);
    }

    public function test_access_and_module_gate(): void
    {
        $operator = User::factory()->create();
        $operator->assignRole('Operator');

        $this->actingAs($operator)->get('/admin/shipbuilding/facility-planner')->assertForbidden();
        $this->actingAs($operator)->post('/admin/shipbuilding/facilities', ['code' => 'X'])->assertForbidden();

        ModuleRegistry::toggle([], [ShipbuildingServiceProvider::TAB]);
        $this->actingAs($this->admin)->get('/admin/shipbuilding/facilities')->assertNotFound();

        auth()->logout();
        $this->get('/admin/shipbuilding/facility-planner')->assertRedirect(route('login'));
    }
}
