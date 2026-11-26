<?php

namespace Tests\Feature\Shipbuilding;

use App\Models\EmployeeActivity;
use App\Models\Issue;
use App\Models\Material;
use App\Models\MaterialLot;
use App\Models\User;
use App\Models\WorkOrder;
use App\Shipbuilding\Models\Drawing;
use App\Shipbuilding\Models\Facility;
use App\Shipbuilding\Models\HullUnit;
use App\Shipbuilding\Models\Nest;
use App\Shipbuilding\Models\NestPart;
use App\Shipbuilding\Models\Part;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\Remnant;
use App\Shipbuilding\Models\SteelLotDetail;
use App\Shipbuilding\Models\SteelSpec;
use App\Shipbuilding\Models\UnitLevel;
use App\Shipbuilding\Models\WorkPackage;
use App\Shipbuilding\Models\WpDependency;
use App\Shipbuilding\ShipbuildingServiceProvider;
use App\Support\ModuleRegistry;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Phase 2B-d: steel traceability, the erection sequence, drawing change impact and production KPIs. */
class HullProductionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Project $project;

    private HullUnit $hull;

    private HullUnit $r2;

    private HullUnit $r3;

    private HullUnit $b210;

    private HullUnit $panel;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        ModuleRegistry::toggle([ShipbuildingServiceProvider::TAB]);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('Admin');

        $this->project = Project::factory()->create(['code' => 'NB-118']);
        $hullLevel = UnitLevel::factory()->create(['code' => 'HULL', 'depth' => 0]);
        $ring = UnitLevel::factory()->create(['code' => 'RING', 'depth' => 1, 'is_erection_unit' => true]);
        $block = UnitLevel::factory()->create(['code' => 'BLOCK', 'depth' => 2]);
        $this->hull = HullUnit::factory()->create(['project_id' => $this->project->id, 'level_id' => $hullLevel->id, 'code' => 'HULL', 'net_weight_t' => 1600]);
        $this->r2 = HullUnit::factory()->under($this->hull)->create(['level_id' => $ring->id, 'code' => 'R2', 'net_weight_t' => 360, 'gross_weight_t' => 398]);
        $this->r3 = HullUnit::factory()->under($this->hull)->create(['level_id' => $ring->id, 'code' => 'R3', 'net_weight_t' => 412, 'gross_weight_t' => 448]);
        $this->b210 = HullUnit::factory()->under($this->r3)->create(['level_id' => $block->id, 'code' => 'B210', 'net_weight_t' => 96]);
        $this->panel = HullUnit::factory()->under($this->b210)->create(['level_id' => $block->id, 'code' => 'P210-02']);
    }

    private function package(HullUnit $unit, string $stage, string $start, string $end, array $attributes = []): WorkPackage
    {
        return WorkPackage::factory()->planned($start, $end)->create(['project_id' => $this->project->id, 'hull_unit_id' => $unit->id, 'stage' => $stage, ...$attributes]);
    }

    /** Heat 7A2291 → lot → cut nest N-4471 → two parts of P210-02 (in B210, in R3). */
    private function tracedSteel(): array
    {
        $plate = Material::factory()->create(['code' => 'MAT-PL-AH36-12', 'unit_of_measure' => 't']);
        SteelSpec::factory()->create(['material_id' => $plate->id, 'grade' => 'AH36', 'thickness_mm' => 12, 'required_certificate' => null]);
        $lot = MaterialLot::factory()->create(['lot_number' => 'HEAT-AH36-7A2291', 'material_id' => $plate->id]);
        SteelLotDetail::create(['material_lot_id' => $lot->id, 'heat_no' => '7A2291', 'certificate_type' => '3.2', 'certificate_no' => '44817', 'class_stamp' => 'DNV AH36']);
        $nest = Nest::factory()->create(['project_id' => $this->project->id, 'nest_no' => 'N-4471', 'material_id' => $plate->id]);
        $nest->forceFill(['status' => 'cut', 'material_lot_id' => $lot->id, 'cut_at' => now()->subDays(3)])->save();
        $parts = collect(['210-02-001', '210-02-002'])->map(fn ($no) => Part::factory()->create([
            'project_id' => $this->project->id, 'hull_unit_id' => $this->panel->id, 'part_no' => $no, 'material_id' => $plate->id,
            'status' => 'cut', 'material_lot_id' => $lot->id, 'cut_at' => now()->subDays(3), 'net_weight_kg' => 1000, 'drawing_no' => 'H-210-02', 'drawing_revision' => 'C',
        ]));
        $parts->each(fn ($p) => NestPart::create(['nest_id' => $nest->id, 'part_id' => $p->id, 'quantity' => 1]));
        Remnant::factory()->create(['remnant_no' => 'R-1', 'nest_id' => $nest->id, 'material_lot_id' => $lot->id]);

        return [$lot, $nest, $parts];
    }

    public function test_forward_traceability_from_a_heat_and_a_plate(): void
    {
        [$lot] = $this->tracedSteel();
        Part::factory()->create(['project_id' => $this->project->id, 'hull_unit_id' => $this->panel->id, 'part_no' => '210-02-009']); // not traced

        $this->actingAs($this->admin)->get('/admin/shipbuilding/traceability?type=heat&q=7A2291')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('shipbuilding/traceability/Index')
                ->where('direction', 'forward')
                ->where('result.lots.0.lot_number', 'HEAT-AH36-7A2291')
                ->where('result.lots.0.certificate_no', '44817')
                ->has('result.parts', 2)
                ->where('result.units.0.code', 'P210-02')
                ->where('result.units.0.trail', 'HULL › R3 › B210 › P210-02')
                ->where('result.units.0.weight_t', 2)
                ->where('result.nests.0.nest_no', 'N-4471')
                ->where('result.remnants.0.remnant_no', 'R-1'));

        $this->get('/admin/shipbuilding/traceability?type=lot&q='.$lot->lot_number)
            ->assertInertia(fn (AssertableInertia $page) => $page->where('result.heat', '7A2291')->has('result.parts', 2));

        $this->get('/admin/shipbuilding/traceability?type=heat&q=NOPE')
            ->assertInertia(fn (AssertableInertia $page) => $page->where('notFound', true)->where('result', null));
    }

    public function test_backward_traceability_and_the_certificate_package(): void
    {
        Storage::fake();
        [$lot] = $this->tracedSteel();
        Part::factory()->create(['project_id' => $this->project->id, 'hull_unit_id' => $this->panel->id, 'part_no' => '210-02-009', 'status' => 'cut']);
        $path = UploadedFile::fake()->create('cert-44817.pdf', 10, 'application/pdf')->store('attachments/shipbuilding/mill-certificates');
        $attachment = \App\Models\Attachment::create(['entity_type' => SteelLotDetail::ATTACHMENT_ENTITY, 'entity_id' => $lot->id, 'original_name' => 'cert-44817.pdf', 'storage_path' => $path, 'mime_type' => 'application/pdf', 'file_size' => 10, 'uploaded_by_id' => $this->admin->id]);
        SteelLotDetail::where('material_lot_id', $lot->id)->update(['certificate_attachment_id' => $attachment->id]);

        $this->actingAs($this->admin)->get("/admin/shipbuilding/traceability?type=unit&project={$this->project->id}&q=R3")->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('direction', 'backward')
                ->where('result.unit.code', 'R3')
                ->where('result.parts_total', 3)
                ->where('result.parts_untraced', 1)
                ->where('result.untraced_cut.0', '210-02-009')
                ->where('result.heats.0.heat_no', '7A2291')
                ->where('result.heats.0.certificate_type', '3.2')
                ->where('result.heats.0.parts', 2));

        $this->get("/admin/shipbuilding/traceability?type=part&project={$this->project->id}&q=210-02-001")
            ->assertInertia(fn (AssertableInertia $page) => $page->where('result.part.part_no', '210-02-001')->where('result.heats.0.heat_no', '7A2291'));

        // A part or unit search needs its project.
        $this->get('/admin/shipbuilding/traceability?type=unit&q=R3')->assertSessionHasErrors('project');

        $response = $this->get("/admin/shipbuilding/hull-units/{$this->r3->id}/certificates")->assertOk();
        $this->assertSame('application/zip', $response->headers->get('Content-Type'));
        $zip = new \ZipArchive;
        $zip->open($response->getFile()->getPathname());
        $this->assertStringContainsString('7A2291', $zip->getFromName('index.csv'));
        $this->assertNotFalse($zip->locateName('certificates/HEAT-AH36-7A2291_cert-44817.pdf'));
        $zip->close();

        // A unit with no traced steel has no package.
        $this->get("/admin/shipbuilding/hull-units/{$this->r2->id}/certificates")->assertNotFound();
    }

    public function test_erection_sequence_waits_for_predecessors_and_the_crane(): void
    {
        $berth = Facility::factory()->create(['code' => 'BERTH-1', 'kind' => 'building_berth']);
        $crane = Facility::factory()->create(['code' => 'GC-300', 'kind' => 'crane', 'lift_capacity_t' => 300]);
        $big = Facility::factory()->create(['code' => 'GC-600', 'kind' => 'crane', 'lift_capacity_t' => 600]);
        $erectR2 = $this->package($this->r2, 'erection', '2026-10-01', '2026-10-05');
        $erectR3 = $this->package($this->r3, 'erection', '2026-10-06', '2026-10-10');
        $assembleB210 = $this->package($this->b210, 'block_assembly', '2026-09-01', '2026-09-30');
        WpDependency::create(['predecessor_id' => $erectR2->id, 'successor_id' => $erectR3->id, 'type' => 'FS', 'lag_days' => 0]);
        WpDependency::create(['predecessor_id' => $assembleB210->id, 'successor_id' => $erectR3->id, 'type' => 'FS', 'lag_days' => 0]);

        $this->actingAs($this->admin);
        // 448 t on a 300 t crane: refused.
        $this->put("/admin/shipbuilding/erection-plan/{$this->r3->id}", ['erection_facility_id' => $berth->id, 'erection_crane_id' => $crane->id])->assertSessionHasErrors('erection_crane_id');
        // A crane is not a berth.
        $this->put("/admin/shipbuilding/erection-plan/{$this->r3->id}", ['erection_facility_id' => $crane->id])->assertSessionHasErrors('erection_facility_id');
        $this->put("/admin/shipbuilding/erection-plan/{$this->r3->id}", ['erection_facility_id' => $berth->id, 'erection_crane_id' => $big->id])->assertSessionHasNoErrors();
        $this->put("/admin/shipbuilding/erection-plan/{$this->r2->id}", ['erection_facility_id' => $berth->id, 'erection_crane_id' => $big->id])->assertSessionHasNoErrors();

        $this->get("/admin/shipbuilding/projects/{$this->project->id}/erection")->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('shipbuilding/projects/Erection')
                ->has('units', 2) // the rings; B210 is not an erection unit
                ->where('units.1.code', 'R3')
                ->where('units.1.planned_start', '2026-10-06')
                ->where('units.1.waits_for', [['code' => 'R2', 'erected' => false]]) // B210 is inside R3 and does not count
                ->where('units.1.problems.0', 'R3 waits for R2 to be erected first.'));

        // Out of sequence: refused; in sequence: fine, with erected_at set.
        $this->post("/admin/shipbuilding/hull-units/{$this->r3->id}/erect")->assertSessionHasErrors('status');
        $this->assertSame('planned', $this->r3->fresh()->status);
        $this->post("/admin/shipbuilding/hull-units/{$this->r2->id}/erect", ['erected_at' => '2026-10-04 14:00'])->assertSessionHasNoErrors();
        $this->assertSame('2026-10-04', $this->r2->fresh()->erected_at->toDateString());
        $this->post("/admin/shipbuilding/hull-units/{$this->r3->id}/erect")->assertSessionHasNoErrors();
        $this->assertSame('erected', $this->r3->fresh()->status);
        $this->post("/admin/shipbuilding/hull-units/{$this->r3->id}/erect")->assertSessionHasErrors('status');
        $this->post("/admin/shipbuilding/hull-units/{$this->b210->id}/erect")->assertSessionHasErrors('status');
        $this->post("/admin/shipbuilding/hull-units/{$this->r2->id}/erect", ['erected_at' => now()->addDay()->toDateTimeString()])->assertSessionHasErrors('erected_at');

        // The hull form holds the same rule.
        $r4 = HullUnit::factory()->under($this->hull)->create(['level_id' => $this->r2->level_id, 'code' => 'R4']);
        $erectR4 = $this->package($r4, 'erection', '2026-10-11', '2026-10-15');
        $bow = HullUnit::factory()->under($this->hull)->create(['level_id' => $this->r2->level_id, 'code' => 'BOW']);
        WpDependency::create(['predecessor_id' => $this->package($bow, 'erection', '2026-10-01', '2026-10-02')->id, 'successor_id' => $erectR4->id, 'type' => 'FS', 'lag_days' => 0]);
        $this->put("/admin/shipbuilding/hull-units/{$r4->id}", ['code' => 'R4', 'level_id' => $r4->level_id, 'parent_id' => $this->hull->id, 'status' => 'erected'])
            ->assertSessionHasErrors('status');
    }

    public function test_reordering_the_sequence(): void
    {
        $berth = Facility::factory()->create(['code' => 'BERTH-1', 'kind' => 'building_berth']);
        $this->r2->forceFill(['erection_facility_id' => $berth->id])->save();
        $this->r3->forceFill(['erection_facility_id' => $berth->id])->save();

        $this->actingAs($this->admin)->post("/admin/shipbuilding/hull-units/{$this->r3->id}/erection/move", ['direction' => -1])->assertSessionHasNoErrors();
        $this->assertSame(1, $this->r3->fresh()->erection_seq);
        $this->assertSame(2, $this->r2->fresh()->erection_seq);
        $this->post("/admin/shipbuilding/hull-units/{$this->r3->id}/erection/move", ['direction' => 5])->assertSessionHasErrors('direction');
    }

    public function test_releasing_a_drawing_revision_flags_parts_and_blocks_cut_steel(): void
    {
        $this->tracedSteel(); // 210-02-001/002 cut on rev C
        $planned = Part::factory()->create(['project_id' => $this->project->id, 'hull_unit_id' => $this->panel->id, 'part_no' => '210-02-003', 'drawing_no' => 'H-210-02', 'drawing_revision' => 'C']);
        $current = Part::factory()->create(['project_id' => $this->project->id, 'hull_unit_id' => $this->panel->id, 'part_no' => '210-02-004', 'drawing_no' => 'H-210-02', 'drawing_revision' => 'D']);
        $other = Part::factory()->create(['project_id' => $this->project->id, 'hull_unit_id' => $this->panel->id, 'part_no' => '210-03-001', 'drawing_no' => 'H-210-03', 'drawing_revision' => 'C', 'status' => 'cut']);
        // The open package is on the block above the panel.
        $assembly = $this->package($this->b210, 'block_assembly', '2026-11-01', '2026-12-15');
        $this->package($this->b210, 'fabrication', '2026-08-01', '2026-08-30')->workOrder->update(['status' => WorkOrder::STATUS_DONE]);

        $this->actingAs($this->admin);
        $this->post("/admin/shipbuilding/projects/{$this->project->id}/drawings", ['drawing_no' => 'H-210-02', 'revision' => 'C', 'hull_unit_id' => $this->panel->id])->assertSessionHasNoErrors();
        $revC = Drawing::where('revision', 'C')->firstOrFail();
        $this->post("/admin/shipbuilding/drawings/{$revC->id}/release")->assertSessionHasNoErrors();
        $this->assertNull($planned->fresh()->revision_flag_at, 'parts already on rev C are current');

        $this->post("/admin/shipbuilding/projects/{$this->project->id}/drawings", ['drawing_no' => 'H-210-02', 'revision' => 'C'])->assertSessionHasErrors('revision');
        $this->post("/admin/shipbuilding/projects/{$this->project->id}/drawings", ['drawing_no' => 'H-210-02', 'revision' => 'D'])->assertSessionHasNoErrors();
        $revD = Drawing::where('revision', 'D')->firstOrFail();
        $this->post("/admin/shipbuilding/drawings/{$revD->id}/release")->assertSessionHas('success');

        $this->assertSame('superseded', $revC->fresh()->status);
        $this->assertSame('released', $revD->fresh()->status);
        foreach (['210-02-001', '210-02-002', '210-02-003'] as $no) {
            $this->assertSame('D', Part::where('part_no', $no)->value('revision_flag_rev'), $no);
        }
        $this->assertNull($current->fresh()->revision_flag_at);
        $this->assertNull($other->fresh()->revision_flag_at);

        // One blocking issue for the two cut parts, on the block's open package.
        $issue = Issue::where('work_order_id', $assembly->work_order_id)->sole();
        $this->assertTrue($issue->blocks_work_order);
        $this->assertStringContainsString('H-210-02 rev D', $issue->title);
        $this->assertStringContainsString('210-02-001, 210-02-002', $issue->description);
        $this->assertSame(WorkOrder::STATUS_BLOCKED, $assembly->workOrder->fresh()->status);

        // A released revision is locked.
        $this->put("/admin/shipbuilding/drawings/{$revD->id}", ['drawing_no' => 'H-210-02', 'revision' => 'E'])->assertSessionHas('error');
        $this->delete("/admin/shipbuilding/drawings/{$revD->id}")->assertSessionHas('error');
        $this->post("/admin/shipbuilding/drawings/{$revD->id}/release")->assertSessionHasErrors('status');

        // Clearing: an engineer confirms, or the part reaches rev D.
        $this->post('/admin/shipbuilding/parts/'.Part::where('part_no', '210-02-001')->value('id').'/confirm-revision')->assertSessionHas('success');
        $this->assertSame('D', Part::where('part_no', '210-02-001')->value('drawing_revision'));
        $this->assertNull(Part::where('part_no', '210-02-001')->value('revision_flag_at'));
        $planned->fresh()->update(['drawing_revision' => 'D']);
        $this->assertNull($planned->fresh()->revision_flag_at);
        $this->post("/admin/shipbuilding/parts/{$current->id}/confirm-revision")->assertSessionHasErrors('part');

        // The register lists both revisions; the parts list filters the flagged ones.
        $this->getJson("/admin/shipbuilding/projects/{$this->project->id}/drawings/rows")->assertOk()
            ->assertJsonPath('data.0.revision', 'D')->assertJsonPath('data.0.part_count', 4)->assertJsonPath('data.0.flagged_count', 1);
        $this->getJson("/admin/shipbuilding/projects/{$this->project->id}/parts/rows?filters[flagged]=true")
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.part_no', '210-02-002');
    }

    public function test_drawing_files_and_draft_lifecycle(): void
    {
        Storage::fake();
        $drawing = Drawing::factory()->create(['project_id' => $this->project->id, 'drawing_no' => 'H-210-02', 'revision' => 'A']);
        $this->actingAs($this->admin);

        $this->get("/admin/shipbuilding/projects/{$this->project->id}/drawings")->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('shipbuilding/projects/Drawings'));
        $this->postJson("/admin/shipbuilding/drawings/{$drawing->id}/file", ['file' => UploadedFile::fake()->create('H-210-02-A.exe', 10)])->assertStatus(422);
        $this->postJson("/admin/shipbuilding/drawings/{$drawing->id}/file", ['file' => UploadedFile::fake()->create('H-210-02-A.pdf', 10, 'application/pdf')])->assertOk();
        $this->get("/admin/shipbuilding/drawings/{$drawing->id}/file")->assertOk();

        $this->put("/admin/shipbuilding/drawings/{$drawing->id}", ['drawing_no' => 'H-210-02', 'revision' => 'A', 'title' => 'Inner bottom'])->assertSessionHas('success');
        $this->assertSame('Inner bottom', $drawing->fresh()->title);
        $this->delete("/admin/shipbuilding/drawings/{$drawing->id}")->assertSessionHas('success');
        $this->assertSoftDeleted($drawing);
    }

    public function test_production_kpis(): void
    {
        $this->travelTo('2026-11-25 12:00');
        [, $nest] = $this->tracedSteel(); // 2 t cut three days ago
        $nest->update(['utilisation_pct' => 80]);
        Remnant::where('remnant_no', 'R-1')->update(['status' => 'used', 'area_m2' => 6]);
        Remnant::factory()->create(['remnant_no' => 'R-2', 'nest_id' => $nest->id, 'material_lot_id' => $nest->material_lot_id, 'length_mm' => 2000, 'width_mm' => 1000]); // 2 m² against R-1's 6 m²
        $this->r2->forceFill(['status' => 'erected', 'erected_at' => '2026-11-18 10:00'])->save();

        $late = $this->package($this->b210, 'block_assembly', '2026-10-01', '2026-11-10', ['steel_weight_t' => 96]);
        $this->package($this->r2, 'erection', '2026-11-01', '2026-11-20', ['progress_pct' => 100]);
        EmployeeActivity::factory()->create(['work_order_id' => $late->work_order_id, 'starts_at' => '2026-11-02 07:00', 'ends_at' => '2026-11-02 15:00']);

        $this->actingAs($this->admin)->get("/admin/shipbuilding/projects/{$this->project->id}/production")->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('shipbuilding/projects/Production')
                ->where('kpis.totals.cut_t', 2)
                ->where('kpis.totals.erected_t', 360)
                ->where('kpis.totals.erected_units', 1)
                ->where('kpis.totals.erection_units', 2)
                ->where('kpis.weeks.11.week', '2026-11-23')
                ->where('kpis.weeks.10.cut_t', 2) // cut on Sunday the 22nd: the week of the 16th
                ->where('kpis.weeks.10.erected_t', 360)
                ->where('kpis.nesting.utilisation_pct', 80)
                ->where('kpis.nesting.remnant_reuse_pct', 75)
                ->where('kpis.by_stage.0.stage', 'block_assembly')
                ->where('kpis.by_stage.0.hours_per_t', fn ($v) => abs($v - round(8 / 96, 1)) < 0.001)
                ->where('kpis.behind.0.code', 'B210')
                ->where('kpis.behind.0.days_late', 15)
                ->has('kpis.behind', 1));
    }

    public function test_access_and_module_gate(): void
    {
        $operator = User::factory()->create();
        $operator->assignRole('Operator');

        $this->get('/admin/shipbuilding/traceability')->assertRedirect();
        $this->actingAs($operator)->get('/admin/shipbuilding/traceability')->assertForbidden();
        $this->actingAs($operator)->get("/admin/shipbuilding/projects/{$this->project->id}/production")->assertForbidden();

        ModuleRegistry::toggle([], [ShipbuildingServiceProvider::TAB]);
        $this->actingAs($this->admin)->get("/admin/shipbuilding/projects/{$this->project->id}/erection")->assertNotFound();
    }
}
