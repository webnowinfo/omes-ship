<?php

namespace Tests\Feature\Shipbuilding;

use App\Models\Attachment;
use App\Models\Issue;
use App\Models\Tool;
use App\Models\User;
use App\Models\Worker;
use App\Models\WorkOrder;
use App\Shipbuilding\Models\DimensionalCheck;
use App\Shipbuilding\Models\HullUnit;
use App\Shipbuilding\Models\IssueLink;
use App\Shipbuilding\Models\NdtRequest;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\QualificationType;
use App\Shipbuilding\Models\UnitLevel;
use App\Shipbuilding\Models\WeldJoint;
use App\Shipbuilding\Models\WeldRecord;
use App\Shipbuilding\Models\WorkerQualification;
use App\Shipbuilding\Models\WorkPackage;
use App\Shipbuilding\Models\Wps;
use App\Shipbuilding\ShipbuildingServiceProvider;
use App\Support\ModuleRegistry;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Phase 3c: NDT requests and results, sampling extension, dimensional control, issue links. */
class NdtDimensionalTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Project $project;

    private HullUnit $ring;

    private HullUnit $block;

    private Worker $welder;

    private Worker $anna;

    private Wps $wps;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        ModuleRegistry::toggle([ShipbuildingServiceProvider::TAB]);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('Admin');
        $this->project = Project::factory()->create(['code' => 'NB-119']);
        $this->ring = HullUnit::factory()->create(['project_id' => $this->project->id, 'code' => 'R3', 'level_id' => UnitLevel::factory()->create(['is_erection_unit' => true])->id]);
        $this->block = HullUnit::factory()->under($this->ring)->create(['code' => 'B210']);
        $this->wps = Wps::factory()->approved()->create(['code' => 'WPS-135-BW-01']);
        $this->welder = Worker::factory()->create(['name' => 'Adam']);
        $this->anna = $this->inspector('Anna', 'NDT_UT2', 'NDT ISO 9712 UT level 2');
    }

    private function inspector(string $name, string $code, string $typeName, array $qualification = []): Worker
    {
        $worker = Worker::factory()->create(['name' => $name]);
        $type = QualificationType::firstOrCreate(['code' => $code], ['name' => $typeName, 'category' => 'ndt', 'requires_document' => true, 'warning_days' => 90, 'is_active' => true]);
        $q = WorkerQualification::factory()->create(['worker_id' => $worker->id, 'qualification_type_id' => $type->id, ...$qualification]);
        $q->forceFill(['certificate_attachment_id' => Attachment::create(['entity_type' => WorkerQualification::ATTACHMENT_ENTITY, 'entity_id' => $q->id, 'original_name' => 'c.pdf', 'storage_path' => 'x', 'mime_type' => 'application/pdf', 'file_size' => 1])->id])->save();

        return $worker;
    }

    /** A joint welded by Adam and past VT. */
    private function joint(string $no, array $attributes = []): WeldJoint
    {
        $joint = WeldJoint::factory()->create(['project_id' => $this->project->id, 'hull_unit_id' => $this->block->id, 'joint_no' => $no, 'wps_id' => $this->wps->id, 'status' => 'vt_accepted', ...$attributes]);
        WeldRecord::create(['weld_joint_id' => $joint->id, 'worker_id' => $this->welder->id, 'wps_id' => $this->wps->id, 'welded_at' => now()->subDays(3)]);

        return $joint;
    }

    private function recordResult(NdtRequest $request, WeldJoint $joint, array $data = [])
    {
        return $this->actingAs($this->admin)->post("/admin/shipbuilding/ndt-requests/{$request->id}/results", ['weld_joint_id' => $joint->id, 'inspector_worker_id' => $this->anna->id, 'result' => 'accepted', ...$data]);
    }

    public function test_the_backlog_and_creating_a_request(): void
    {
        $b1 = $this->joint('W-1');
        $this->joint('W-2', ['status' => 'welded']); // not past VT yet
        $this->joint('W-3', ['ndt_requirements' => [['method' => 'VT', 'extent_pct' => 100]]]); // VT only

        $this->actingAs($this->admin)->get("/admin/shipbuilding/projects/{$this->project->id}/ndt")->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('shipbuilding/projects/Ndt')
                ->has('due.UT', 1)->where('due.UT.0.joint_no', 'W-1')->where('due.UT.0.extent_mm', 600));

        $this->post("/admin/shipbuilding/projects/{$this->project->id}/ndt", ['method' => 'XX', 'joints' => []])->assertSessionHasErrors(['method', 'joints']);
        $other = WeldJoint::factory()->create();
        $this->post("/admin/shipbuilding/projects/{$this->project->id}/ndt", ['method' => 'UT', 'joints' => [['weld_joint_id' => $other->id]]])->assertSessionHasErrors('joints.0.weld_joint_id');

        $this->post("/admin/shipbuilding/projects/{$this->project->id}/ndt", ['method' => 'UT', 'joints' => [['weld_joint_id' => $b1->id, 'extent_mm' => 600]]])->assertRedirect();
        $request = NdtRequest::sole();
        $this->assertSame('NDT-UT-001', $request->request_no);
        $this->assertSame('ndt_pending', $b1->fresh()->status);

        // On an open request, no longer due; withdrawing puts it back.
        $this->get("/admin/shipbuilding/projects/{$this->project->id}/ndt")->assertInertia(fn (AssertableInertia $page) => $page->where('due', []));
        $this->get("/admin/shipbuilding/ndt-requests/{$request->id}")->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('shipbuilding/ndt/Show')->where('joints.0.sample', true)->where('inspectors.0.name', 'Anna'));
        $this->delete("/admin/shipbuilding/ndt-requests/{$request->id}")->assertRedirect();
        $this->assertSoftDeleted($request);
        $this->assertSame('vt_accepted', $b1->fresh()->status);
    }

    public function test_results_need_a_qualified_inspector_and_accept_the_joint(): void
    {
        $joint = $this->joint('W-1', ['ndt_requirements' => [['method' => 'UT', 'extent_pct' => 10], ['method' => 'MT', 'extent_pct' => 10], ['method' => 'VT', 'extent_pct' => 100]]]);
        $ndt = app(\App\Shipbuilding\Services\NdtService::class);
        $ut = $ndt->createRequest($this->project, 'UT', [['weld_joint_id' => $joint->id]], $this->admin);

        // MT-only, expired UT, nobody qualified.
        $mtOnly = $this->inspector('Mia', 'NDT_MT2', 'NDT ISO 9712 MT level 2');
        $this->recordResult($ut, $joint, ['inspector_worker_id' => $mtOnly->id])->assertSessionHasErrors('inspector_worker_id');
        $expired = $this->inspector('Ed', 'NDT_UT2', 'NDT ISO 9712 UT level 2', ['expires_at' => now()->subDay()->toDateString()]);
        $this->recordResult($ut, $joint, ['inspector_worker_id' => $expired->id])->assertSessionHasErrors('inspector_worker_id');
        $this->assertTrue(\App\Shipbuilding\Services\NdtService::namesMethod('NDT_PAUT2', 'PAUT'));
        $this->assertFalse(\App\Shipbuilding\Services\NdtService::namesMethod('NDT_PAUT2', 'UT'));

        // A rejection names the ISO 6520-1 imperfection.
        $this->recordResult($ut, $joint, ['result' => 'rejected'])->assertSessionHasErrors('defect_code');

        $this->recordResult($ut, $joint)->assertSessionHasNoErrors();
        $this->assertSame('ndt_pending', $joint->fresh()->status, 'MT still due');
        $this->assertSame('reported', $ut->fresh()->status);

        $mt = $ndt->createRequest($this->project, 'MT', [['weld_joint_id' => $joint->id]], $this->admin);
        $this->recordResult($mt, $joint, ['inspector_worker_id' => $mtOnly->id])->assertSessionHasNoErrors();
        $this->assertSame('accepted', $joint->fresh()->status);
        $this->assertNotNull($joint->fresh()->accepted_at);

        // Results are the record: the request cannot be withdrawn now.
        $this->delete("/admin/shipbuilding/ndt-requests/{$ut->id}")->assertSessionHasErrors('request');
    }

    public function test_a_rejected_sample_repairs_blocks_links_and_extends(): void
    {
        $package = WorkPackage::factory()->planned('2026-11-01', '2026-12-31')->create(['project_id' => $this->project->id, 'hull_unit_id' => $this->block->id]);
        $sampled = $this->joint('W-1');
        $sibling = $this->joint('W-2');
        $third = $this->joint('W-3');
        $otherWps = $this->joint('W-4', ['wps_id' => Wps::factory()->approved()->create(['code' => 'WPS-OTHER'])->id]);
        $ndt = app(\App\Shipbuilding\Services\NdtService::class);
        $ut = $ndt->createRequest($this->project, 'UT', [['weld_joint_id' => $sampled->id, 'extent_mm' => 600]], $this->admin);

        $this->recordResult($ut, $sampled, ['result' => 'rejected', 'defect_code' => '2011', 'defect_position_mm' => 120, 'defect_length_mm' => 35])->assertSessionHas('success');

        $sampled->refresh();
        $this->assertSame('repair', $sampled->status);
        $this->assertSame(1, $sampled->repair_count);
        $issue = Issue::where('work_order_id', $package->work_order_id)->sole();
        $this->assertStringContainsString('UT reject on joint W-1', $issue->title);
        $this->assertSame(WorkOrder::STATUS_BLOCKED, $package->workOrder->fresh()->status);
        $link = IssueLink::where('issue_id', $issue->id)->sole();
        $this->assertSame([$this->block->id, $sampled->id], [$link->hull_unit_id, $link->weld_joint_id]);

        // Extension: the project's 2 further joints by the same welder on the same WPS.
        $extension = NdtRequest::where('extension_of_id', $ut->id)->sole();
        $this->assertEqualsCanonicalizing([$sibling->id, $third->id], $extension->requestJoints()->pluck('weld_joint_id')->all());
        $this->assertFalse($extension->requestJoints()->where('weld_joint_id', $otherWps->id)->exists(), 'another WPS is not extended');

        // The hull unit page lists the non-conformance.
        $this->getJson("/admin/shipbuilding/hull-units/{$this->block->id}")->assertJsonPath('data.issues.0.joint_no', 'W-1');

        // 0 switches the extension off.
        $this->put("/admin/shipbuilding/projects/{$this->project->id}/ndt-settings", ['ndt_extension_joints' => 0])->assertSessionHasNoErrors();
        $this->put("/admin/shipbuilding/projects/{$this->project->id}/ndt-settings", ['ndt_extension_joints' => 99])->assertSessionHasErrors('ndt_extension_joints');
        $ut2 = $ndt->createRequest($this->project, 'UT', [['weld_joint_id' => $otherWps->id, 'extent_mm' => 600]], $this->admin);
        $this->recordResult($ut2, $otherWps, ['result' => 'rejected', 'defect_code' => '401']);
        $this->assertFalse(NdtRequest::where('extension_of_id', $ut2->id)->exists());
    }

    public function test_a_repaired_joint_is_examined_again(): void
    {
        $joint = $this->joint('W-1');
        $ndt = app(\App\Shipbuilding\Services\NdtService::class);
        $ut = $ndt->createRequest($this->project, 'UT', [['weld_joint_id' => $joint->id]], $this->admin);
        $this->recordResult($ut, $joint);
        $this->assertSame('accepted', $joint->fresh()->status);

        // Rejected later (e.g. by class at the block survey): repaired and welded again.
        app(\App\Shipbuilding\Services\WeldRecordService::class)->reject($joint->fresh(), 'VT', 'arc strike', $this->admin);
        WeldRecord::create(['weld_joint_id' => $joint->id, 'worker_id' => $this->welder->id, 'wps_id' => $this->wps->id, 'welded_at' => now(), 'is_repair' => true]);
        $joint->fresh()->forceFill(['status' => 'vt_accepted'])->save();

        $this->assertFalse($ndt->methodSatisfied($joint, 'UT'));
        $this->assertSame('W-1', $ndt->dueJoints($this->project, 'UT')->first()['joint']->joint_no);
    }

    public function test_dimensional_control_with_import_tolerances_and_deviation_issue(): void
    {
        $erection = WorkPackage::factory()->planned('2026-12-01', '2026-12-10')->create(['project_id' => $this->project->id, 'hull_unit_id' => $this->ring->id, 'stage' => 'erection']);
        $ts = Tool::create(['name' => 'Total station', 'code' => 'TL-TS', 'next_service_at' => now()->addMonth()->toDateString(), 'status' => Tool::STATUS_IN_USE]);
        $overdue = Tool::create(['name' => 'Old total station', 'code' => 'TL-OLD', 'next_service_at' => now()->subDay()->toDateString(), 'status' => Tool::STATUS_IN_USE]);
        $this->actingAs($this->admin);

        $this->get("/admin/shipbuilding/hull-units/{$this->block->id}/dimensional")->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('shipbuilding/dimensional/Index')->where('unit.code', 'B210'));
        $this->post("/admin/shipbuilding/hull-units/{$this->block->id}/dimensional", ['stage' => 'block', 'measured_at' => now()->toDateTimeString(), 'tool_id' => $overdue->id])
            ->assertSessionHasErrors('tool_id');
        $this->post("/admin/shipbuilding/hull-units/{$this->block->id}/dimensional", ['stage' => 'bow', 'measured_at' => now()->addDay()->toDateTimeString()])
            ->assertSessionHasErrors(['stage', 'measured_at']);
        $this->post("/admin/shipbuilding/hull-units/{$this->block->id}/dimensional", ['stage' => 'block', 'measured_at' => now()->toDateTimeString(), 'tool_id' => $ts->id])
            ->assertSessionHasNoErrors();
        $check = DimensionalCheck::sole();

        $this->post("/admin/shipbuilding/dimensional-checks/{$check->id}/complete")->assertSessionHasErrors('points');
        $this->post("/admin/shipbuilding/dimensional-checks/{$check->id}/points", ['name' => 'FR62-P', 'nominal_mm' => 7800, 'measured_mm' => 7804, 'tolerance_minus_mm' => 5, 'tolerance_plus_mm' => 5])
            ->assertSessionHasNoErrors();
        $this->post("/admin/shipbuilding/dimensional-checks/{$check->id}/import", ['csv' => "Point;Nominal;Measured;Tol-;Tol+\nFR74-P;7800;7809;5;5\nFR74-S;7800;7795,5;5;5\nbad line"])
            ->assertSessionHas('success', '2 points imported, 2 lines skipped.');
        $points = $check->points()->get()->keyBy('name');
        $this->assertTrue($points['FR62-P']->is_within);
        $this->assertFalse($points['FR74-P']->is_within);
        $this->assertEquals(9, (float) $points['FR74-P']->deviation_mm);
        $this->assertTrue($points['FR74-S']->is_within, '−4.5 within −5');

        $this->post("/admin/shipbuilding/dimensional-checks/{$check->id}/complete")->assertSessionHas('error');
        $this->assertSame('rejected', $check->fresh()->result);
        $issue = Issue::where('work_order_id', $erection->work_order_id)->sole();
        $this->assertStringContainsString('FR74-P +9.0 mm', $issue->description);
        $this->assertSame(WorkOrder::STATUS_BLOCKED, $erection->workOrder->fresh()->status);

        // Completed: the points are the record.
        $this->post("/admin/shipbuilding/dimensional-checks/{$check->id}/points", ['name' => 'X', 'nominal_mm' => 1, 'measured_mm' => 1, 'tolerance_minus_mm' => 1, 'tolerance_plus_mm' => 1])->assertSessionHasErrors('check');
        $this->delete("/admin/shipbuilding/dimensional-checks/{$check->id}")->assertSessionHasErrors('check');
    }

    public function test_access_and_module_gate(): void
    {
        $operator = User::factory()->create();
        $operator->assignRole('Operator');

        $this->get("/admin/shipbuilding/projects/{$this->project->id}/ndt")->assertRedirect();
        $this->actingAs($operator)->get("/admin/shipbuilding/hull-units/{$this->block->id}/dimensional")->assertForbidden();

        ModuleRegistry::toggle([], [ShipbuildingServiceProvider::TAB]);
        $this->actingAs($this->admin)->get("/admin/shipbuilding/projects/{$this->project->id}/ndt")->assertNotFound();
    }
}
