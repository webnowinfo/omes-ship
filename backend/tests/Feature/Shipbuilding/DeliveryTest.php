<?php

namespace Tests\Feature\Shipbuilding;

use App\Models\Attachment;
use App\Models\User;
use App\Shipbuilding\Models\Equipment;
use App\Shipbuilding\Models\Milestone;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\ProjectMember;
use App\Shipbuilding\Models\PunchItem;
use App\Shipbuilding\Models\ShipSystem;
use App\Shipbuilding\Models\SystemCompletion;
use App\Shipbuilding\Models\SystemTest;
use App\Shipbuilding\Models\TestProcedure;
use App\Shipbuilding\Models\TrialCampaign;
use App\Shipbuilding\Services\CommissioningService;
use App\Shipbuilding\Services\CompletionService;
use App\Shipbuilding\Services\DeliveryDossierService;
use App\Shipbuilding\ShipbuildingServiceProvider;
use App\Support\ModuleRegistry;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Phase 5b: system completion, trial campaigns, the delivery dossier and the delivery guard. */
class DeliveryTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Project $project;

    private ShipSystem $power;

    private ShipSystem $gensets;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-25 09:00:00');
        $this->seed(RolesAndPermissionsSeeder::class);
        ModuleRegistry::toggle([ShipbuildingServiceProvider::TAB]);
        $this->admin = User::factory()->create(['name' => 'Ada Admin']);
        $this->admin->assignRole('Admin');
        $this->project = Project::factory()->create(['code' => 'NB-118']);
        $this->power = ShipSystem::factory()->create(['project_id' => $this->project->id, 'code' => '87', 'name' => 'Power generation']);
        $this->gensets = ShipSystem::factory()->create(['project_id' => $this->project->id, 'code' => '871', 'name' => 'Generator sets', 'parent_id' => $this->power->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** A finished test of the system with the given verdict. */
    private function finishedTest(ShipSystem $system, bool $pass): SystemTest
    {
        $service = app(CommissioningService::class);
        $test = $service->create($this->project, $system, TestProcedure::factory()->withItems()->create(), null);
        $test->forceFill(['status' => 'in_progress'])->save();
        foreach ($test->results as $r) {
            $service->record($r, $r->value_type === 'number' ? ($pass ? 5 : 9) : 'yes', true, null, $this->admin);
        }

        return $service->finish($test->fresh(), null, $this->admin);
    }

    public function test_completion_stages_in_order_with_their_rules(): void
    {
        $punchA = PunchItem::factory()->create(['project_id' => $this->project->id, 'system_id' => $this->gensets->id, 'category' => 'A']);
        $genset = Equipment::factory()->create(['project_id' => $this->project->id, 'system_id' => $this->gensets->id, 'status' => 'connected']);
        $this->actingAs($this->admin);
        $sign = fn (ShipSystem $s, string $stage) => $this->post("/admin/shipbuilding/systems/{$s->id}/completions", ['stage' => $stage]);

        $sign($this->power, 'launched')->assertSessionHasErrors('stage');
        // Mechanical completion: the A item in the subsystem blocks the parent.
        $sign($this->power, 'mechanical_completion')->assertSessionHas('error');
        $punchA->forceFill(['status' => 'closed'])->save();
        // Commissioned can't come first.
        $sign($this->power, 'commissioned')->assertSessionHas('error');
        $sign($this->power, 'mechanical_completion')->assertSessionHas('success');
        $sign($this->power, 'mechanical_completion')->assertSessionHas('error');
        $mc = SystemCompletion::where('stage', 'mechanical_completion')->firstOrFail();
        $this->assertFalse($mc->isComplete());
        $this->assertFalse(app(CompletionService::class)->covered($this->gensets, 'mechanical_completion'));

        $this->post("/admin/shipbuilding/system-completions/{$mc->id}/owner")->assertSessionHas('success');
        $this->assertTrue($mc->fresh()->isComplete());
        $this->assertTrue($mc->fresh()->owner_on_behalf);
        $this->assertTrue(app(CompletionService::class)->covered($this->gensets, 'mechanical_completion'));

        // Commissioned: needs every test passed — a failed one counts by its retest.
        $sign($this->gensets, 'commissioned')->assertSessionHas('error');
        $failed = $this->finishedTest($this->gensets, false);
        $this->assertSame('failed', $failed->status);
        $sign($this->gensets, 'commissioned')->assertSessionHas('error');
        $retest = app(CommissioningService::class)->retest($failed);
        $retest->forceFill(['status' => 'passed'])->save();
        $sign($this->gensets, 'commissioned')->assertSessionHas('success');
        $commissioned = SystemCompletion::where('stage', 'commissioned')->firstOrFail();

        // Withdrawing an earlier stage while a later one is signed is refused.
        $this->delete("/admin/shipbuilding/system-completions/{$mc->id}")->assertSessionHas('error');

        $this->post("/admin/shipbuilding/system-completions/{$commissioned->id}/owner")->assertSessionHas('success');
        $this->assertSame('commissioned', $genset->fresh()->status);

        $this->get("/admin/shipbuilding/projects/{$this->project->id}/commissioning")->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('shipbuilding/projects/Commissioning')
                ->where('rows.0.code', '87')->where('rows.0.stages.mechanical_completion.state', 'complete')
                ->where('rows.1.stages.mechanical_completion.state', 'covered')->where('rows.1.stages.commissioned.state', 'complete')
                ->where('rows.1.stages.handed_over.state', 'can_sign')->where('rows.0.stages.commissioned.state', 'can_sign')
                ->where('summary.commissioned', 1));

        $this->delete("/admin/shipbuilding/system-completions/{$commissioned->id}")->assertSessionHas('success');
        $this->assertSoftDeleted($commissioned);
    }

    public function test_the_delivery_milestone_waits_for_handover_and_the_punch_list(): void
    {
        $delivery = Milestone::create(['project_id' => $this->project->id, 'type' => 'delivery', 'name' => 'Delivery', 'planned_date' => '2026-12-15']);
        $punchB = PunchItem::factory()->create(['project_id' => $this->project->id, 'category' => 'B']);
        $punchC = PunchItem::factory()->create(['project_id' => $this->project->id, 'category' => 'C']);
        $this->actingAs($this->admin);
        $deliver = fn () => $this->put("/admin/shipbuilding/projects/{$this->project->id}/milestones/{$delivery->id}", ['type' => 'delivery', 'planned_date' => '2026-12-15', 'actual_date' => '2026-11-25']);

        $deliver()->assertSessionHasErrors('actual_date');
        $problems = app(DeliveryDossierService::class)->deliveryProblems($this->project);
        $this->assertCount(3, $problems);

        // Hand over the whole power system (it covers 871), clear B, and the owner agrees to C.
        $this->finishedTest($this->gensets, true);
        $completion = app(CompletionService::class);
        foreach (SystemCompletion::STAGES as $stage) {
            $completion->signOwner($completion->signYard($this->power, $stage, $this->admin), $this->admin, true);
        }
        $punchB->forceFill(['status' => 'closed'])->save();
        $this->assertCount(1, app(DeliveryDossierService::class)->deliveryProblems($this->project));

        $this->post("/admin/shipbuilding/punch-items/{$punchB->id}/step", ['step' => 'agree'])->assertSessionHas('error');
        $this->post("/admin/shipbuilding/punch-items/{$punchC->id}/step", ['step' => 'agree'])->assertSessionHas('success');
        $this->assertNotNull($punchC->fresh()->owner_agreed_at);

        $deliver()->assertSessionHasNoErrors();
        $this->assertSame('2026-11-25', $delivery->fresh()->actual_date->toDateString());
        $this->get("/admin/shipbuilding/projects/{$this->project->id}/dossier")->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('shipbuilding/projects/Dossier')->has('sections', 7)->where('problems', [])->where('delivery.actual_date', '2026-11-25'));
    }

    public function test_trial_campaigns_and_their_trial_items(): void
    {
        $sea = TestProcedure::factory()->withItems()->create(['code' => 'ST-SPEED', 'title' => 'Speed trial', 'stage' => 'sea_trial']);
        $dock = TestProcedure::factory()->withItems()->create(['code' => 'DT-ME', 'title' => 'Main engine dock trial', 'stage' => 'dock_trial']);
        $this->actingAs($this->admin);

        $this->post("/admin/shipbuilding/projects/{$this->project->id}/trials", ['kind' => 'air', 'name' => '', 'planned_start' => '2026-12-10', 'planned_end' => '2026-12-01'])
            ->assertSessionHasErrors(['kind', 'name', 'planned_end']);
        $this->post("/admin/shipbuilding/projects/{$this->project->id}/trials", ['kind' => 'sea', 'name' => 'Sea trials 1', 'planned_start' => '2026-12-01', 'planned_end' => '2026-12-03'])
            ->assertSessionHas('success');
        $campaign = TrialCampaign::firstOrFail();
        $this->assertSame('planned', $campaign->status());

        $this->post("/admin/shipbuilding/trial-campaigns/{$campaign->id}/tests", ['system_id' => $this->power->id, 'test_procedure_id' => $dock->id])->assertSessionHasErrors('test_procedure_id');
        $this->post("/admin/shipbuilding/trial-campaigns/{$campaign->id}/tests", ['system_id' => ShipSystem::factory()->create()->id, 'test_procedure_id' => $sea->id])->assertSessionHasErrors('system_id');
        $this->post("/admin/shipbuilding/trial-campaigns/{$campaign->id}/tests", ['system_id' => $this->power->id, 'test_procedure_id' => $sea->id, 'planned_at' => '2026-12-01 10:00'])->assertSessionHas('success');
        $trial = SystemTest::firstOrFail();
        $this->assertSame($campaign->id, $trial->campaign_id);

        $this->put("/admin/shipbuilding/trial-campaigns/{$campaign->id}", ['kind' => 'sea', 'name' => 'Sea trials 1', 'actual_start' => '2026-11-24 06:00'])->assertSessionHas('success');
        $this->assertSame('under_way', $campaign->fresh()->status());
        $this->get("/admin/shipbuilding/projects/{$this->project->id}/trials")->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('shipbuilding/projects/Trials')->where('campaigns.0.tests.0.test_no', $trial->test_no));

        // A failed trial item is retested within the same campaign.
        $trial->forceFill(['status' => 'failed'])->save();
        $this->assertSame($campaign->id, app(CommissioningService::class)->retest($trial)->campaign_id);

        $trial->forceFill(['status' => 'in_progress'])->save();
        $this->delete("/admin/shipbuilding/trial-campaigns/{$campaign->id}")->assertSessionHas('error');
        $trial->forceFill(['status' => 'planned'])->save();
        $this->delete("/admin/shipbuilding/trial-campaigns/{$campaign->id}")->assertSessionHas('success');
        $this->assertSoftDeleted($campaign);
        $this->assertSoftDeleted($trial);
    }

    public function test_the_dossier_zip_holds_the_index_and_the_files(): void
    {
        Storage::fake();
        $pump = Equipment::factory()->create(['project_id' => $this->project->id, 'tag_no' => 'P-721-01', 'system_id' => $this->gensets->id, 'serial_no' => 'SN-1']);
        Storage::put('attachments/shipbuilding/equipment/cert.pdf', '%PDF-1.4 test');
        Attachment::create(['entity_type' => Equipment::ATTACHMENT_ENTITY, 'entity_id' => $pump->id, 'original_name' => 'type-approval.pdf', 'storage_path' => 'attachments/shipbuilding/equipment/cert.pdf', 'mime_type' => 'application/pdf', 'file_size' => 13]);
        Equipment::factory()->create(['project_id' => $this->project->id, 'tag_no' => 'G-871-01']);

        $sections = collect(app(DeliveryDossierService::class)->sections($this->project))->keyBy('key');
        $this->assertSame(2, $sections['equipment']['count']);
        $this->assertCount(2, $sections['equipment']['gaps']);
        $this->assertNotEmpty($sections['tests']['gaps']);

        $response = $this->actingAs($this->admin)->get("/admin/shipbuilding/projects/{$this->project->id}/dossier/download")->assertOk();
        $this->assertStringContainsString('delivery-dossier-NB-118', $response->headers->get('content-disposition'));
        $zip = new \ZipArchive;
        $zip->open($response->getFile()->getPathname());
        $names = collect(range(0, $zip->numFiles - 1))->map(fn ($i) => $zip->getNameIndex($i));
        $this->assertTrue($names->contains('00-index.pdf'));
        $this->assertTrue($names->contains(fn ($n) => str_starts_with($n, '05-equipment/P-721-01/') && str_ends_with($n, 'type-approval.pdf')));
        $this->assertStringStartsWith('%PDF', $zip->getFromName('00-index.pdf'));
        $zip->close();
    }

    public function test_the_owner_countersigns_and_agrees_in_the_portal(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('Owner representative');
        ProjectMember::create(['project_id' => $this->project->id, 'user_id' => $owner->id, 'party' => 'owner']);
        $surveyor = User::factory()->create();
        $surveyor->assignRole('Surveyor');
        ProjectMember::create(['project_id' => $this->project->id, 'user_id' => $surveyor->id, 'party' => 'class']);
        $mc = app(CompletionService::class)->signYard($this->power, 'mechanical_completion', $this->admin);
        $punchC = PunchItem::factory()->create(['project_id' => $this->project->id, 'category' => 'C', 'raised_by_party' => 'yard_qc']);

        $this->actingAs($owner)->get("/shipbuilding-portal/projects/{$this->project->id}")->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->has('completions', 1)->has('openC', 1));
        $this->post("/shipbuilding-portal/projects/{$this->project->id}/completions/{$mc->id}/sign")->assertSessionHas('success');
        $this->assertTrue($mc->fresh()->isComplete());
        $this->assertFalse($mc->fresh()->owner_on_behalf);
        $this->assertSame($owner->id, $mc->fresh()->signed_owner_by_id);
        $this->post("/shipbuilding-portal/projects/{$this->project->id}/punch/{$punchC->id}/step", ['step' => 'agree'])->assertSessionHas('success');

        // Class neither countersigns nor agrees.
        $commissioned = SystemCompletion::create(['system_id' => $this->gensets->id, 'stage' => 'commissioned']);
        $commissioned->forceFill(['signed_at' => now(), 'signed_yard_by_id' => $this->admin->id])->save();
        $this->actingAs($surveyor)->post("/shipbuilding-portal/projects/{$this->project->id}/completions/{$commissioned->id}/sign")->assertForbidden();
        $other = PunchItem::factory()->create(['project_id' => $this->project->id, 'category' => 'C']);
        $this->post("/shipbuilding-portal/projects/{$this->project->id}/punch/{$other->id}/step", ['step' => 'agree'])->assertForbidden();
    }

    public function test_access_and_module_gate(): void
    {
        $operator = User::factory()->create();
        $operator->assignRole('Operator');

        $this->get("/admin/shipbuilding/projects/{$this->project->id}/commissioning")->assertRedirect();
        $this->actingAs($operator)->get("/admin/shipbuilding/projects/{$this->project->id}/dossier")->assertForbidden();
        $this->actingAs($operator)->post("/admin/shipbuilding/systems/{$this->power->id}/completions", ['stage' => 'mechanical_completion'])->assertForbidden();

        ModuleRegistry::toggle([], [ShipbuildingServiceProvider::TAB]);
        $this->actingAs($this->admin)->get("/admin/shipbuilding/projects/{$this->project->id}/trials")->assertNotFound();
    }
}
