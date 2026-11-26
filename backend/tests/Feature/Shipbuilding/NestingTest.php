<?php

namespace Tests\Feature\Shipbuilding;

use App\Models\Line;
use App\Models\Material;
use App\Models\MaterialLot;
use App\Models\User;
use App\Models\Workstation;
use App\Shipbuilding\Importers\NestImporter;
use App\Shipbuilding\Models\HullUnit;
use App\Shipbuilding\Models\Nest;
use App\Shipbuilding\Models\NestPart;
use App\Shipbuilding\Models\Part;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\Remnant;
use App\Shipbuilding\Models\SteelLotDetail;
use App\Shipbuilding\Models\SteelSpec;
use App\Shipbuilding\ShipbuildingServiceProvider;
use App\Support\ModuleRegistry;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Phase 2B-c: nests, the cut at the machine, remnants and forming. */
class NestingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Project $project;

    private HullUnit $panel;

    private Material $plate12;

    private Material $plate15;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        ModuleRegistry::toggle([ShipbuildingServiceProvider::TAB]);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('Admin');

        $this->project = Project::factory()->create(['code' => 'NB-118']);
        $this->panel = HullUnit::factory()->create(['project_id' => $this->project->id, 'code' => 'P210-02']);
        $this->plate12 = Material::factory()->create(['code' => 'MAT-PL-AH36-12', 'unit_of_measure' => 't']);
        $this->plate15 = Material::factory()->create(['code' => 'MAT-PL-AH36-15', 'unit_of_measure' => 't']);
        SteelSpec::factory()->create(['material_id' => $this->plate12->id, 'form' => 'plate', 'grade' => 'AH36', 'thickness_mm' => 12, 'required_certificate' => null]);
        SteelSpec::factory()->create(['material_id' => $this->plate15->id, 'form' => 'plate', 'grade' => 'AH36', 'thickness_mm' => 15, 'required_certificate' => null]);
    }

    private function part(string $no, array $attributes = []): Part
    {
        return Part::factory()->create([
            'project_id' => $this->project->id, 'hull_unit_id' => $this->panel->id, 'part_no' => $no,
            'material_id' => $this->plate12->id, ...$attributes,
        ]);
    }

    private function nest(array $attributes = []): Nest
    {
        return Nest::factory()->create(['project_id' => $this->project->id, 'material_id' => $this->plate12->id, 'nest_no' => 'N-4471', ...$attributes]);
    }

    /** A released nest of 10 000 × 2 500 mm AH36 12 mm with two parts on it. */
    private function releasedNest(array $attributes = []): Nest
    {
        $nest = $this->nest($attributes);
        $this->actingAs($this->admin)->post("/admin/shipbuilding/nests/{$nest->id}/parts", ['part_id' => $this->part('210-02-001')->id, 'quantity' => 1]);
        $this->post("/admin/shipbuilding/nests/{$nest->id}/parts", ['part_id' => $this->part('210-02-002', ['needs_forming' => true])->id, 'quantity' => 1]);
        $this->post("/admin/shipbuilding/nests/{$nest->id}/release")->assertSessionHasNoErrors();

        return $nest->refresh();
    }

    private function plateLot(array $attributes = [], string $heat = '7A2291'): MaterialLot
    {
        $lot = MaterialLot::factory()->create([
            'lot_number' => 'HEAT-AH36-'.$heat, 'material_id' => $this->plate12->id, 'unit_of_measure' => 't',
            'quantity_received' => 62, 'quantity_available' => 62, ...$attributes,
        ]);
        SteelLotDetail::create(['material_lot_id' => $lot->id, 'heat_no' => $heat, 'certificate_type' => '3.2']);

        return $lot;
    }

    public function test_nest_crud_and_validation(): void
    {
        $ws = Workstation::factory()->create(['code' => 'SY-PLASMA-1', 'line_id' => Line::factory()->create()->id]);
        $this->actingAs($this->admin)->post("/admin/shipbuilding/projects/{$this->project->id}/nests", [
            'nest_no' => 'N-4471', 'material_id' => $this->plate12->id, 'workstation_id' => $ws->id,
            'plate_length_mm' => 10000, 'plate_width_mm' => 2500, 'utilisation_pct' => 82.5, 'program_ref' => 'N4471.NC',
        ])->assertRedirect();
        $nest = Nest::where('nest_no', 'N-4471')->firstOrFail();
        $this->assertSame('planned', $nest->status);

        // Same number in the same project, missing plate size, utilisation over 100.
        $this->post("/admin/shipbuilding/projects/{$this->project->id}/nests", ['nest_no' => 'N-4471', 'material_id' => $this->plate12->id, 'utilisation_pct' => 120])
            ->assertSessionHasErrors(['nest_no', 'plate_length_mm', 'plate_width_mm', 'utilisation_pct']);
        // The same number in another project is fine.
        $other = Project::factory()->create();
        $this->post("/admin/shipbuilding/projects/{$other->id}/nests", ['nest_no' => 'N-4471', 'material_id' => $this->plate12->id, 'plate_length_mm' => 6000, 'plate_width_mm' => 2000])
            ->assertSessionHasNoErrors();

        $this->put("/admin/shipbuilding/nests/{$nest->id}", ['nest_no' => 'N-4471', 'material_id' => $this->plate12->id, 'plate_length_mm' => 12000, 'plate_width_mm' => 2500])
            ->assertSessionHasNoErrors();
        $this->assertEquals(12000, (float) $nest->fresh()->plate_length_mm);

        $this->get("/admin/shipbuilding/projects/{$this->project->id}/nests")->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('shipbuilding/projects/Nests'));
        $this->getJson("/admin/shipbuilding/projects/{$this->project->id}/nests/rows?search=4471")->assertOk()
            ->assertJsonPath('data.0.nest_no', 'N-4471')->assertJsonPath('data.0.workstation_code', 'SY-PLASMA-1');
        $this->get("/admin/shipbuilding/nests/{$nest->id}")->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('shipbuilding/nests/Show')->where('nest.grade', 'AH36'));
    }

    public function test_placing_parts_on_a_nest_follows_quantity_material_and_status(): void
    {
        $nest = $this->nest();
        $other = $this->nest(['nest_no' => 'N-4472']);
        $profile = $this->part('210-03-005', ['quantity' => 6]);
        $plate15Part = $this->part('210-01-001', ['material_id' => $this->plate15->id]);
        $foreign = Part::factory()->create(['material_id' => $this->plate12->id]);

        $this->actingAs($this->admin)->post("/admin/shipbuilding/nests/{$nest->id}/parts", ['part_id' => $profile->id, 'quantity' => 4])->assertSessionHasNoErrors();
        $this->assertSame('nested', $profile->fresh()->status);

        // Only 2 of the 6 are left for the second nest.
        $this->post("/admin/shipbuilding/nests/{$other->id}/parts", ['part_id' => $profile->id, 'quantity' => 3])->assertSessionHasErrors('quantity');
        $this->post("/admin/shipbuilding/nests/{$other->id}/parts", ['part_id' => $profile->id, 'quantity' => 2])->assertSessionHasNoErrors();

        // Another plate thickness, another project.
        $this->post("/admin/shipbuilding/nests/{$nest->id}/parts", ['part_id' => $plate15Part->id, 'quantity' => 1])->assertSessionHasErrors('part_id');
        $this->post("/admin/shipbuilding/nests/{$nest->id}/parts", ['part_id' => $foreign->id, 'quantity' => 1])->assertSessionHasErrors('part_id');

        // The picker offers what is left, and nothing of a fully placed part.
        $this->getJson("/admin/shipbuilding/nests/{$nest->id}/candidates?search=210")->assertOk()
            ->assertJsonPath('data.0.part_no', '210-03-005')->assertJsonPath('data.0.remaining', 4);

        // Taking it off both nests sends it back to planned.
        foreach (NestPart::where('part_id', $profile->id)->get() as $np) {
            $this->delete("/admin/shipbuilding/nests/{$np->nest_id}/parts/{$np->id}")->assertSessionHasNoErrors();
            $this->assertSoftDeleted($np);
        }
        $this->assertSame('planned', $profile->fresh()->status);

        // The material can't change under parts.
        $this->post("/admin/shipbuilding/nests/{$nest->id}/parts", ['part_id' => $profile->id, 'quantity' => 1]);
        $this->put("/admin/shipbuilding/nests/{$nest->id}", ['nest_no' => 'N-4471', 'material_id' => $this->plate15->id, 'plate_length_mm' => 10000, 'plate_width_mm' => 2500])
            ->assertSessionHasErrors('material_id');
    }

    public function test_release_reopen_cancel_and_delete(): void
    {
        $nest = $this->nest();
        $this->actingAs($this->admin)->post("/admin/shipbuilding/nests/{$nest->id}/release")->assertSessionHasErrors('status');

        $released = $this->releasedNest(['nest_no' => 'N-5000']);
        $this->assertSame('released', $released->status);
        // A released nest is locked.
        $this->post("/admin/shipbuilding/nests/{$released->id}/parts", ['part_id' => $this->part('210-02-003')->id, 'quantity' => 1])->assertSessionHasErrors('status');

        $this->post("/admin/shipbuilding/nests/{$released->id}/reopen")->assertSessionHasNoErrors();
        $this->assertSame('planned', $released->fresh()->status);

        $this->post("/admin/shipbuilding/nests/{$released->id}/cancel")->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $released->fresh()->status);
        $this->assertSame('planned', Part::where('part_no', '210-02-001')->value('status'));

        // Deleting goes to the trash with its nest parts.
        $planned = $this->nest(['nest_no' => 'N-6000']);
        $np = NestPart::create(['nest_id' => $planned->id, 'part_id' => Part::where('part_no', '210-02-003')->value('id'), 'quantity' => 1]);
        $this->delete("/admin/shipbuilding/nests/{$planned->id}")->assertRedirect();
        $this->assertSoftDeleted($planned);
        $this->assertSoftDeleted($np);
    }

    public function test_cutting_a_nest_at_the_station(): void
    {
        $nest = $this->releasedNest();
        $lot = $this->plateLot();

        $this->actingAs($this->admin)->get('/admin/shipbuilding/cutting-station')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('shipbuilding/cutting-station/Index'));

        $this->getJson('/admin/shipbuilding/cutting-station/lookup?code=N-4471')->assertOk()
            ->assertJsonPath('data.0.id', $nest->id)->assertJsonPath('data.0.grade', 'AH36')->assertJsonCount(2, 'data.0.parts');
        $this->getJson('/admin/shipbuilding/cutting-station/lookup?code=N-0000')->assertNotFound();

        $this->postJson("/admin/shipbuilding/cutting-station/nests/{$nest->id}/check", ['code' => $lot->lot_number])->assertOk()
            ->assertJsonPath('ok', true)->assertJsonPath('plate.heat_no', '7A2291');

        $this->postJson("/admin/shipbuilding/cutting-station/nests/{$nest->id}/cut", ['code' => $lot->lot_number])->assertOk()
            ->assertJsonPath('nest.status', 'cut')->assertJsonPath('nest.heat_no', '7A2291');

        $nest->refresh();
        $this->assertSame('cut', $nest->status);
        $this->assertSame($lot->id, $nest->material_lot_id);
        $this->assertSame($this->admin->id, $nest->cut_by_id);
        foreach (Part::whereIn('part_no', ['210-02-001', '210-02-002'])->get() as $part) {
            $this->assertSame('cut', $part->status);
            $this->assertSame($lot->id, $part->material_lot_id);
            $this->assertNotNull($part->cut_at);
        }
        // 10 × 2.5 m × 12 mm × 7.85 t/m³ = 2.355 t off the lot.
        $this->assertEqualsWithDelta(62 - 2.355, (float) $lot->fresh()->quantity_available, 0.0001);

        // Once cut, it stays cut.
        $this->postJson("/admin/shipbuilding/cutting-station/nests/{$nest->id}/cut", ['code' => $lot->lot_number])->assertStatus(422);
        $this->delete("/admin/shipbuilding/nests/{$nest->id}")->assertSessionHasErrors('status');
        $this->assertNotSoftDeleted($nest);
    }

    public function test_a_wrong_plate_is_refused(): void
    {
        $nest = $this->releasedNest();
        $this->actingAs($this->admin);

        // 15 mm plate for a 12 mm nest.
        $thick = MaterialLot::factory()->create(['lot_number' => 'HEAT-AH36-8B0114', 'material_id' => $this->plate15->id, 'unit_of_measure' => 't']);
        $this->postJson("/admin/shipbuilding/cutting-station/nests/{$nest->id}/check", ['code' => $thick->lot_number])
            ->assertJsonPath('ok', false)->assertJsonPath('problems.0', 'The plate is AH36 15 mm; the nest needs AH36 12 mm.');

        // On hold.
        $held = $this->plateLot(['status' => MaterialLot::STATUS_QUARANTINE], '7A2350');
        $this->postJson("/admin/shipbuilding/cutting-station/nests/{$nest->id}/cut", ['code' => $held->lot_number])
            ->assertStatus(422)->assertJsonPath('errors.code.0', 'Lot HEAT-AH36-7A2350 is quarantine, not released. It cannot be cut.');

        // Not enough left on the lot.
        $low = $this->plateLot(['quantity_available' => 1], '7A2400');
        $this->postJson("/admin/shipbuilding/cutting-station/nests/{$nest->id}/check", ['code' => $low->lot_number])
            ->assertJsonPath('ok', false)->assertJsonPath('problems.0', fn ($m) => str_contains($m, 'has 1 t left'));

        // Unknown label.
        $this->postJson("/admin/shipbuilding/cutting-station/nests/{$nest->id}/check", ['code' => 'NOPE'])
            ->assertJsonPath('ok', false)->assertJsonPath('problems.0', 'No plate or remnant "NOPE".');

        // A nest not released yet.
        $planned = $this->nest(['nest_no' => 'N-9000']);
        $this->postJson("/admin/shipbuilding/cutting-station/nests/{$planned->id}/check", ['code' => 'NOPE'])
            ->assertJsonPath('problems.0', 'Nest N-9000 is not released to the shop floor yet.');

        // Validation: no code.
        $this->postJson("/admin/shipbuilding/cutting-station/nests/{$nest->id}/cut", [])->assertStatus(422)->assertJsonValidationErrors('code');

        // The same grade and thickness bought as another stock item does.
        $twin = Material::factory()->create(['code' => 'MAT-PL-AH36-12-L', 'unit_of_measure' => 't']);
        SteelSpec::factory()->create(['material_id' => $twin->id, 'grade' => 'AH36', 'thickness_mm' => 12, 'required_certificate' => null]);
        $twinLot = MaterialLot::factory()->create(['lot_number' => 'HEAT-AH36-9C0001', 'material_id' => $twin->id, 'unit_of_measure' => 't', 'quantity_available' => 50]);
        $this->postJson("/admin/shipbuilding/cutting-station/nests/{$nest->id}/check", ['code' => $twinLot->lot_number])->assertJsonPath('ok', true);

        $this->assertSame('released', $nest->fresh()->status);
    }

    public function test_remnants_are_registered_and_cut_again_with_their_heat(): void
    {
        $nest = $this->releasedNest();
        $lot = $this->plateLot();
        $this->actingAs($this->admin);

        // Not before the cut.
        $this->postJson("/admin/shipbuilding/nests/{$nest->id}/remnants", ['length_mm' => 3000, 'width_mm' => 1200])->assertStatus(422);

        $this->postJson("/admin/shipbuilding/cutting-station/nests/{$nest->id}/cut", ['code' => $lot->lot_number])->assertOk();

        // Bigger than the plate; missing size.
        $this->postJson("/admin/shipbuilding/nests/{$nest->id}/remnants", ['length_mm' => 11000, 'width_mm' => 1200])->assertStatus(422);
        $this->postJson("/admin/shipbuilding/nests/{$nest->id}/remnants", [])->assertStatus(422)->assertJsonValidationErrors(['length_mm', 'width_mm']);

        $this->postJson("/admin/shipbuilding/nests/{$nest->id}/remnants", ['length_mm' => 4200, 'width_mm' => 1300])->assertCreated()
            ->assertJsonPath('remnant.remnant_no', 'R-NB118-N-4471-1');
        $remnant = Remnant::where('remnant_no', 'R-NB118-N-4471-1')->firstOrFail();
        $this->assertSame($lot->id, $remnant->material_lot_id);
        $this->assertEquals(5.46, (float) $remnant->area_m2);

        // A second nest that fits on the remnant is cut from it — and its parts get heat 7A2291.
        $small = $this->nest(['nest_no' => 'N-4480', 'plate_length_mm' => 1300, 'plate_width_mm' => 4000]);
        $part = $this->part('210-02-010');
        $this->post("/admin/shipbuilding/nests/{$small->id}/parts", ['part_id' => $part->id, 'quantity' => 1]);
        $this->post("/admin/shipbuilding/nests/{$small->id}/release");
        $before = (float) $lot->fresh()->quantity_available;

        $this->postJson("/admin/shipbuilding/cutting-station/nests/{$small->id}/cut", ['code' => $remnant->remnant_no])->assertOk();
        $this->assertSame('used', $remnant->fresh()->status);
        $this->assertSame($small->id, $remnant->fresh()->used_in_nest_id);
        $this->assertSame($remnant->id, $small->fresh()->source_remnant_id);
        $this->assertSame($lot->id, $part->fresh()->material_lot_id);
        $this->assertEquals($before, (float) $lot->fresh()->quantity_available, 'a remnant is not booked off the lot again');

        // A used remnant can't be cut again, and a nest too big for a remnant is refused.
        $big = $this->nest(['nest_no' => 'N-4490']);
        $this->post("/admin/shipbuilding/nests/{$big->id}/parts", ['part_id' => $this->part('210-02-011')->id, 'quantity' => 1]);
        $this->post("/admin/shipbuilding/nests/{$big->id}/release");
        $spare = Remnant::factory()->create(['remnant_no' => 'R-SPARE', 'material_lot_id' => $lot->id, 'length_mm' => 3000, 'width_mm' => 1000]);
        $problems = $this->postJson("/admin/shipbuilding/cutting-station/nests/{$big->id}/check", ['code' => 'R-SPARE'])->json('problems');
        $this->assertContains('Remnant R-SPARE is 3000 × 1000 mm; the nest needs 10000 × 2500 mm.', $problems);
        $problems = $this->postJson("/admin/shipbuilding/cutting-station/nests/{$big->id}/check", ['code' => $remnant->remnant_no])->json('problems');
        $this->assertContains('Remnant R-NB118-N-4471-1 is used.', $problems);
        $this->assertSame('available', $spare->fresh()->status);
    }

    public function test_remnant_stock_list_edit_scrap_delete_and_labels(): void
    {
        $lot = $this->plateLot();
        $big = Remnant::factory()->create(['remnant_no' => 'R-1', 'material_lot_id' => $lot->id, 'length_mm' => 4000, 'width_mm' => 1500]);
        $small = Remnant::factory()->create(['remnant_no' => 'R-2', 'material_lot_id' => $lot->id, 'length_mm' => 900, 'width_mm' => 600]);
        $used = Remnant::factory()->create(['remnant_no' => 'R-3', 'material_lot_id' => $lot->id, 'status' => 'used']);
        $this->actingAs($this->admin);

        $this->get('/admin/shipbuilding/remnants')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('shipbuilding/remnants/Index')->where('grades.0', 'AH36'));

        // Minimum size, a heat number, a grade.
        $this->getJson('/admin/shipbuilding/remnants/rows?filters[length_mm]=%3E%3D3000&filters[status]=available')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.remnant_no', 'R-1')->assertJsonPath('data.0.grade', 'AH36');
        $this->getJson('/admin/shipbuilding/remnants/rows?search=7A2291')->assertJsonCount(3, 'data');

        $this->put("/admin/shipbuilding/remnants/{$big->id}", ['length_mm' => 3900, 'width_mm' => 1500])->assertSessionHasNoErrors();
        $this->assertEquals(5.85, (float) $big->fresh()->area_m2);
        $this->put("/admin/shipbuilding/remnants/{$big->id}", ['length_mm' => 0])->assertSessionHasErrors(['length_mm', 'width_mm']);

        $this->post("/admin/shipbuilding/remnants/{$small->id}/scrap")->assertSessionHas('success');
        $this->assertSame('scrapped', $small->fresh()->status);

        $this->delete("/admin/shipbuilding/remnants/{$used->id}")->assertSessionHas('error');
        $this->assertNotSoftDeleted($used);
        $this->delete("/admin/shipbuilding/remnants/{$small->id}")->assertSessionHas('success');
        $this->assertSoftDeleted($small);

        $response = $this->get("/admin/shipbuilding/remnants/labels?ids={$big->id},{$used->id}")->assertOk();
        $this->assertStringStartsWith('application/pdf', $response->headers->get('Content-Type'));
        $this->get('/admin/shipbuilding/remnants/labels')->assertSessionHasErrors('ids');
    }

    public function test_forming_queue(): void
    {
        $nest = $this->releasedNest();
        $this->actingAs($this->admin)->postJson("/admin/shipbuilding/cutting-station/nests/{$nest->id}/cut", ['code' => $this->plateLot()->lot_number])->assertOk();
        $curved = Part::where('part_no', '210-02-002')->first();
        $flat = Part::where('part_no', '210-02-001')->first();

        $this->get('/admin/shipbuilding/forming')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('shipbuilding/forming/Index'));
        $this->getJson('/admin/shipbuilding/forming/rows?filters[status]=cut')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.part_no', '210-02-002')->assertJsonPath('data.0.heat_no', '7A2291');

        $this->post("/admin/shipbuilding/parts/{$flat->id}/formed")->assertSessionHas('error');
        $this->assertSame('cut', $flat->fresh()->status);
        $this->post("/admin/shipbuilding/parts/{$curved->id}/formed")->assertSessionHas('success');
        $this->assertSame('formed', $curved->fresh()->status);
        $this->post("/admin/shipbuilding/parts/{$curved->id}/formed")->assertSessionHas('error');

        // The part form keeps "formed" for parts that need forming.
        $this->put("/admin/shipbuilding/parts/{$flat->id}", [
            'part_no' => $flat->part_no, 'hull_unit_id' => $flat->hull_unit_id, 'part_type' => 'plate', 'quantity' => 1, 'needs_forming' => false, 'status' => 'formed',
        ])->assertSessionHasErrors('status');
    }

    public function test_importing_nests_from_the_nesting_software(): void
    {
        $this->part('210-02-001');
        $this->part('210-02-002');
        Workstation::factory()->create(['code' => 'SY-PLASMA-1', 'line_id' => Line::factory()->create()->id]);
        $row = fn (string $part, array $extra = []) => [
            'project' => 'NB-118', 'nest_no' => 'N-4471', 'material' => 'MAT-PL-AH36-12', 'plate_length_mm' => '10000', 'plate_width_mm' => '2500',
            'utilisation_pct' => '82.5', 'program_ref' => 'N4471.NC', 'machine' => 'SY-PLASMA-1', 'part_no' => $part, 'quantity' => '1', ...$extra,
        ];

        $result = (new NestImporter)->import([$row('210-02-001'), $row('210-02-002'), $row('210-02-404'), $row('210-02-001', ['nest_no' => 'N-4472', 'material' => null])], []);
        $this->assertSame(2, $result['imported']);
        $this->assertCount(2, $result['errors']);
        $this->assertSame('part_no', $result['errors'][0]['field']);
        $this->assertSame('material', $result['errors'][1]['field']);

        $nest = Nest::where('nest_no', 'N-4471')->firstOrFail();
        $this->assertSame('N4471.NC', $nest->program_ref);
        $this->assertSame(2, $nest->nestParts()->count());
        $this->assertSame('nested', Part::where('part_no', '210-02-001')->value('status'));

        // A released nest is left as the shop floor has it.
        $nest->forceFill(['status' => 'released'])->save();
        $result = (new NestImporter)->import([$row('210-02-001', ['utilisation_pct' => '50'])], []);
        $this->assertSame(0, $result['updated']);
        $this->assertSame('nest_no', $result['errors'][0]['field']);
        $this->assertEquals(82.5, (float) $nest->fresh()->utilisation_pct);
    }

    public function test_project_delete_takes_its_nests_along(): void
    {
        $nest = $this->nest();
        $this->project->delete();
        $this->assertSoftDeleted($nest);
    }

    public function test_access_and_module_gate(): void
    {
        $nest = $this->nest();
        $operator = User::factory()->create();
        $operator->assignRole('Operator');

        $this->get('/admin/shipbuilding/cutting-station')->assertRedirect();
        $this->actingAs($operator)->get('/admin/shipbuilding/cutting-station')->assertForbidden();
        $this->actingAs($operator)->postJson("/admin/shipbuilding/cutting-station/nests/{$nest->id}/cut", ['code' => 'X'])->assertForbidden();
        $this->actingAs($operator)->get('/admin/shipbuilding/remnants')->assertForbidden();

        ModuleRegistry::toggle([], [ShipbuildingServiceProvider::TAB]);
        $this->actingAs($this->admin)->get("/admin/shipbuilding/nests/{$nest->id}")->assertNotFound();
    }
}
