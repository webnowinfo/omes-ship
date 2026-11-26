<?php

namespace Tests\Feature\Shipbuilding;

use App\Models\Batch;
use App\Models\BatchStep;
use App\Models\EmployeeActivity;
use App\Models\User;
use App\Models\Worker;
use App\Models\WorkOrder;
use App\Shipbuilding\Models\ProgressSnapshot;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\Trade;
use App\Shipbuilding\Models\WorkerProfile;
use App\Shipbuilding\Models\WorkPackage;
use App\Shipbuilding\Models\WorkPackageTradeHours;
use App\Shipbuilding\Services\ProgressService;
use App\Shipbuilding\Services\TradeLoadingService;
use App\Shipbuilding\ShipbuildingServiceProvider;
use App\Support\ModuleRegistry;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Phase 1d: progress methods, earned value, snapshots, trade hours and loading. */
class ProgressTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Project $project;

    private ProgressService $progress;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-01-06 00:00:00'); // a Tuesday
        $this->seed(RolesAndPermissionsSeeder::class);
        ModuleRegistry::toggle([ShipbuildingServiceProvider::TAB]);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('Admin');
        $this->project = Project::factory()->create(['code' => 'NB-118', 'planned_start_date' => '2026-01-01', 'planned_end_date' => '2026-01-31']);
        $this->progress = app(ProgressService::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function package(array $attributes = [], string $start = '2026-01-01', string $end = '2026-01-10'): WorkPackage
    {
        return WorkPackage::factory()->planned($start, $end)->create(['project_id' => $this->project->id, 'budget_hours' => 100, ...$attributes]);
    }

    private function book(WorkPackage $p, string $from, string $to): void
    {
        EmployeeActivity::create(['worker_id' => Worker::factory()->create()->id, 'type' => 'work', 'work_order_id' => $p->work_order_id, 'starts_at' => $from, 'ends_at' => $to]);
    }

    // ── Progress per method ──────────────────────────────────────────────────

    public function test_manual_and_quantity_progress(): void
    {
        $this->assertSame(40.0, $this->progress->progressOf($this->package(['progress_pct' => 40])));
        $this->assertSame(25.0, $this->progress->progressOf($this->package(['progress_method' => 'quantity', 'quantity_unit' => 'm', 'planned_quantity' => 800, 'done_quantity' => 200])));
        $this->assertSame(100.0, $this->progress->progressOf($this->package(['progress_method' => 'quantity', 'quantity_unit' => 'm', 'planned_quantity' => 800, 'done_quantity' => 900])));
    }

    public function test_milestone_progress_is_zero_fifty_hundred(): void
    {
        $p = $this->package(['progress_method' => 'milestone']);
        $set = fn (string $status) => $p->workOrder->forceFill(['status' => $status])->saveQuietly();

        $this->assertSame(0.0, $this->progress->progressOf($p->fresh('workOrder')));
        $set(WorkOrder::STATUS_BLOCKED);
        $this->assertSame(50.0, $this->progress->progressOf($p->fresh('workOrder')));
        $set(WorkOrder::STATUS_DONE);
        $this->assertSame(100.0, $this->progress->progressOf($p->fresh('workOrder')));
    }

    public function test_steps_progress_is_weighted_by_estimated_minutes(): void
    {
        $p = $this->package(['progress_method' => 'steps']);
        $batch = Batch::factory()->create(['work_order_id' => $p->work_order_id]);
        BatchStep::factory()->create(['batch_id' => $batch->id, 'step_number' => 1, 'estimated_duration_minutes' => 300, 'status' => BatchStep::STATUS_DONE]);
        BatchStep::factory()->create(['batch_id' => $batch->id, 'step_number' => 2, 'estimated_duration_minutes' => 100, 'status' => BatchStep::STATUS_SKIPPED]);
        BatchStep::factory()->create(['batch_id' => $batch->id, 'step_number' => 3, 'estimated_duration_minutes' => 600, 'status' => BatchStep::STATUS_IN_PROGRESS]);

        $this->assertSame(40.0, $this->progress->progressOf($p));

        // With no estimates anywhere, steps count equally.
        BatchStep::where('batch_id', $batch->id)->update(['estimated_duration_minutes' => null]);
        $this->assertSame(66.67, $this->progress->progressOf($p));

        // refresh() stores it on the package.
        $this->progress->refresh($this->project);
        $this->assertSame(66.67, (float) $p->fresh()->progress_pct);
    }

    // ── Earned value ─────────────────────────────────────────────────────────

    public function test_planned_earned_and_actual_hours_with_indices(): void
    {
        $p = $this->package(['progress_pct' => 40]); // 100 h over 1–10 Jan
        $this->book($p, '2026-01-02 07:00:00', '2026-01-02 15:30:00'); // 8.5 h, before now
        $this->book($p, '2026-01-07 07:00:00', '2026-01-07 15:00:00'); // after now: not yet actual

        $f = $this->progress->figures($this->project);

        $this->assertSame(100.0, $f['budget']);
        $this->assertSame(50.0, $f['pv']);   // 5 of 10 days elapsed
        $this->assertSame(40.0, $f['ev']);
        $this->assertSame(8.5, $f['ac']);
        $this->assertSame(0.8, $f['spi']);
        $this->assertSame(4.71, $f['cpi']);
        $this->assertSame(40.0, $f['percent']);
    }

    public function test_snapshots_overwrite_their_week_and_feed_the_curve(): void
    {
        $p = $this->package(['progress_pct' => 10]);
        $this->artisan('shipbuilding:snapshot-progress')->assertSuccessful();

        $p->update(['progress_pct' => 30]);
        $this->artisan('shipbuilding:snapshot-progress')->assertSuccessful();

        $this->assertSame(1, ProgressSnapshot::count());
        $snap = ProgressSnapshot::first();
        $this->assertSame('2026-01-05', $snap->week_start->toDateString()); // Monday
        $this->assertSame(30.0, (float) $snap->earned_hours);

        // Next week: a new row; the curve shows last week's history and this week live.
        Carbon::setTestNow('2026-01-13 09:00:00');
        $p->update(['progress_pct' => 60]);
        $curve = collect($this->progress->curve($this->project))->keyBy('week');

        $this->assertNull($curve['2025-12-29']['ev'], 'No record was taken in the project\'s first week.');
        $this->assertSame(30.0, $curve['2026-01-05']['ev']);
        $this->assertSame(60.0, $curve['2026-01-12']['ev']);
        $this->assertNull($curve['2026-01-26']['ev']);
        $this->assertSame(100.0, $curve['2026-01-26']['pv']);
    }

    public function test_the_snapshot_command_skips_closed_projects_and_a_disabled_module(): void
    {
        $this->package();
        Project::factory()->create(['status' => 'completed']);

        $this->artisan('shipbuilding:snapshot-progress')->assertSuccessful();
        $this->assertSame(1, ProgressSnapshot::count());

        ModuleRegistry::toggle([], [ShipbuildingServiceProvider::TAB]);
        ProgressSnapshot::query()->delete();
        $this->artisan('shipbuilding:snapshot-progress')->assertSuccessful();
        $this->assertSame(0, ProgressSnapshot::count());
    }

    public function test_the_snapshot_is_scheduled_weekly(): void
    {
        $events = collect(app(Schedule::class)->events())->filter(fn ($e) => str_contains($e->command ?? '', 'shipbuilding:snapshot-progress'));

        $this->assertCount(1, $events);
        $this->assertSame('30 5 * * 1', $events->first()->expression);
    }

    public function test_the_project_page_carries_the_dashboard(): void
    {
        $this->package(['stage' => 'block_assembly', 'progress_pct' => 50]);
        $this->package(['stage' => 'erection'], '2026-01-11', '2026-01-20');

        $this->actingAs($this->admin)->get("/admin/shipbuilding/projects/{$this->project->id}")->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('shipbuilding/projects/Show')
                ->where('progress.budget', 200)
                ->where('progress.ev', 50)
                ->has('curve', 5)
                ->has('stages', 2)
                ->where('stages.0.stage', 'block_assembly'));

        $this->actingAs($this->admin)->post("/admin/shipbuilding/projects/{$this->project->id}/progress-snapshot")->assertSessionHas('success');
        $this->assertSame(1, ProgressSnapshot::where('project_id', $this->project->id)->count());
    }

    // ── Trade hours and loading ──────────────────────────────────────────────

    public function test_trade_hours_crud_and_one_line_per_trade(): void
    {
        $p = $this->package();
        $welder = Trade::factory()->create(['name' => 'Welder']);
        $url = "/admin/shipbuilding/work-packages/{$p->id}/trade-hours";

        $this->actingAs($this->admin)->post($url, ['trade_id' => $welder->id, 'budget_hours' => 60])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post($url, ['trade_id' => $welder->id, 'budget_hours' => 10])->assertSessionHasErrors('trade_id');
        $this->actingAs($this->admin)->post($url, ['trade_id' => 999999, 'budget_hours' => -1])->assertSessionHasErrors(['trade_id', 'budget_hours']);

        $line = WorkPackageTradeHours::firstOrFail();
        $this->actingAs($this->admin)->put("{$url}/{$line->id}", ['trade_id' => $welder->id, 'budget_hours' => 70])->assertSessionHasNoErrors();
        $this->assertSame(70.0, (float) $line->fresh()->budget_hours);

        $other = $this->package();
        $this->actingAs($this->admin)->delete("/admin/shipbuilding/work-packages/{$other->id}/trade-hours/{$line->id}")->assertNotFound();
        $this->actingAs($this->admin)->delete("{$url}/{$line->id}")->assertSessionHas('success');
        $this->assertSoftDeleted('sb_work_package_trade_hours', ['id' => $line->id]);

        // The trade is free again once its line is in the trash.
        $this->actingAs($this->admin)->post($url, ['trade_id' => $welder->id, 'budget_hours' => 5])->assertSessionHasNoErrors();
    }

    public function test_loading_spreads_demand_over_the_planned_days_against_headcount(): void
    {
        $welder = Trade::factory()->create(['name' => 'Welder']);
        // 140 h over 14 days (5–18 Jan) = 10 h a day → 70 h in each of the two weeks.
        $p = $this->package([], '2026-01-05', '2026-01-18');
        WorkPackageTradeHours::create(['work_package_id' => $p->id, 'trade_id' => $welder->id, 'budget_hours' => 140]);
        WorkerProfile::factory()->count(2)->create(['trade_id' => $welder->id]);

        $result = app(TradeLoadingService::class)->weekly(CarbonImmutable::parse('2026-01-05'), 3, 40);

        $this->assertSame(['2026-01-05', '2026-01-12', '2026-01-19'], $result['weeks']);
        $row = $result['trades'][0];
        $this->assertSame([2, 80.0], [$row['workers'], $row['capacity']]);
        $this->assertSame([70.0, 70.0, 0.0], $row['demand']);

        $this->actingAs($this->admin)->get('/admin/shipbuilding/resource-loading?from=2026-01-05&weeks=8&hours_per_worker=30')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('shipbuilding/resource-loading/Index')
                ->has('weeks', 8)->where('trades.0.capacity', 60));
    }

    public function test_access_and_module_gate(): void
    {
        $operator = User::factory()->create();
        $operator->assignRole('Operator');

        $this->actingAs($operator)->get('/admin/shipbuilding/resource-loading')->assertForbidden();
        $this->actingAs($operator)->post("/admin/shipbuilding/projects/{$this->project->id}/progress-snapshot")->assertForbidden();

        ModuleRegistry::toggle([], [ShipbuildingServiceProvider::TAB]);
        $this->actingAs($this->admin)->get('/admin/shipbuilding/resource-loading')->assertNotFound();
    }
}
