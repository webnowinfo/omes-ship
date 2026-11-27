<?php

namespace Tests\Feature\Seeders;

use App\Models\BomItem;
use App\Models\Issue;
use App\Models\Line;
use App\Models\Material;
use App\Models\MaterialLot;
use App\Models\ProductType;
use App\Models\User;
use App\Models\WorkOrder;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\Trade;
use App\Shipbuilding\Models\WorkerProfile;
use App\Shipbuilding\Models\WorkerQualification;
use App\Support\DemoDatasetRegistry;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\ShipyardDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The shipyard example tells one story: steel moving from the stockyard
 * through cutting, panels and blocks to the berth, traced by heat number.
 * The generic demo tests (backlog, horizon, customers, …) cover what every
 * example must do; these cover what only this one claims.
 */
class ShipyardDemoSeederTest extends TestCase
{
    use RefreshDatabase;

    private const LIVE = [Issue::STATUS_OPEN, Issue::STATUS_ACKNOWLEDGED];

    public function test_it_is_offered_as_an_example_company(): void
    {
        $this->assertTrue(DemoDatasetRegistry::has('shipyard'));
        $this->assertSame('Commercial shipyard', DemoDatasetRegistry::labelFor('shipyard'));
        $this->assertContains(ShipyardDemoSeeder::class, DemoDatasetRegistry::seedersFor('shipyard'));
    }

    public function test_the_onboarding_installs_the_shipyard(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole('Admin');
        DB::table('system_settings')->updateOrInsert(['key' => 'onboarding_completed'], ['value' => json_encode(false)]);

        $this->actingAs($admin)
            ->post(route('onboarding.store'), ['dataset' => 'shipyard'])
            ->assertRedirect(route('admin.dashboard'));

        $this->assertSame(
            ['BERTH', 'BLOCK', 'COATING', 'NCCUT', 'PANEL', 'PIPE', 'PRETREAT', 'SUBASM'],
            Line::orderBy('code')->pluck('code')->all(),
        );
        $this->assertSame('shipyard', json_decode(DB::table('system_settings')->where('key', 'sample_data_loaded')->value('value'), true));
        // The company needs the Shipbuilding area, which is otherwise off.
        $this->assertTrue(\App\Support\ModuleRegistry::isModuleEnabled('shipbuilding'));
    }

    public function test_the_bom_runs_four_manufactured_levels_from_ring_section_to_plate(): void
    {
        $this->seed(ShipyardDemoSeeder::class);

        // ring section → double-bottom block → panel → cut part → hull plate
        $chain = ['RING-HOLD' => 'SY-BLK-DB', 'BLK-DB' => 'SY-PANEL', 'SY_PANEL' => 'SY-PART', 'SY_PART' => 'MAT-PL-AH36-12'];

        foreach ($chain as $productCode => $materialCode) {
            $template = ProductType::where('code', $productCode)->firstOrFail()->processTemplates()->firstOrFail();
            $material = Material::where('code', $materialCode)->firstOrFail();

            $this->assertTrue(
                BomItem::where('process_template_id', $template->id)->where('material_id', $material->id)->exists(),
                "{$productCode} does not consume {$materialCode}.",
            );
        }

        // Every manufactured level explodes into the routing that makes it.
        foreach (['SY-BLK-DB', 'SY-PANEL', 'SY-PART'] as $code) {
            $material = Material::where('code', $code)->firstOrFail();
            $this->assertTrue($material->is_manufactured, "{$code} is not marked as manufactured.");
            $this->assertNotNull($material->producing_process_template_id, "{$code} has no producing routing.");
        }
    }

    public function test_every_bom_line_points_at_a_step_of_its_own_routing(): void
    {
        $this->seed(ShipyardDemoSeeder::class);

        foreach (BomItem::all() as $item) {
            $this->assertNotNull($item->template_step_id, "BOM line for material {$item->material_id} has no step.");
            $this->assertSame(
                $item->process_template_id,
                (int) DB::table('template_steps')->where('id', $item->template_step_id)->value('process_template_id'),
            );
        }
    }

    public function test_each_issue_is_filed_against_the_product_and_step_it_names(): void
    {
        $this->seed(ShipyardDemoSeeder::class);
        $contexts = ShipyardDemoSeeder::issueContexts();

        $issues = Issue::with('workOrder.productType')->whereIn('title', array_keys($contexts))->get(); // shipbuilding phases raise their own (weld defects, …)
        $this->assertCount(count($contexts), $issues);

        foreach ($issues as $issue) {
            $context = $contexts[$issue->title];
            $this->assertSame($context['product'], $issue->workOrder->productType->code, "\"{$issue->title}\" is on the wrong product.");

            $template = $issue->workOrder->productType->processTemplates()->firstOrFail();
            $this->assertTrue(
                DB::table('template_steps')->where('process_template_id', $template->id)->where('name', $context['step'])->whereNull('deleted_at')->exists(),
                "\"{$issue->title}\" names step \"{$context['step']}\", which its routing does not have.",
            );
        }
    }

    public function test_only_running_orders_are_blocked_and_each_has_a_live_issue(): void
    {
        $this->seed(ShipyardDemoSeeder::class);

        $blocked = WorkOrder::where('status', WorkOrder::STATUS_BLOCKED)->get();
        $this->assertGreaterThanOrEqual(2, $blocked->count(), 'The NDT finding and the dimensional deviation should each stop a block.');

        foreach ($blocked as $order) {
            $this->assertNull($order->completed_at, "{$order->order_no} is blocked yet completed.");
            $this->assertTrue(
                Issue::where('work_order_id', $order->id)->whereIn('status', self::LIVE)->exists(),
                "{$order->order_no} is blocked with no live issue behind it.",
            );
        }

        // Something must still be running on the berth and in the yard.
        $this->assertGreaterThan(0, WorkOrder::where('status', WorkOrder::STATUS_IN_PROGRESS)->count());
    }

    public function test_steel_without_a_3_2_certificate_is_held_in_quarantine(): void
    {
        $this->seed(ShipyardDemoSeeder::class);

        $held = MaterialLot::where('lot_number', 'HEAT-AH36-7A2350')->firstOrFail();
        $this->assertSame(MaterialLot::STATUS_QUARANTINE, $held->status);
        $this->assertNotEmpty($held->hold_reason);

        // Every other steel lot is released and carries its heat number.
        $released = MaterialLot::where('lot_number', 'like', 'HEAT-%')->where('id', '!=', $held->id)->get();
        $this->assertNotEmpty($released);
        foreach ($released as $lot) {
            $this->assertSame(MaterialLot::STATUS_RELEASED, $lot->status, "{$lot->lot_number} is not released.");
        }
    }

    public function test_the_workforce_shows_every_qualification_status(): void
    {
        $this->seed(ShipyardDemoSeeder::class);

        $statuses = WorkerQualification::with('type')->get()->map->status()->unique()->sort()->values()->all();
        $this->assertSame(collect(WorkerQualification::STATUSES)->sort()->values()->all(), $statuses);

        // Every demo worker has a trade; some come from the welding subcontractor.
        $this->assertSame(0, WorkerProfile::whereNull('trade_id')->count());
        $this->assertGreaterThan(0, WorkerProfile::whereNotNull('contractor_company_id')->count());
        $this->assertSame(WorkerProfile::count(), WorkerProfile::whereNotNull('badge_no')->count());
    }

    public function test_the_hulls_are_projects_with_milestones(): void
    {
        $this->seed(ShipyardDemoSeeder::class);

        $this->assertEqualsCanonicalizing(
            ['NB-118', 'NB-119', 'NB-121', 'NB-122', 'RP-2026-031'],
            Project::pluck('code')->all(),
        );

        foreach (Project::where('type', 'newbuild')->get() as $project) {
            $this->assertEqualsWithDelta(100.0, (float) $project->milestones()->sum('payment_pct'), 0.001, "{$project->code} payments do not add up to 100 %.");
            $this->assertSame(6, $project->milestones()->count(), "{$project->code} lacks a standard milestone.");
        }

        // NB-118's launching is forecast ten days behind plan.
        $launching = Project::where('code', 'NB-118')->first()->milestones()->where('type', 'launching')->first();
        $this->assertSame(10, $launching->slipDays());

        // The repair job is on a visiting ship, not one of the yard's newbuilds.
        $this->assertFalse(Project::where('code', 'RP-2026-031')->first()->vessel->built_by_us);
    }

    public function test_the_hull_work_orders_are_planned_work_packages(): void
    {
        $this->seed(ShipyardDemoSeeder::class);

        $project = Project::where('code', 'NB-118')->first();
        $packages = \App\Shipbuilding\Models\WorkPackage::where('project_id', $project->id)->get();
        $this->assertGreaterThan(3, $packages->count());

        // Every erection waits for something; the two ring sections erect in order.
        $erections = $packages->where('stage', 'erection');
        $this->assertGreaterThanOrEqual(2, $erections->count());
        foreach ($erections as $erection) {
            $this->assertTrue($erection->predecessorLinks()->exists(), "Erection package {$erection->id} has no predecessor.");
        }

        $analysis = app(\App\Shipbuilding\Services\CriticalPathService::class)->analyse($project);
        $this->assertFalse($analysis['cyclic']);
        $this->assertNotEmpty(collect($analysis['packages'])->where('critical', true));
    }

    public function test_the_yard_facilities_are_booked_with_one_clash_to_resolve(): void
    {
        $this->seed(ShipyardDemoSeeder::class);

        $berth = \App\Shipbuilding\Models\Facility::where('code', 'BERTH-1')->firstOrFail();
        $bookings = \App\Shipbuilding\Models\FacilityReservation::with('project')->where('facility_id', $berth->id)->get();
        $warnings = app(\App\Shipbuilding\Services\FacilityBookingService::class)->warnings($berth, $bookings);

        // NB-119 is pencilled onto Berth 1 before NB-118 launches.
        $this->assertNotEmpty($warnings);

        // Every confirmed demo booking passes the hard rules on its own.
        $service = app(\App\Shipbuilding\Services\FacilityBookingService::class);
        foreach (\App\Shipbuilding\Models\FacilityReservation::with(['facility', 'project.vessel'])->where('status', 'confirmed')->get() as $b) {
            $this->assertSame([], $service->problems(
                $b->facility, $b->project, $b->starts_at->toDateTimeString(), $b->ends_at->toDateTimeString(),
                $b->status, $b->area_m2 !== null ? (float) $b->area_m2 : null, $b->load_t !== null ? (float) $b->load_t : null, $b->id,
            ), "{$b->facility->code} for {$b->project->code} breaks a booking rule.");
        }
    }

    public function test_the_hulls_have_progress_history_and_a_trade_split(): void
    {
        $this->seed(ShipyardDemoSeeder::class);

        $project = Project::where('code', 'NB-118')->first();
        $this->assertSame(8, $project->snapshots()->count());

        $figures = app(\App\Shipbuilding\Services\ProgressService::class)->figures($project);
        $this->assertGreaterThan(0, $figures['ev']);
        $this->assertGreaterThan(0, $figures['ac']);
        $this->assertNotNull($figures['cpi']);

        // Every package's trade split adds up to its budget.
        foreach (\App\Shipbuilding\Models\WorkPackage::where('project_id', $project->id)->with('tradeHours')->get() as $p) {
            $this->assertEqualsWithDelta((float) $p->budget_hours, (float) $p->tradeHours->sum('budget_hours'), 0.2);
        }
    }

    public function test_the_hulls_are_broken_down_to_parts(): void
    {
        $this->seed(ShipyardDemoSeeder::class);

        $project = Project::where('code', 'NB-118')->first();
        $b210 = \App\Shipbuilding\Models\HullUnit::where('project_id', $project->id)->where('code', 'B210')->firstOrFail();
        $hull = \App\Shipbuilding\Models\HullUnit::where('project_id', $project->id)->where('code', 'HULL')->firstOrFail();

        // B210 sits in ring section R3, under the hull, by materialised path.
        $this->assertStringStartsWith($hull->path, $b210->path);
        $this->assertSame(18, \App\Shipbuilding\Models\Part::whereIn('hull_unit_id', \App\Shipbuilding\Models\HullUnit::inSubtreeOf($b210)->select('id'))->count());

        // The tug skips levels: its panels hang straight off the hull.
        $tug = Project::where('code', 'NB-121')->first();
        $tugHull = \App\Shipbuilding\Models\HullUnit::where('project_id', $tug->id)->where('code', 'HULL')->first();
        $this->assertSame(5, $tugHull->children()->count());

        // Work packages point at the unit they build.
        $this->assertTrue(\App\Shipbuilding\Models\WorkPackage::where('project_id', $project->id)->whereNotNull('hull_unit_id')->exists());
    }

    public function test_steel_is_traceable_and_the_quarantined_heat_cannot_be_released(): void
    {
        $this->seed(ShipyardDemoSeeder::class);

        // Every released heat lot meets its grade's certificate requirement.
        foreach (MaterialLot::where('lot_number', 'like', 'HEAT-%')->where('status', MaterialLot::STATUS_RELEASED)->get() as $lot) {
            $this->assertNull(\App\Shipbuilding\Services\SteelReleaseGuard::problem($lot), "{$lot->lot_number} is released without its certificate.");
        }

        // The quarantined heat carries the 3.1 its hold reason describes, so release stays refused.
        $held = MaterialLot::where('lot_number', 'HEAT-AH36-7A2350')->firstOrFail();
        $this->assertSame('3.1', \App\Shipbuilding\Models\SteelLotDetail::where('material_lot_id', $held->id)->value('certificate_type'));
        $this->assertStringContainsString('3.2', (string) \App\Shipbuilding\Services\SteelReleaseGuard::problem($held));
    }

    public function test_nests_are_cut_with_their_heat_and_leave_remnants(): void
    {
        $this->seed(ShipyardDemoSeeder::class);
        $project = Project::where('code', 'NB-119')->firstOrFail();
        $nests = \App\Shipbuilding\Models\Nest::where('project_id', $project->id)->get()->keyBy('nest_no');

        $this->assertSame(['cut' => 7, 'planned' => 1, 'released' => 1], $nests->countBy('status')->sortKeys()->all());

        // Every part on a cut nest is cut (or further) and carries the plate's lot.
        foreach ($nests->where('status', 'cut') as $nest) {
            foreach ($nest->nestParts()->with('part')->get() as $np) {
                $this->assertContains($np->part->status, ['cut', 'formed', 'fitted'], "{$np->part->part_no} on {$nest->nest_no}");
                $this->assertSame($nest->material_lot_id, $np->part->material_lot_id);
            }
        }

        // The bracket nest was cut from N-2101's offcut, and keeps its heat.
        $brackets = $nests['N-2103'];
        $this->assertNotNull($brackets->source_remnant_id);
        $this->assertSame('used', $brackets->sourceRemnant->status);
        $this->assertSame($nests['N-2101']->material_lot_id, $brackets->material_lot_id);
        $this->assertSame(2, \App\Shipbuilding\Models\Remnant::where('status', 'available')->count());

        // The turn of the bilge is cut and waits for forming; N-2104 waits at the machine with a plate that will pass.
        $this->assertSame('cut', \App\Shipbuilding\Models\Part::where('project_id', $project->id)->where('part_no', '210-01-001')->value('status'));
        $check = app(\App\Shipbuilding\Services\NestingService::class)->checkPlate($nests['N-2104'], 'HEAT-AH36-7A2291');
        $this->assertSame([], $check['problems']);
    }

    public function test_the_hulls_have_an_erection_sequence_drawings_and_traceable_steel(): void
    {
        $this->seed(ShipyardDemoSeeder::class);
        $nb118 = Project::where('code', 'NB-118')->firstOrFail();
        $nb119 = Project::where('code', 'NB-119')->firstOrFail();
        $erection = app(\App\Shipbuilding\Services\ErectionService::class);

        // NB-118: R1, R2 up; R3 next and free to go, R4 waits for R3; every ring's crane can lift it.
        $sequence = $erection->sequence($nb118)->keyBy('code');
        $this->assertSame(['R1', 'R2', 'R3', 'R4', 'BOW'], $erection->sequence($nb118)->pluck('code')->all());
        $this->assertNotNull($sequence['R2']->erected_at);
        $this->assertSame([], $erection->problems($sequence['R3']));
        $this->assertStringContainsString('R3', implode(' ', $erection->problems($sequence['R4'])));
        foreach ($sequence as $unit) {
            $this->assertNull($erection->craneProblem($unit, $unit->erection_crane_id), $unit->code);
        }

        // Drawings: rev C current, rev D of H-210-02 waiting on NB-119; nothing flagged yet.
        $this->assertSame(3, \App\Shipbuilding\Models\Drawing::where('project_id', $nb119->id)->where('status', 'released')->count());
        $this->assertSame('draft', \App\Shipbuilding\Models\Drawing::where('project_id', $nb119->id)->where('drawing_no', 'H-210-02')->where('revision', 'D')->value('status'));
        $this->assertSame(0, \App\Shipbuilding\Models\Part::whereNotNull('revision_flag_at')->count());

        // A heat traces forward to NB-119's double bottom, and B210 backward to its heats.
        $forward = app(\App\Shipbuilding\Services\SteelTraceabilityService::class)->forHeat('7A2291');
        $this->assertContains('P210-02', collect($forward['units'])->pluck('code'));
        $b210 = \App\Shipbuilding\Models\HullUnit::where('project_id', $nb119->id)->where('code', 'B210')->firstOrFail();
        $backward = app(\App\Shipbuilding\Services\SteelTraceabilityService::class)->forUnit($b210);
        $this->assertEqualsCanonicalizing(['7A2291', '7A2307', '8B0114'], collect($backward['heats'])->pluck('heat_no')->all());

        // The production figures have steel per week and man-hours per tonne to show.
        $kpis = app(\App\Shipbuilding\Services\ProductionKpiService::class)->forProject($nb119);
        $this->assertGreaterThan(0, collect($kpis['weeks'])->sum('cut_t'));
        $this->assertNotNull($kpis['nesting']['utilisation_pct']);
        $this->assertNotNull(collect(app(\App\Shipbuilding\Services\ProductionKpiService::class)->forProject($nb118)['by_stage'])->firstWhere('hours_per_t', '!==', null));
    }

    public function test_the_welders_have_scopes_and_the_wps_register_has_every_state(): void
    {
        $this->seed(ShipyardDemoSeeder::class);
        $welding = app(\App\Shipbuilding\Services\WeldingService::class);
        $qualification = fn (string $worker, string $type) => \App\Shipbuilding\Models\WorkerQualification::query()
            ->whereHas('worker', fn ($q) => $q->where('code', $worker))->whereHas('type', fn ($q) => $q->where('code', $type))->firstOrFail();

        $this->assertSame([], $welding->welderProblems($qualification('SY-W-001', 'WELD_9606_135')));
        $this->assertStringContainsString('lapsed', implode(' ', $welding->welderProblems($qualification('SY-W-002', 'WELD_9606_136'))));
        $this->assertStringContainsString('expired', implode(' ', $welding->welderProblems($qualification('SY-W-003', 'WELD_9606_136'))));
        $this->assertStringContainsString('scan', implode(' ', $welding->welderProblems($qualification('SY-W-004', 'WELD_9606_135'))));
        $this->assertSame('due', $welding->continuityStatus($qualification('SY-W-005', 'WELD_9606_135')->welderScope));

        $wps = \App\Shipbuilding\Models\Wps::all();
        $this->assertEqualsCanonicalizing(['approved', 'draft', 'withdrawn'], $wps->pluck('status')->unique()->values()->all());
        $this->assertSame(1, $wps->where('code', 'WPS-135-FW-01')->where('status', 'approved')->count());
        $adam = $qualification('SY-W-001', 'WELD_9606_135')->welderScope;
        $this->assertSame([], $welding->scopeVsWps($adam, $wps->where('code', 'WPS-135-BW-01')->first()));
        $this->assertNotSame([], $welding->scopeVsWps($adam, $wps->where('code', 'WPS-121-BW-01')->first()));
    }

    public function test_the_double_bottom_has_a_weld_map_with_records_and_a_repair(): void
    {
        $this->seed(ShipyardDemoSeeder::class);
        $project = Project::where('code', 'NB-119')->firstOrFail();
        $joints = \App\Shipbuilding\Models\WeldJoint::where('project_id', $project->id)->get()->keyBy('joint_no');

        $this->assertCount(15, $joints);
        $this->assertSame('accepted', $joints['W-210-02-B1']->status, 'UT-examined by the 3c demo');
        $this->assertSame('ndt_pending', $joints['W-210-03-B1']->status, 'repaired, VT accepted, then on the UT extension request');
        $this->assertSame(1, $joints['W-210-03-B1']->repair_count);
        $this->assertTrue(\App\Shipbuilding\Models\WeldRecord::where('weld_joint_id', $joints['W-210-03-B1']->id)->where('is_repair', true)->exists());
        $this->assertTrue(\App\Models\Issue::where('title', 'like', '%W-210-03-B1%')->exists());

        // The 15 mm bottom shell waits: nobody may weld the 136 FCAW WPS today.
        $this->assertSame('fitted', $joints['W-210-01-B1']->status);
        $marek = \App\Models\Worker::where('code', 'SY-W-002')->firstOrFail();
        $this->assertCount(0, app(\App\Shipbuilding\Services\WeldRecordService::class)->wpsOptions($joints['W-210-01-B1'], $marek));
        $adam = \App\Models\Worker::where('code', 'SY-W-001')->firstOrFail();
        $this->assertCount(1, app(\App\Shipbuilding\Services\WeldRecordService::class)->wpsOptions($joints['W-210-02-B3'], $adam));
    }

    public function test_ndt_found_porosity_extended_the_sample_and_a_block_is_out_of_tolerance(): void
    {
        $this->seed(ShipyardDemoSeeder::class);
        $project = Project::where('code', 'NB-119')->firstOrFail();
        $requests = \App\Shipbuilding\Models\NdtRequest::where('project_id', $project->id)->get()->keyBy('request_no');
        $joint = fn (string $no) => \App\Shipbuilding\Models\WeldJoint::where('project_id', $project->id)->where('joint_no', $no)->firstOrFail();

        $this->assertEqualsCanonicalizing(['NDT-UT-001', 'NDT-UT-002', 'NDT-MT-001'], $requests->keys()->all());
        $this->assertSame($requests['NDT-UT-001']->id, $requests['NDT-UT-002']->extension_of_id);
        $this->assertSame('repair', $joint('W-210-02-B2')->status);
        $this->assertSame('ndt_pending', $joint('W-210-03-B1')->status, 'on the extension request');
        $this->assertSame('accepted', $joint('W-210-02-F1')->status);

        $checks = \App\Shipbuilding\Models\DimensionalCheck::where('project_id', $project->id)->get()->keyBy('stage');
        $this->assertSame('accepted', $checks['panel']->result);
        $this->assertSame('rejected', $checks['block']->result);
        $this->assertTrue(\App\Shipbuilding\Models\IssueLink::whereHas('issue', fn ($q) => $q->where('title', 'like', 'Dimensional check of B210%'))->exists());
    }

    public function test_the_inspections_show_a_hold_point_a_pending_signature_and_a_reinspection(): void
    {
        $this->seed(ShipyardDemoSeeder::class);
        $project = Project::where('code', 'NB-119')->firstOrFail();
        $requests = \App\Shipbuilding\Models\InspectionRequest::where('project_id', $project->id)->with('parties', 'item')->orderBy('id')->get();

        $this->assertCount(5, $requests);
        $hold = $requests->firstWhere('item.activity', 'Block inspection before blasting');
        $this->assertNotNull($hold->hold_issue_id);
        $this->assertSame(\App\Models\Issue::STATUS_OPEN, $hold->holdIssue->status);
        $ndt = $requests->firstWhere('item.activity', 'NDT of block butts');
        $this->assertNull($ndt->parties->firstWhere('party', 'class')->result, 'waiting for the surveyor in the portal');

        $first = app(\App\Shipbuilding\Services\InspectionService::class)->firstTimeAcceptance($project);
        $this->assertSame(3, $first['owner']['asked']);
        $this->assertSame(2, $first['owner']['first_time']);

        $surveyor = User::where('username', 'jens.hansen')->firstOrFail();
        $this->assertTrue($surveyor->hasRole('Surveyor'));
        $this->assertTrue(\App\Shipbuilding\Models\ProjectMember::where('project_id', $project->id)->where('user_id', $surveyor->id)->where('party', 'class')->exists());
    }

    public function test_nb118_is_in_outfitting_with_zones_systems_and_equipment(): void
    {
        $this->seed(ShipyardDemoSeeder::class);
        $project = Project::where('code', 'NB-118')->firstOrFail();
        $equipment = \App\Shipbuilding\Models\Equipment::where('project_id', $project->id)->get()->keyBy('tag_no');

        $this->assertSame(['B110'], \App\Shipbuilding\Models\Zone::where('project_id', $project->id)->where('code', 'ER-TT')->first()->hullUnits->pluck('code')->all());
        $this->assertSame('721', $equipment['P-721-01']->system->code);
        $this->assertEqualsCanonicalizing(['ME-601-01', 'P-801-01', 'P-801-02'], $equipment->filter(fn ($e) => $e->preservationOverdue())->keys()->all());
        $this->assertTrue($equipment['BWTS-801-01']->owner_supplied);
        $this->assertSame('ordered', \App\Shipbuilding\Models\Equipment::whereHas('project', fn ($q) => $q->where('code', 'NB-119'))->where('tag_no', 'ME-601-01')->value('status'));
    }

    public function test_nb118_has_spools_cables_and_fed_installation_packages(): void
    {
        $this->seed(ShipyardDemoSeeder::class);
        $project = Project::where('code', 'NB-118')->firstOrFail();
        $spools = \App\Shipbuilding\Models\PipeSpool::where('project_id', $project->id)->get()->keyBy('spool_no');
        $service = app(\App\Shipbuilding\Services\SpoolService::class);

        // The delivered spool is ready at the station; the held one waits for its open weld.
        $this->assertSame('delivered', $spools['721-FO-001-S03']->status);
        $this->assertNull($service->installProblem($spools['721-FO-001-S03'], $spools['721-FO-001-S03']->zone));
        $this->assertNotNull($service->ndtProblem($spools['801-BW-001-S04']));

        $cables = \App\Shipbuilding\Models\Cable::where('project_id', $project->id)->get()->keyBy('cable_no');
        $this->assertSame('G-871-01', $cables['C-871-001']->toLabel());
        $this->assertSame(1, $cables['C-721-002']->endsTerminated());

        // Everything installed has its checklist, so "next status" works from where it stands.
        $engine = \App\Shipbuilding\Models\Equipment::where('project_id', $project->id)->where('tag_no', 'ME-601-01')->first();
        $this->assertArrayHasKey('alignment', $engine->install_checklist);

        $packages = \App\Shipbuilding\Models\WorkPackage::where('project_id', $project->id)->whereNotNull('quantity_source')->get()->keyBy(fn ($p) => $p->workOrder->order_no);
        $this->assertCount(3, $packages);
        $this->assertSame(5.0, (float) $packages['NB118-ER-PIPE-INST']->done_quantity);
        $this->assertSame(11.0, (float) $packages['NB118-ER-PIPE-INST']->planned_quantity);
        // System 87 now includes the shore connection cable of Phase 5a: 4 + 2 of 6 + 2 ends.
        $this->assertSame(6.0, (float) $packages['NB118-87-CABLE-TERM']->done_quantity);
        $this->assertSame(8.0, (float) $packages['NB118-87-CABLE-TERM']->planned_quantity);
    }

    public function test_nb118_commissioning_has_tests_in_every_state_and_a_punch_list(): void
    {
        $this->seed(ShipyardDemoSeeder::class);
        $project = Project::where('code', 'NB-118')->firstOrFail();
        $tests = \App\Shipbuilding\Models\SystemTest::with('system')->where('project_id', $project->id)->whereNull('campaign_id')->get();

        $this->assertEqualsCanonicalizing(['passed', 'failed', 'in_progress', 'planned', 'planned'], $tests->pluck('status')->all());
        $retest = $tests->firstWhere('status', 'in_progress');
        $this->assertSame($tests->firstWhere('status', 'failed')->id, $retest->retest_of_id);
        $this->assertSame('confirmed', $retest->inspection->status);
        $this->assertSame('accepted', $retest->inspection->parties()->where('party', 'yard_qc')->value('result'));

        // The planned generator test is held by generator No. 2 (aligned, not connected) and its open A punch item.
        $generators = $tests->first(fn ($t) => $t->system->code === '871');
        $missing = app(\App\Shipbuilding\Services\CommissioningService::class)->readiness($generators->system);
        $this->assertEqualsCanonicalizing(['punch', 'equipment'], array_column($missing, 'kind'));

        $punch = \App\Shipbuilding\Models\PunchItem::where('project_id', $project->id)->get();
        $this->assertCount(6, $punch);
        $this->assertSame(1, $punch->filter(fn ($p) => $p->overdue())->count());
        $this->assertSame('owner', $punch->firstWhere('status', 'cleared')->raised_by_party);
    }

    public function test_nb118_heads_for_delivery_with_completions_trials_and_a_dossier(): void
    {
        $this->seed(ShipyardDemoSeeder::class);
        $project = Project::where('code', 'NB-118')->firstOrFail();
        $completions = \App\Shipbuilding\Models\SystemCompletion::with('system')->get()->keyBy(fn ($c) => $c->system->code);

        $this->assertTrue($completions['631']->isComplete());
        $this->assertFalse($completions['876']->isComplete());
        $this->assertSame('maria.lund', $completions['631']->ownerSigner->username);

        $campaigns = \App\Shipbuilding\Models\TrialCampaign::withCount('tests')->where('project_id', $project->id)->get()->keyBy('kind');
        $this->assertSame(2, $campaigns['dock']->tests_count);
        $this->assertSame(7, $campaigns['sea']->tests_count);
        $this->assertSame('planned', $campaigns['sea']->status());

        $dossier = app(\App\Shipbuilding\Services\DeliveryDossierService::class);
        $this->assertCount(7, $dossier->sections($project));
        $this->assertNotEmpty($dossier->deliveryProblems($project));
    }

    public function test_reseeding_is_idempotent(): void
    {
        $this->seed(ShipyardDemoSeeder::class);
        $counts = $this->counts();

        $this->seed(ShipyardDemoSeeder::class);

        $this->assertSame($counts, $this->counts());
    }

    /** @return array<string, int> */
    private function counts(): array
    {
        return [
            'orders' => WorkOrder::count(),
            'bom' => BomItem::count(),
            'issues' => Issue::count(),
            'lots' => MaterialLot::count(),
            'steps' => DB::table('template_steps')->count(),
            'trades' => Trade::count(),
            'workers' => WorkerProfile::count(),
            'qualifications' => WorkerQualification::count(),
            'scans' => DB::table('attachments')->where('entity_type', WorkerQualification::ATTACHMENT_ENTITY)->count(),
            'vessels' => DB::table('sb_vessels')->count(),
            'projects' => Project::count(),
            'milestones' => DB::table('sb_milestones')->count(),
            'work_packages' => DB::table('sb_work_packages')->count(),
            'dependencies' => DB::table('sb_wp_dependencies')->count(),
            'facilities' => DB::table('sb_facilities')->count(),
            'bookings' => DB::table('sb_facility_reservations')->count(),
            'trade_hours' => DB::table('sb_work_package_trade_hours')->count(),
            'activities' => DB::table('employee_activities')->count(),
            'snapshots' => DB::table('sb_progress_snapshots')->count(),
            'hull_units' => DB::table('sb_hull_units')->count(),
            'parts' => DB::table('sb_parts')->count(),
            'steel_specs' => DB::table('sb_steel_specs')->count(),
            'steel_lot_details' => DB::table('sb_steel_lot_details')->count(),
            'nests' => DB::table('sb_nests')->count(),
            'nest_parts' => DB::table('sb_nest_parts')->count(),
            'remnants' => DB::table('sb_remnants')->count(),
            'part_statuses' => DB::table('sb_parts')->where('status', 'cut')->count(),
            'drawings' => DB::table('sb_drawings')->count(),
            'erection_placed' => DB::table('sb_hull_units')->whereNotNull('erection_seq')->count(),
            'wps' => DB::table('sb_wps')->count(),
            'pqrs' => DB::table('sb_pqrs')->count(),
            'welder_scopes' => DB::table('sb_welder_scopes')->count(),
            'continuity_log' => DB::table('sb_welder_continuity')->count(),
            'weld_joints' => DB::table('sb_weld_joints')->count(),
            'weld_records' => DB::table('sb_weld_records')->count(),
            'ndt_requests' => DB::table('sb_ndt_requests')->count(),
            'ndt_results' => DB::table('sb_ndt_results')->count(),
            'dimensional_points' => DB::table('sb_dimensional_points')->count(),
            'issue_links' => DB::table('sb_issue_links')->count(),
            'itp_items' => DB::table('sb_itp_items')->count(),
            'inspections' => DB::table('sb_inspection_requests')->count(),
            'members' => DB::table('sb_project_members')->count(),
            'zones' => DB::table('sb_zones')->count(),
            'systems' => DB::table('sb_systems')->count(),
            'equipment' => DB::table('sb_equipment')->count(),
            'spools' => DB::table('sb_pipe_spools')->count(),
            'cables' => DB::table('sb_cables')->count(),
            'fed_packages' => DB::table('sb_work_packages')->whereNotNull('quantity_source')->count(),
            'test_procedures' => DB::table('sb_test_procedures')->count(),
            'tests' => DB::table('sb_tests')->count(),
            'test_results' => DB::table('sb_test_results')->whereNotNull('is_passed')->count(),
            'punch' => DB::table('sb_punch_items')->count(),
            'completions' => DB::table('sb_system_completions')->count(),
            'campaigns' => DB::table('sb_trial_campaigns')->count(),
        ];
    }
}
