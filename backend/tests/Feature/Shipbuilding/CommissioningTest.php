<?php

namespace Tests\Feature\Shipbuilding;

use App\Models\User;
use App\Shipbuilding\Models\Cable;
use App\Shipbuilding\Models\Equipment;
use App\Shipbuilding\Models\ItpItem;
use App\Shipbuilding\Models\ItpTemplate;
use App\Shipbuilding\Models\PipeSpool;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\ProjectMember;
use App\Shipbuilding\Models\PunchItem;
use App\Shipbuilding\Models\ShipSystem;
use App\Shipbuilding\Models\SystemTest;
use App\Shipbuilding\Models\TestProcedure;
use App\Shipbuilding\Models\TestProcedureItem;
use App\Shipbuilding\Services\CommissioningService;
use App\Shipbuilding\Services\InspectionService;
use App\Shipbuilding\ShipbuildingServiceProvider;
use App\Support\ModuleRegistry;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Phase 5a: test procedures, system tests with the readiness rule and witnesses, the punch list. */
class CommissioningTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Project $project;

    private ShipSystem $fo;

    private ShipSystem $transfer;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-25 09:00:00');
        $this->seed(RolesAndPermissionsSeeder::class);
        ModuleRegistry::toggle([ShipbuildingServiceProvider::TAB]);
        $this->admin = User::factory()->create(['name' => 'Ada Admin']);
        $this->admin->assignRole('Admin');
        $this->project = Project::factory()->create(['code' => 'NB-118']);
        $this->fo = ShipSystem::factory()->create(['project_id' => $this->project->id, 'code' => '72', 'name' => 'Fuel oil systems']);
        $this->transfer = ShipSystem::factory()->create(['project_id' => $this->project->id, 'code' => '721', 'name' => 'Fuel oil transfer system', 'parent_id' => $this->fo->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function procedure(array $attributes = []): TestProcedure
    {
        return TestProcedure::factory()->withItems()->create(['code' => 'HAT-721', 'title' => 'FO transfer — harbour acceptance test', 'system_kind' => 'Fuel oil transfer', ...$attributes]);
    }

    public function test_procedures_items_validation_and_revisions(): void
    {
        $this->actingAs($this->admin)->post('/admin/shipbuilding/test-procedures', ['code' => 'HAT-721', 'revision' => 'A', 'title' => 'FO transfer HAT', 'stage' => 'harbour_test'])
            ->assertRedirect();
        $procedure = TestProcedure::where('code', 'HAT-721')->firstOrFail();
        $this->post('/admin/shipbuilding/test-procedures', ['code' => 'HAT-721', 'revision' => 'A', 'title' => 'X', 'stage' => 'launch'])->assertSessionHasErrors(['code', 'stage']);

        $this->post("/admin/shipbuilding/test-procedures/{$procedure->id}/items", ['description' => 'Pressure', 'value_type' => 'number', 'unit' => 'bar', 'min' => 6, 'max' => 4])->assertSessionHasErrors('max');
        $this->post("/admin/shipbuilding/test-procedures/{$procedure->id}/items", ['description' => 'Start', 'value_type' => 'boolean', 'min' => 1])->assertSessionHasErrors('min');
        $this->post("/admin/shipbuilding/test-procedures/{$procedure->id}/items", ['description' => 'Start from local panel', 'value_type' => 'boolean'])->assertSessionHas('success');
        $this->post("/admin/shipbuilding/test-procedures/{$procedure->id}/items", ['description' => 'Pressure', 'value_type' => 'number', 'unit' => 'bar', 'min' => 4, 'max' => 6, 'witness_class' => true])->assertSessionHas('success');
        $this->assertSame([10, 20], $procedure->items()->pluck('sort_order')->all());

        $this->get("/admin/shipbuilding/test-procedures/{$procedure->id}")->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('shipbuilding/test-procedures/Show')->has('items', 2));

        $this->post("/admin/shipbuilding/test-procedures/{$procedure->id}/revise")->assertRedirect();
        $b = TestProcedure::where('code', 'HAT-721')->where('revision', 'B')->firstOrFail();
        $this->assertCount(2, $b->items);
        $this->assertFalse($procedure->fresh()->is_active);
        $this->assertSame('B', \App\Shipbuilding\Http\Controllers\TestProcedureController::nextRevision('A'));
        $this->assertSame('3', \App\Shipbuilding\Http\Controllers\TestProcedureController::nextRevision('2'));

        $this->delete("/admin/shipbuilding/test-procedures/{$b->id}")->assertRedirect('/admin/shipbuilding/test-procedures');
        $this->assertSoftDeleted($b);
        $this->assertSoftDeleted(TestProcedureItem::where('test_procedure_id', $b->id)->withTrashed()->first());
    }

    public function test_readiness_rule_lists_what_is_missing(): void
    {
        $procedure = $this->procedure();
        $this->actingAs($this->admin)->post("/admin/shipbuilding/projects/{$this->project->id}/tests", ['system_id' => $this->fo->id, 'test_procedure_id' => $procedure->id, 'planned_at' => '2026-12-01 09:00'])
            ->assertSessionHas('success');
        $test = SystemTest::firstOrFail();
        $this->assertSame('T-0001', $test->test_no);
        $this->assertSame('HAT-721', $test->procedure_code);
        $this->assertCount(3, $test->results);

        // Everything in the subtree counts: a spool, a cable, a pump and a category-A punch item of 721.
        $spool = PipeSpool::factory()->create(['project_id' => $this->project->id, 'system_id' => $this->transfer->id, 'status' => 'ndt_accepted']);
        $cable = Cable::factory()->create(['project_id' => $this->project->id, 'system_id' => $this->transfer->id, 'status' => 'terminated_to']);
        $pump = Equipment::factory()->create(['project_id' => $this->project->id, 'system_id' => $this->transfer->id, 'status' => 'aligned']);
        $punchA = PunchItem::factory()->create(['project_id' => $this->project->id, 'system_id' => $this->transfer->id, 'category' => 'A']);
        PunchItem::factory()->create(['project_id' => $this->project->id, 'system_id' => $this->transfer->id, 'category' => 'B']);

        $missing = app(CommissioningService::class)->readiness($this->fo);
        $this->assertEqualsCanonicalizing(['punch', 'spool', 'cable', 'equipment'], array_column($missing, 'kind'));
        $this->post("/admin/shipbuilding/tests/{$test->id}/step", ['step' => 'ready'])->assertSessionHas('error');
        $this->get("/admin/shipbuilding/tests/{$test->id}")->assertInertia(fn (AssertableInertia $page) => $page->component('shipbuilding/tests/Show')->has('readiness', 4));

        $spool->forceFill(['status' => 'pressure_tested'])->save();
        $pump->forceFill(['status' => 'connected'])->save();
        $punchA->forceFill(['status' => 'closed'])->save();
        $cable->forceFill(['status' => 'pulled'])->save();
        $this->assertSame(['cable'], array_column(app(CommissioningService::class)->readiness($this->fo), 'kind'));
        $cable->forceFill(['status' => 'insulation_tested'])->save();

        $this->post("/admin/shipbuilding/tests/{$test->id}/step", ['step' => 'start'])->assertSessionHas('error');
        $this->post("/admin/shipbuilding/tests/{$test->id}/step", ['step' => 'ready'])->assertSessionHas('success');
        $this->assertSame('ready', $test->fresh()->status);
        $this->get("/admin/shipbuilding/projects/{$this->project->id}/tests")->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('shipbuilding/projects/Tests')->where('rows.0.status', 'ready'));
    }

    public function test_running_a_test_records_results_and_finishes(): void
    {
        $test = app(CommissioningService::class)->create($this->project, $this->transfer, $this->procedure(), null);
        $spool = PipeSpool::factory()->create(['project_id' => $this->project->id, 'system_id' => $this->transfer->id, 'status' => 'pressure_tested']);
        $this->actingAs($this->admin);
        $this->post("/admin/shipbuilding/tests/{$test->id}/step", ['step' => 'ready'])->assertSessionHas('success');
        [$start, $pressure, $leaks] = $test->results->all();

        // Not before the test is started.
        $this->postJson("/admin/shipbuilding/test-results/{$start->id}", ['value' => true])->assertStatus(422);
        $this->post("/admin/shipbuilding/tests/{$test->id}/step", ['step' => 'start'])->assertSessionHas('success');
        $this->assertNotNull($test->fresh()->started_at);

        $this->postJson("/admin/shipbuilding/test-results/{$start->id}", ['value' => true])->assertOk()->assertJsonPath('data.is_passed', true)->assertJsonPath('data.value', 'yes');
        $this->postJson("/admin/shipbuilding/test-results/{$pressure->id}", ['value' => 'abc'])->assertStatus(422);
        $this->postJson("/admin/shipbuilding/test-results/{$pressure->id}", ['value' => '6.4'])->assertOk()->assertJsonPath('data.is_passed', false);
        $this->postJson("/admin/shipbuilding/test-results/{$pressure->id}", ['value' => '5.2', 'comment' => 'After adjusting the relief valve'])->assertOk()
            ->assertJsonPath('data.is_passed', true)->assertJsonPath('finishProblem', '1 result(s) still to record.');
        $this->assertSame('Ada Admin', $pressure->fresh()->recordedBy->name);

        $this->post("/admin/shipbuilding/tests/{$test->id}/step", ['step' => 'finish'])->assertSessionHas('error');
        $this->postJson("/admin/shipbuilding/test-results/{$leaks->id}", ['value' => 'Weep at flange F3', 'passed' => true])->assertOk()->assertJsonPath('finishProblem', null);

        // A punch item raised on the test makes it "passed with punch"; installed spools become system tested.
        $this->post("/admin/shipbuilding/projects/{$this->project->id}/punch", ['category' => 'B', 'description' => 'Retighten flange F3', 'raised_by_party' => 'class', 'test_id' => $test->id, 'system_id' => $this->transfer->id])
            ->assertSessionHas('success');
        $spool->forceFill(['status' => 'installed'])->save();
        $this->post("/admin/shipbuilding/tests/{$test->id}/step", ['step' => 'finish', 'note' => 'Pumps OK'])->assertSessionHas('success');
        $test->refresh();
        $this->assertSame('passed_with_punch', $test->status);
        $this->assertSame('Pumps OK', $test->result_note);
        $this->assertSame('system_tested', $spool->fresh()->status);
        $this->post("/admin/shipbuilding/tests/{$test->id}/step", ['step' => 'retest'])->assertSessionHas('error');
        $this->delete("/admin/shipbuilding/tests/{$test->id}")->assertSessionHas('error');
    }

    public function test_a_failed_test_is_retested_from_the_current_revision(): void
    {
        $procedure = $this->procedure();
        $service = app(CommissioningService::class);
        $test = $service->create($this->project, $this->transfer, $procedure, null);
        $test->forceFill(['status' => 'in_progress'])->save();
        foreach ($test->results as $r) {
            $service->record($r, $r->value_type === 'number' ? 9 : 'yes', true, null, $this->admin);
        }
        $this->actingAs($this->admin)->post("/admin/shipbuilding/tests/{$test->id}/step", ['step' => 'finish'])->assertSessionHas('success');
        $this->assertSame('failed', $test->fresh()->status);

        // The procedure was revised meanwhile: the retest runs revision B.
        $this->post("/admin/shipbuilding/test-procedures/{$procedure->id}/revise");
        $this->post("/admin/shipbuilding/tests/{$test->id}/step", ['step' => 'retest'])->assertRedirect();
        $retest = SystemTest::where('retest_of_id', $test->id)->firstOrFail();
        $this->assertSame('B', $retest->procedure_revision);
        $this->assertSame('T-0002', $retest->test_no);
        $this->assertSame('planned', $retest->status);
    }

    public function test_witnesses_are_called_through_the_itp_item_and_must_sign(): void
    {
        $itp = ItpTemplate::create(['code' => 'ITP-COMM', 'name' => 'Commissioning', 'stage' => 'testing', 'discipline' => 'piping', 'is_active' => true]);
        $witnessed = ItpItem::create(['itp_template_id' => $itp->id, 'sort_order' => 10, 'activity' => 'Harbour acceptance test', 'yard_qc' => 'W', 'owner' => 'W', 'class' => 'W', 'notice_hours' => 24]);
        $service = app(CommissioningService::class);
        $test = $service->create($this->project, $this->transfer, $this->procedure(['itp_item_id' => $witnessed->id]), '2026-11-26 08:00');
        $this->actingAs($this->admin);

        $this->post("/admin/shipbuilding/tests/{$test->id}/step", ['step' => 'witnesses'])->assertSessionHas('success');
        $request = $test->fresh()->inspection;
        $this->assertSame(3, $request->parties()->count());
        $this->assertSame($this->transfer->id, $request->system_id);
        $this->assertTrue($request->requested_for->gte(now()->addHours(24)));
        $this->post("/admin/shipbuilding/tests/{$test->id}/step", ['step' => 'witnesses'])->assertSessionHas('error');

        $test->forceFill(['status' => 'in_progress'])->save();
        foreach ($test->results as $r) {
            $service->record($r, $r->value_type === 'number' ? 5 : 'yes', true, null, $this->admin);
        }
        $this->assertStringContainsString($request->request_no, $service->finishProblem($test->fresh()));

        $inspections = app(InspectionService::class);
        $inspections->sign($request, 'yard_qc', 'accepted', null, $this->admin);
        $inspections->sign($request, 'owner', 'accepted', null, $this->admin, true);
        $inspections->sign($request, 'class', 'rejected', 'Relief valve set too high', $this->admin, true);
        $this->post("/admin/shipbuilding/tests/{$test->id}/step", ['step' => 'finish'])->assertSessionHas('success');
        $this->assertSame('failed', $test->fresh()->status);

        // Without an ITP item no witnesses are called.
        $plain = $service->create($this->project, $this->transfer, TestProcedure::factory()->withItems()->create(), null);
        $this->post("/admin/shipbuilding/tests/{$plain->id}/step", ['step' => 'witnesses'])->assertSessionHas('error');
    }

    public function test_punch_list_clear_verify_close_and_photos(): void
    {
        Storage::fake();
        $this->actingAs($this->admin)->post("/admin/shipbuilding/projects/{$this->project->id}/punch", [
            'category' => 'A', 'description' => 'Pipe support missing at frame 18', 'raised_by_party' => 'owner', 'system_id' => $this->transfer->id, 'due_date' => '2026-11-20',
        ])->assertSessionHas('success');
        $item = PunchItem::firstOrFail();
        $this->assertSame('PL-0001', $item->punch_no);
        $this->assertTrue($item->overdue());
        $this->post("/admin/shipbuilding/projects/{$this->project->id}/punch", ['category' => 'D', 'raised_by_party' => 'crew', 'system_id' => ShipSystem::factory()->create()->id])
            ->assertSessionHasErrors(['category', 'description', 'raised_by_party', 'system_id']);

        $this->getJson("/admin/shipbuilding/projects/{$this->project->id}/punch/rows?filters[category]=A")->assertJsonPath('total', 1)->assertJsonPath('data.0.overdue', true);
        $this->getJson("/admin/shipbuilding/projects/{$this->project->id}/punch/rows?filters[system][eq]={$this->fo->id}")->assertJsonPath('total', 1);

        $step = fn (string $s, ?string $note = null) => $this->post("/admin/shipbuilding/punch-items/{$item->id}/step", ['step' => $s, 'note' => $note]);
        $step('verify')->assertSessionHas('error');
        $step('clear', 'Support welded')->assertSessionHas('success');
        $step('reject', 'Support is not painted')->assertSessionHas('success');
        $this->assertSame('open', $item->fresh()->status);
        $this->assertStringContainsString('not painted', $item->fresh()->clearance_note);
        $step('clear', 'Painted')->assertSessionHas('success');
        $step('close')->assertSessionHas('error');
        $step('verify')->assertSessionHas('success');
        $step('close')->assertSessionHas('success');
        $this->assertSame('closed', $item->fresh()->status);
        $this->assertFalse($item->fresh()->overdue());

        $this->postJson("/admin/shipbuilding/punch-items/{$item->id}/photos", ['file' => UploadedFile::fake()->image('fr18.jpg')])->assertOk();
        $photo = $this->getJson("/admin/shipbuilding/punch-items/{$item->id}/photos")->assertJsonPath('data.0.name', 'fr18.jpg')->json('data.0.id');
        $this->get("/admin/shipbuilding/punch-items/{$item->id}/photos/{$photo}")->assertOk();

        $this->get("/admin/shipbuilding/projects/{$this->project->id}/punch")->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('shipbuilding/projects/Punch')->where('summary.open_a', 0));
        $this->delete("/admin/shipbuilding/punch-items/{$item->id}")->assertSessionHas('success');
        $this->assertSoftDeleted($item);
    }

    public function test_portal_members_raise_and_verify_their_own_punch_items(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('Owner representative');
        ProjectMember::create(['project_id' => $this->project->id, 'user_id' => $owner->id, 'party' => 'owner']);
        $classItem = PunchItem::factory()->create(['project_id' => $this->project->id, 'raised_by_party' => 'class', 'status' => 'cleared']);

        $this->actingAs($owner)->post("/shipbuilding-portal/projects/{$this->project->id}/punch", ['category' => 'B', 'description' => 'Paint damage at hatch coaming', 'raised_by_party' => 'class'])
            ->assertSessionHas('success');
        $mine = PunchItem::where('description', 'Paint damage at hatch coaming')->firstOrFail();
        $this->assertSame('owner', $mine->raised_by_party);
        $this->assertSame($owner->id, $mine->raised_by_id);

        $mine->forceFill(['status' => 'cleared'])->save();
        $this->get("/shipbuilding-portal/projects/{$this->project->id}")->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('shipbuilding/portal/Project')->has('punch', 1)->where('punch.0.punch_no', $mine->punch_no));
        $this->post("/shipbuilding-portal/projects/{$this->project->id}/punch/{$classItem->id}/step", ['step' => 'verify'])->assertSessionHas('error');
        $this->post("/shipbuilding-portal/projects/{$this->project->id}/punch/{$mine->id}/step", ['step' => 'close'])->assertForbidden();
        $this->post("/shipbuilding-portal/projects/{$this->project->id}/punch/{$mine->id}/step", ['step' => 'verify'])->assertSessionHas('success');
        $this->assertSame('verified', $mine->fresh()->status);

        // Not a member of another project; no admin pages.
        $other = Project::factory()->create();
        $this->post("/shipbuilding-portal/projects/{$other->id}/punch", ['category' => 'B', 'description' => 'x', 'raised_by_party' => 'owner'])->assertForbidden();
        $this->get("/admin/shipbuilding/projects/{$this->project->id}/punch")->assertForbidden();
    }

    public function test_access_and_module_gate(): void
    {
        $operator = User::factory()->create();
        $operator->assignRole('Operator');

        $this->get('/admin/shipbuilding/test-procedures')->assertRedirect();
        $this->actingAs($operator)->get("/admin/shipbuilding/projects/{$this->project->id}/tests")->assertForbidden();
        $this->actingAs($operator)->post("/admin/shipbuilding/projects/{$this->project->id}/punch", ['category' => 'A', 'description' => 'x', 'raised_by_party' => 'yard_qc'])->assertForbidden();

        ModuleRegistry::toggle([], [ShipbuildingServiceProvider::TAB]);
        $this->actingAs($this->admin)->get('/admin/shipbuilding/test-procedures')->assertNotFound();
    }
}
