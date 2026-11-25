<?php

namespace Tests\Feature\Shipbuilding;

use App\Models\EmployeeActivity;
use App\Models\Line;
use App\Models\ProductType;
use App\Models\User;
use App\Models\Worker;
use App\Models\WorkOrder;
use App\Shipbuilding\Models\Milestone;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\WorkPackage;
use App\Shipbuilding\Models\WpDependency;
use App\Shipbuilding\Services\CriticalPathService;
use App\Shipbuilding\Services\JobCard;
use App\Shipbuilding\ShipbuildingServiceProvider;
use App\Support\ModuleRegistry;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Phase 1b: work packages, dependencies, critical path, Gantt and job card. */
class WorkPackagesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-01-02 08:00:00');
        $this->seed(RolesAndPermissionsSeeder::class);
        ModuleRegistry::toggle([ShipbuildingServiceProvider::TAB]);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('Admin');
        $this->project = Project::factory()->create(['code' => 'NB-118']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function packagePayload(array $overrides = []): array
    {
        return [
            'order_no' => 'NB118-B210-ASSY', 'description' => 'Assemble double-bottom block B210',
            'line_id' => Line::factory()->create()->id, 'product_type_id' => ProductType::factory()->create()->id,
            'stage' => 'block_assembly', 'discipline' => 'hull',
            'planned_start_at' => '2026-02-02', 'planned_end_at' => '2026-02-20',
            'budget_hours' => 1200, 'steel_weight_t' => 86.5, 'progress_method' => 'manual', 'progress_pct' => 10,
            ...$overrides,
        ];
    }

    /** A → B (FS), A → C (FS), B → D, C → D: A, B, D critical; C has two days' float. */
    private function network(): array
    {
        $p = fn (string $start, string $end) => WorkPackage::factory()->planned($start, $end)->create(['project_id' => $this->project->id]);
        $a = $p('2026-01-05', '2026-01-09'); // 5 d
        $b = $p('2026-01-10', '2026-01-12'); // 3 d
        $c = $p('2026-01-10', '2026-01-10'); // 1 d
        $d = $p('2026-01-13', '2026-01-14'); // 2 d
        foreach ([[$a, $b], [$a, $c], [$b, $d], [$c, $d]] as [$from, $to]) {
            WpDependency::create(['predecessor_id' => $from->id, 'successor_id' => $to->id, 'type' => 'FS', 'lag_days' => 0]);
        }

        return [$a, $b, $c, $d];
    }

    // ── Create, update, delete ───────────────────────────────────────────────

    public function test_creating_a_package_creates_its_work_order(): void
    {
        $this->actingAs($this->admin)
            ->post("/admin/shipbuilding/projects/{$this->project->id}/work-packages", $this->packagePayload())
            ->assertSessionHasNoErrors()->assertSessionHas('success');

        $package = WorkPackage::with('workOrder')->firstOrFail();
        $this->assertSame($this->project->id, $package->project_id);
        $this->assertSame('NB118-B210-ASSY', $package->workOrder->order_no);
        $this->assertSame(1.0, (float) $package->workOrder->planned_qty);
        $this->assertSame('2026-02-02', $package->workOrder->planned_start_at->toDateString());
        $this->assertSame('2026-02-20', $package->workOrder->planned_end_at->toDateString());
        $this->assertSame(WorkOrder::STATUS_PENDING, $package->workOrder->status);
    }

    public function test_a_one_day_package_is_accepted(): void
    {
        $this->actingAs($this->admin)
            ->post("/admin/shipbuilding/projects/{$this->project->id}/work-packages", $this->packagePayload(['planned_end_at' => '2026-02-02']))
            ->assertSessionHasNoErrors();
    }

    public function test_package_validation(): void
    {
        WorkOrder::factory()->create(['order_no' => 'TAKEN']);

        $this->actingAs($this->admin)
            ->post("/admin/shipbuilding/projects/{$this->project->id}/work-packages", $this->packagePayload([
                'order_no' => 'TAKEN', 'stage' => 'party', 'planned_end_at' => '2026-01-01', 'progress_method' => 'quantity',
            ]))
            ->assertSessionHasErrors(['order_no', 'stage', 'planned_end_at', 'quantity_unit', 'planned_quantity']);
    }

    public function test_updating_moves_the_work_order_dates(): void
    {
        $this->actingAs($this->admin)->post("/admin/shipbuilding/projects/{$this->project->id}/work-packages", $this->packagePayload());
        $package = WorkPackage::firstOrFail();

        $this->actingAs($this->admin)->put("/admin/shipbuilding/work-packages/{$package->id}", $this->packagePayload([
            'planned_start_at' => '2026-03-02', 'planned_end_at' => '2026-03-20', 'progress_method' => 'quantity',
            'quantity_unit' => 't', 'planned_quantity' => 86.5, 'done_quantity' => 20, 'progress_pct' => 99,
        ]))->assertSessionHasNoErrors();

        $package->refresh()->load('workOrder');
        $this->assertSame('2026-03-02', $package->workOrder->planned_start_at->toDateString());
        $this->assertSame('quantity', $package->progress_method);
        // By quantity, progress is done ÷ planned — the typed 99 % is ignored.
        $this->assertSame(23.12, (float) $package->progress_pct);
    }

    public function test_deleting_an_untouched_package_takes_its_order_and_links(): void
    {
        [$a, $b] = $this->network();

        $this->actingAs($this->admin)->delete("/admin/shipbuilding/work-packages/{$a->id}")
            ->assertRedirect("/admin/shipbuilding/projects/{$this->project->id}/work-packages");

        $this->assertSoftDeleted('sb_work_packages', ['id' => $a->id]);
        $this->assertSoftDeleted('work_orders', ['id' => $a->work_order_id]);
        $this->assertSame(2, WpDependency::count(), 'Only the links of B, C → D remain.');
    }

    public function test_a_started_package_cannot_be_deleted(): void
    {
        $package = WorkPackage::factory()->create(['project_id' => $this->project->id]);
        $package->workOrder->forceFill(['status' => WorkOrder::STATUS_IN_PROGRESS])->saveQuietly();

        $this->actingAs($this->admin)->delete("/admin/shipbuilding/work-packages/{$package->id}")
            ->assertSessionHasErrors('work_package');
        $this->assertNotSoftDeleted('sb_work_packages', ['id' => $package->id]);
    }

    // ── Dependencies ─────────────────────────────────────────────────────────

    public function test_dependencies_refuse_self_duplicates_other_projects_and_loops(): void
    {
        [$a, $b, $c, $d] = $this->network();
        $foreign = WorkPackage::factory()->create();
        $url = fn (WorkPackage $succ) => "/admin/shipbuilding/work-packages/{$succ->id}/dependencies";

        $this->actingAs($this->admin)->post($url($a), ['predecessor_id' => $a->id, 'type' => 'FS'])->assertSessionHasErrors('predecessor_id');
        $this->actingAs($this->admin)->post($url($b), ['predecessor_id' => $a->id, 'type' => 'FS'])->assertSessionHasErrors('predecessor_id');
        $this->actingAs($this->admin)->post($url($a), ['predecessor_id' => $foreign->id, 'type' => 'FS'])->assertSessionHasErrors('predecessor_id');
        $this->actingAs($this->admin)->post($url($a), ['predecessor_id' => $d->id, 'type' => 'FS'])->assertSessionHasErrors('predecessor_id'); // D → A closes A→B→D

        $this->actingAs($this->admin)->post($url($c), ['predecessor_id' => $b->id, 'type' => 'SS', 'lag_days' => 1])->assertSessionHasNoErrors();
        $this->assertSame(5, WpDependency::count());

        $this->actingAs($this->admin)->post($url($c), ['predecessor_id' => $b->id, 'type' => 'XX', 'lag_days' => 999])
            ->assertSessionHasErrors(['type', 'lag_days']);
    }

    public function test_removing_a_dependency(): void
    {
        [$a, $b] = $this->network();
        $link = WpDependency::where('predecessor_id', $a->id)->where('successor_id', $b->id)->first();
        $other = WorkPackage::factory()->create(['project_id' => $this->project->id]);

        $this->actingAs($this->admin)->delete("/admin/shipbuilding/work-packages/{$other->id}/dependencies/{$link->id}")->assertNotFound();
        $this->actingAs($this->admin)->delete("/admin/shipbuilding/work-packages/{$b->id}/dependencies/{$link->id}")->assertSessionHas('success');
        $this->assertSoftDeleted('sb_wp_dependencies', ['id' => $link->id]);
    }

    // ── Critical path ────────────────────────────────────────────────────────

    public function test_critical_path_on_a_known_network(): void
    {
        [$a, $b, $c, $d] = $this->network();

        $result = app(CriticalPathService::class)->analyse($this->project);
        $cpm = $result['packages'];

        $this->assertSame('2026-01-14', $result['finish']);
        $this->assertSame([0, 0, 2, 0], [$cpm[$a->id]['float_days'], $cpm[$b->id]['float_days'], $cpm[$c->id]['float_days'], $cpm[$d->id]['float_days']]);
        $this->assertSame([true, true, false, true], [$cpm[$a->id]['critical'], $cpm[$b->id]['critical'], $cpm[$c->id]['critical'], $cpm[$d->id]['critical']]);
        $this->assertSame('2026-01-12', $cpm[$c->id]['ls']);
        $this->assertSame(0, $cpm[$d->id]['conflict_days']);
    }

    public function test_a_plan_that_contradicts_its_links_is_flagged(): void
    {
        [, $b] = $this->network();
        // Plan B to start two days before A has finished.
        $b->workOrder->forceFill(['planned_start_at' => '2026-01-08 00:00:00', 'planned_end_at' => '2026-01-10 23:59:59'])->saveQuietly();

        $cpm = app(CriticalPathService::class)->analyse($this->project)['packages'];

        $this->assertSame(2, $cpm[$b->id]['conflict_days']);
        $this->assertSame('2026-01-10', $cpm[$b->id]['es']);
    }

    public function test_start_to_start_lag_and_unscheduled_packages(): void
    {
        [$a] = $this->network();
        $e = WorkPackage::factory()->planned('2026-01-05', '2026-01-06')->create(['project_id' => $this->project->id]);
        WpDependency::create(['predecessor_id' => $a->id, 'successor_id' => $e->id, 'type' => 'SS', 'lag_days' => 2]);
        $undated = WorkPackage::factory()->create(['project_id' => $this->project->id]);
        $undated->workOrder->forceFill(['planned_start_at' => null, 'planned_end_at' => null])->saveQuietly();

        $result = app(CriticalPathService::class)->analyse($this->project);

        $this->assertSame('2026-01-07', $result['packages'][$e->id]['es']);
        $this->assertSame([$undated->id], $result['unscheduled']);
    }

    // ── Pages, rows, job card ────────────────────────────────────────────────

    public function test_rows_carry_float_and_booked_hours(): void
    {
        [$a, , $c] = $this->network();
        $worker = Worker::factory()->create();
        EmployeeActivity::create(['worker_id' => $worker->id, 'type' => 'work', 'work_order_id' => $a->work_order_id,
            'starts_at' => '2026-01-05 07:00:00', 'ends_at' => '2026-01-05 15:30:00']);

        $rows = $this->actingAs($this->admin)->getJson("/admin/shipbuilding/projects/{$this->project->id}/work-packages/rows")
            ->assertOk()->assertJsonPath('total', 4)->json('data');
        $byId = collect($rows)->keyBy('id');

        $this->assertSame(8.5, $byId[$a->id]['booked_hours']);
        $this->assertTrue($byId[$a->id]['cpm']['critical']);
        $this->assertSame(2, $byId[$c->id]['cpm']['float_days']);

        $this->actingAs($this->admin)->getJson("/admin/shipbuilding/projects/{$this->project->id}/work-packages/rows?filters[critical][eq]=false")
            ->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $c->id);
    }

    public function test_the_pages_render(): void
    {
        [$a] = $this->network();
        Milestone::factory()->create(['project_id' => $this->project->id, 'planned_date' => '2026-01-14']);

        $this->actingAs($this->admin)->get("/admin/shipbuilding/projects/{$this->project->id}/work-packages")->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('shipbuilding/projects/WorkPackages')
                ->where('summary.count', 4)->where('summary.critical', 3));

        $this->actingAs($this->admin)->get("/admin/shipbuilding/projects/{$this->project->id}/gantt")->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('shipbuilding/projects/Gantt')
                ->has('packages', 4)->has('links', 4)->has('milestones', 1)->where('finish', '2026-01-14'));

        $this->actingAs($this->admin)->get("/admin/shipbuilding/work-packages/{$a->id}")->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('shipbuilding/work-packages/Show')
                ->has('successors', 2)->has('predecessors', 0)->has('candidates', 3));
    }

    public function test_the_job_card_shows_only_for_work_packages(): void
    {
        $package = WorkPackage::factory()->create(['project_id' => $this->project->id, 'budget_hours' => 8]);
        EmployeeActivity::create(['worker_id' => Worker::factory()->create()->id, 'type' => 'work', 'work_order_id' => $package->work_order_id,
            'starts_at' => '2026-01-05 07:00:00', 'ends_at' => '2026-01-05 17:00:00']);

        $card = JobCard::forWorkOrder($package->work_order_id);
        $this->assertStringContainsString('NB-118', $card['title']);
        $this->assertStringContainsString('over budget', $card['metric']);

        $this->assertNull(JobCard::forWorkOrder(WorkOrder::factory()->create()->id));
    }

    public function test_access_and_module_gate(): void
    {
        $operator = User::factory()->create();
        $operator->assignRole('Operator');
        $package = WorkPackage::factory()->create(['project_id' => $this->project->id]);

        $this->actingAs($operator)->get("/admin/shipbuilding/projects/{$this->project->id}/gantt")->assertForbidden();
        $this->actingAs($operator)->delete("/admin/shipbuilding/work-packages/{$package->id}")->assertForbidden();

        ModuleRegistry::toggle([], [ShipbuildingServiceProvider::TAB]);
        $this->actingAs($this->admin)->get("/admin/shipbuilding/work-packages/{$package->id}")->assertNotFound();
        $this->assertNull(app(\App\Extension\HookRegistry::class)->render('display.operator.work_order.sections', ['workOrderId' => $package->work_order_id])[0] ?? null);
    }
}
