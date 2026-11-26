<?php

namespace Tests\Feature\Shipbuilding;

use App\Models\Attachment;
use App\Models\Issue;
use App\Models\Material;
use App\Models\MaterialLot;
use App\Models\User;
use App\Models\Worker;
use App\Models\WorkOrder;
use App\Shipbuilding\Importers\WeldJointImporter;
use App\Shipbuilding\Models\HullUnit;
use App\Shipbuilding\Models\Part;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\QualificationType;
use App\Shipbuilding\Models\SteelSpec;
use App\Shipbuilding\Models\WelderScope;
use App\Shipbuilding\Models\WeldJoint;
use App\Shipbuilding\Models\WeldRecord;
use App\Shipbuilding\Models\WorkerProfile;
use App\Shipbuilding\Models\WorkerQualification;
use App\Shipbuilding\Models\WorkPackage;
use App\Shipbuilding\Models\Wps;
use App\Shipbuilding\ShipbuildingServiceProvider;
use App\Support\ModuleRegistry;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Phase 3b: the weld map, weld records and the qualification check behind each. */
class WeldMapTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Project $project;

    private HullUnit $panel;

    private Wps $wps;

    private Worker $adam;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        ModuleRegistry::toggle([ShipbuildingServiceProvider::TAB]);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('Admin');
        $this->project = Project::factory()->create(['code' => 'NB-119']);
        $this->panel = HullUnit::factory()->create(['project_id' => $this->project->id, 'code' => 'P210-02']);
        $this->wps = Wps::factory()->approved()->create(['code' => 'WPS-135-BW-01', 'thickness_min_mm' => 3, 'thickness_max_mm' => 24, 'positions' => ['PA', 'PC', 'PF'], 'preheat_min_c' => 10]);
        $this->adam = $this->welder('Adam Zieliński', 'BY-1001');
    }

    /** A welder with a valid 135 BW certificate, scope 3–30 mm PA/PC/PF, continuity confirmed. */
    private function welder(string $name, string $badge, array $scope = [], array $qualification = []): Worker
    {
        $worker = Worker::factory()->create(['name' => $name]);
        WorkerProfile::create(['worker_id' => $worker->id, 'badge_no' => $badge]);
        $type = QualificationType::firstOrCreate(['code' => 'WELD_9606_135'], ['name' => 'Welder ISO 9606-1, MAG (135)', 'category' => 'welding', 'requires_document' => true, 'warning_days' => 45, 'is_active' => true]);
        $q = WorkerQualification::factory()->create(['worker_id' => $worker->id, 'qualification_type_id' => $type->id, ...$qualification]);
        $q->forceFill(['certificate_attachment_id' => Attachment::create(['entity_type' => WorkerQualification::ATTACHMENT_ENTITY, 'entity_id' => $q->id, 'original_name' => 'c.pdf', 'storage_path' => 'x', 'mime_type' => 'application/pdf', 'file_size' => 1])->id])->save();
        WelderScope::create([
            'worker_qualification_id' => $q->id, 'standard' => 'ISO 9606-1', 'process' => '135', 'joint_type' => 'BW', 'material_group' => '1.2',
            'thickness_min_mm' => 3, 'thickness_max_mm' => 30, 'positions' => ['PA', 'PC', 'PF'], 'last_continuity_at' => now()->subMonth()->toDateString(), ...$scope,
        ]);

        return $worker;
    }

    private function joint(array $attributes = []): WeldJoint
    {
        return WeldJoint::factory()->create(['project_id' => $this->project->id, 'hull_unit_id' => $this->panel->id, 'joint_no' => 'W-210-02-B1', 'wps_id' => $this->wps->id, 'status' => 'fitted', ...$attributes]);
    }

    private function recordWeld(WeldJoint $joint, array $data = [])
    {
        return $this->actingAs($this->admin)->postJson("/admin/shipbuilding/weld-joints/{$joint->id}/records", ['worker_id' => $this->adam->id, 'wps_id' => $this->wps->id, 'preheat_measured_c' => 15, ...$data]);
    }

    public function test_weld_map_crud_validation_and_derived_values(): void
    {
        $plate = Material::factory()->create();
        SteelSpec::factory()->create(['material_id' => $plate->id, 'grade' => 'AH36', 'thickness_mm' => 12]);
        $a = Part::factory()->create(['project_id' => $this->project->id, 'hull_unit_id' => $this->panel->id, 'part_no' => '210-02-001', 'material_id' => $plate->id, 'thickness_mm' => 12]);
        $b = Part::factory()->create(['project_id' => $this->project->id, 'hull_unit_id' => $this->panel->id, 'part_no' => '210-02-002', 'material_id' => $plate->id, 'thickness_mm' => 15]);

        $this->actingAs($this->admin)->post("/admin/shipbuilding/projects/{$this->project->id}/welds", [
            'joint_no' => 'W-210-02-B1', 'hull_unit_id' => $this->panel->id, 'joint_type' => 'BW', 'part_a_id' => $a->id, 'part_b_id' => $b->id,
            'length_mm' => 6000, 'position' => 'PA', 'wps_id' => $this->wps->id, 'ndt' => 'UT 10, VT 100',
        ])->assertSessionHasNoErrors();
        $joint = WeldJoint::where('joint_no', 'W-210-02-B1')->firstOrFail();
        $this->assertSame([['method' => 'UT', 'extent_pct' => 10], ['method' => 'VT', 'extent_pct' => 100]], $joint->ndt_requirements);
        $this->assertSame('1.2', $joint->effectiveMaterialGroup(), 'AH36 is group 1.2');
        $this->assertSame(12.0, $joint->effectiveThickness(), 'the thinner part');

        $draft = Wps::factory()->create(['code' => 'WPS-DRAFT']);
        $this->post("/admin/shipbuilding/projects/{$this->project->id}/welds", [
            'joint_no' => 'W-210-02-B1', 'hull_unit_id' => $this->panel->id, 'joint_type' => 'XX', 'part_a_id' => $a->id, 'part_b_id' => $a->id,
            'position' => 'PZ', 'wps_id' => $draft->id, 'ndt' => 'XR 10',
        ])->assertSessionHasErrors(['joint_no', 'joint_type', 'part_b_id', 'position', 'wps_id', 'ndt_requirements.0.method']);

        $this->get("/admin/shipbuilding/projects/{$this->project->id}/welds?unit={$this->panel->id}")->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('shipbuilding/projects/Welds')->where('unitFilter.code', 'P210-02'));
        $this->get("/admin/shipbuilding/hull-units/{$this->panel->id}/welds")->assertRedirect("/admin/shipbuilding/projects/{$this->project->id}/welds?unit={$this->panel->id}");
        $this->getJson("/admin/shipbuilding/projects/{$this->project->id}/welds/rows?filters[unit][eq]={$this->panel->id}")->assertOk()
            ->assertJsonPath('data.0.joint_no', 'W-210-02-B1')->assertJsonPath('data.0.ndt', 'UT 10 % · VT 100 %')->assertJsonPath('data.0.wps_label', 'WPS-135-BW-01 rev A');

        $this->post("/admin/shipbuilding/weld-joints/{$joint->id}/fitted")->assertSessionHasNoErrors();
        $this->assertSame('fitted', $joint->fresh()->status);
        $this->post("/admin/shipbuilding/weld-joints/{$joint->id}/fitted")->assertSessionHasErrors('status');

        $this->delete("/admin/shipbuilding/weld-joints/{$joint->id}")->assertSessionHas('success');
        $this->assertSoftDeleted($joint);
    }

    public function test_a_qualified_welder_records_a_weld_and_vt_accepts_it(): void
    {
        $joint = $this->joint();
        $this->recordWeld($joint, ['length_mm' => 6000])->assertCreated()->assertJsonPath('joint_status', 'welded');

        $record = WeldRecord::sole();
        $this->assertSame($this->adam->id, $record->worker_id);
        $this->assertNotNull($record->worker_qualification_id);
        $this->assertFalse($record->is_repair);

        // NDT is due (UT 10 %), so VT acceptance leaves it at vt_accepted; a joint without NDT is accepted.
        $this->post("/admin/shipbuilding/weld-joints/{$joint->id}/vt-accept")->assertSessionHasNoErrors();
        $this->assertSame('vt_accepted', $joint->fresh()->status);
        $plain = $this->joint(['joint_no' => 'W-2', 'ndt_requirements' => [['method' => 'VT', 'extent_pct' => 100]]]);
        $this->recordWeld($plain)->assertCreated();
        $this->post("/admin/shipbuilding/weld-joints/{$plain->id}/vt-accept");
        $this->assertSame('accepted', $plain->fresh()->status);

        // Once examined, no more welding until it is rejected.
        $this->recordWeld($joint)->assertStatus(422)->assertJsonValidationErrors('joint');

        $this->getJson("/admin/shipbuilding/weld-joints/{$joint->id}/records")->assertOk()->assertJsonPath('data.0.worker', 'Adam Zieliński');
    }

    public function test_each_scope_mismatch_is_refused_with_its_reason(): void
    {
        $joint = $this->joint();
        $refused = fn (array $data, string $field, string $needle, ?WeldJoint $on = null) => $this->assertStringContainsString(
            $needle, implode(' ', $this->recordWeld($on ?? $joint, $data)->assertStatus(422)->json("errors.{$field}") ?? []),
        );

        // Not fitted.
        $refused([], 'joint', 'not fitted', $this->joint(['joint_no' => 'W-P', 'status' => 'planned']));
        // WPS not approved, WPS not the joint's, WPS not covering thickness/position.
        $refused(['wps_id' => Wps::factory()->create(['code' => 'WPS-135-BW-01', 'revision' => 'B'])->id], 'wps_id', 'not approved');
        $refused(['wps_id' => Wps::factory()->approved()->create(['code' => 'WPS-OTHER'])->id], 'wps_id', 'is to be welded to WPS-135-BW-01');
        $refused([], 'wps_id', 'thickness', $this->joint(['joint_no' => 'W-T', 'thickness_mm' => 30]));
        $refused([], 'wps_id', 'positions', $this->joint(['joint_no' => 'W-PE', 'position' => 'PE']));

        // Welder: wrong process, joint type, group, thickness, position — each named.
        foreach ([
            [['process' => '136'], 'process'],
            [['joint_type' => 'FW'], 'joint type'],
            [['material_group' => '1.1'], 'material group'],
            [['thickness_max_mm' => 10], 'thickness'],
            [['positions' => ['PC']], 'positions'],
        ] as [$scope, $needle]) {
            $welder = $this->welder('W '.$needle, 'B-'.$needle, $scope);
            $refused(['worker_id' => $welder->id], 'worker_id', $needle);
        }
    }

    public function test_an_expired_qualification_lapsed_continuity_or_bad_lot_is_refused(): void
    {
        $joint = $this->joint();
        $expired = $this->welder('Tomasz', 'B-2', [], ['expires_at' => now()->subDay()->toDateString()]);
        $this->recordWeld($joint, ['worker_id' => $expired->id])->assertStatus(422)->assertJsonPath('errors.worker_id.0', fn ($m) => str_contains($m, 'expired'));

        $lapsed = $this->welder('Marek', 'B-3', ['last_continuity_at' => now()->subMonths(7)->toDateString()]);
        $this->recordWeld($joint, ['worker_id' => $lapsed->id])->assertStatus(422)->assertJsonPath('errors.worker_id.0', fn ($m) => str_contains($m, 'lapsed'));

        // A WPS that names its consumable needs a released lot of it.
        $wire = Material::factory()->create(['code' => 'MAT-WIRE-G3SI1']);
        $this->wps->update(['consumable_material_id' => $wire->id]);
        $this->recordWeld($joint)->assertStatus(422)->assertJsonValidationErrors('consumable_lot');
        $held = MaterialLot::factory()->create(['lot_number' => 'WIRE-HOLD', 'material_id' => $wire->id, 'status' => MaterialLot::STATUS_QUARANTINE]);
        $this->recordWeld($joint, ['consumable_lot' => $held->lot_number])->assertStatus(422)->assertJsonPath('errors.consumable_lot.0', fn ($m) => str_contains($m, 'quarantine'));
        $other = MaterialLot::factory()->create(['lot_number' => 'OTHER-WIRE']);
        $this->recordWeld($joint, ['consumable_lot' => $other->lot_number])->assertStatus(422)->assertJsonPath('errors.consumable_lot.0', fn ($m) => str_contains($m, 'not the consumable'));
        $this->recordWeld($joint, ['consumable_lot' => 'NOPE'])->assertStatus(422)->assertJsonValidationErrors('consumable_lot');
        $good = MaterialLot::factory()->create(['lot_number' => 'WIRE-OK', 'material_id' => $wire->id]);

        // Preheat below the WPS minimum.
        $this->recordWeld($joint, ['consumable_lot' => $good->lot_number, 'preheat_measured_c' => 5])->assertStatus(422)->assertJsonValidationErrors('preheat_measured_c');
        $this->recordWeld($joint, ['consumable_lot' => $good->lot_number])->assertCreated();
        $this->assertSame($good->id, WeldRecord::sole()->consumable_lot_id);
    }

    public function test_vt_reject_sends_to_repair_blocks_the_package_and_the_repair_is_recorded(): void
    {
        $package = WorkPackage::factory()->planned('2026-11-01', '2026-12-31')->create(['project_id' => $this->project->id, 'hull_unit_id' => $this->panel->id]);
        $joint = $this->joint();
        $this->recordWeld($joint)->assertCreated();

        $this->post("/admin/shipbuilding/weld-joints/{$joint->id}/vt-reject", [])->assertSessionHasErrors('reason');
        $this->post("/admin/shipbuilding/weld-joints/{$joint->id}/vt-reject", ['reason' => '5011 undercut'])->assertSessionHasNoErrors();
        $joint->refresh();
        $this->assertSame('repair', $joint->status);
        $this->assertSame(1, $joint->repair_count);
        $issue = Issue::where('work_order_id', $package->work_order_id)->sole();
        $this->assertTrue($issue->blocks_work_order);
        $this->assertStringContainsString('W-210-02-B1', $issue->title);
        $this->assertSame(WorkOrder::STATUS_BLOCKED, $package->workOrder->fresh()->status);

        $this->recordWeld($joint)->assertCreated();
        $this->assertTrue(WeldRecord::latest('id')->first()->is_repair);
        $this->assertSame('welded', $joint->fresh()->status);

        // A record entered by mistake is removed while the joint is not yet examined.
        $this->delete('/admin/shipbuilding/weld-records/'.WeldRecord::latest('id')->first()->id)->assertSessionHas('success');
        $this->assertSame('repair', $joint->fresh()->status);
        $this->assertSame(1, WeldRecord::count());
    }

    public function test_the_weld_station_scans_and_offers_only_valid_wps(): void
    {
        $joint = $this->joint();
        Wps::factory()->approved()->create(['code' => 'WPS-FW', 'joint_type' => 'FW']);
        $this->actingAs($this->admin)->get("/admin/shipbuilding/weld-station?joint={$joint->id}")->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('shipbuilding/welding/Station')->where('initialJoint.joint_no', 'W-210-02-B1'));

        $this->getJson('/admin/shipbuilding/weld-station/joint?code=W-210-02-B1')->assertOk()->assertJsonPath('data.0.id', $joint->id)->assertJsonPath('data.0.material_group', '1.2');
        $this->getJson('/admin/shipbuilding/weld-station/joint?code=NOPE')->assertNotFound();
        $this->getJson('/admin/shipbuilding/weld-station/worker?code=BY-1001')->assertOk()->assertJsonPath('data.id', $this->adam->id);
        $this->getJson('/admin/shipbuilding/weld-station/worker?code=NOPE')->assertNotFound();

        $this->postJson("/admin/shipbuilding/weld-station/joints/{$joint->id}/options", ['worker_id' => $this->adam->id])->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.label', 'WPS-135-BW-01 rev A');
        $fw = $this->welder('Fillet only', 'B-FW', ['joint_type' => 'FW']);
        $this->postJson("/admin/shipbuilding/weld-station/joints/{$joint->id}/options", ['worker_id' => $fw->id])->assertOk()
            ->assertJsonCount(0, 'data')->assertJsonPath('problems.0', fn ($m) => str_contains($m, 'joint type'));
    }

    public function test_importing_the_weld_list_and_the_welders_repair_rate(): void
    {
        Part::factory()->create(['project_id' => $this->project->id, 'hull_unit_id' => $this->panel->id, 'part_no' => '210-02-001']);
        $row = ['project' => 'NB-119', 'joint_no' => 'W-1', 'unit' => 'P210-02', 'joint_type' => 'BW', 'part_a' => '210-02-001', 'thickness_mm' => '12', 'position' => 'PA', 'wps' => 'WPS-135-BW-01', 'ndt' => 'UT 10, VT 100'];
        $result = (new WeldJointImporter)->import([$row, [...$row, 'joint_no' => 'W-2', 'wps' => 'NOPE'], [...$row, 'joint_no' => 'W-3', 'ndt' => 'XR 5']], []);
        $this->assertSame(1, $result['imported']);
        $this->assertSame(['wps', 'ndt'], array_column($result['errors'], 'field'));
        $this->assertEquals([['method' => 'UT', 'extent_pct' => 10], ['method' => 'VT', 'extent_pct' => 100]], WeldJoint::where('joint_no', 'W-1')->first()->ndt_requirements);

        // Adam welds two joints; one is rejected → 50 % repair rate.
        $one = $this->joint(['joint_no' => 'W-A']);
        $two = $this->joint(['joint_no' => 'W-B']);
        $this->recordWeld($one)->assertCreated();
        $this->recordWeld($two)->assertCreated();
        $this->post("/admin/shipbuilding/weld-joints/{$two->id}/vt-reject", ['reason' => 'porosity']);
        $this->get('/admin/shipbuilding/welders')
            ->assertInertia(fn (AssertableInertia $page) => $page->where('rows.0.worker_name', 'Adam Zieliński')->where('rows.0.joints_welded', 2)->where('rows.0.repair_rate_pct', 50));
    }

    public function test_access_and_module_gate(): void
    {
        $joint = $this->joint();
        $operator = User::factory()->create();
        $operator->assignRole('Operator');

        $this->postJson("/admin/shipbuilding/weld-joints/{$joint->id}/records", [])->assertUnauthorized();
        $this->actingAs($operator)->get('/admin/shipbuilding/weld-station')->assertForbidden();

        ModuleRegistry::toggle([], [ShipbuildingServiceProvider::TAB]);
        $this->actingAs($this->admin)->get("/admin/shipbuilding/projects/{$this->project->id}/welds")->assertNotFound();
    }
}
