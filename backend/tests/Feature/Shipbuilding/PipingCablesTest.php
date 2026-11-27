<?php

namespace Tests\Feature\Shipbuilding;

use App\Models\Line;
use App\Models\ProductType;
use App\Models\User;
use App\Shipbuilding\Importers\CableImporter;
use App\Shipbuilding\Importers\SpoolImporter;
use App\Shipbuilding\Importers\WeldJointImporter;
use App\Shipbuilding\Models\Cable;
use App\Shipbuilding\Models\Equipment;
use App\Shipbuilding\Models\HullUnit;
use App\Shipbuilding\Models\PipeSpool;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\ShipSystem;
use App\Shipbuilding\Models\WeldJoint;
use App\Shipbuilding\Models\WorkPackage;
use App\Shipbuilding\Models\Zone;
use App\Shipbuilding\ShipbuildingServiceProvider;
use App\Support\ModuleRegistry;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Phase 4b: pipe spools, cables, the installation checklist and quantity-fed work packages. */
class PipingCablesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Project $project;

    private Zone $er;

    private Zone $fl2;

    private ShipSystem $fo;

    private HullUnit $b110;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-25 09:00:00');
        $this->seed(RolesAndPermissionsSeeder::class);
        ModuleRegistry::toggle([ShipbuildingServiceProvider::TAB]);
        $this->admin = User::factory()->create(['name' => 'Ada Admin']);
        $this->admin->assignRole('Admin');
        $this->project = Project::factory()->create(['code' => 'NB-118']);
        $this->b110 = HullUnit::factory()->create(['project_id' => $this->project->id, 'code' => 'B110']);
        $this->er = Zone::factory()->create(['project_id' => $this->project->id, 'code' => 'ER', 'name' => 'Engine room']);
        $this->fl2 = Zone::factory()->create(['project_id' => $this->project->id, 'code' => 'ER-FL2', 'parent_id' => $this->er->id, 'kind' => 'compartment']);
        $this->fo = ShipSystem::factory()->create(['project_id' => $this->project->id, 'code' => '721', 'name' => 'Fuel oil transfer']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function spool(array $attributes = []): PipeSpool
    {
        return PipeSpool::factory()->create(['project_id' => $this->project->id, 'system_id' => $this->fo->id, 'zone_id' => $this->er->id, ...$attributes]);
    }

    private function joint(PipeSpool $spool, string $status = 'accepted'): WeldJoint
    {
        $joint = WeldJoint::factory()->create(['hull_unit_id' => $this->b110->id, 'spool_id' => $spool->id]);
        $joint->forceFill(['status' => $status])->save();

        return $joint;
    }

    public function test_spool_list_validation_and_soft_delete(): void
    {
        $this->actingAs($this->admin)->post("/admin/shipbuilding/projects/{$this->project->id}/spools", [
            'spool_no' => '721-FO-001-S01', 'nominal_diameter' => 'DN80', 'system_id' => $this->fo->id, 'zone_id' => $this->fl2->id, 'test_pressure_bar' => 16,
        ])->assertSessionHasNoErrors()->assertSessionHas('success');
        $spool = PipeSpool::where('spool_no', '721-FO-001-S01')->firstOrFail();
        $this->assertSame('planned', $spool->status);

        $foreignZone = Zone::factory()->create();
        $this->post("/admin/shipbuilding/projects/{$this->project->id}/spools", ['spool_no' => '721-FO-001-S01', 'zone_id' => $foreignZone->id, 'test_pressure_bar' => -1])
            ->assertSessionHasErrors(['spool_no', 'nominal_diameter', 'zone_id', 'test_pressure_bar']);

        $joint = $this->joint($spool, 'planned');
        $this->getJson("/admin/shipbuilding/projects/{$this->project->id}/spools/rows")->assertOk()
            ->assertJsonPath('data.0.spool_no', '721-FO-001-S01')->assertJsonPath('data.0.zone_code', 'ER-FL2')
            ->assertJsonPath('data.0.joints_total', 1)->assertJsonPath('data.0.joints_accepted', 0)->assertJsonPath('data.0.next', 'fabricated');
        $this->get("/admin/shipbuilding/projects/{$this->project->id}/spools?system={$this->fo->id}")->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('shipbuilding/projects/Spools')->where('summary.total', 1)->where('systemFilter.code', '721'));

        $this->delete("/admin/shipbuilding/spools/{$spool->id}")->assertSessionHas('success');
        $this->assertSoftDeleted($spool);
        $this->assertSoftDeleted($joint);
    }

    public function test_spool_steps_need_accepted_welds_and_a_test_pressure(): void
    {
        $spool = $this->spool(['status' => 'welded']);
        $this->actingAs($this->admin);

        // No welds at all: not NDT accepted.
        $this->post("/admin/shipbuilding/spools/{$spool->id}/advance")->assertSessionHas('error');
        $this->joint($spool, 'accepted');
        $open = $this->joint($spool, 'ndt_pending');
        $this->post("/admin/shipbuilding/spools/{$spool->id}/advance")->assertSessionHas('error');
        $this->assertSame('welded', $spool->fresh()->status);

        $open->forceFill(['status' => 'accepted'])->save();
        $this->post("/admin/shipbuilding/spools/{$spool->id}/advance")->assertSessionHas('success');
        $this->assertSame('ndt_accepted', $spool->fresh()->status);

        // Pressure test: needs a test pressure.
        $this->post("/admin/shipbuilding/spools/{$spool->id}/advance")->assertSessionHas('error');
        $spool->update(['test_pressure_bar' => 16]);
        $this->post("/admin/shipbuilding/spools/{$spool->id}/advance")->assertSessionHas('success');
        $this->assertNotNull($spool->fresh()->pressure_tested_at);

        // A joint rejected later sends the (not yet installed) spool back to welded.
        $open->forceFill(['status' => 'repair'])->save();
        $this->assertSame('welded', $spool->fresh()->status);
        $this->assertNull($spool->fresh()->pressure_tested_at);
    }

    public function test_spool_station_checks_the_zone(): void
    {
        $spool = $this->spool(['spool_no' => '721-FO-002-S01', 'status' => 'coated']);
        $this->actingAs($this->admin);

        $this->getJson('/admin/shipbuilding/spool-station/spool?code=721-FO-002-S01')->assertOk()
            ->assertJsonPath('data.0.zone.code', 'ER')->assertJsonPath('data.0.project_code', 'NB-118');
        $this->getJson('/admin/shipbuilding/spool-station/spool?code=NOPE')->assertNotFound();

        // Not delivered yet.
        $this->postJson("/admin/shipbuilding/spool-station/{$spool->id}/install", ['zone' => 'ER'])->assertStatus(422);
        $spool->forceFill(['status' => 'delivered'])->save();

        // Wrong zone, unknown zone, then a compartment below the planned zone.
        $hold = Zone::factory()->create(['project_id' => $this->project->id, 'code' => 'HOLD1']);
        $this->postJson("/admin/shipbuilding/spool-station/{$spool->id}/install", ['zone' => 'HOLD1'])->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'Wrong zone'));
        $this->postJson("/admin/shipbuilding/spool-station/{$spool->id}/install", ['zone' => 'X9'])->assertStatus(422);
        $this->postJson("/admin/shipbuilding/spool-station/{$spool->id}/install", [])->assertJsonValidationErrors('zone');
        $this->postJson("/admin/shipbuilding/spool-station/{$spool->id}/install", ['zone' => 'ER-FL2'])->assertOk()->assertJsonPath('data.status', 'installed');

        $spool->refresh();
        $this->assertSame($this->fl2->id, $spool->zone_id);
        $this->assertSame($this->admin->id, $spool->installed_by_id);
        $this->assertNotNull($spool->installed_at);
        $this->postJson("/admin/shipbuilding/spool-station/{$spool->id}/install", ['zone' => 'ER-FL2'])->assertStatus(422);
        $this->assertNotNull($hold);

        // "Next status" from delivered installs in the planned zone; without one it asks for the station.
        $other = $this->spool(['status' => 'delivered', 'zone_id' => null]);
        $this->post("/admin/shipbuilding/spools/{$other->id}/advance")->assertSessionHas('error');
        $this->get('/admin/shipbuilding/spool-station')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('shipbuilding/spools/Station'));
    }

    public function test_cable_schedule_and_steps(): void
    {
        $pump = Equipment::factory()->create(['project_id' => $this->project->id, 'tag_no' => 'P-721-01']);
        $this->actingAs($this->admin)->post("/admin/shipbuilding/projects/{$this->project->id}/cables", [
            'cable_no' => 'C-721-001', 'cable_type' => 'MGCG 3x2.5', 'system_id' => $this->fo->id, 'from_location' => 'MSB-1', 'to_equipment_id' => $pump->id,
            'design_length_m' => 38, 'route' => 'ER > ER-FL2',
        ])->assertSessionHasNoErrors();
        $cable = Cable::where('cable_no', 'C-721-001')->firstOrFail();
        $this->assertSame(['ER', 'ER-FL2'], $cable->route);
        $this->assertSame('P-721-01', $cable->toLabel());

        $this->post("/admin/shipbuilding/projects/{$this->project->id}/cables", ['cable_no' => 'C-721-001', 'cable_type' => 'X', 'design_length_m' => 0, 'route' => 'ER, MARS'])
            ->assertSessionHasErrors(['cable_no', 'design_length_m', 'from_location', 'to_location', 'route']);

        $step = fn (array $data) => $this->post("/admin/shipbuilding/cables/{$cable->id}/step", $data);
        $step(['step' => 'terminate', 'end' => 'from'])->assertSessionHas('error');
        $step(['step' => 'pull'])->assertSessionHasErrors('pulled_length_m');
        $step(['step' => 'pull', 'pulled_length_m' => 41.5])->assertSessionHas('success');
        $this->assertSame('pulled', $cable->fresh()->status);

        $step(['step' => 'terminate', 'end' => 'from'])->assertSessionHas('success');
        $this->assertSame('terminated_from', $cable->fresh()->status);
        $step(['step' => 'terminate', 'end' => 'from'])->assertSessionHas('error');
        $step(['step' => 'test', 'insulation_resistance_mohm' => 500])->assertSessionHas('error');
        $step(['step' => 'pull', 'pulled_length_m' => 40])->assertSessionHas('error');
        $step(['step' => 'terminate', 'end' => 'to'])->assertSessionHas('success');
        $this->assertSame('terminated_to', $cable->fresh()->status);

        $step(['step' => 'connect'])->assertSessionHas('error');
        $step(['step' => 'test', 'insulation_resistance_mohm' => 0.4])->assertSessionHas('error');
        $this->assertNull($cable->fresh()->insulation_resistance_mohm);
        $step(['step' => 'test', 'insulation_resistance_mohm' => 500])->assertSessionHas('success');
        $step(['step' => 'connect'])->assertSessionHas('success');
        $this->assertSame('connected', $cable->fresh()->status);
        $this->assertNotNull($cable->fresh()->connected_at);

        $this->getJson("/admin/shipbuilding/projects/{$this->project->id}/cables/rows?filters[zone]=ER-FL2")->assertJsonPath('total', 1);
        $this->getJson("/admin/shipbuilding/projects/{$this->project->id}/cables/rows?filters[zone]=HOLD")->assertJsonPath('total', 0);

        $this->delete("/admin/shipbuilding/cables/{$cable->id}")->assertSessionHas('success');
        $this->assertSoftDeleted($cable);
    }

    public function test_pulling_list_of_a_zone_includes_its_compartments(): void
    {
        Cable::factory()->create(['project_id' => $this->project->id, 'cable_no' => 'C-2', 'route' => ['ER-FL2']]);
        Cable::factory()->create(['project_id' => $this->project->id, 'cable_no' => 'C-1', 'route' => ['ER'], 'status' => 'pulled', 'pulled_length_m' => 12]);
        Cable::factory()->create(['project_id' => $this->project->id, 'cable_no' => 'C-3', 'route' => ['HOLD1']]);

        $this->actingAs($this->admin)->get("/admin/shipbuilding/projects/{$this->project->id}/cables/pulling?zone={$this->er->id}")->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('shipbuilding/cables/Pulling')
                ->where('zone.code', 'ER')->has('rows', 2)->where('rows.0.cable_no', 'C-2')->where('rows.1.cable_no', 'C-1'));
        $this->get("/admin/shipbuilding/projects/{$this->project->id}/cables/pulling")->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('zone', null)->has('rows', 0));
    }

    public function test_quantity_fed_work_packages(): void
    {
        $this->actingAs($this->admin)->post("/admin/shipbuilding/projects/{$this->project->id}/work-packages", [
            'order_no' => 'NB118-ER-PIPE', 'line_id' => Line::factory()->create()->id, 'product_type_id' => ProductType::factory()->create()->id,
            'stage' => 'outfitting', 'discipline' => 'piping', 'planned_start_at' => '2026-11-02', 'planned_end_at' => '2026-12-18', 'budget_hours' => 800,
            'progress_method' => 'quantity', 'quantity_source' => 'spools_installed', 'zone_id' => $this->er->id,
        ])->assertSessionHasNoErrors();
        $package = WorkPackage::where('quantity_source', 'spools_installed')->firstOrFail();
        $this->assertSame('pcs', $package->quantity_unit);
        $this->assertSame(0.0, (float) $package->planned_quantity);

        $this->post("/admin/shipbuilding/projects/{$this->project->id}/work-packages", [
            'order_no' => 'X', 'line_id' => Line::factory()->create()->id, 'product_type_id' => ProductType::factory()->create()->id,
            'stage' => 'outfitting', 'discipline' => 'piping', 'planned_start_at' => '2026-11-02', 'planned_end_at' => '2026-12-18', 'budget_hours' => 1,
            'progress_method' => 'quantity', 'quantity_source' => 'rivets', 'zone_id' => Zone::factory()->create()->id,
        ])->assertSessionHasErrors(['quantity_source', 'zone_id']);

        // Four spools in the engine room (one in a compartment below), one elsewhere.
        $spools = collect([$this->spool(), $this->spool(), $this->spool(['zone_id' => $this->fl2->id]), $this->spool(['status' => 'delivered'])]);
        $this->spool(['zone_id' => Zone::factory()->create(['project_id' => $this->project->id])->id, 'status' => 'installed']);
        $this->assertSame(4.0, (float) $package->fresh()->planned_quantity);
        $this->assertSame(0.0, (float) $package->fresh()->progress_pct);

        app(\App\Shipbuilding\Services\SpoolService::class)->install($spools[3], $this->fl2, $this->admin);
        $this->assertSame(1.0, (float) $package->fresh()->done_quantity);
        $this->assertSame(25.0, (float) $package->fresh()->progress_pct);

        // Cable metres pulled through a zone; terminated ends per system.
        $metres = WorkPackage::factory()->create(['project_id' => $this->project->id, 'progress_method' => 'quantity', 'quantity_source' => 'cable_metres_pulled', 'zone_id' => $this->fl2->id, 'planned_quantity' => 100]);
        $ends = WorkPackage::factory()->create(['project_id' => $this->project->id, 'progress_method' => 'quantity', 'quantity_source' => 'cable_ends_terminated', 'quantity_auto_planned' => true, 'system_id' => $this->fo->id]);
        $a = Cable::factory()->create(['project_id' => $this->project->id, 'system_id' => $this->fo->id, 'route' => ['ER', 'ER-FL2'], 'design_length_m' => 40]);
        Cable::factory()->create(['project_id' => $this->project->id, 'route' => ['ER'], 'design_length_m' => 30]);
        $cables = app(\App\Shipbuilding\Services\CableService::class);
        $cables->pull($a, 42);
        $this->assertSame(42.0, (float) $metres->fresh()->done_quantity);
        $this->assertSame(42.0, (float) $metres->fresh()->progress_pct);
        $cables->terminate($a->fresh(), 'from');
        $this->assertSame(1.0, (float) $ends->fresh()->done_quantity);
        $this->assertSame(2.0, (float) $ends->fresh()->planned_quantity);
        $this->assertSame(50.0, (float) $ends->fresh()->progress_pct);

        // Equipment installed.
        $install = WorkPackage::factory()->create(['project_id' => $this->project->id, 'progress_method' => 'quantity', 'quantity_source' => 'equipment_installed', 'quantity_auto_planned' => true, 'system_id' => $this->fo->id]);
        Equipment::factory()->create(['project_id' => $this->project->id, 'system_id' => $this->fo->id, 'status' => 'installed']);
        Equipment::factory()->create(['project_id' => $this->project->id, 'system_id' => $this->fo->id, 'status' => 'in_store']);
        $this->assertSame(50.0, (float) $install->fresh()->progress_pct);

        // A source is only kept for quantity-measured packages.
        $this->put("/admin/shipbuilding/work-packages/{$package->id}", [
            'order_no' => 'NB118-ER-PIPE', 'line_id' => $package->workOrder->line_id, 'stage' => 'outfitting', 'discipline' => 'piping',
            'planned_start_at' => '2026-11-02', 'planned_end_at' => '2026-12-18', 'budget_hours' => 800, 'progress_method' => 'manual', 'progress_pct' => 30,
            'quantity_source' => 'spools_installed',
        ])->assertSessionHasNoErrors();
        $this->assertNull($package->fresh()->quantity_source);
    }

    public function test_equipment_installation_checklist_guards_the_status(): void
    {
        $pump = Equipment::factory()->create(['project_id' => $this->project->id, 'tag_no' => 'P-721-01', 'status' => 'issued']);
        $this->actingAs($this->admin);

        $this->post("/admin/shipbuilding/equipment/{$pump->id}/advance")->assertSessionHas('error');
        $this->post("/admin/shipbuilding/equipment/{$pump->id}/checklist", ['item' => 'foundation', 'value' => 'Chocks poured'])->assertSessionHas('success');
        $this->post("/admin/shipbuilding/equipment/{$pump->id}/advance")->assertSessionHas('success');
        $this->assertSame('installed', $pump->fresh()->status);

        $this->post("/admin/shipbuilding/equipment/{$pump->id}/advance")->assertSessionHas('error');
        $this->post("/admin/shipbuilding/equipment/{$pump->id}/checklist", ['item' => 'alignment'])->assertSessionHasErrors('value');
        $this->post("/admin/shipbuilding/equipment/{$pump->id}/checklist", ['item' => 'bolts'])->assertSessionHasErrors('item');
        $this->post("/admin/shipbuilding/equipment/{$pump->id}/checklist", ['item' => 'alignment', 'value' => 'offset 0.03 mm'])->assertSessionHas('success');
        $this->post("/admin/shipbuilding/equipment/{$pump->id}/advance")->assertSessionHas('success');
        $this->assertSame('aligned', $pump->fresh()->status);
        $this->assertSame('Ada Admin', $pump->fresh()->install_checklist['alignment']['by']);

        $this->post("/admin/shipbuilding/equipment/{$pump->id}/advance")->assertSessionHas('error');
        $this->post("/admin/shipbuilding/equipment/{$pump->id}/checklist", ['item' => 'connection'])->assertSessionHas('success');
        $this->post("/admin/shipbuilding/equipment/{$pump->id}/checklist", ['item' => 'connection', 'clear' => true])->assertSessionHas('success');
        $this->post("/admin/shipbuilding/equipment/{$pump->id}/advance")->assertSessionHas('error');
        $this->assertSame('aligned', $pump->fresh()->status);
    }

    public function test_outfitting_page_system_page_and_pre_outfitting_ratio(): void
    {
        $this->b110->update(['status' => 'erected']);
        $erectedAt = $this->b110->fresh()->erected_at;
        $before = $this->spool(['hull_unit_id' => $this->b110->id, 'status' => 'installed']);
        $before->forceFill(['installed_at' => $erectedAt->copy()->subDays(10)])->save();
        $after = $this->spool(['hull_unit_id' => $this->b110->id, 'status' => 'installed']);
        $after->forceFill(['installed_at' => $erectedAt->copy()->addDay()])->save();
        $this->spool();
        Cable::factory()->create(['project_id' => $this->project->id, 'system_id' => $this->fo->id, 'route' => ['ER-FL2'], 'status' => 'pulled', 'pulled_length_m' => 25, 'pulled_at' => now()]);

        $this->actingAs($this->admin)->get("/admin/shipbuilding/projects/{$this->project->id}/outfitting")->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('shipbuilding/projects/Outfitting')
                ->where('kpis.spools_installed', 2)->where('kpis.spools_total', 3)
                ->where('kpis.pre_outfitted', 1)->where('kpis.installed_in_units', 2)->where('kpis.pre_outfitting_pct', 50)
                ->where('kpis.cable_pulled_m', 25)
                ->has('weeks', 12)->where('weeks.11.metres', 25)
                ->where('byZone.0.code', 'ER')->where('byZone.0.spools_total', 3)->where('byZone.0.cable_pulled_m', 25)
                ->where('bySystem.0.code', '721')->where('bySystem.0.spools_installed', 2));

        $this->get("/admin/shipbuilding/systems/{$this->fo->id}")->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('shipbuilding/systems/Show')->has('spools', 3)->has('cables', 1));
    }

    public function test_importing_spools_cables_and_spool_welds(): void
    {
        Equipment::factory()->create(['project_id' => $this->project->id, 'tag_no' => 'P-721-01']);
        $spools = (new SpoolImporter)->import([
            ['project' => 'NB-118', 'spool_no' => '721-FO-001-S01', 'system' => '721', 'zone' => 'ER-FL2', 'unit' => 'B110', 'nominal_diameter' => 'DN80', 'test_pressure_bar' => '16'],
            ['project' => 'NB-118', 'spool_no' => '721-FO-001-S02', 'zone' => 'MARS', 'nominal_diameter' => 'DN80'],
        ], []);
        $this->assertSame(1, $spools['imported']);
        $this->assertSame('zone', $spools['errors'][0]['field']);
        $this->assertSame('B110', PipeSpool::where('spool_no', '721-FO-001-S01')->first()->hullUnit->code);

        $cables = (new CableImporter)->import([
            ['project' => 'NB-118', 'cable_no' => 'C-721-001', 'cable_type' => 'MGCG 3x2.5', 'system' => '721', 'from' => 'MSB-1', 'to' => 'P-721-01', 'design_length_m' => '38', 'route' => 'ER > ER-FL2'],
            ['project' => 'NB-118', 'cable_no' => 'C-721-002', 'cable_type' => 'MGCG 3x2.5', 'from' => 'MSB-1', 'to' => 'JB-2', 'design_length_m' => '12', 'route' => 'ER, HOLD9'],
        ], []);
        $this->assertSame(1, $cables['imported']);
        $this->assertSame('route', $cables['errors'][0]['field']);
        $cable = Cable::where('cable_no', 'C-721-001')->first();
        $this->assertNull($cable->from_equipment_id);
        $this->assertSame('MSB-1', $cable->from_location);
        $this->assertSame('P-721-01', $cable->toEquipment->tag_no);
        $this->assertSame(['ER', 'ER-FL2'], $cable->route);

        $welds = (new WeldJointImporter)->import([
            ['project' => 'NB-118', 'joint_no' => 'P-001', 'unit' => 'B110', 'joint_type' => 'BW', 'spool' => '721-FO-001-S01'],
            ['project' => 'NB-118', 'joint_no' => 'P-002', 'unit' => 'B110', 'joint_type' => 'BW', 'spool' => 'NOPE'],
        ], []);
        $this->assertSame(1, $welds['imported']);
        $this->assertSame('721-FO-001-S01', WeldJoint::where('joint_no', 'P-001')->first()->spool->spool_no);
    }

    public function test_access_and_module_gate(): void
    {
        $operator = User::factory()->create();
        $operator->assignRole('Operator');
        $spool = $this->spool();

        $this->get("/admin/shipbuilding/projects/{$this->project->id}/spools")->assertRedirect();
        $this->post("/admin/shipbuilding/spools/{$spool->id}/advance")->assertRedirect();
        $this->actingAs($operator)->get("/admin/shipbuilding/projects/{$this->project->id}/cables")->assertForbidden();
        $this->actingAs($operator)->postJson("/admin/shipbuilding/spool-station/{$spool->id}/install", ['zone' => 'ER'])->assertForbidden();

        ModuleRegistry::toggle([], [ShipbuildingServiceProvider::TAB]);
        $this->actingAs($this->admin)->get("/admin/shipbuilding/projects/{$this->project->id}/outfitting")->assertNotFound();
    }
}
