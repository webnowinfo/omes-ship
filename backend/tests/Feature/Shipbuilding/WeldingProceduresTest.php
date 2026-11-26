<?php

namespace Tests\Feature\Shipbuilding;

use App\Models\Attachment;
use App\Models\User;
use App\Models\Worker;
use App\Shipbuilding\Models\Pqr;
use App\Shipbuilding\Models\QualificationType;
use App\Shipbuilding\Models\WelderContinuity;
use App\Shipbuilding\Models\WelderScope;
use App\Shipbuilding\Models\WorkerQualification;
use App\Shipbuilding\Models\Wps;
use App\Shipbuilding\Services\WeldingService;
use App\Shipbuilding\ShipbuildingServiceProvider;
use App\Support\ModuleRegistry;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Phase 3a: PQRs, WPS revisions, welder scopes and continuity. */
class WeldingProceduresTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private QualificationType $weldType;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        ModuleRegistry::toggle([ShipbuildingServiceProvider::TAB]);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('Admin');
        $this->weldType = QualificationType::factory()->create(['code' => 'WELD_9606_135', 'name' => 'Welder ISO 9606-1, MAG (135)', 'category' => 'welding', 'requires_document' => true, 'warning_days' => 45]);
    }

    private function wpsPayload(array $overrides = []): array
    {
        return [
            'code' => 'WPS-135-BW-01', 'revision' => 'A', 'standard' => 'ISO 15609-1', 'process' => '135', 'joint_type' => 'BW',
            'material_group' => '1.2', 'thickness_min_mm' => 3, 'thickness_max_mm' => 20, 'positions' => ['PA', 'PC', 'PF'],
            'consumable_classification' => 'ISO 14341-A G 46 4 M21 3Si1', 'shielding_gas' => 'M21', 'preheat_min_c' => 10, 'interpass_max_c' => 250,
            ...$overrides,
        ];
    }

    /** A welder with a valid 135 certificate (scan on file), optionally with a scope. */
    private function welder(string $name, ?array $scope = null, array $qualification = []): WorkerQualification
    {
        $q = WorkerQualification::factory()->create(['worker_id' => Worker::factory()->create(['name' => $name])->id, 'qualification_type_id' => $this->weldType->id, ...$qualification]);
        $attachment = Attachment::create(['entity_type' => WorkerQualification::ATTACHMENT_ENTITY, 'entity_id' => $q->id, 'original_name' => 'c.pdf', 'storage_path' => 'x/c.pdf', 'mime_type' => 'application/pdf', 'file_size' => 1]);
        $q->forceFill(['certificate_attachment_id' => $attachment->id])->save();
        if ($scope !== null) {
            WelderScope::create([
                'worker_qualification_id' => $q->id, 'standard' => 'ISO 9606-1', 'process' => '135', 'joint_type' => 'BW', 'material_group' => '1.2',
                'thickness_min_mm' => 3, 'thickness_max_mm' => 30, 'positions' => ['PA', 'PF'], 'last_continuity_at' => now()->subMonths(2)->toDateString(), ...$scope,
            ]);
        }

        return $q->refresh();
    }

    public function test_wps_crud_and_validation(): void
    {
        $this->actingAs($this->admin)->post('/admin/shipbuilding/wps', $this->wpsPayload())->assertSessionHasNoErrors();
        $wps = Wps::where('code', 'WPS-135-BW-01')->firstOrFail();
        $this->assertSame('draft', $wps->status);
        $this->assertSame(['PA', 'PC', 'PF'], $wps->positions);

        $this->post('/admin/shipbuilding/wps', $this->wpsPayload())->assertSessionHasErrors('revision');
        $this->post('/admin/shipbuilding/wps', $this->wpsPayload([
            'revision' => 'B', 'process' => '999', 'joint_type' => 'XX', 'material_group' => 'steel', 'thickness_max_mm' => 2,
            'positions' => ['PZ'], 'interpass_max_c' => 5, 'heat_input_min' => 2, 'heat_input_max' => 1,
        ]))->assertSessionHasErrors(['process', 'joint_type', 'material_group', 'thickness_max_mm', 'positions.0', 'interpass_max_c', 'heat_input_max']);
        $this->post('/admin/shipbuilding/wps', $this->wpsPayload(['revision' => 'B', 'positions' => []]))->assertSessionHasErrors('positions');

        $this->put("/admin/shipbuilding/wps/{$wps->id}", $this->wpsPayload(['thickness_max_mm' => 25]))->assertSessionHasNoErrors();
        $this->assertEquals(25, (float) $wps->fresh()->thickness_max_mm);

        $this->get('/admin/shipbuilding/wps')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('shipbuilding/welding/Wps')->where('rows.0.code', 'WPS-135-BW-01'));

        $this->delete("/admin/shipbuilding/wps/{$wps->id}")->assertSessionHas('success');
        $this->assertSoftDeleted($wps);
    }

    public function test_approval_needs_a_pqr_or_class_approval_and_supersedes_the_old_revision(): void
    {
        $this->actingAs($this->admin);
        $this->post('/admin/shipbuilding/wps', $this->wpsPayload());
        $revA = Wps::where('revision', 'A')->firstOrFail();

        $this->post("/admin/shipbuilding/wps/{$revA->id}/approve")->assertSessionHasErrors('status');
        $pqr = Pqr::factory()->create(['code' => 'PQR-001']);
        $revA->update(['pqr_id' => $pqr->id]);
        $this->post("/admin/shipbuilding/wps/{$revA->id}/approve")->assertSessionHasNoErrors();
        $this->assertSame('approved', $revA->fresh()->status);
        $this->assertSame($this->admin->id, $revA->fresh()->approved_by_id);

        // Approved revisions are locked; changes go through a new revision.
        $this->put("/admin/shipbuilding/wps/{$revA->id}", $this->wpsPayload())->assertSessionHas('error');
        $this->delete("/admin/shipbuilding/wps/{$revA->id}")->assertSessionHas('error');
        $this->post("/admin/shipbuilding/wps/{$revA->id}/revisions", ['revision' => 'A'])->assertSessionHasErrors('revision');
        $this->post("/admin/shipbuilding/wps/{$revA->id}/revisions", ['revision' => 'B'])->assertSessionHasNoErrors();
        $revB = Wps::where('revision', 'B')->firstOrFail();
        $this->assertSame('draft', $revB->status);
        $this->assertSame($pqr->id, $revB->pqr_id);
        $this->assertNull($revB->approved_at);

        $this->post("/admin/shipbuilding/wps/{$revB->id}/approve")->assertSessionHasNoErrors();
        $this->assertSame('withdrawn', $revA->fresh()->status);
        $this->assertSame('approved', $revB->fresh()->status);

        $this->post("/admin/shipbuilding/wps/{$revA->id}/withdraw")->assertSessionHasErrors('status');
        $this->post("/admin/shipbuilding/wps/{$revB->id}/withdraw")->assertSessionHasNoErrors();
        $this->assertSame('withdrawn', $revB->fresh()->status);

        // A PQR still behind a WPS in use is not deleted.
        $this->post('/admin/shipbuilding/wps', $this->wpsPayload(['revision' => 'C', 'pqr_id' => $pqr->id]));
        $this->delete("/admin/shipbuilding/pqrs/{$pqr->id}")->assertSessionHas('error');
        $this->assertNotSoftDeleted($pqr);
    }

    public function test_pqr_register_and_report(): void
    {
        Storage::fake();
        $this->actingAs($this->admin)->post('/admin/shipbuilding/pqrs', ['code' => 'PQR-001', 'standard' => 'ISO 15614-1', 'process' => '135', 'tested_at' => '2025-03-01', 'witnessed_by' => 'DNV, J. Hansen'])
            ->assertSessionHasNoErrors();
        $pqr = Pqr::where('code', 'PQR-001')->firstOrFail();
        $this->post('/admin/shipbuilding/pqrs', ['code' => 'PQR-001', 'standard' => 'x', 'tested_at' => now()->addDay()->toDateString()])->assertSessionHasErrors(['code', 'tested_at']);

        $this->postJson("/admin/shipbuilding/pqrs/{$pqr->id}/report", ['file' => UploadedFile::fake()->create('pqr.pdf', 20, 'application/pdf')])->assertOk();
        $this->get("/admin/shipbuilding/pqrs/{$pqr->id}/report")->assertOk();
        $this->get('/admin/shipbuilding/pqrs')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('shipbuilding/welding/Pqrs')->where('rows.0.has_report', true));

        $this->delete("/admin/shipbuilding/pqrs/{$pqr->id}")->assertSessionHas('success');
        $this->assertSoftDeleted($pqr);
    }

    public function test_welder_validity_needs_date_scan_scope_and_continuity(): void
    {
        $service = app(WeldingService::class);
        $ok = $this->welder('Adam', []);
        $this->assertSame([], $service->welderProblems($ok));

        $noScope = $this->welder('Bea');
        $this->assertStringContainsString('scope', $service->welderProblems($noScope)[0]);

        $lapsed = $this->welder('Cid', ['last_continuity_at' => now()->subMonths(7)->toDateString()]);
        $this->assertStringContainsString('lapsed', $service->welderProblems($lapsed)[0]);
        $this->assertSame('overdue', $service->continuityStatus($lapsed->welderScope));

        $due = $this->welder('Dan', ['last_continuity_at' => now()->subMonths(6)->addDays(10)->toDateString()]);
        $this->assertSame('due', $service->continuityStatus($due->welderScope));
        $this->assertSame([], $service->welderProblems($due), 'due soon still welds');

        $expired = $this->welder('Eve', [], ['expires_at' => now()->subDay()->toDateString()]);
        $this->assertStringContainsString('expired', $service->welderProblems($expired)[0]);

        $noScan = $this->welder('Fay', []);
        $noScan->forceFill(['certificate_attachment_id' => null])->save();
        $this->assertStringContainsString('scan', $service->welderProblems($noScan->refresh())[0]);
    }

    public function test_scope_coverage(): void
    {
        $service = app(WeldingService::class);
        $scope = ['process' => '135', 'joint_type' => 'BW', 'material_group' => '1.2', 'thickness_min_mm' => 3, 'thickness_max_mm' => 30, 'positions' => ['PA', 'PF']];

        $this->assertSame([], $service->scopeProblems($scope, '135', 'BW', '1.2', 12.0, 'PF'));
        $this->assertCount(5, $service->scopeProblems($scope, '136', 'FW', '1.1', 40.0, 'PE'));

        $welder = $this->welder('Adam', []);
        $match = Wps::factory()->create(['thickness_min_mm' => 3, 'thickness_max_mm' => 20, 'positions' => ['PF', 'PC']]);
        $fcaw = Wps::factory()->create(['process' => '136']);
        $thin = Wps::factory()->create(['thickness_min_mm' => 0.5, 'thickness_max_mm' => 2]);
        $overhead = Wps::factory()->create(['positions' => ['PE']]);
        $this->assertSame([], $service->scopeVsWps($welder->welderScope, $match));
        $this->assertNotSame([], $service->scopeVsWps($welder->welderScope, $fcaw));
        $this->assertNotSame([], $service->scopeVsWps($welder->welderScope, $thin));
        $this->assertNotSame([], $service->scopeVsWps($welder->welderScope, $overhead));
    }

    public function test_welders_page_scope_and_continuity(): void
    {
        $this->travelTo('2026-11-25 10:00');
        $adam = $this->welder('Adam', []);
        $bea = $this->welder('Bea');
        $cid = $this->welder('Cid', ['last_continuity_at' => '2026-04-01']);
        Wps::factory()->approved()->create(['code' => 'WPS-135-BW-01']);
        Wps::factory()->approved()->create(['code' => 'WPS-136-BW-01', 'process' => '136']);

        $this->actingAs($this->admin)->get('/admin/shipbuilding/welders')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('shipbuilding/welding/Welders')
                ->has('rows', 3)
                ->where('rows.0.worker_name', 'Adam')
                ->where('rows.0.can_weld', true)
                ->where('rows.0.wps', ['WPS-135-BW-01 rev A'])
                ->where('rows.1.scope', null)
                ->where('rows.2.continuity_status', 'overdue')
                ->where('summary.can_weld', 1)
                ->where('summary.continuity_overdue', 1));

        // Record Bea's scope; the qualified welders count on the WPS follows.
        $this->put("/admin/shipbuilding/welders/{$bea->id}", ['standard' => 'ISO 9606-1', 'process' => '135', 'joint_type' => 'BW', 'material_group' => '1.2', 'thickness_min_mm' => 3, 'thickness_max_mm' => 2, 'positions' => ['PA']])
            ->assertSessionHasErrors('thickness_max_mm');
        $this->put("/admin/shipbuilding/welders/{$bea->id}", ['standard' => 'ISO 9606-1', 'process' => '135', 'joint_type' => 'BW', 'material_group' => '1.2', 'thickness_min_mm' => 3, 'thickness_max_mm' => 20, 'positions' => ['PA']])
            ->assertSessionHasNoErrors();
        $this->post("/admin/shipbuilding/welders/{$bea->id}/continuity")->assertSessionHasNoErrors();
        $this->assertSame('2026-11-25', $bea->welderScope()->first()->last_continuity_at->toDateString());

        // Cid's lapsed continuity is confirmed again, and the log keeps both.
        $this->post("/admin/shipbuilding/welders/{$cid->id}/continuity", ['confirmed_on' => '2026-03-01'])->assertSessionHasErrors('confirmed_on');
        $this->post("/admin/shipbuilding/welders/{$cid->id}/continuity", ['confirmed_on' => '2026-12-01'])->assertSessionHasErrors('confirmed_on');
        $this->post("/admin/shipbuilding/welders/{$cid->id}/continuity", ['note' => 'Panel line, weekly UT clean'])->assertSessionHasNoErrors();
        $this->assertSame(1, WelderContinuity::where('welder_scope_id', $cid->welderScope->id)->count());
        $this->assertSame('ok', app(WeldingService::class)->continuityStatus($cid->welderScope->fresh()));

        $this->get('/admin/shipbuilding/wps')
            ->assertInertia(fn (AssertableInertia $page) => $page->where('rows.0.code', 'WPS-135-BW-01')->where('rows.0.qualified_welders', 3));

        // Not a welding qualification: no scope.
        $rigger = WorkerQualification::factory()->create(['qualification_type_id' => QualificationType::factory()->create(['category' => 'lifting'])->id]);
        $this->put("/admin/shipbuilding/welders/{$rigger->id}", ['standard' => 'ISO 9606-1', 'process' => '135', 'joint_type' => 'BW', 'material_group' => '1.2', 'thickness_min_mm' => 3, 'thickness_max_mm' => 20, 'positions' => ['PA']])
            ->assertNotFound();

        // An expired certificate is not confirmed.
        $expired = $this->welder('Eve', [], ['expires_at' => '2026-11-01']);
        $this->post("/admin/shipbuilding/welders/{$expired->id}/continuity")->assertSessionHasErrors('confirmed_on');
    }

    public function test_access_and_module_gate(): void
    {
        $operator = User::factory()->create();
        $operator->assignRole('Operator');

        $this->get('/admin/shipbuilding/welders')->assertRedirect();
        $this->actingAs($operator)->get('/admin/shipbuilding/wps')->assertForbidden();
        $this->actingAs($operator)->post('/admin/shipbuilding/pqrs', ['code' => 'X', 'standard' => 'Y'])->assertForbidden();

        ModuleRegistry::toggle([], [ShipbuildingServiceProvider::TAB]);
        $this->actingAs($this->admin)->get('/admin/shipbuilding/welders')->assertNotFound();
    }
}
