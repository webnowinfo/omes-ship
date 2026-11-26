<?php

namespace Tests\Feature\Shipbuilding;

use App\Models\Batch;
use App\Models\BatchStep;
use App\Models\Issue;
use App\Models\User;
use App\Models\WorkOrder;
use App\Shipbuilding\Models\Drawing;
use App\Shipbuilding\Models\HullUnit;
use App\Shipbuilding\Models\InspectionRequest;
use App\Shipbuilding\Models\ItpItem;
use App\Shipbuilding\Models\ItpTemplate;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\ProjectMember;
use App\Shipbuilding\Models\WorkPackage;
use App\Shipbuilding\ShipbuildingServiceProvider;
use App\Support\ModuleRegistry;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Phase 3d: ITPs, inspection requests, hold points, surveyor and owner access. */
class InspectionsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Project $project;

    private HullUnit $block;

    private ItpTemplate $itp;

    private ItpItem $fitUp;

    private ItpItem $hold;

    private User $surveyor;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        ModuleRegistry::toggle([ShipbuildingServiceProvider::TAB]);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('Admin');
        $this->project = Project::factory()->create(['code' => 'NB-119']);
        $this->block = HullUnit::factory()->create(['project_id' => $this->project->id, 'code' => 'B210']);
        $this->itp = ItpTemplate::create(['code' => 'ITP-HULL-BLOCK', 'name' => 'Block', 'stage' => 'block_assembly', 'discipline' => 'hull', 'is_active' => true]);
        $this->fitUp = ItpItem::create(['itp_template_id' => $this->itp->id, 'sort_order' => 20, 'activity' => 'Fit-up', 'yard_qc' => 'W', 'owner' => 'W', 'notice_hours' => 24]);
        $this->hold = ItpItem::create(['itp_template_id' => $this->itp->id, 'sort_order' => 40, 'activity' => 'Block inspection before blasting', 'yard_qc' => 'H', 'owner' => 'W', 'class' => 'H', 'notice_hours' => 24, 'step_name' => 'Blasting to Sa 2½']);
        $this->surveyor = User::factory()->create(['name' => 'Jens']);
        $this->surveyor->assignRole('Surveyor');
        $this->owner = User::factory()->create(['name' => 'Maria']);
        $this->owner->assignRole('Owner representative');
    }

    private function request(ItpItem $item, array $data = []): InspectionRequest
    {
        return app(\App\Shipbuilding\Services\InspectionService::class)->create($this->project, [
            'itp_item_id' => $item->id, 'hull_unit_id' => $this->block->id, 'requested_for' => now()->addDays(2)->toDateTimeString(), ...$data,
        ], $this->admin);
    }

    public function test_itp_templates_and_items(): void
    {
        $this->actingAs($this->admin)->post('/admin/shipbuilding/itp-templates', ['code' => 'ITP-PIPE', 'name' => 'Piping', 'stage' => 'pre_outfitting', 'discipline' => 'piping', 'is_active' => true])
            ->assertRedirect();
        $template = ItpTemplate::where('code', 'ITP-PIPE')->firstOrFail();
        $this->post('/admin/shipbuilding/itp-templates', ['code' => 'ITP-PIPE', 'name' => 'x', 'stage' => 'nope', 'discipline' => 'hull'])->assertSessionHasErrors(['code', 'stage']);

        $this->post("/admin/shipbuilding/itp-templates/{$template->id}/items", ['activity' => 'Pressure test', 'yard_qc' => 'H', 'owner' => 'W', 'class' => 'H', 'notice_hours' => 48])->assertSessionHasNoErrors();
        $this->post("/admin/shipbuilding/itp-templates/{$template->id}/items", ['activity' => 'Nobody', 'yard_qc' => '', 'owner' => '', 'class' => '', 'notice_hours' => 24])->assertSessionHasErrors('class');
        $this->post("/admin/shipbuilding/itp-templates/{$template->id}/items", ['activity' => 'Bad', 'yard_qc' => 'X', 'notice_hours' => 24])->assertSessionHasErrors('yard_qc');
        $this->get("/admin/shipbuilding/itp-templates/{$template->id}")->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('shipbuilding/itp/Show')->where('items.0.activity', 'Pressure test')->where('items.0.hold', true));

        // A template with inspections against it is kept.
        $this->request($this->fitUp);
        $this->delete("/admin/shipbuilding/itp-templates/{$this->itp->id}")->assertSessionHas('error');
        $this->delete("/admin/shipbuilding/itp-templates/{$template->id}")->assertRedirect();
        $this->assertSoftDeleted($template);
    }

    public function test_requests_respect_the_notice_period_and_parties_sign(): void
    {
        $this->actingAs($this->admin);
        $this->post("/admin/shipbuilding/projects/{$this->project->id}/inspections", ['itp_item_id' => $this->fitUp->id, 'requested_for' => now()->addHours(3)->toDateTimeString()])
            ->assertSessionHasErrors('requested_for');
        $this->post("/admin/shipbuilding/projects/{$this->project->id}/inspections", ['itp_item_id' => $this->fitUp->id, 'hull_unit_id' => $this->block->id, 'requested_for' => now()->addDays(2)->toDateTimeString()])
            ->assertSessionHasNoErrors();
        $request = InspectionRequest::sole();
        $this->assertSame('IR-0001', $request->request_no);
        $this->assertEqualsCanonicalizing(['yard_qc', 'owner'], $request->parties()->pluck('party')->all(), 'class has no role in the fit-up');

        $this->post("/admin/shipbuilding/inspections/{$request->id}/postpone", ['requested_for' => now()->addHours(2)->toDateTimeString()])->assertSessionHasErrors('requested_for');
        $this->post("/admin/shipbuilding/inspections/{$request->id}/postpone", ['requested_for' => now()->addDays(3)->toDateTimeString()])->assertSessionHasNoErrors();
        $this->assertSame('postponed', $request->fresh()->status);

        // Signing: a rejection needs a reason; a party not called cannot sign.
        $this->post("/admin/shipbuilding/inspections/{$request->id}/sign", ['party' => 'yard_qc', 'result' => 'rejected'])->assertSessionHasErrors('comments');
        $this->post("/admin/shipbuilding/inspections/{$request->id}/sign", ['party' => 'class', 'result' => 'accepted'])->assertSessionHasErrors('party');
        $this->post("/admin/shipbuilding/inspections/{$request->id}/sign", ['party' => 'yard_qc', 'result' => 'accepted'])->assertSessionHasNoErrors();
        $this->post("/admin/shipbuilding/inspections/{$request->id}/sign", ['party' => 'yard_qc', 'result' => 'accepted'])->assertSessionHasErrors('party');
        $this->post("/admin/shipbuilding/inspections/{$request->id}/cancel")->assertSessionHasErrors('status');

        // The yard records the owner's paper signature on their behalf.
        $this->post("/admin/shipbuilding/inspections/{$request->id}/sign", ['party' => 'owner', 'result' => 'accepted_with_comments', 'comments' => 'Gap at FR68'])->assertSessionHasNoErrors();
        $request->refresh();
        $this->assertSame('inspected', $request->status);
        $this->assertTrue($request->parties()->where('party', 'owner')->value('signed_on_behalf'));

        $this->get("/admin/shipbuilding/projects/{$this->project->id}/inspections")->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('shipbuilding/projects/Inspections')
                ->where('requests.0.request_no', 'IR-0001')->where('firstTime.owner.pct', 100));
    }

    public function test_a_hold_point_stops_the_package_until_every_hold_party_accepts(): void
    {
        $package = WorkPackage::factory()->planned('2026-11-01', '2026-12-31')->create(['project_id' => $this->project->id, 'hull_unit_id' => $this->block->id, 'stage' => 'block_assembly', 'discipline' => 'hull']);
        $batch = Batch::create(['work_order_id' => $package->work_order_id, 'batch_number' => 1, 'target_qty' => 1, 'status' => 'IN_PROGRESS']);
        $welding = BatchStep::create(['batch_id' => $batch->id, 'step_number' => 5, 'name' => 'Block welding', 'status' => BatchStep::STATUS_PENDING]);
        $blasting = BatchStep::create(['batch_id' => $batch->id, 'step_number' => 8, 'name' => 'Blasting to Sa 2½', 'status' => BatchStep::STATUS_PENDING]);

        // A step no ITP item holds: nothing happens.
        $welding->update(['status' => BatchStep::STATUS_IN_PROGRESS]);
        $this->assertSame(0, InspectionRequest::count());

        $blasting->update(['status' => BatchStep::STATUS_IN_PROGRESS]);
        $request = InspectionRequest::sole();
        $this->assertSame($package->id, $request->work_package_id);
        $issue = Issue::findOrFail($request->hold_issue_id);
        $this->assertTrue($issue->blocks_work_order);
        $this->assertSame(WorkOrder::STATUS_BLOCKED, $package->workOrder->fresh()->status);

        // Yard QC accepts, class rejects: still held. A re-inspection carries the hold on.
        $this->actingAs($this->admin)->post("/admin/shipbuilding/inspections/{$request->id}/sign", ['party' => 'yard_qc', 'result' => 'accepted'])->assertSessionHasNoErrors();
        ProjectMember::create(['project_id' => $this->project->id, 'user_id' => $this->surveyor->id, 'party' => 'class']);
        $this->actingAs($this->surveyor)->post("/shipbuilding-portal/projects/{$this->project->id}/inspections/{$request->id}/sign", ['party' => 'class', 'result' => 'rejected', 'comments' => 'Undercut at the erection edge'])
            ->assertSessionHasNoErrors();
        $this->assertSame(Issue::STATUS_OPEN, $issue->fresh()->status);

        $again = $this->request($this->hold, ['work_package_id' => $package->id]);
        $this->assertSame($issue->id, $again->hold_issue_id);
        app(\App\Shipbuilding\Services\InspectionService::class)->sign($again, 'yard_qc', 'accepted', null, $this->admin);
        $this->assertSame(Issue::STATUS_OPEN, $issue->fresh()->status, 'class still holds');
        app(\App\Shipbuilding\Services\InspectionService::class)->sign($again, 'class', 'accepted', null, $this->surveyor);
        $this->assertSame(Issue::STATUS_RESOLVED, $issue->fresh()->status, 'released when every hold party accepted — the owner only witnesses');
        $this->assertNotSame(WorkOrder::STATUS_BLOCKED, $package->workOrder->fresh()->status);

        // Starting the step again after the release raises nothing new.
        $blasting->update(['status' => BatchStep::STATUS_PENDING]);
        $blasting->update(['status' => BatchStep::STATUS_IN_PROGRESS]);
        $this->assertSame(2, InspectionRequest::count());
    }

    public function test_the_portal_shows_members_their_projects_and_lets_them_sign_their_own_party_only(): void
    {
        $other = Project::factory()->create(['code' => 'NB-999']);
        ProjectMember::create(['project_id' => $this->project->id, 'user_id' => $this->owner->id, 'party' => 'owner']);
        $request = $this->request($this->fitUp);
        $drawing = Drawing::factory()->create(['project_id' => $this->project->id, 'drawing_no' => 'H-210-02', 'revision' => 'C']);
        $drawing->forceFill(['status' => 'released', 'released_at' => now()])->save();

        // Members land in the portal after sign-in, and see only their projects.
        $this->assertStringEndsWith('/shipbuilding-portal', app(\App\Extension\FilterRegistry::class)->filter('auth.landing_url', null, ['user' => $this->owner]));
        $this->actingAs($this->owner)->get('/shipbuilding-portal')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('shipbuilding/portal/Index')->has('projects', 1)->where('projects.0.open', 1));
        $this->get("/shipbuilding-portal/projects/{$this->project->id}")->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('shipbuilding/portal/Project')->where('party', 'owner')->where('drawings.0.drawing_no', 'H-210-02'));
        $this->get("/shipbuilding-portal/projects/{$other->id}")->assertForbidden();
        $this->get('/admin/shipbuilding')->assertForbidden();
        $this->get('/admin/shipbuilding/projects')->assertForbidden();

        // Own party only.
        $this->post("/shipbuilding-portal/projects/{$this->project->id}/inspections/{$request->id}/sign", ['party' => 'yard_qc', 'result' => 'accepted'])->assertForbidden();
        $this->post("/shipbuilding-portal/projects/{$this->project->id}/inspections/{$request->id}/sign", ['party' => 'owner', 'result' => 'accepted'])->assertSessionHasNoErrors();
        $this->assertSame($this->owner->id, $request->parties()->where('party', 'owner')->value('signed_by_id'));

        // Non-members and ordinary users have no portal.
        $this->actingAs($this->surveyor)->get("/shipbuilding-portal/projects/{$this->project->id}")->assertForbidden();
        $this->actingAs($this->admin)->get('/shipbuilding-portal')->assertForbidden();
        $this->assertNull(app(\App\Extension\FilterRegistry::class)->filter('auth.landing_url', null, ['user' => $this->admin]));
    }

    public function test_members_and_validation(): void
    {
        $this->actingAs($this->admin);
        $this->post("/admin/shipbuilding/projects/{$this->project->id}/members", ['user_id' => $this->surveyor->id, 'party' => 'owner'])->assertSessionHasErrors('user_id');
        $this->post("/admin/shipbuilding/projects/{$this->project->id}/members", ['user_id' => $this->surveyor->id, 'party' => 'class'])->assertSessionHasNoErrors();
        $this->post("/admin/shipbuilding/projects/{$this->project->id}/members", ['user_id' => $this->surveyor->id, 'party' => 'class'])->assertSessionHasErrors('user_id');
        $member = ProjectMember::sole();
        $this->delete("/admin/shipbuilding/project-members/{$member->id}")->assertSessionHas('success');
        $this->assertSoftDeleted($member);
    }

    public function test_access_and_module_gate(): void
    {
        $operator = User::factory()->create();
        $operator->assignRole('Operator');

        $this->get('/shipbuilding-portal')->assertRedirect();
        $this->actingAs($operator)->get("/admin/shipbuilding/projects/{$this->project->id}/inspections")->assertForbidden();
        $this->actingAs($operator)->get('/shipbuilding-portal')->assertForbidden();

        ModuleRegistry::toggle([], [ShipbuildingServiceProvider::TAB]);
        $this->actingAs($this->owner)->get('/shipbuilding-portal')->assertNotFound();
        $this->actingAs($this->admin)->get('/admin/shipbuilding/itp-templates')->assertNotFound();
    }
}
