<?php

namespace Tests\Feature\Shipbuilding;

use App\Models\Customer;
use App\Models\User;
use App\Shipbuilding\Models\Milestone;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\Vessel;
use App\Shipbuilding\Models\VesselType;
use App\Shipbuilding\ShipbuildingServiceProvider;
use App\Support\ModuleRegistry;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Phase 1a: vessel types, vessels, projects and milestones. */
class ProjectsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-26 09:00:00');
        $this->seed(RolesAndPermissionsSeeder::class);
        ModuleRegistry::toggle([ShipbuildingServiceProvider::TAB]);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('Admin');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ── Vessel types and vessels ─────────────────────────────────────────────

    public function test_vessel_type_crud_and_in_use_guard(): void
    {
        $this->actingAs($this->admin)->post('/admin/shipbuilding/vessel-types', ['code' => 'TUG', 'name' => 'Harbour tug', 'is_active' => true])
            ->assertSessionHasNoErrors();
        $type = VesselType::where('code', 'TUG')->firstOrFail();

        $this->actingAs($this->admin)->post('/admin/shipbuilding/vessel-types', ['code' => 'TUG', 'name' => 'Again'])
            ->assertSessionHasErrors('code');

        Vessel::factory()->create(['vessel_type_id' => $type->id]);
        $this->actingAs($this->admin)->delete("/admin/shipbuilding/vessel-types/{$type->id}")->assertSessionHas('error');
        $this->assertNotSoftDeleted('sb_vessel_types', ['id' => $type->id]);

        $this->actingAs($this->admin)->get('/admin/shipbuilding/vessel-types')->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('shipbuilding/vessel-types/Index')->has('vesselTypes', 1));
    }

    public function test_imo_numbers_are_checked(): void
    {
        $this->assertTrue(Vessel::isValidImo('9074729'));  // 9*7+0*6+7*5+4*4+7*3+2*2 = 139 → 9
        $this->assertFalse(Vessel::isValidImo('9074728'));
        $this->assertFalse(Vessel::isValidImo('907472'));
        $this->assertFalse(Vessel::isValidImo('90747X9'));
    }

    public function test_registering_a_vessel(): void
    {
        $type = VesselType::factory()->create();

        $this->actingAs($this->admin)->post('/admin/shipbuilding/vessels', [
            'name' => 'Nordic Trader', 'hull_no' => 'NB-118', 'imo_no' => 'IMO 9074729', 'vessel_type_id' => $type->id,
            'flag' => 'pl', 'loa_m' => 89.95, 'beam_m' => 15.4, 'built_by_us' => true, 'stay' => 1,
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $vessel = Vessel::firstOrFail();
        $this->assertSame('9074729', $vessel->imo_no);
        $this->assertSame('PL', $vessel->flag);
        $this->assertSame('NB-118 Nordic Trader', $vessel->displayName());
    }

    public function test_vessel_validation(): void
    {
        $type = VesselType::factory()->create();
        Vessel::factory()->create(['hull_no' => 'NB-118', 'imo_no' => '9074729', 'vessel_type_id' => $type->id]);

        $this->actingAs($this->admin)->post('/admin/shipbuilding/vessels', [
            'vessel_type_id' => $type->id,
        ])->assertSessionHasErrors('name');

        $this->actingAs($this->admin)->post('/admin/shipbuilding/vessels', [
            'hull_no' => 'NB-118', 'imo_no' => '9074728', 'vessel_type_id' => 999999, 'flag' => 'POL', 'loa_m' => -1,
        ])->assertSessionHasErrors(['hull_no', 'imo_no', 'vessel_type_id', 'flag', 'loa_m']);

        $this->actingAs($this->admin)->post('/admin/shipbuilding/vessels', [
            'name' => 'Duplicate IMO', 'imo_no' => '9074729', 'vessel_type_id' => $type->id,
        ])->assertSessionHasErrors('imo_no');
    }

    public function test_vessel_rows_and_delete_guard(): void
    {
        $vessel = Vessel::factory()->create(['hull_no' => 'NB-200', 'name' => 'Baltic Star']);
        Vessel::factory()->create(['hull_no' => 'NB-201', 'name' => 'Other']);
        Project::factory()->create(['vessel_id' => $vessel->id]);

        $this->actingAs($this->admin)->getJson('/admin/shipbuilding/vessels/rows?search=baltic')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.hull_no', 'NB-200')
            ->assertJsonPath('data.0.projects_count', 1);

        $this->actingAs($this->admin)->delete("/admin/shipbuilding/vessels/{$vessel->id}")->assertSessionHas('error');
        $this->assertNotSoftDeleted('sb_vessels', ['id' => $vessel->id]);
    }

    // ── Projects ─────────────────────────────────────────────────────────────

    public function test_creating_and_updating_a_project(): void
    {
        $vessel = Vessel::factory()->create();
        $customer = Customer::factory()->create();

        $this->actingAs($this->admin)->post('/admin/shipbuilding/projects', [
            'code' => 'NB-118', 'name' => 'Coastal cargo ship 4,500 dwt', 'type' => 'newbuild', 'status' => 'active',
            'vessel_id' => $vessel->id, 'customer_id' => $customer->id, 'series_code' => 'CC-4500',
            'planned_start_date' => '2026-01-05', 'planned_end_date' => '2027-03-31',
            'budget_hours' => 185000, 'contract_value' => 24500000, 'currency' => 'eur',
        ])->assertSessionHasNoErrors();

        $project = Project::where('code', 'NB-118')->firstOrFail();
        $this->assertSame('EUR', $project->currency);

        $this->actingAs($this->admin)->get("/admin/shipbuilding/projects/{$project->id}")->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('shipbuilding/projects/Show')
                ->where('project.code', 'NB-118')
                ->where('project.customer_name', $customer->name)
                ->has('milestones', 0));

        $this->actingAs($this->admin)->put("/admin/shipbuilding/projects/{$project->id}", [
            'code' => 'NB-118', 'name' => 'Renamed', 'type' => 'newbuild', 'status' => 'on_hold',
            'vessel_id' => $vessel->id, 'planned_start_date' => '2026-01-05', 'planned_end_date' => '2027-03-31',
        ])->assertSessionHasNoErrors();
        $this->assertSame('on_hold', $project->fresh()->status);
    }

    public function test_project_validation(): void
    {
        Project::factory()->create(['code' => 'NB-118']);

        $this->actingAs($this->admin)->post('/admin/shipbuilding/projects', [
            'code' => 'NB-118', 'name' => '', 'type' => 'yacht-party', 'status' => 'dreaming', 'vessel_id' => 999999,
            'planned_start_date' => '2027-01-01', 'planned_end_date' => '2026-01-01',
            'contract_value' => 100, 'currency' => 'XXX',
        ])->assertSessionHasErrors(['code', 'name', 'type', 'status', 'vessel_id', 'planned_end_date', 'currency']);
    }

    public function test_project_rows_filter_by_vessel_and_status(): void
    {
        $vessel = Vessel::factory()->create();
        Project::factory()->create(['vessel_id' => $vessel->id, 'code' => 'NB-1', 'status' => 'active']);
        Project::factory()->create(['vessel_id' => $vessel->id, 'code' => 'RP-7', 'type' => 'repair', 'status' => 'completed']);
        Project::factory()->create(['code' => 'NB-9', 'status' => 'active']);

        $this->actingAs($this->admin)->getJson("/admin/shipbuilding/projects/rows?filters[vessel_id][eq]={$vessel->id}")
            ->assertJsonPath('total', 2);
        $this->actingAs($this->admin)->getJson('/admin/shipbuilding/projects/rows?filters[status][eq]=active&sort=code')
            ->assertJsonPath('total', 2)
            ->assertJsonPath('data.0.code', 'NB-1');
    }

    public function test_deleting_a_project_takes_its_milestones_into_the_trash(): void
    {
        $project = Project::factory()->create();
        $milestone = Milestone::factory()->create(['project_id' => $project->id]);

        $this->actingAs($this->admin)->delete("/admin/shipbuilding/projects/{$project->id}")
            ->assertRedirect('/admin/shipbuilding/projects');

        $this->assertSoftDeleted('sb_projects', ['id' => $project->id]);
        $this->assertSoftDeleted('sb_milestones', ['id' => $milestone->id]);
    }

    // ── Milestones ───────────────────────────────────────────────────────────

    public function test_standard_milestones_are_added_once(): void
    {
        $project = Project::factory()->create();
        Milestone::factory()->create(['project_id' => $project->id, 'type' => 'keel_laying', 'name' => 'Keel laying']);

        $this->actingAs($this->admin)->post("/admin/shipbuilding/projects/{$project->id}/milestones/standard")->assertSessionHas('success');
        $this->assertSame(6, $project->milestones()->count());
        $this->assertTrue($project->milestones()->where('type', 'delivery')->value('is_contractual'));

        $this->actingAs($this->admin)->post("/admin/shipbuilding/projects/{$project->id}/milestones/standard");
        $this->assertSame(6, $project->milestones()->count());
    }

    public function test_milestone_crud_slip_and_default_name(): void
    {
        $project = Project::factory()->create();

        $this->actingAs($this->admin)->post("/admin/shipbuilding/projects/{$project->id}/milestones", [
            'type' => 'launching', 'planned_date' => '2026-10-01', 'forecast_date' => '2026-10-15', 'payment_pct' => 20,
        ])->assertSessionHasNoErrors();

        $milestone = $project->milestones()->firstOrFail();
        $this->assertSame('Launching', $milestone->name);
        $this->assertSame(14, $milestone->slipDays());

        $this->actingAs($this->admin)->put("/admin/shipbuilding/projects/{$project->id}/milestones/{$milestone->id}", [
            'type' => 'launching', 'planned_date' => '2026-10-01', 'actual_date' => '2026-09-28', 'payment_pct' => 20,
        ])->assertSessionHasNoErrors();
        $this->assertSame(-3, $milestone->fresh()->slipDays());

        $this->actingAs($this->admin)->delete("/admin/shipbuilding/projects/{$project->id}/milestones/{$milestone->id}");
        $this->assertSoftDeleted('sb_milestones', ['id' => $milestone->id]);
    }

    public function test_payment_shares_cannot_exceed_one_hundred_percent(): void
    {
        $project = Project::factory()->create();
        $existing = Milestone::factory()->create(['project_id' => $project->id, 'payment_pct' => 70]);

        $this->actingAs($this->admin)->post("/admin/shipbuilding/projects/{$project->id}/milestones", [
            'type' => 'delivery', 'payment_pct' => 35,
        ])->assertSessionHasErrors('payment_pct');

        $this->actingAs($this->admin)->post("/admin/shipbuilding/projects/{$project->id}/milestones", [
            'type' => 'delivery', 'payment_pct' => 30,
        ])->assertSessionHasNoErrors();

        // Editing a milestone does not count its own old share twice.
        $this->actingAs($this->admin)->put("/admin/shipbuilding/projects/{$project->id}/milestones/{$existing->id}", [
            'type' => 'custom', 'name' => 'Steel', 'payment_pct' => 70,
        ])->assertSessionHasNoErrors();
    }

    public function test_milestone_validation_and_cross_project_guard(): void
    {
        $project = Project::factory()->create();
        $other = Milestone::factory()->create();

        $this->actingAs($this->admin)->post("/admin/shipbuilding/projects/{$project->id}/milestones", [
            'type' => 'custom', 'actual_date' => '2027-01-01', 'payment_pct' => 120,
        ])->assertSessionHasErrors(['name', 'actual_date', 'payment_pct']);

        $this->actingAs($this->admin)
            ->put("/admin/shipbuilding/projects/{$project->id}/milestones/{$other->id}", ['type' => 'delivery'])
            ->assertNotFound();
    }

    public function test_access_and_module_gate(): void
    {
        $operator = User::factory()->create();
        $operator->assignRole('Operator');
        $project = Project::factory()->create();

        $this->actingAs($operator)->get('/admin/shipbuilding/projects')->assertForbidden();
        $this->actingAs($operator)->post("/admin/shipbuilding/projects/{$project->id}/milestones", ['type' => 'delivery'])->assertForbidden();

        ModuleRegistry::toggle([], [ShipbuildingServiceProvider::TAB]);
        $this->actingAs($this->admin)->get("/admin/shipbuilding/projects/{$project->id}")->assertNotFound();

        auth()->logout();
        $this->get('/admin/shipbuilding/vessels')->assertRedirect(route('login'));
    }
}
