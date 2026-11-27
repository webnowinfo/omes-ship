<?php

namespace Tests\Feature\Shipbuilding;

use App\Models\User;
use App\Shipbuilding\Importers\EquipmentImporter;
use App\Shipbuilding\Importers\ShipSystemImporter;
use App\Shipbuilding\Importers\ZoneImporter;
use App\Shipbuilding\Models\Equipment;
use App\Shipbuilding\Models\HullUnit;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\ShipSystem;
use App\Shipbuilding\Models\Zone;
use App\Shipbuilding\ShipbuildingServiceProvider;
use App\Support\ModuleRegistry;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Phase 4a: zones, systems, equipment with preservation. */
class OutfittingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        ModuleRegistry::toggle([ShipbuildingServiceProvider::TAB]);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('Admin');
        $this->project = Project::factory()->create(['code' => 'NB-118']);
    }

    public function test_zone_tree_with_hull_units_and_cycle_guard(): void
    {
        $b110 = HullUnit::factory()->create(['project_id' => $this->project->id, 'code' => 'B110']);
        $this->actingAs($this->admin)->post("/admin/shipbuilding/projects/{$this->project->id}/zones", ['code' => 'ER', 'name' => 'Engine room', 'kind' => 'zone', 'hull_unit_ids' => [$b110->id]])->assertSessionHasNoErrors();
        $er = Zone::where('code', 'ER')->firstOrFail();
        $this->post("/admin/shipbuilding/projects/{$this->project->id}/zones", ['code' => 'ER-FL2', 'kind' => 'compartment', 'parent_id' => $er->id])->assertSessionHasNoErrors();
        $fl2 = Zone::where('code', 'ER-FL2')->firstOrFail();

        $this->post("/admin/shipbuilding/projects/{$this->project->id}/zones", ['code' => 'ER', 'kind' => 'bunker'])->assertSessionHasErrors(['code', 'kind']);
        $this->put("/admin/shipbuilding/zones/{$er->id}", ['code' => 'ER', 'kind' => 'zone', 'parent_id' => $fl2->id])->assertSessionHasErrors('parent_id');
        $foreign = HullUnit::factory()->create();
        $this->put("/admin/shipbuilding/zones/{$er->id}", ['code' => 'ER', 'kind' => 'zone', 'hull_unit_ids' => [$foreign->id]])->assertSessionHasErrors('hull_unit_ids.0');

        $this->get("/admin/shipbuilding/projects/{$this->project->id}/zones")->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('shipbuilding/projects/Zones')
                ->where('rows.0.code', 'ER')->where('rows.0.hull_units', ['B110'])->where('rows.1.code', 'ER-FL2')->where('rows.1.depth', 1));

        $this->delete("/admin/shipbuilding/zones/{$er->id}")->assertSessionHas('success');
        $this->assertSoftDeleted($er);
        $this->assertSoftDeleted($fl2);
    }

    public function test_systems_and_the_system_page(): void
    {
        $this->actingAs($this->admin)->post("/admin/shipbuilding/projects/{$this->project->id}/systems", ['code' => '72', 'name' => 'Fuel oil systems', 'discipline' => 'piping'])->assertSessionHasNoErrors();
        $parent = ShipSystem::where('code', '72')->firstOrFail();
        $this->post("/admin/shipbuilding/projects/{$this->project->id}/systems", ['code' => '721', 'name' => 'FO transfer', 'discipline' => 'piping', 'parent_id' => $parent->id, 'commissioning_order' => 21])->assertSessionHasNoErrors();
        $child = ShipSystem::where('code', '721')->firstOrFail();
        $this->put("/admin/shipbuilding/systems/{$parent->id}", ['code' => '72', 'name' => 'x', 'discipline' => 'piping', 'parent_id' => $child->id])->assertSessionHasErrors('parent_id');
        $this->post("/admin/shipbuilding/projects/{$this->project->id}/systems", ['code' => '721', 'name' => 'dup', 'discipline' => 'nope'])->assertSessionHasErrors(['code', 'discipline']);

        Equipment::factory()->create(['project_id' => $this->project->id, 'tag_no' => 'P-721-01', 'system_id' => $child->id, 'status' => 'installed']);
        Equipment::factory()->create(['project_id' => $this->project->id, 'tag_no' => 'P-721-02', 'system_id' => $child->id]);

        $this->get("/admin/shipbuilding/projects/{$this->project->id}/systems")
            ->assertInertia(fn (AssertableInertia $page) => $page->where('rows.1.code', '721')->where('rows.1.equipment', 2)->where('rows.1.equipment_installed', 1));
        // The parent's page includes its subsystems' equipment.
        $this->get("/admin/shipbuilding/systems/{$parent->id}")->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('shipbuilding/systems/Show')->has('equipment', 2)->where('subsystems.0.code', '721'));
    }

    public function test_equipment_list_status_and_preservation(): void
    {
        $this->travelTo('2026-11-25 10:00');
        $this->actingAs($this->admin)->post("/admin/shipbuilding/projects/{$this->project->id}/equipment", [
            'tag_no' => 'P-801-01', 'name' => 'Ballast pump', 'status' => 'issued', 'owner_supplied' => false, 'preservation_interval_days' => 30, 'preservation_task' => 'Turn the shaft',
        ])->assertSessionHasNoErrors();
        $pump = Equipment::where('tag_no', 'P-801-01')->firstOrFail();
        $this->post("/admin/shipbuilding/projects/{$this->project->id}/equipment", ['tag_no' => 'P-801-01', 'name' => 'x', 'status' => 'lost'])->assertSessionHasErrors(['tag_no', 'status']);

        // Never preserved since it arrived: due today, not yet overdue; 31 days later it is.
        $this->assertSame('2026-11-25', $pump->preservationDueOn()->toDateString());
        $this->assertFalse($pump->preservationOverdue());
        $pump->update(['last_preserved_at' => '2026-10-20']);
        $this->assertTrue($pump->fresh()->preservationOverdue());

        $this->getJson("/admin/shipbuilding/projects/{$this->project->id}/equipment/rows?filters[status]=issued")->assertOk()
            ->assertJsonPath('data.0.tag_no', 'P-801-01')->assertJsonPath('data.0.preservation_overdue', true);
        $this->get("/admin/shipbuilding/projects/{$this->project->id}/equipment")
            ->assertInertia(fn (AssertableInertia $page) => $page->component('shipbuilding/projects/Equipment')->where('summary.preservation_overdue', 1));

        $this->post("/admin/shipbuilding/equipment/{$pump->id}/preserve", ['preserved_on' => '2026-11-30'])->assertSessionHasErrors('preserved_on');
        $this->post("/admin/shipbuilding/equipment/{$pump->id}/preserve", ['note' => 'Shaft turned, seals dry'])->assertSessionHas('success');
        $this->assertSame('2026-12-25', $pump->fresh()->preservationDueOn()->toDateString());
        $this->getJson("/admin/shipbuilding/equipment/{$pump->id}/details")->assertJsonPath('preservations.0.note', 'Shaft turned, seals dry');

        // Status steps forward (installed needs the foundation on the checklist, Phase 4b);
        // installed_at follows; commissioned needs no preservation.
        $this->post("/admin/shipbuilding/equipment/{$pump->id}/checklist", ['item' => 'foundation'])->assertSessionHas('success');
        $this->post("/admin/shipbuilding/equipment/{$pump->id}/advance")->assertSessionHas('success');
        $this->assertSame('installed', $pump->fresh()->status);
        $this->assertNotNull($pump->fresh()->installed_at);
        $pump->update(['status' => 'commissioned']);
        $this->assertNull($pump->fresh()->preservationDueOn());
        $this->post("/admin/shipbuilding/equipment/{$pump->id}/advance")->assertSessionHas('error');

        $plain = Equipment::factory()->create(['project_id' => $this->project->id, 'status' => 'received']);
        $this->post("/admin/shipbuilding/equipment/{$plain->id}/preserve")->assertSessionHas('error');

        $this->delete("/admin/shipbuilding/equipment/{$pump->id}")->assertSessionHas('success');
        $this->assertSoftDeleted($pump);
    }

    public function test_vendor_documents(): void
    {
        Storage::fake();
        $pump = Equipment::factory()->create(['project_id' => $this->project->id]);
        $this->actingAs($this->admin)->postJson("/admin/shipbuilding/equipment/{$pump->id}/documents", ['file' => UploadedFile::fake()->create('test-certificate.pdf', 30, 'application/pdf')])->assertOk();
        $doc = $this->getJson("/admin/shipbuilding/equipment/{$pump->id}/details")->assertJsonPath('documents.0.name', 'test-certificate.pdf')->json('documents.0.id');
        $this->get("/admin/shipbuilding/equipment/{$pump->id}/documents/{$doc}")->assertOk();
        $other = Equipment::factory()->create(['project_id' => $this->project->id]);
        $this->get("/admin/shipbuilding/equipment/{$other->id}/documents/{$doc}")->assertNotFound();
    }

    public function test_importing_zones_systems_and_equipment(): void
    {
        HullUnit::factory()->create(['project_id' => $this->project->id, 'code' => 'B110']);
        $zones = (new ZoneImporter)->import([
            ['project' => 'NB-118', 'code' => 'ER', 'name' => 'Engine room', 'kind' => 'zone', 'units' => 'B110'],
            ['project' => 'NB-118', 'code' => 'ER-FL2', 'kind' => 'compartment', 'parent' => 'ER'],
            ['project' => 'NB-118', 'code' => 'X', 'parent' => 'NOPE'],
            ['project' => 'NB-118', 'code' => 'Y', 'units' => 'B999'],
        ], []);
        $this->assertSame(2, $zones['imported']);
        $this->assertSame(['parent', 'units'], array_column($zones['errors'], 'field'));
        $this->assertSame(['B110'], Zone::where('code', 'ER')->first()->hullUnits->pluck('code')->all());

        $systems = (new ShipSystemImporter)->import([
            ['project' => 'NB-118', 'code' => '72', 'name' => 'Fuel oil systems', 'discipline' => 'piping'],
            ['project' => 'NB-118', 'code' => '721', 'name' => 'FO transfer', 'discipline' => 'piping', 'parent' => '72'],
        ], []);
        $this->assertSame(2, $systems['imported']);

        $equipment = (new EquipmentImporter)->import([
            ['project' => 'NB-118', 'tag_no' => 'P-721-01', 'name' => 'FO pump', 'system' => '721', 'zone' => 'ER-FL2', 'unit' => 'B110', 'preservation_interval_days' => '30'],
            ['project' => 'NB-118', 'tag_no' => 'P-721-02', 'name' => 'FO pump 2', 'system' => '999'],
        ], []);
        $this->assertSame(1, $equipment['imported']);
        $this->assertSame('system', $equipment['errors'][0]['field']);
        $this->assertSame('721', Equipment::where('tag_no', 'P-721-01')->first()->system->code);
    }

    public function test_access_and_module_gate(): void
    {
        $operator = User::factory()->create();
        $operator->assignRole('Operator');

        $this->get("/admin/shipbuilding/projects/{$this->project->id}/equipment")->assertRedirect();
        $this->actingAs($operator)->get("/admin/shipbuilding/projects/{$this->project->id}/zones")->assertForbidden();

        ModuleRegistry::toggle([], [ShipbuildingServiceProvider::TAB]);
        $this->actingAs($this->admin)->get("/admin/shipbuilding/projects/{$this->project->id}/systems")->assertNotFound();
    }
}
