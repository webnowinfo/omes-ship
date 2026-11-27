<?php

namespace Database\Seeders;

use App\Enums\RevisionLifecycle;
use App\Enums\Tier;
use App\Models\Attachment;
use App\Models\BomItem;
use App\Models\Company;
use App\Models\Customer;
use App\Models\EmployeeActivity;
use App\Models\InspectionPlan;
use App\Models\Issue;
use App\Models\IssueType;
use App\Models\Line;
use App\Models\MaintenanceEvent;
use App\Models\MaintenanceSchedule;
use App\Models\Material;
use App\Models\MaterialLot;
use App\Models\MaterialType;
use App\Models\OeeRecord;
use App\Models\ProcessSegment;
use App\Models\ProcessTemplate;
use App\Models\ProductRevision;
use App\Models\ProductType;
use App\Models\Shift;
use App\Models\Tool;
use App\Models\User;
use App\Models\Worker;
use App\Models\WorkOrder;
use App\Models\WorkOrderPlacement;
use App\Models\Workstation;
use App\Shipbuilding\Models\Drawing;
use App\Shipbuilding\Models\Facility;
use App\Shipbuilding\Models\FacilityReservation;
use App\Shipbuilding\Models\HullUnit;
use App\Shipbuilding\Models\Part;
use App\Shipbuilding\Models\Pqr;
use App\Shipbuilding\Models\ProgressSnapshot;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\QualificationType;
use App\Shipbuilding\Models\SteelLotDetail;
use App\Shipbuilding\Models\SteelSpec;
use App\Shipbuilding\Models\Trade;
use App\Shipbuilding\Models\UnitLevel;
use App\Shipbuilding\Models\Vessel;
use App\Shipbuilding\Models\VesselType;
use App\Shipbuilding\Models\WelderContinuity;
use App\Shipbuilding\Models\WelderScope;
use App\Shipbuilding\Models\WorkerProfile;
use App\Shipbuilding\Models\WorkerQualification;
use App\Shipbuilding\Models\WorkPackage;
use App\Shipbuilding\Models\WorkPackageTradeHours;
use App\Shipbuilding\Models\WpDependency;
use App\Shipbuilding\Models\Wps;
use App\Shipbuilding\Services\HullUnitService;
use App\Shipbuilding\Services\ProgressService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

/**
 * Demo data for a commercial shipyard building steel hulls block by block.
 *
 * Unlike every other example company, nothing here is made in hundreds: the
 * plant turns plate into cut parts, parts into panels and web frames, those
 * into hull blocks, and blocks into ring sections on the building berth. Short
 * cycles at the front of the yard (cutting, panels, pipe spools), multi-week
 * jobs at the back (block assembly, coating, erection).
 *
 * What it covers, and why each matters on a screen:
 *
 *  - Eight shops in the order steel moves through the yard, 25 stations
 *  - Three hulls in build — two sister cargo ships (NB-118, NB-119) and a
 *    32 m harbour tug (NB-121) — plus the next contract (NB-122) in the backlog
 *  - A four-level manufactured BOM: ring section → hull block → stiffened panel
 *    → cut plate part → hull plate. The tug skips the block level and is built
 *    as one unit, because small hulls are
 *  - Heat-numbered steel lots, one held in quarantine for a missing 3.2
 *    certificate, and incoming inspection plans for plate, profiles, welding
 *    consumables and coatings
 *  - Problems the yard actually stops for: NDT indications, a block out of
 *    tolerance at the erection butt, worn plasma consumables, a crane fault,
 *    hot work without a gas-free certificate
 *  - Drawing revisions on the blocks, so the revision a block is built to is
 *    visible
 *
 * Run with: `php artisan db:seed --class=ShipyardDemoSeeder`
 *
 * Upsert-safe throughout, so it can be re-run on top of itself.
 */
class ShipyardDemoSeeder extends Seeder
{
    use \Database\Seeders\Concerns\PlansStartedWorkInThePast;

    /** Order numbers this seeder owns. */
    private const ORDER_PREFIX = 'WO-SY-';

    public function run(): void
    {
        $this->seedIssueTypes();
        $lines = $this->seedLines();
        $workstations = $this->seedWorkstations($lines);
        $productTypes = $this->seedProductTypes();
        $templates = $this->seedProcessTemplates($productTypes, $workstations);
        $users = $this->seedUsers($lines);
        $customers = $this->seedCustomers();
        $this->seedWorkOrders($productTypes, $lines, $customers);
        $this->seedMultiLinePlacements($lines);
        $this->seedShifts($lines);
        $materials = $this->seedMaterials($templates);
        $this->seedBom($templates, $materials);
        $this->seedProductRevisions($productTypes, $templates, $users);
        $this->seedMaterialLots($materials);
        $this->seedIssues($lines, $users);
        $this->seedProcessSegments();
        $tools = $this->seedTools();
        $this->seedMaintenanceSchedulesAndEvents($lines, $workstations, $tools);
        $this->seedInspectionPlans($materials);
        $this->seedOeeRecords($lines);
        $this->seedWorkforce();
        $this->seedProjects();
        $this->seedWorkPackages();
        $this->seedFacilities();
        $this->seedProgress();
        $this->seedHull();
        $this->seedSteel();
        $this->seedNests();
        $this->seedErectionAndDrawings();
        $this->seedWelding();
        $this->seedWelds();
        $this->seedNdtAndDimensional();
        $this->seedInspections();
        $this->seedOutfitting();
        $this->seedPipingAndCables();
        $this->seedCommissioning();
        $this->seedDelivery();
    }

    // ── System completion and trials (Shipbuilding Phase 5b) ─────────────────

    /**
     * NB-118 towards delivery:
     *  - propeller and shafting (631) is mechanically complete — signed by the
     *    yard and countersigned by the owner in the portal;
     *  - the shore connection (876) is mechanically complete on the yard's
     *    side and waits for the owner's countersignature (portal: maria.lund);
     *  - the dock trial (main engine, inclining) and the sea trials (speed,
     *    endurance, crash stop, turning circle, anchoring, steering gear,
     *    noise and vibration) are planned as campaigns with their trial items,
     *    on a new system "1 Ship general — trials and performance";
     *  - the dossier page shows every section's gaps; delivery is still far.
     */
    private function seedDelivery(): void
    {
        $project = Project::where('code', 'NB-118')->first();
        if (! $project || \App\Shipbuilding\Models\TrialCampaign::where('project_id', $project->id)->exists()) {
            return;
        }
        $system = fn (string $c) => \App\Shipbuilding\Models\ShipSystem::where('project_id', $project->id)->where('code', $c)->first();
        if (! $system('631') || ! $system('876')) {
            return;
        }
        $yard = User::where('username', 'krzysztof.wojcik')->first() ?? User::orderBy('id')->first();
        $owner = User::where('username', 'maria.lund')->first() ?? $yard;
        $completion = app(\App\Shipbuilding\Services\CompletionService::class);

        $mc = $completion->signYard($system('631'), 'mechanical_completion', $yard, 'Shafting, stern tube and propeller complete; MCC-GEN passed.');
        $completion->signOwner($mc, $owner);
        $mc->forceFill(['signed_at' => now()->subDays(5)->setTime(15, 0), 'owner_signed_at' => now()->subDays(4)->setTime(10, 0)])->save();
        $completion->signYard($system('876'), 'mechanical_completion', $yard, 'Box and shore cable installed and connected.')
            ->forceFill(['signed_at' => now()->subDays(1)->setTime(16, 0)])->save();

        // Trial procedures: what each trial item checks.
        $procedures = [];
        foreach ([
            'DT-ME' => ['Main engine dock trial', 'dock_trial', [['Start from the bridge, ECR and local stand', 'boolean'], ['Exhaust temperature spread at 50 % load', 'number', '°C', null, 40], ['Shutdowns and slowdowns tested', 'boolean']]],
            'IT-01' => ['Inclining test', 'inclining', [['Weights and pendulums as per the procedure', 'boolean'], ['Metacentric height GM', 'number', 'm', 0.15, null]]],
            'ST-SPEED' => ['Speed trial', 'sea_trial', [['Speed at 85 % MCR, mean of double runs', 'number', 'kn', 13.5, null], ['Sea state and wind recorded', 'text']]],
            'ST-ENDUR' => ['Endurance trial', 'sea_trial', [['Four hours at 100 % MCR without alarms', 'boolean'], ['Fuel consumption at 85 % MCR', 'number', 'g/kWh', null, 175]]],
            'ST-CRASH' => ['Crash stop', 'sea_trial', [['Full ahead to full astern: stopping distance', 'number', 'm', null, 1200], ['Time to stop', 'number', 's', null, 300]]],
            'ST-TURN' => ['Turning circle', 'sea_trial', [['Tactical diameter, port', 'number', 'm', null, 600], ['Tactical diameter, starboard', 'number', 'm', null, 600]]],
            'ST-ANCHOR' => ['Anchoring trial', 'sea_trial', [['Drop and heave each anchor at 3 shackles', 'boolean'], ['Mean hoisting speed', 'number', 'm/min', 9, null]]],
            'ST-STEER' => ['Steering gear trial', 'sea_trial', [['Hard over to hard over, one pump', 'number', 's', null, 28], ['Emergency steering from the steering gear room', 'boolean']]],
            'ST-NOISE' => ['Noise and vibration measurements', 'sea_trial', [['Noise in cabins', 'number', 'dB(A)', null, 60], ['Vibration on the bridge deck', 'number', 'mm/s', null, 6]]],
        ] as $code => [$title, $stage, $items]) {
            $procedures[$code] = \App\Shipbuilding\Models\TestProcedure::firstOrCreate(['code' => $code, 'revision' => 'A'], ['title' => $title, 'stage' => $stage, 'is_active' => true]);
            if (! $procedures[$code]->items()->exists()) {
                foreach ($items as $i => $item) {
                    \App\Shipbuilding\Models\TestProcedureItem::create([
                        'test_procedure_id' => $procedures[$code]->id, 'sort_order' => 10 * ($i + 1), 'description' => $item[0], 'value_type' => $item[1],
                        'unit' => $item[2] ?? null, 'min' => $item[3] ?? null, 'max' => $item[4] ?? null, 'witness_owner' => true, 'witness_class' => true,
                    ]);
                }
            }
        }

        $ship = \App\Shipbuilding\Models\ShipSystem::firstOrCreate(['project_id' => $project->id, 'code' => '1'], ['name' => 'Ship general — trials and performance', 'discipline' => 'other', 'commissioning_order' => 90]);
        $service = app(\App\Shipbuilding\Services\CommissioningService::class);
        foreach ([
            ['dock', 'Dock trial', 14, 15, [['DT-ME', '601'], ['IT-01', '1']], 'Main engine and auxiliaries at the quay, then the inclining test.'],
            ['sea', 'Sea trials 1 — Baltic', 30, 33, [['ST-SPEED', '1'], ['ST-ENDUR', '1'], ['ST-CRASH', '1'], ['ST-TURN', '1'], ['ST-ANCHOR', '1'], ['ST-STEER', '1'], ['ST-NOISE', '1']], 'Owner and class on board; crew of the yard.'],
        ] as [$kind, $name, $from, $to, $items, $notes]) {
            $campaign = \App\Shipbuilding\Models\TrialCampaign::create([
                'project_id' => $project->id, 'kind' => $kind, 'name' => $name, 'notes' => $notes,
                'planned_start' => now()->addDays($from)->toDateString(), 'planned_end' => now()->addDays($to)->toDateString(),
            ]);
            foreach ($items as $n => [$code, $sfi]) {
                $target = $sfi === '1' ? $ship : $system($sfi);
                if ($target) {
                    $service->create($project, $target, $procedures[$code], now()->addDays($from)->addHours(8 + 2 * $n)->toDateTimeString(), null, $campaign->id);
                }
            }
        }
    }

    // ── Test procedures, system tests, punch list (Shipbuilding Phase 5a) ────

    /**
     * Commissioning starts on NB-118:
     *  - procedures for the mechanical completion check and the harbour tests
     *    of fuel oil transfer, generator sets and shore connection, the last
     *    three witnessed through the commissioning ITP (yard, owner, class);
     *  - propeller and shafting (631) passed its mechanical completion check;
     *  - the shore connection (876, new: box and cable, all connected) failed
     *    its harbour test on phase rotation; the retest is in progress with
     *    the witnesses called and yard QC signed;
     *  - the generator and fuel oil transfer tests are planned, and their
     *    readiness lists what is still missing (generator No. 2 not connected,
     *    pump cables not tested);
     *  - six punch items across A/B/C, one cleared and waiting for the owner
     *    to verify it in the portal, one overdue.
     */
    private function seedCommissioning(): void
    {
        $project = Project::where('code', 'NB-118')->first();
        if (! $project || \App\Shipbuilding\Models\TestProcedure::where('code', 'HAT-721')->exists()) {
            return;
        }
        $system = fn (string $c) => \App\Shipbuilding\Models\ShipSystem::where('project_id', $project->id)->where('code', $c)->first();
        if (! $system('871') || ! $system('631')) {
            return;
        }
        $yard = User::where('username', 'krzysztof.wojcik')->first() ?? User::orderBy('id')->first();
        $service = app(\App\Shipbuilding\Services\CommissioningService::class);

        // The commissioning ITP: yard, owner and class witness the harbour tests.
        $itp = \App\Shipbuilding\Models\ItpTemplate::firstOrCreate(['code' => 'ITP-COMM'], ['name' => 'Commissioning and harbour tests', 'stage' => 'testing', 'discipline' => 'machinery', 'is_active' => true]);
        $witness = \App\Shipbuilding\Models\ItpItem::firstOrCreate(['itp_template_id' => $itp->id, 'activity' => 'Harbour acceptance test'], [
            'sort_order' => 10, 'reference' => 'Class rules Pt.4 Ch.1', 'acceptance_criteria' => 'Test procedure items passed', 'yard_qc' => 'W', 'owner' => 'W', 'class' => 'W', 'notice_hours' => 24,
        ]);

        $procedures = [];
        foreach ([
            'MCC-GEN' => ['Mechanical completion check', 'mc_check', null, false, [
                ['Piping supported, flanges torque-marked, spools tagged', 'boolean'], ['Cables glanded, marked and secured', 'boolean'],
                ['Equipment holding-down bolts torque-marked', 'boolean'], ['Area clean, temporary supports removed', 'boolean'],
            ]],
            'HAT-721' => ['Fuel oil transfer system — harbour acceptance test', 'harbour_test', 'Fuel oil transfer', true, [
                ['Start and stop both pumps locally and from the engine control room', 'boolean'],
                ['Discharge pressure at rated flow', 'number', 'bar', 4, 6, false, true],
                ['Motor current at rated flow', 'number', 'A', null, 28],
                ['Settling tank high-level alarm and pump trip', 'boolean', null, null, null, true],
                ['Leaks at flanges, glands and valves', 'text'],
            ]],
            'HAT-871' => ['Generator sets — harbour acceptance test', 'harbour_test', 'Generator', true, [
                ['Start, stop and emergency stop', 'boolean'], ['Voltage at no load', 'number', 'V', 418, 462, false, true],
                ['Frequency at no load', 'number', 'Hz', 59.5, 60.5], ['Load test 100 % for one hour', 'boolean', null, null, null, true, true],
                ['Parallel operation and load sharing', 'boolean', null, null, null, true, true],
            ]],
            'HAT-876' => ['Shore connection — harbour acceptance test', 'harbour_test', 'Shore connection', true, [
                ['Phase rotation indicator shows correct sequence', 'boolean', null, null, null, false, true],
                ['Insulation resistance of the shore cable', 'number', 'MΩ', 1, null],
                ['Interlock: shore breaker cannot close with generators on the busbar', 'boolean', null, null, null, true, true],
                ['Voltage on the main switchboard from shore', 'number', 'V', 418, 462],
            ]],
        ] as $code => [$title, $stage, $kind, $witnessed, $items]) {
            $procedures[$code] = \App\Shipbuilding\Models\TestProcedure::create([
                'code' => $code, 'revision' => 'A', 'title' => $title, 'stage' => $stage, 'system_kind' => $kind,
                'itp_item_id' => $witnessed ? $witness->id : null, 'is_active' => true,
            ]);
            foreach ($items as $i => $item) {
                \App\Shipbuilding\Models\TestProcedureItem::create([
                    'test_procedure_id' => $procedures[$code]->id, 'sort_order' => 10 * ($i + 1), 'description' => $item[0], 'value_type' => $item[1],
                    'unit' => $item[2] ?? null, 'min' => $item[3] ?? null, 'max' => $item[4] ?? null, 'witness_owner' => $item[5] ?? false, 'witness_class' => $item[6] ?? false,
                ]);
            }
        }

        // 876 Shore connection: a box and its cable, connected and tested.
        $shore = \App\Shipbuilding\Models\ShipSystem::firstOrCreate(['project_id' => $project->id, 'code' => '876'], ['name' => 'Shore connection', 'discipline' => 'electrical', 'parent_id' => $system('87')?->id, 'commissioning_order' => 8]);
        $zone = \App\Shipbuilding\Models\Zone::where('project_id', $project->id)->where('code', 'ER-FL2')->value('id');
        $box = \App\Shipbuilding\Models\Equipment::firstOrCreate(['project_id' => $project->id, 'tag_no' => 'SC-876-01'], [
            'name' => 'Shore connection box', 'system_id' => $shore->id, 'zone_id' => $zone, 'status' => 'connected', 'weight_kg' => 180,
        ]);
        $box->forceFill([
            'install_checklist' => collect(['foundation' => 'Bolted to the deck stiffener', 'alignment' => 'Not applicable — box mounted level', 'connection' => 'Busbars and earth connected'])
                ->map(fn ($v) => ['done_at' => now()->subDays(20)->toIso8601String(), 'by' => $yard?->name ?? 'Yard', 'value' => $v])->all(),
        ])->save();
        $msb = \App\Shipbuilding\Models\Equipment::where('project_id', $project->id)->where('tag_no', 'MSB-874-01')->value('id');
        $cable = \App\Shipbuilding\Models\Cable::firstOrCreate(['project_id' => $project->id, 'cable_no' => 'C-876-001'], [
            'cable_type' => 'TFOU 3x150', 'system_id' => $shore->id, 'from_equipment_id' => $box->id, 'to_equipment_id' => $msb, 'design_length_m' => 22, 'route' => ['ER-FL2'],
        ]);
        $cable->forceFill([
            'status' => 'connected', 'pulled_length_m' => 22.4, 'pulled_at' => now()->subDays(24), 'from_terminated_at' => now()->subDays(22), 'to_terminated_at' => now()->subDays(22),
            'insulation_resistance_mohm' => 950, 'tested_at' => now()->subDays(21), 'connected_at' => now()->subDays(20),
        ])->save();

        $run = function (string $code, \App\Shipbuilding\Models\ShipSystem $sys, array $values, int $daysAgo, ?string $note = null) use ($service, $project, $procedures, $yard) {
            $test = $service->create($project, $sys, $procedures[$code], now()->subDays($daysAgo)->setTime(9, 0)->toDateTimeString());
            $service->markReady($test);
            $service->start($test);
            foreach ($test->results as $i => $result) {
                if (! array_key_exists($i, $values)) {
                    break;
                }
                [$value, $passed, $comment] = (array) $values[$i] + [null, null, null];
                $service->record($result, $value, $passed, $comment, $yard);
            }

            return $test->fresh();
        };

        // 631: mechanical completion check, passed.
        $mcc = $run('MCC-GEN', $system('631'), [true, true, true, true], 6);
        $service->finish($mcc, 'Shafting and stern tube complete.', $yard);
        $mcc->forceFill(['started_at' => now()->subDays(6)->setTime(9, 0), 'finished_at' => now()->subDays(6)->setTime(11, 30)])->save();

        // 876: the harbour test failed on phase rotation; a punch item came out of it.
        $failed = $run('HAT-876', $shore, [[false, null, 'Phase sequence L1-L3-L2 at the box: terminals swapped'], [950], [true], [441]], 3);
        $service->finish($failed, 'Phase rotation wrong at the shore box. Terminals to be corrected, test to be repeated.', $yard);
        $failed->forceFill(['started_at' => now()->subDays(3)->setTime(9, 0), 'finished_at' => now()->subDays(3)->setTime(10, 15)])->save();

        // …and the retest is running today, witnessed; yard QC has signed.
        $retest = $service->retest($failed);
        $service->callWitnesses($retest, $yard);
        $request = $retest->fresh()->inspection;
        $request->forceFill(['requested_for' => now()->setTime(9, 0), 'status' => 'confirmed'])->save();
        $retest->forceFill(['planned_at' => now()->setTime(9, 0)])->save();
        $service->markReady($retest);
        $service->start($retest);
        foreach ($retest->results()->limit(2)->get() as $i => $result) {
            $service->record($result, $i === 0 ? true : 980, null, null, $yard);
        }
        app(\App\Shipbuilding\Services\InspectionService::class)->sign($request, 'yard_qc', 'accepted', null, $yard);

        // Planned: their readiness shows what is still missing.
        $service->create($project, $system('871'), $procedures['HAT-871'], now()->addDays(4)->setTime(9, 0)->toDateTimeString());
        if ($fo = $system('721')) {
            $service->create($project, $fo, $procedures['HAT-721'], now()->addDays(9)->setTime(9, 0)->toDateTimeString());
        }

        // The punch list.
        $punch = app(\App\Shipbuilding\Services\PunchService::class);
        $trade = fn (string $c) => Trade::where('code', $c)->value('id');
        $zoneId = fn (string $c) => \App\Shipbuilding\Models\Zone::where('project_id', $project->id)->where('code', $c)->value('id');
        $owner = User::where('username', 'maria.lund')->first() ?? $yard;
        $class = User::where('username', 'jens.hansen')->first() ?? $yard;
        foreach ([
            ['A', '871', null, 'Generator No. 2 — flexible coupling guard missing', 'Generator flat, starboard', 'yard_qc', 'FITTER', 3, 'open', null],
            ['A', '721', 'ER-FL2', 'FO transfer pump No. 2 — holding-down bolts not torque-marked', null, 'owner', 'FITTER', 5, 'cleared', 'Bolts torqued to 210 Nm and marked'],
            ['B', '876', null, 'Shore connection box — phase rotation label missing on the door', null, 'class', 'ELECTRICIAN', 7, 'verified', 'Label fitted'],
            ['B', null, 'ER-FL2', 'Pipe insulation damaged at frame 22, port side', 'ER-FL2, frame 22 port', 'owner', 'PIPE_FITTER', -2, 'open', null],
            ['C', null, 'CH1', 'Touch-up paint on the hatch coaming, aft corner', 'Cargo hold 1', 'owner', 'PAINTER', null, 'open', null],
            ['A', '631', null, 'Stern tube seal — oil level indicator not marked', null, 'class', 'FITTER', -4, 'closed', 'Min/max marks painted'],
        ] as [$category, $sfi, $zoneCode, $description, $location, $party, $tradeCode, $dueIn, $status, $clearance]) {
            $by = ['owner' => $owner, 'class' => $class][$party] ?? $yard;
            $item = $punch->raise($project, [
                'category' => $category, 'system_id' => $sfi ? $system($sfi)?->id : null, 'zone_id' => $zoneCode ? $zoneId($zoneCode) : null,
                'description' => $description, 'location' => $location, 'raised_by_party' => $party, 'responsible_trade_id' => $trade($tradeCode),
                'due_date' => $dueIn !== null ? now()->addDays($dueIn)->toDateString() : null,
                'test_id' => $sfi === '876' ? $failed->id : null,
            ], $by);
            if (in_array($status, ['cleared', 'verified', 'closed'], true)) {
                $punch->clear($item, $clearance, $yard);
            }
            if (in_array($status, ['verified', 'closed'], true)) {
                $punch->verify($item, $by);
            }
            if ($status === 'closed') {
                $punch->close($item, $yard);
            }
        }

        // The shore connection cable counts in system 87's termination package.
        app(\App\Shipbuilding\Services\QuantityFeedService::class)->refreshProject($project->id);
    }

    // ── Pipe spools, cables, fed packages (Shipbuilding Phase 4b) ────────────

    /**
     * NB-118's engine-room piping and cabling:
     *  - fuel oil and ballast spools pre-outfitted in block B110 before it was
     *    erected (the pre-outfitting ratio), more installed on board since;
     *    one delivered and waiting at the spool station (721-FO-001-S03, zone
     *    ER-FL2); a ballast spool held at "welded" because one weld still
     *    waits for UT; bilge spools still in the shop;
     *  - the cable schedule from the main switchboard: generator cables tested
     *    and connected, pump cables pulled and terminated, the rest on the
     *    pulling list of ER-FL2 / ER-TT;
     *  - the equipment checklist filled in for everything installed;
     *  - three installation packages fed from it all: pipe installation and
     *    cable pulling in the engine room, cable termination for system 87.
     */
    private function seedPipingAndCables(): void
    {
        $project = Project::where('code', 'NB-118')->first();
        if (! $project || \App\Shipbuilding\Models\PipeSpool::where('project_id', $project->id)->exists()) {
            return;
        }
        $zone = fn (string $c) => \App\Shipbuilding\Models\Zone::where('project_id', $project->id)->where('code', $c)->value('id');
        $system = fn (string $c) => \App\Shipbuilding\Models\ShipSystem::where('project_id', $project->id)->where('code', $c)->value('id');
        $tag = fn (string $t) => \App\Shipbuilding\Models\Equipment::where('project_id', $project->id)->where('tag_no', $t)->value('id');
        $b110 = HullUnit::where('project_id', $project->id)->where('code', 'B110')->first();
        if (! $b110 || ! $zone('ER-FL2')) {
            return;
        }
        $fitter = User::where('username', 'krzysztof.wojcik')->first() ?? User::orderBy('id')->first();

        // spool, system, zone, in block B110, DN, class, test bar, status, accepted welds + open welds, installed days ago, location
        foreach ([
            ['721-FO-001-S01', '721', 'ER-FL2', true, 'DN80', 'P2', 16, 'installed', [2, 0], 84, null],
            ['721-FO-001-S02', '721', 'ER-FL2', true, 'DN80', 'P2', 16, 'installed', [3, 0], 80, null],
            ['721-FO-001-S03', '721', 'ER-FL2', false, 'DN65', 'P2', 16, 'delivered', [2, 0], null, 'Quay 2, rack B'],
            ['721-FO-001-S04', '721', 'ER-FL2', false, 'DN65', 'P2', 16, 'coated', [2, 0], null, 'Paint shop'],
            ['801-BW-001-S01', '801', 'ER-TT', true, 'DN250', 'P3', 10, 'installed', [4, 0], 88, null],
            ['801-BW-001-S02', '801', 'ER-TT', false, 'DN250', 'P3', 10, 'installed', [3, 0], 12, null],
            ['801-BW-001-S03', '801', 'ER-TT', false, 'DN250', 'P3', 10, 'pressure_tested', [3, 0], null, 'Pipe shop, bay 3'],
            ['801-BW-001-S04', '801', 'ER-TT', false, 'DN200', 'P3', 10, 'welded', [2, 1], null, 'Pipe shop, bay 3'],
            ['801-BW-002-S01', '801', 'ER-TT', false, 'DN200', 'P3', 10, 'installed', [2, 0], 5, null],
            ['803-BG-001-S01', '803', 'ER-TT', false, 'DN100', 'P3', 6, 'fabricated', [0, 0], null, 'Pipe shop, bay 1'],
            ['803-BG-001-S02', '803', 'ER-TT', false, 'DN100', 'P3', 6, 'planned', [0, 0], null, null],
        ] as [$no, $sfi, $zoneCode, $inBlock, $dn, $class, $bar, $status, [$accepted, $open], $installedDaysAgo, $location]) {
            $spool = \App\Shipbuilding\Models\PipeSpool::create([
                'project_id' => $project->id, 'spool_no' => $no, 'system_id' => $system($sfi), 'zone_id' => $zone($zoneCode),
                'hull_unit_id' => $inBlock ? $b110->id : null, 'iso_drawing_no' => 'ISO-'.substr($no, 0, 10), 'iso_revision' => 'B',
                'line_class' => $class, 'nominal_diameter' => $dn, 'length_m' => 3.5 + (crc32($no) % 30) / 10, 'weight_kg' => 40 + crc32($no) % 120,
                'test_pressure_bar' => $bar, 'coating_spec' => $sfi === '721' ? 'Painted' : 'Hot-dip galvanised', 'location' => $location,
            ]);
            for ($i = 1; $i <= $accepted + $open; $i++) {
                (new \App\Shipbuilding\Models\WeldJoint)->forceFill([
                    'project_id' => $project->id, 'hull_unit_id' => $b110->id, 'spool_id' => $spool->id, 'joint_no' => "{$no}-W{$i}",
                    'drawing_no' => $spool->iso_drawing_no, 'drawing_revision' => 'B', 'joint_type' => 'BW', 'material_group' => '1.1',
                    'thickness_mm' => 5.5, 'length_mm' => 280, 'position' => 'PC',
                    'ndt_requirements' => [['method' => 'UT', 'extent_pct' => 10], ['method' => 'VT', 'extent_pct' => 100]],
                    'status' => $i <= $accepted ? 'accepted' : 'ndt_pending', 'accepted_at' => $i <= $accepted ? now()->subDays(95) : null,
                ])->save();
            }
            $spool->forceFill([
                'status' => $status,
                'pressure_tested_at' => array_search($status, \App\Shipbuilding\Models\PipeSpool::STATUSES, true) >= array_search('pressure_tested', \App\Shipbuilding\Models\PipeSpool::STATUSES, true) ? now()->subDays(($installedDaysAgo ?? 3) + 6) : null,
                'installed_at' => $installedDaysAgo !== null ? now()->subDays($installedDaysAgo)->setTime(13, 0) : null,
                'installed_by_id' => $installedDaysAgo !== null ? $fitter?->id : null,
            ])->save();
        }

        // cable, type, system, from, to, design m, route, status, pulled m / days ago, resistance MΩ
        foreach ([
            ['C-871-001', 'TFOU 3x185', '871', 'MSB-874-01', 'G-871-01', 24, ['ER-FL2'], 'connected', [24.6, 40], 850],
            ['C-871-002', 'TFOU 3x185', '871', 'MSB-874-01', 'G-871-02', 26, ['ER-FL2'], 'insulation_tested', [26.3, 38], 620],
            ['C-721-001', 'MGCG 3x2.5', '721', 'MSB-874-01', 'P-721-01', 31, ['ER-FL2'], 'terminated_to', [31.8, 26], null],
            ['C-721-002', 'MGCG 3x2.5', '721', 'MSB-874-01', 'P-721-02', 33, ['ER-FL2'], 'terminated_from', [33.4, 19], null],
            ['C-801-001', 'MGCG 3x10', '801', 'MSB-874-01', 'P-801-01', 46, ['ER-FL2', 'ER-TT'], 'pulled', [46.5, 11], null],
            ['C-801-002', 'MGCG 3x10', '801', 'MSB-874-01', 'P-801-02', 48, ['ER-FL2', 'ER-TT'], 'pulled', [47.2, 4], null],
            ['C-803-001', 'MGCG 3x4', '803', 'MSB-874-01', 'P-803-01', 44, ['ER-FL2', 'ER-TT'], 'planned', null, null],
            ['C-801-003', 'MGCG 3x16', '801', 'MSB-874-01', 'BWTS-801-01', 41, ['ER-FL2', 'ER-TT'], 'planned', null, null],
            ['C-722-001', 'MGCG 3x6', '722', 'MSB-874-01', 'S-722-01', 18, ['ER-FL2'], 'planned', null, null],
            ['C-601-001', 'MHCG 12x1.5', '601', 'MSB-874-01', 'ME-601-01', 52, ['ER-FL2', 'ER-TT'], 'planned', null, null],
            ['C-874-010', 'MHCG 24x1.5', '874', 'MSB-874-01', 'Bridge console', 96, ['ER-FL2', 'ER', 'CH1'], 'planned', null, null],
        ] as [$no, $type, $sfi, $from, $to, $design, $route, $status, $pull, $mohm]) {
            $cable = \App\Shipbuilding\Models\Cable::create([
                'project_id' => $project->id, 'cable_no' => $no, 'cable_type' => $type, 'system_id' => $system($sfi),
                'from_equipment_id' => $tag($from), 'from_location' => $tag($from) ? null : $from,
                'to_equipment_id' => $tag($to), 'to_location' => $tag($to) ? null : $to,
                'design_length_m' => $design, 'route' => $route,
            ]);
            if ($pull) {
                $pulledAt = now()->subDays($pull[1])->setTime(14, 0);
                $ends = ['pulled' => 0, 'terminated_from' => 1][$status] ?? 2;
                $cable->forceFill([
                    'status' => $status, 'pulled_length_m' => $pull[0], 'pulled_at' => $pulledAt,
                    'from_terminated_at' => $ends >= 1 ? $pulledAt->copy()->addDays(2) : null,
                    'to_terminated_at' => $ends >= 2 ? $pulledAt->copy()->addDays(3) : null,
                    'insulation_resistance_mohm' => $mohm, 'tested_at' => $mohm ? $pulledAt->copy()->addDays(5) : null,
                    'connected_at' => $status === 'connected' ? $pulledAt->copy()->addDays(6) : null,
                ])->save();
            }
        }

        // The installation checklist of everything already installed.
        $by = $fitter?->name ?? 'Yard';
        foreach (\App\Shipbuilding\Models\Equipment::where('project_id', $project->id)->whereNull('install_checklist')->get() as $equipment) {
            $list = [];
            $at = ($equipment->installed_at ?? now())->copy()->subDays(1);
            foreach (['foundation' => ['installed', 'Chocks poured, holding-down bolts torqued'], 'alignment' => ['aligned', 'Offset 0.04 mm, angularity 0.03 mm/100 mm'], 'connection' => ['connected', 'Piping and cables connected, flanges tagged']] as $item => [$status, $value]) {
                if (array_search($equipment->status, \App\Shipbuilding\Models\Equipment::STATUSES, true) >= array_search($status, \App\Shipbuilding\Models\Equipment::STATUSES, true)) {
                    $list[$item] = ['done_at' => $at->toIso8601String(), 'by' => $by, 'value' => $value];
                }
            }
            if ($list) {
                $equipment->forceFill(['install_checklist' => $list])->save();
            }
        }

        // Installation packages fed by these records.
        $line = \App\Models\Line::where('code', 'PIPE')->first();
        $productType = \App\Models\WorkOrder::where('line_id', $line?->id)->value('product_type_id') ?? \App\Models\ProductType::orderBy('id')->value('id');
        if (! $line || ! $productType) {
            return;
        }
        $service = app(\App\Shipbuilding\Services\WorkPackageService::class);
        foreach ([
            ['NB118-ER-PIPE-INST', 'NB-118 — pipe installation, engine room', 'piping', 'spools_installed', 'ER', null, 620],
            ['NB118-ER-CABLE-PULL', 'NB-118 — cable pulling, engine room', 'electrical', 'cable_metres_pulled', 'ER', null, 480],
            ['NB118-87-CABLE-TERM', 'NB-118 — cable termination, power generation and distribution', 'electrical', 'cable_ends_terminated', null, '87', 260],
        ] as [$orderNo, $description, $discipline, $source, $zoneCode, $sfi, $hours]) {
            if (\App\Models\WorkOrder::where('order_no', $orderNo)->exists()) {
                continue;
            }
            $package = $service->create($project, [
                'order_no' => $orderNo, 'description' => $description, 'line_id' => $line->id, 'product_type_id' => $productType,
                'stage' => 'outfitting', 'discipline' => $discipline, 'planned_start_at' => now()->subWeeks(10)->toDateString(), 'planned_end_at' => now()->addWeeks(8)->toDateString(),
                'budget_hours' => $hours, 'progress_method' => 'quantity', 'quantity_source' => $source, 'quantity_auto_planned' => true,
                'quantity_unit' => \App\Shipbuilding\Services\QuantityFeedService::SOURCES[$source],
                'zone_id' => $zoneCode ? $zone($zoneCode) : null, 'system_id' => $sfi ? $system($sfi) : null,
            ]);
            app(\App\Shipbuilding\Services\QuantityFeedService::class)->refreshPackage($package->fresh());
            foreach (self::tradeSplit($package, []) as $code => $share) {
                WorkPackageTradeHours::updateOrCreate(
                    ['work_package_id' => $package->id, 'trade_id' => Trade::where('code', $code)->value('id')],
                    ['budget_hours' => round((float) $package->budget_hours * $share, 1)],
                );
            }
        }
    }

    // ── Zones, systems and equipment (Shipbuilding Phase 4a) ─────────────────

    /**
     * NB-118 is in outfitting: zones of the engine room, holds and tanks with
     * the blocks they span, the SFI systems from main engine to switchboard,
     * and their equipment at every stage. Two items are overdue for
     * preservation (the main engine's turning and the ballast pumps); the
     * ballast water treatment system is owner-supplied and still on order.
     * NB-119 has its systems and the long-lead equipment ordered.
     */
    private function seedOutfitting(): void
    {
        $nb118 = Project::where('code', 'NB-118')->first();
        if (! $nb118 || \App\Shipbuilding\Models\Zone::where('project_id', $nb118->id)->exists()) {
            return;
        }
        $pumps = Company::updateOrCreate(['code' => 'SUP-BALTPUMP'], ['name' => 'Baltic Marine Pumps AB', 'type' => Company::TYPE_SUPPLIER, 'is_active' => true]);
        $electro = Company::updateOrCreate(['code' => 'SUP-NORDELEC'], ['name' => 'Nordic Marine Electric', 'type' => Company::TYPE_SUPPLIER, 'is_active' => true]);

        foreach (['NB-118' => true, 'NB-119' => false] as $code => $outfitting) {
            $project = Project::where('code', $code)->first();
            if (! $project) {
                continue;
            }
            $unit = fn (string $c) => HullUnit::where('project_id', $project->id)->where('code', $c)->value('id');

            $zones = [];
            foreach ([
                ['ER', 'Engine room', 'zone', null, null, '-4', '30', ['R1', 'B110']],
                ['ER-TT', 'Engine room, tank top', 'compartment', 'ER', 'Tank top', '-4', '30', ['B110']],
                ['ER-FL2', 'Engine room, 2nd platform', 'compartment', 'ER', '2nd platform', '8', '24', []],
                ['CH1', 'Cargo hold 1', 'zone', null, null, '30', '62', ['R2']],
                ['CH2', 'Cargo hold 2', 'zone', null, null, '62', '86', ['R3']],
                ['WBT-2P', 'Water ballast tank 2, port', 'tank', 'CH2', 'Double bottom', '62', '74', ['B210']],
                ['FPK', 'Fore peak tank', 'tank', null, null, '110', 'FP', ['BOW']],
            ] as [$zoneCode, $name, $kind, $parent, $deck, $from, $to, $units]) {
                $zone = \App\Shipbuilding\Models\Zone::create([
                    'project_id' => $project->id, 'code' => $zoneCode, 'name' => $name, 'kind' => $kind, 'parent_id' => $parent ? $zones[$parent]->id : null,
                    'deck' => $deck, 'frame_from' => $from, 'frame_to' => $to,
                ]);
                $zone->hullUnits()->sync(array_filter(array_map($unit, $units)));
                $zones[$zoneCode] = $zone;
            }

            $systems = [];
            foreach ([
                ['60', 'Main engine and propulsion', 'machinery', null, 10], ['601', 'Main engine', 'machinery', '60', 11], ['631', 'Propeller and shafting', 'machinery', '60', 12],
                ['72', 'Fuel oil systems', 'piping', null, 20], ['721', 'Fuel oil transfer system', 'piping', '72', 21], ['722', 'Fuel oil purification', 'piping', '72', 22],
                ['80', 'Ballast and bilge', 'piping', null, 30], ['801', 'Ballast water system', 'piping', '80', 31], ['803', 'Bilge system', 'piping', '80', 32],
                ['87', 'Power generation and distribution', 'electrical', null, 5], ['871', 'Generator sets', 'electrical', '87', 6], ['874', 'Main switchboard', 'electrical', '87', 7],
            ] as [$sfi, $name, $discipline, $parent, $order]) {
                $systems[$sfi] = \App\Shipbuilding\Models\ShipSystem::create([
                    'project_id' => $project->id, 'code' => $sfi, 'name' => $name, 'discipline' => $discipline,
                    'parent_id' => $parent ? $systems[$parent]->id : null, 'commissioning_order' => $order,
                ]);
            }

            // tag, name, system, zone, unit, supplier, status (NB-118), weight, preservation every / last done days ago / task
            foreach ([
                ['ME-601-01', 'Main engine, 6-cylinder two-stroke', '601', 'ER-TT', 'B110', null, 'aligned', 98000, [14, 20, 'Turn the engine with the turning gear; check the oil mist detector and the dehumidifier']],
                ['P-721-01', 'Fuel oil transfer pump No. 1', '721', 'ER-FL2', 'B110', $pumps, 'connected', 310, [30, 12, 'Turn the shaft by hand']],
                ['P-721-02', 'Fuel oil transfer pump No. 2', '721', 'ER-FL2', 'B110', $pumps, 'installed', 310, [30, 12, 'Turn the shaft by hand']],
                ['S-722-01', 'Fuel oil separator', '722', 'ER-FL2', null, null, 'in_store', 1450, [30, 10, 'Turn the bowl, check the desiccant bags']],
                ['P-801-01', 'Ballast pump No. 1', '801', 'ER-TT', 'B110', $pumps, 'issued', 820, [30, 45, 'Turn the shaft by hand, check the seals']],
                ['P-801-02', 'Ballast pump No. 2', '801', 'ER-TT', 'B110', $pumps, 'issued', 820, [30, 45, 'Turn the shaft by hand, check the seals']],
                ['BWTS-801-01', 'Ballast water treatment system', '801', 'ER-TT', null, null, 'ordered', 2600, [30, null, 'Keep the UV lamps dry and the panel heaters on']],
                ['P-803-01', 'Bilge pump', '803', 'ER-TT', 'B110', $pumps, 'received', 260, [30, null, 'Turn the shaft by hand']],
                ['G-871-01', 'Generator set No. 1', '871', 'ER-FL2', 'B110', $electro, 'connected', 14500, [14, 6, 'Run the heaters, turn the engine, megger the alternator']],
                ['G-871-02', 'Generator set No. 2', '871', 'ER-FL2', 'B110', $electro, 'aligned', 14500, [14, 6, 'Run the heaters, turn the engine, megger the alternator']],
                ['MSB-874-01', 'Main switchboard', '874', 'ER-FL2', null, $electro, 'installed', 5200, [30, 15, 'Heaters on; check the humidity inside the cubicles']],
            ] as [$tag, $name, $sfi, $zoneCode, $unitCode, $supplier, $status, $weight, [$every, $lastDays, $task]]) {
                \App\Shipbuilding\Models\Equipment::create([
                    'project_id' => $project->id, 'tag_no' => $tag, 'name' => $name, 'system_id' => $systems[$sfi]->id, 'zone_id' => $zones[$zoneCode]->id,
                    'hull_unit_id' => $unitCode ? $unit($unitCode) : null, 'supplier_company_id' => $supplier?->id, 'owner_supplied' => $tag === 'BWTS-801-01',
                    'status' => $outfitting ? $status : 'ordered', 'weight_kg' => $weight, 'preservation_interval_days' => $every, 'preservation_task' => $task,
                    'last_preserved_at' => $outfitting && $lastDays !== null ? now()->subDays($lastDays)->toDateString() : null,
                    'purchase_ref' => 'PO-'.$code.'-'.substr(md5($tag), 0, 4),
                ]);
            }
        }
    }

    // ── Inspection and test plans, inspections, portal users (Phase 3d) ──────

    /**
     * The block and erection ITPs, the class surveyor and owner representative
     * (portal users, members of NB-118 and NB-119), and NB-119's inspections:
     *  - the B210 fit-up, accepted by yard and owner (with a comment);
     *  - the B210 NDT review, waiting for the class surveyor's signature;
     *  - the hold point "Block inspection before blasting": B210's package is
     *    stopped until yard QC and class accept;
     *  - B321's fit-up rejected by the owner and accepted on re-inspection —
     *    the first-time acceptance figure shows it.
     * Portal sign-in: jens.hansen / maria.lund, password Portal1!.
     */
    private function seedInspections(): void
    {
        $nb119 = Project::where('code', 'NB-119')->first();
        if (! $nb119 || \App\Shipbuilding\Models\ItpTemplate::where('code', 'ITP-HULL-BLOCK')->exists()) {
            return;
        }
        $service = app(\App\Shipbuilding\Services\InspectionService::class);
        $yard = User::where('username', 'krzysztof.wojcik')->first() ?? User::orderBy('id')->first();

        $items = [];
        foreach ([
            'ITP-HULL-BLOCK' => ['Hull block assembly', 'block_assembly', [
                [10, 'Material identification and heat numbers', 'Class rules Pt.2 Ch.2', 'Heat numbers match the mill certificates', 'R', null, 'R', 0, null],
                [20, 'Fit-up of floors and girders', 'IACS Rec. 47', 'Gap and misalignment within IACS Rec. 47', 'W', 'W', null, 24, 'Fit floors and girders'],
                [30, 'NDT of block butts', 'ISO 17640 / ISO 5817 B', 'No unacceptable indications', 'R', 'R', 'W', 24, null],
                [40, 'Block inspection before blasting', 'IACS Rec. 47 §6', 'Welds complete, ground and repaired; dimensions accepted', 'H', 'W', 'H', 24, 'Blasting to Sa 2½'],
            ]],
            'ITP-HULL-ERECT' => ['Hull erection on the berth', 'erection', [
                [10, 'Erection butt fit-up', 'IACS Rec. 47', 'Alignment within tolerance', 'W', 'W', 'W', 24, null],
                [20, 'Ring survey after erection', 'Class rules Pt.2 Ch.3', 'Main dimensions and erection welds accepted', 'H', 'W', 'H', 48, null],
            ]],
        ] as $code => [$name, $stage, $lines]) {
            $template = \App\Shipbuilding\Models\ItpTemplate::create(['code' => $code, 'name' => $name, 'stage' => $stage, 'discipline' => 'hull', 'is_active' => true]);
            foreach ($lines as [$order, $activity, $reference, $criteria, $yardQc, $owner, $class, $notice, $step]) {
                $items[$activity] = \App\Shipbuilding\Models\ItpItem::create([
                    'itp_template_id' => $template->id, 'sort_order' => $order, 'activity' => $activity, 'reference' => $reference,
                    'acceptance_criteria' => $criteria, 'yard_qc' => $yardQc, 'owner' => $owner, 'class' => $class, 'notice_hours' => $notice, 'step_name' => $step,
                ]);
            }
        }

        // Portal users and their memberships.
        $members = [];
        foreach ([
            ['jens.hansen', 'Jens Hansen (DNV)', 'jens.hansen@dnv.example', 'Surveyor', 'class'],
            ['maria.lund', 'Maria Lund (Nordic Cargo)', 'maria.lund@nordcargo.example', 'Owner representative', 'owner'],
        ] as [$username, $name, $email, $role, $party]) {
            $user = User::updateOrCreate(['username' => $username], [
                'name' => $name, 'email' => $email, 'password' => Hash::make('Portal1!'), 'account_type' => 'user', 'force_password_change' => false,
            ]);
            if (! $user->hasRole($role)) {
                $user->assignRole($role);
            }
            $members[$party] = $user;
            foreach (Project::whereIn('code', ['NB-118', 'NB-119'])->pluck('id') as $projectId) {
                \App\Shipbuilding\Models\ProjectMember::firstOrCreate(['project_id' => $projectId, 'user_id' => $user->id], ['party' => $party]);
            }
        }

        $unit = fn (string $code) => HullUnit::where('project_id', $nb119->id)->where('code', $code)->first();
        $package = fn (string $code) => ($u = $unit($code)) ? WorkPackage::where('project_id', $nb119->id)->where('hull_unit_id', $u->id)->where('stage', 'block_assembly')->first() : null;
        $call = function (string $activity, string $unitCode, int $daysAgo, array $signatures) use ($service, $nb119, $items, $unit, $package, $yard, $members) {
            $request = $service->create($nb119, [
                'itp_item_id' => $items[$activity]->id, 'hull_unit_id' => $unit($unitCode)?->id, 'work_package_id' => $package($unitCode)?->id,
                'location' => 'Block assembly hall A', 'requested_for' => now()->addDays(2)->toDateTimeString(),
            ], $yard);
            $request->forceFill(['requested_for' => now()->subDays($daysAgo)->setTime(9, 0), 'status' => 'confirmed'])->save();
            foreach ($signatures as $party => [$result, $comments]) {
                $service->sign($request, $party, $result, $comments, $party === 'yard_qc' ? $yard : $members[$party]);
            }

            return $request;
        };

        $call('Fit-up of floors and girders', 'B210', 12, ['yard_qc' => ['accepted', null], 'owner' => ['accepted_with_comments', 'Check the root gap at FR68 before welding.']]);
        $call('NDT of block butts', 'B210', 2, ['yard_qc' => ['accepted', null], 'owner' => ['accepted', null]]);
        $call('Fit-up of floors and girders', 'B321', 9, ['yard_qc' => ['accepted', null], 'owner' => ['rejected', 'Misalignment 4 mm at FR70, beyond IACS Rec. 47.']]);
        $call('Fit-up of floors and girders', 'B321', 7, ['yard_qc' => ['accepted', null], 'owner' => ['accepted', null]]);

        // The hold point: B210's package reaches "Blasting to Sa 2½".
        $b210 = $package('B210');
        if ($b210) {
            $step = \App\Models\BatchStep::whereHas('batch', fn ($q) => $q->where('work_order_id', $b210->work_order_id))->where('name', 'Blasting to Sa 2½')->first();
            if ($step) {
                $service->reachStep($step);
            } else {
                $request = $service->create($nb119, [
                    'itp_item_id' => $items['Block inspection before blasting']->id, 'hull_unit_id' => $unit('B210')?->id, 'work_package_id' => $b210->id,
                    'location' => 'Block assembly hall A', 'requested_for' => now()->addDay()->addHour()->toDateTimeString(),
                    'notes' => 'Raised by the hold point at "Blasting to Sa 2½".',
                ], $yard);
                $issue = app(\App\Shipbuilding\Services\PackageIssues::class)->raise('HOLD_POINT', $b210,
                    'Hold point: Block inspection before blasting ('.$request->request_no.')',
                    'Work stops at "Blasting to Sa 2½" until Yard QC, Class accept inspection '.$request->request_no.'.', $yard, ['hull_unit_id' => $b210->hull_unit_id]);
                $request->forceFill(['hold_issue_id' => $issue->id])->save();
            }
        }
    }

    // ── NDT and dimensional control (Shipbuilding Phase 3c) ──────────────────

    /**
     * Anna (UT and MT level 2) examines B210:
     *  - NDT-UT-001 samples 10 % of two butts of panel 02. W-210-02-B2 shows
     *    porosity, goes to repair and blocks the package; because it was a
     *    sample, NDT-UT-002 extends to Adam's other butt on the same WPS
     *    (W-210-03-B1), still to be examined.
     *  - NDT-MT-001 clears the panel 02 fillets, which are then accepted.
     * Dimensional control: panel P210-02 within tolerance; block B210 has one
     * point 9 mm out, which blocks the ring R3 erection package it goes into.
     */
    private function seedNdtAndDimensional(): void
    {
        $project = Project::where('code', 'NB-119')->first();
        if (! $project || \App\Shipbuilding\Models\NdtRequest::where('project_id', $project->id)->exists()) {
            return;
        }
        $ndt = app(\App\Shipbuilding\Services\NdtService::class);
        $user = User::orderBy('id')->first();
        $anna = Worker::where('code', 'SY-W-006')->value('id');
        $joint = fn (string $no) => \App\Shipbuilding\Models\WeldJoint::where('project_id', $project->id)->where('joint_no', $no)->first();
        $line = fn (string $no) => ($j = $joint($no)) ? ['weld_joint_id' => $j->id, 'extent_mm' => $ndt->extentMm($j, 'UT') ?? $ndt->extentMm($j, 'MT')] : null;
        if (! $anna || ! $joint('W-210-02-B1')) {
            return;
        }

        $ut = $ndt->createRequest($project, 'UT', array_values(array_filter([$line('W-210-02-B1'), $line('W-210-02-B2')])), $user);
        $ndt->recordResult($ut, ['weld_joint_id' => $joint('W-210-02-B1')->id, 'inspector_worker_id' => $anna, 'result' => 'accepted', 'report_no' => 'UT-2026-0412', 'examined_at' => now()->subDays(2)], $user);
        $ndt->recordResult($ut, ['weld_joint_id' => $joint('W-210-02-B2')->id, 'inspector_worker_id' => $anna, 'result' => 'rejected', 'defect_code' => '2011',
            'defect_position_mm' => 120, 'defect_length_mm' => 35, 'report_no' => 'UT-2026-0412', 'examined_at' => now()->subDays(2)], $user);

        $mt = $ndt->createRequest($project, 'MT', array_values(array_filter([$line('W-210-02-F1'), $line('W-210-02-F2')])), $user);
        foreach (['W-210-02-F1', 'W-210-02-F2'] as $no) {
            $ndt->recordResult($mt, ['weld_joint_id' => $joint($no)->id, 'inspector_worker_id' => $anna, 'result' => 'accepted', 'report_no' => 'MT-2026-0188', 'examined_at' => now()->subDay()], $user);
        }

        $dims = app(\App\Shipbuilding\Services\DimensionalService::class);
        $tool = \App\Models\Tool::where('code', 'TL-SY-TOTALSTN')->value('id');
        foreach ([
            ['P210-02', 'panel', 5, "Point;Nominal;Measured;Tol-;Tol+\nP02-L-AFT;6000;6002;3;3\nP02-L-FWD;6000;5999;3;3\nP02-B-AFT;11400;11403;4;4\nP02-B-FWD;11400;11398;4;4\nP02-DIAG;12890;12894;5;5"],
            ['B210', 'block', 1, "FR62-CL;0;1;5;5\nFR62-P;7800;7804;5;5\nFR62-S;7800;7797;5;5\nFR74-CL;0;-2;5;5\nFR74-P;7800;7809;5;5\nFR74-S;7800;7802;5;5\nFR68-IB-H;1500;1503;4;4"],
        ] as [$code, $stage, $daysAgo, $csv]) {
            $unit = HullUnit::where('project_id', $project->id)->where('code', $code)->first();
            if (! $unit) {
                continue;
            }
            $check = \App\Shipbuilding\Models\DimensionalCheck::create([
                'project_id' => $project->id, 'hull_unit_id' => $unit->id, 'stage' => $stage, 'measured_at' => now()->subDays($daysAgo)->setTime(7, 30),
                'measured_by_worker_id' => Worker::where('code', 'SY-W-007')->value('id'), 'tool_id' => $tool, 'report_ref' => "DC-{$code}-".now()->subDays($daysAgo)->format('Ymd').'.csv',
            ]);
            $dims->import($check, $csv);
            $dims->complete($check, $user);
        }
    }

    // ── Weld map and weld records (Shipbuilding Phase 3b) ────────────────────

    /**
     * NB-119's double bottom B210 on the weld map: per panel, the plate butts
     * (BW, UT 10 % + VT) and the stiffener fillets (FW, MT 10 % + VT).
     *
     * The records go through WeldRecordService, so each passes the real
     * qualification check: Adam welds the 12 mm butts (135 BW), Marek the
     * fillets (135 FW, his certificate expiring but valid). The 15 mm bottom
     * shell butts need the 136 FCAW procedure, and nobody may weld it today
     * (Marek's continuity lapsed, Tomasz's certificate expired) — so they wait
     * fitted, and the weld station says why. W-210-03-B1 failed VT (undercut),
     * blocked the B210 package and was repaired.
     */
    private function seedWelds(): void
    {
        $project = Project::where('code', 'NB-119')->first();
        if (! $project || \App\Shipbuilding\Models\WeldJoint::where('project_id', $project->id)->exists()) {
            return;
        }
        $service = app(\App\Shipbuilding\Services\WeldRecordService::class);
        $user = User::orderBy('id')->first();
        $wps = fn (string $code) => Wps::where('code', $code)->where('status', 'approved')->value('id');
        $part = fn (string $no) => Part::where('project_id', $project->id)->where('part_no', $no)->value('id');
        $worker = fn (string $code) => Worker::where('code', $code)->value('id');

        $joints = [];
        foreach (['01', '02', '03'] as $n) {
            $panel = HullUnit::where('project_id', $project->id)->where('code', "P210-{$n}")->first();
            if (! $panel) {
                continue;
            }
            foreach ([1, 2, 3] as $i) {
                $joints["W-210-{$n}-B{$i}"] = \App\Shipbuilding\Models\WeldJoint::create([
                    'project_id' => $project->id, 'hull_unit_id' => $panel->id, 'joint_no' => "W-210-{$n}-B{$i}", 'joint_type' => 'BW',
                    'drawing_no' => "H-210-{$n}", 'drawing_revision' => 'C',
                    'part_a_id' => $part(sprintf('210-%s-%03d', $n, $i)), 'part_b_id' => $part(sprintf('210-%s-%03d', $n, $i + 1)),
                    'length_mm' => 6000, 'position' => 'PA', 'wps_id' => $wps($n === '01' ? 'WPS-136-BW-01' : 'WPS-135-BW-01'),
                    'ndt_requirements' => [['method' => 'UT', 'extent_pct' => 10], ['method' => 'VT', 'extent_pct' => 100]],
                ]);
            }
            foreach ([1, 2] as $i) {
                $joints["W-210-{$n}-F{$i}"] = \App\Shipbuilding\Models\WeldJoint::create([
                    'project_id' => $project->id, 'hull_unit_id' => $panel->id, 'joint_no' => "W-210-{$n}-F{$i}", 'joint_type' => 'FW',
                    'drawing_no' => "H-210-{$n}", 'drawing_revision' => 'C',
                    'part_a_id' => $part(sprintf('210-%s-%03d', $n, $i)), 'part_b_id' => $part(sprintf('210-%s-%03d', $n, $i + 4)),
                    'thickness_mm' => 10, 'length_mm' => 5400, 'position' => 'PB', 'wps_id' => $wps('WPS-135-FW-01'),
                    'ndt_requirements' => [['method' => 'MT', 'extent_pct' => 10], ['method' => 'VT', 'extent_pct' => 100]],
                ]);
            }
        }

        // [joint, welder, days ago, VT result]
        $weld = function (string $no, string $welder, int $daysAgo, ?string $vt = 'accept') use ($joints, $service, $user, $worker) {
            $joint = $joints[$no] ?? null;
            if (! $joint) {
                return;
            }
            if ($joint->status === 'planned') {
                $service->markFitted($joint);
            }
            $record = $service->record($joint, ['worker_id' => $worker($welder), 'wps_id' => $joint->wps_id, 'preheat_measured_c' => 15], $user);
            $at = now()->subDays($daysAgo)->setTime(10, 0);
            $record->forceFill(['welded_at' => $at])->save();
            $joint->forceFill(['fitted_at' => $at->copy()->subDay()])->save();
            if ($vt === 'accept') {
                $service->acceptVisual($joint);
            } elseif ($vt) {
                $service->rejectVisual($joint, $vt, $user);
            }
        };

        $weld('W-210-02-B1', 'SY-W-001', 9);
        $weld('W-210-02-B2', 'SY-W-001', 8);
        $weld('W-210-03-B1', 'SY-W-001', 7, '5011 undercut 300–450 mm from the aft end');
        $weld('W-210-03-B1', 'SY-W-001', 5);
        $weld('W-210-03-B2', 'SY-W-001', 4, null);
        $weld('W-210-02-F1', 'SY-W-002', 6);
        $weld('W-210-02-F2', 'SY-W-002', 6);
        $weld('W-210-03-F1', 'SY-W-002', 3, null);
        foreach (['W-210-01-B1', 'W-210-01-B2', 'W-210-02-B3', 'W-210-03-F2'] as $no) {
            if (isset($joints[$no])) {
                $service->markFitted($joints[$no]);
            }
        }
    }

    // ── Welding procedures and welder scopes (Shipbuilding Phase 3a) ─────────

    /**
     * The yard's PQRs and WPS, and what each welder's certificate covers.
     *
     *  - MAG (135) butt and fillet procedures for the block halls, FCAW (136)
     *    for out-of-position work on the berth, SAW (121) for the panel line —
     *    and a draft FCAW revision still being written. WPS-135-FW-01 went
     *    through rev A before the current rev B.
     *  - Adam welds within scope; Marek's MAG certificate is expiring and his
     *    FCAW continuity has lapsed; Tomasz's certificate has expired; Paweł's
     *    scan is missing; Jan's continuity is due within the month. Nobody
     *    holds a SAW qualification, so the panel-line WPS shows no welders.
     */
    private function seedWelding(): void
    {
        $fcawWire = Material::where('code', 'MAT-WIRE-FCAW')->value('id');
        $sawWire = Material::where('code', 'MAT-WIRE-SAW')->value('id');
        $approver = User::orderBy('id')->first();

        $pqrs = [];
        foreach ([
            'PQR-135-BW-12' => ['135', 'BW', 12, 400, 'DNV, surveyor K. Larsen'],
            'PQR-135-FW-10' => ['135', 'FW', 10, 380, 'DNV, surveyor K. Larsen'],
            'PQR-136-BW-15' => ['136', 'BW', 15, 300, 'DNV, surveyor M. Berg'],
            'PQR-121-BW-20' => ['121', 'BW', 20, 520, 'DNV, surveyor K. Larsen'],
        ] as $code => [$process, $joint, $t, $daysAgo, $witness]) {
            $pqrs[$code] = Pqr::updateOrCreate(['code' => $code], [
                'standard' => 'ISO 15614-1', 'process' => $process, 'joint_type' => $joint, 'material_group' => '1.2',
                'thickness_mm' => $t, 'tested_at' => now()->subDays($daysAgo)->toDateString(), 'witnessed_by' => $witness,
            ]);
        }

        // code, rev, status, pqr, process, joint, t min–max, positions, consumable classification, stock item, gas, preheat, interpass, heat input
        foreach ([
            ['WPS-135-BW-01', 'A', 'approved', 'PQR-135-BW-12', '135', 'BW', 3, 24, ['PA', 'PC', 'PF'], 'ISO 14341-A G 46 4 M21 3Si1', null, 'M21 (Ar + 18 % CO2)', 10, 250, [0.6, 1.8]],
            ['WPS-135-FW-01', 'A', 'withdrawn', 'PQR-135-FW-10', '135', 'FW', 3, 20, ['PA', 'PB'], 'ISO 14341-A G 46 4 M21 3Si1', null, 'M21 (Ar + 18 % CO2)', 10, 250, [0.6, 1.6]],
            ['WPS-135-FW-01', 'B', 'approved', 'PQR-135-FW-10', '135', 'FW', 3, 40, ['PA', 'PB', 'PD', 'PF'], 'ISO 14341-A G 46 4 M21 3Si1', null, 'M21 (Ar + 18 % CO2)', 10, 250, [0.6, 1.8]],
            ['WPS-136-BW-01', 'A', 'approved', 'PQR-136-BW-15', '136', 'BW', 6, 30, ['PA', 'PC', 'PE', 'PF'], 'ISO 17632-A T 46 3 P M21 1 H5', $fcawWire, 'M21 (Ar + 18 % CO2)', 20, 250, [0.8, 2.2]],
            ['WPS-136-BW-02', 'A', 'draft', null, '136', 'BW', 10, 40, ['PA', 'PF'], 'ISO 17632-A T 46 3 P C1 1 H5', $fcawWire, 'C1 (CO2)', 50, 250, [1.0, 2.5]],
            ['WPS-121-BW-01', 'A', 'approved', 'PQR-121-BW-20', '121', 'BW', 8, 30, ['PA'], 'ISO 14171-A S 46 3 AB S2', $sawWire, null, 10, 250, [1.5, 4.0]],
        ] as [$code, $rev, $status, $pqr, $process, $joint, $min, $max, $positions, $class, $stock, $gas, $preheat, $interpass, [$hiMin, $hiMax]]) {
            $wps = Wps::firstOrNew(['code' => $code, 'revision' => $rev]);
            $wps->fill([
                'pqr_id' => $pqr ? $pqrs[$pqr]->id : null, 'standard' => 'ISO 15609-1', 'process' => $process, 'joint_type' => $joint, 'material_group' => '1.2',
                'thickness_min_mm' => $min, 'thickness_max_mm' => $max, 'positions' => $positions, 'consumable_classification' => $class,
                'consumable_material_id' => $stock, 'shielding_gas' => $gas, 'preheat_min_c' => $preheat, 'interpass_max_c' => $interpass,
                'heat_input_min' => $hiMin, 'heat_input_max' => $hiMax, 'class_approval' => $status === 'draft' ? null : 'DNV WPS approval '.$code,
            ]);
            $wps->forceFill([
                'status' => $status,
                'approved_at' => $status === 'draft' ? null : now()->subDays($rev === 'A' ? 380 : 120),
                'approved_by_id' => $status === 'draft' ? null : $approver?->id,
            ])->save();
        }

        // worker code => [qualification type, joint, t min–max, positions, continuity confirmed days ago]
        foreach ([
            'SY-W-001' => ['WELD_9606_135', 'BW', 3, 30, ['PA', 'PC', 'PF'], 60],
            'SY-W-002' => ['WELD_9606_135', 'FW', 3, 999, ['PA', 'PB', 'PD', 'PF'], 100],
            'SY-W-002b' => ['WELD_9606_136', 'BW', 3, 40, ['PA', 'PC', 'PE', 'PF'], 215],
            'SY-W-003' => ['WELD_9606_136', 'BW', 3, 30, ['PA', 'PF'], 150],
            'SY-W-004' => ['WELD_9606_135', 'BW', 3, 30, ['PA', 'PC'], 40],
            'SY-W-005' => ['WELD_9606_135', 'BW', 3, 30, ['PA', 'PC', 'PF'], 165],
        ] as $key => [$typeCode, $joint, $min, $max, $positions, $continuityDays]) {
            $worker = Worker::where('code', substr($key, 0, 8))->first();
            $type = QualificationType::where('code', $typeCode)->first();
            $qualification = $worker && $type ? WorkerQualification::where('worker_id', $worker->id)->where('qualification_type_id', $type->id)->first() : null;
            if (! $qualification) {
                continue;
            }
            $on = now()->subDays($continuityDays)->toDateString();
            $scope = WelderScope::updateOrCreate(['worker_qualification_id' => $qualification->id], [
                'standard' => 'ISO 9606-1', 'process' => substr($typeCode, -3), 'joint_type' => $joint, 'material_group' => '1.2',
                'thickness_min_mm' => $min, 'thickness_max_mm' => $max, 'positions' => $positions, 'last_continuity_at' => $on,
            ]);
            $scope->forceFill(['continuity_confirmed_by_id' => $approver?->id])->save();
            // Matched by date: the column may hold a time part depending on the driver.
            if (! WelderContinuity::where('welder_scope_id', $scope->id)->whereDate('confirmed_on', $on)->exists()) {
                WelderContinuity::create(['welder_scope_id' => $scope->id, 'confirmed_on' => $on, 'confirmed_by_id' => $approver?->id, 'note' => 'Welding coordinator review']);
            }
        }
    }

    // ── Erection sequence and drawing register (Shipbuilding Phase 2B-d) ─────

    /**
     * Both hulls go up on building berth 1, ring by ring from aft: the rings
     * (326–452 t gross) on the 600 t floating crane, the bow on the 300 t
     * gantry. NB-118 has R1 and R2 erected and R3 next; NB-119 waits for
     * keel laying. Packages that build a unit carry its steel weight, so the
     * Production tab can show man-hours per tonne.
     *
     * The double-bottom drawings are released at rev C for both hulls (NB-118's
     * H-210-01 came through rev B first). NB-119 has H-210-02 rev D waiting as a
     * draft: release it on the Drawings tab and the two plates already cut
     * from it are flagged and block the B210 assembly package.
     */
    private function seedErectionAndDrawings(): void
    {
        $berth = Facility::where('code', 'BERTH-1')->first();
        $gantry = Facility::where('code', 'GC-300')->first();
        if (! $berth || ! $gantry) {
            return;
        }
        $floating = Facility::updateOrCreate(['code' => 'FC-600'], ['name' => 'Floating crane 600 t', 'kind' => 'crane', 'lift_capacity_t' => 600, 'is_active' => true]);
        $engineer = User::orderBy('id')->first();

        foreach (['NB-118' => [70, 45], 'NB-119' => null] as $code => $erectedDaysAgo) {
            $project = Project::where('code', $code)->first();
            if (! $project) {
                continue;
            }
            $units = HullUnit::where('project_id', $project->id)->get()->keyBy('code');

            foreach (['R1', 'R2', 'R3', 'R4', 'BOW'] as $seq => $unitCode) {
                $units[$unitCode]?->forceFill([
                    'erection_seq' => $seq + 1, 'erection_facility_id' => $berth->id,
                    'erection_crane_id' => $unitCode === 'BOW' ? $gantry->id : $floating->id,
                ])->save();
            }
            if ($erectedDaysAgo) {
                foreach (['R1' => $erectedDaysAgo[0], 'R2' => $erectedDaysAgo[1], 'B110' => $erectedDaysAgo[0]] as $unitCode => $days) {
                    $units[$unitCode]?->forceFill(['erected_at' => now()->subDays($days)->setTime(10, 30)])->save();
                }
            }

            // Steel weight on the packages that build or erect a unit, where none is entered.
            WorkPackage::with('hullUnit:id,net_weight_t')->where('project_id', $project->id)->whereNull('steel_weight_t')
                ->whereIn('stage', ['fabrication', 'sub_assembly', 'block_assembly', 'erection'])->whereNotNull('hull_unit_id')->get()
                ->each(fn (WorkPackage $p) => $p->hullUnit?->net_weight_t ? $p->forceFill(['steel_weight_t' => $p->hullUnit->net_weight_t])->save() : null);

            // The drawing register: rev C released for the three double-bottom panels.
            $drawing = function (string $no, string $rev, string $status, int $releasedDaysAgo = 0) use ($project, $units, $engineer) {
                $panel = $units['P'.substr($no, 2)] ?? null;
                $d = Drawing::firstOrNew(['project_id' => $project->id, 'drawing_no' => $no, 'revision' => $rev]);
                $d->fill(['hull_unit_id' => $panel?->id, 'title' => $panel?->name]);
                $d->forceFill([
                    'status' => $status,
                    'released_at' => $status === 'draft' ? null : now()->subDays($releasedDaysAgo)->setTime(14, 0),
                    'released_by_id' => $status === 'draft' ? null : $engineer?->id,
                ])->save();
            };
            foreach (['H-210-01', 'H-210-02', 'H-210-03'] as $no) {
                $drawing($no, 'C', 'released', 120);
            }
            if ($code === 'NB-118') {
                $drawing('H-210-01', 'B', 'superseded', 160);
            } else {
                $drawing('H-210-02', 'D', 'draft');
            }
        }
    }

    // ── Nests, remnants and forming (Shipbuilding Phase 2B-c) ────────────────

    /**
     * NB-119's double bottom on the cutting line. The parts the hull seed marks
     * as cut were cut from real nests — through NestingService, so the plate
     * lot (and its heat) reaches each part and the plate's weight comes off
     * the lot. N-2101's offcut was nested again for brackets (N-2103); two
     * more offcuts are in stock. N-2104 is released and waits at the plasma
     * cutter — scan it with lot HEAT-AH36-7A2291 at the cutting station — and
     * N-2105 is still being planned. 210-01-001, the turn of the bilge, is cut
     * and waits for the plate rolls.
     */
    private function seedNests(): void
    {
        $project = Project::where('code', 'NB-119')->first();
        $plate12 = Material::where('code', 'MAT-PL-AH36-12')->first();
        $plate15 = Material::where('code', 'MAT-PL-AH36-15')->first();
        if (! $project || ! $plate12 || ! $plate15 || \App\Shipbuilding\Models\Nest::where('project_id', $project->id)->exists()) {
            return;
        }

        $service = app(\App\Shipbuilding\Services\NestingService::class);
        $cutter = User::orderBy('id')->first();
        $warehouse = \App\Models\Warehouse::where('is_default', true)->value('id') ?? \App\Models\Warehouse::value('id');
        $plasma = Workstation::where('code', 'SY-PLASMA-1')->value('id');
        $oxy = Workstation::where('code', 'SY-OXYFUEL')->value('id');
        $part = fn (string $no) => Part::where('project_id', $project->id)->where('part_no', $no)->firstOrFail();

        // Brackets for the floors of P210-03, small enough to come out of an offcut.
        $panel = HullUnit::where('project_id', $project->id)->where('code', 'P210-03')->first();
        foreach (['210-03-101' => [600, 400, 8], '210-03-102' => [450, 450, 6]] as $no => [$l, $w, $qty]) {
            Part::firstOrCreate(['project_id' => $project->id, 'part_no' => $no], [
                'hull_unit_id' => $panel->id, 'drawing_no' => 'H-210-03', 'drawing_revision' => 'C', 'part_type' => 'bracket',
                'material_id' => $plate12->id, 'thickness_mm' => 12, 'length_mm' => $l, 'width_mm' => $w,
                'net_weight_kg' => round($l * $w * 12 * 7.85 / 1e6, 1), 'quantity' => $qty, 'status' => 'planned',
            ]);
        }

        $nest = function (string $no, Material $material, array $parts, ?int $machine, float $length = 10000, float $width = 2500) use ($project, $service, $part) {
            $area = 0.0;
            foreach ($parts as $p => $qty) {
                $area += (float) $part($p)->length_mm * (float) $part($p)->width_mm * $qty;
            }
            $nest = \App\Shipbuilding\Models\Nest::create([
                'project_id' => $project->id, 'nest_no' => $no, 'material_id' => $material->id, 'workstation_id' => $machine,
                'plate_length_mm' => $length, 'plate_width_mm' => $width, 'utilisation_pct' => round($area / ($length * $width) * 100, 1),
                'program_ref' => str_replace('-', '', $no).'.NC',
            ]);
            foreach ($parts as $p => $qty) {
                // Parts the hull seed marked cut go back to planned so the nest owns their status.
                $model = $part($p);
                if ($model->status === 'cut') {
                    $model->forceFill(['status' => 'planned'])->save();
                }
                $service->addPart($nest, $model, $qty);
            }

            return $nest;
        };
        $cut = function ($nest, string $code, int $daysAgo) use ($service, $cutter) {
            $service->release($nest);
            $service->cut($nest, $code, $cutter);
            $at = now()->subDays($daysAgo)->setTime(9 + $daysAgo % 6, 15);
            $nest->refresh()->forceFill(['released_at' => $at->copy()->subDay(), 'cut_at' => $at])->save();
            Part::whereIn('id', $nest->nestParts()->pluck('part_id'))->update(['cut_at' => $at]);

            return $nest;
        };

        $n2101 = $cut($nest('N-2101', $plate12, ['210-02-001' => 1], $plasma), 'HEAT-AH36-7A2291', 12);
        $cut($nest('N-2102', $plate12, ['210-02-002' => 1], $plasma), 'HEAT-AH36-7A2307', 11);
        $cut($nest('N-2106', $plate12, ['210-03-001' => 1], $plasma), 'HEAT-AH36-7A2291', 10);
        $cut($nest('N-2107', $plate12, ['210-03-002' => 1], $plasma), 'HEAT-AH36-7A2307', 9);
        $n2110 = $cut($nest('N-2110', $plate15, ['210-01-001' => 1], $oxy), 'HEAT-AH36-8B0114', 8);
        $cut($nest('N-2111', $plate15, ['210-01-002' => 1], $oxy), 'HEAT-AH36-8B0114', 7);

        // Offcuts: N-2101's went into the bracket nest, the other two are in stock.
        $offcut = $service->registerRemnant($n2101, ['length_mm' => 4000, 'width_mm' => 2500, 'warehouse_id' => $warehouse]);
        $service->registerRemnant(\App\Shipbuilding\Models\Nest::where('project_id', $project->id)->where('nest_no', 'N-2102')->first(), ['length_mm' => 4000, 'width_mm' => 2400, 'warehouse_id' => $warehouse]);
        $service->registerRemnant($n2110, ['length_mm' => 3800, 'width_mm' => 2500, 'warehouse_id' => $warehouse]);
        $cut($nest('N-2103', $plate12, ['210-03-101' => 8], $plasma, 4000, 2500), $offcut->remnant_no, 6);

        $service->release($nest('N-2104', $plate12, ['210-02-003' => 1], $plasma));
        $nest('N-2105', $plate12, ['210-02-004' => 1, '210-03-102' => 6], $plasma);
    }

    // ── Steel grades and mill details (Shipbuilding Phase 2B-b) ──────────────

    /**
     * The yard's plate, profile and pipe materials as steel, and each
     * heat-numbered lot's mill details, read from the certificate number in
     * its supplier reference ("BSM-7A2291 / cert 3.2 no. 44817"). The
     * quarantined heat 7A2350 came with a 3.1 certificate where AH36 needs a
     * 3.2 — which is why it is on hold, and why it cannot be released.
     */
    private function seedSteel(): void
    {
        foreach ([
            'MAT-PL-AH36-12' => ['plate', 'AH36', 12, 2500, 10000, null, '3.2'],
            'MAT-PL-AH36-15' => ['plate', 'AH36', 15, 2500, 10000, null, '3.2'],
            'MAT-PL-DH36-20' => ['plate', 'DH36', 20, 2500, 12000, null, '3.2'],
            'MAT-HP-200' => ['profile', 'A', 10, null, 12000, 'HP 200x10', '3.1'],
            'MAT-HP-160' => ['profile', 'A', 8, null, 12000, 'HP 160x8', '3.1'],
            'MAT-PIPE-DN100' => ['pipe', 'P235GH', 6.3, null, 6000, 'DN100', '3.1'],
        ] as $code => [$form, $grade, $t, $width, $length, $designation, $certificate]) {
            $material = Material::where('code', $code)->first();
            if (! $material) {
                continue;
            }
            SteelSpec::updateOrCreate(['material_id' => $material->id], [
                'form' => $form, 'grade' => $grade, 'thickness_mm' => $t, 'std_width_mm' => $width, 'std_length_mm' => $length,
                'profile_designation' => $designation, 'required_certificate' => $certificate,
            ]);
        }

        foreach (MaterialLot::where('lot_number', 'like', 'HEAT-%')->get() as $lot) {
            $heat = substr($lot->lot_number, strrpos($lot->lot_number, '-') + 1);
            preg_match('/cert (\d\.\d) no\. (\d+)/', (string) $lot->supplier_lot_no, $m);
            $quarantined = $heat === '7A2350';

            SteelLotDetail::updateOrCreate(['material_lot_id' => $lot->id], [
                'heat_no' => $heat,
                'certificate_type' => $quarantined ? '3.1' : ($m[1] ?? '3.2'),
                'certificate_no' => $m[2] ?? null,
                'class_stamp' => str_contains($lot->lot_number, 'DH36') ? 'DNV DH36' : (str_contains($lot->lot_number, 'AH36') ? 'DNV AH36' : 'DNV A'),
                'plate_no' => 'P-'.substr(md5($lot->lot_number), 0, 5),
            ]);
        }
    }

    // ── Hull breakdown and parts (Shipbuilding Phase 2B-a) ───────────────────

    /**
     * NB-118 and its sister NB-119: hull → ring sections → the blocks the
     * demo's work orders name → panels of the double-bottom block → parts cut
     * from the yard's AH36 plate and HP profiles. The tug NB-121 skips the
     * ring and block levels and goes straight from hull to panels. Work
     * packages are linked to the block or ring their description names.
     */
    private function seedHull(): void
    {
        $levels = [];
        foreach ([
            'HULL' => ['Hull', 0, false], 'RING' => ['Ring section', 1, true],
            'BLOCK' => ['Block', 2, false], 'PANEL' => ['Panel', 3, false],
        ] as $code => [$name, $depth, $erection]) {
            $levels[$code] = UnitLevel::updateOrCreate(['code' => $code], ['name' => $name, 'depth' => $depth, 'is_erection_unit' => $erection]);
        }

        $service = app(HullUnitService::class);
        $unit = function (Project $project, string $code, ?HullUnit $parent, string $level, array $attributes = []) use ($service, $levels) {
            $data = ['code' => $code, 'level_id' => $levels[$level]->id, 'parent_id' => $parent?->id, 'status' => 'planned', ...$attributes];
            $existing = HullUnit::where('project_id', $project->id)->where('code', $code)->first();

            return $existing ? $service->update($existing, $data)->refresh() : $service->create($project, $data);
        };

        $plate = Material::where('code', 'MAT-PL-AH36-12')->value('id');
        $plate15 = Material::where('code', 'MAT-PL-AH36-15')->value('id');
        $profile = Material::where('code', 'MAT-HP-200')->value('id');

        foreach (['NB-118' => true, 'NB-119' => false] as $code => $first) {
            $project = Project::where('code', $code)->first();
            $status = fn (string $ahead, string $behind) => $first ? $ahead : $behind;

            $hull = $unit($project, 'HULL', null, 'HULL', ['name' => "Hull {$code}", 'net_weight_t' => 1620]);
            $r1 = $unit($project, 'R1', $hull, 'RING', ['name' => 'Aft ring with engine room', 'frame_from' => '-4', 'frame_to' => '30', 'net_weight_t' => 395, 'gross_weight_t' => 452, 'status' => $status('erected', 'planned')]);
            $r2 = $unit($project, 'R2', $hull, 'RING', ['name' => 'Cargo hold 1, aft part', 'frame_from' => '30', 'frame_to' => '62', 'net_weight_t' => 360, 'gross_weight_t' => 398, 'status' => $status('erected', 'planned')]);
            $r3 = $unit($project, 'R3', $hull, 'RING', ['name' => 'Cargo hold 2', 'frame_from' => '62', 'frame_to' => '86', 'net_weight_t' => 412, 'gross_weight_t' => 448, 'status' => $status('assembled', 'planned')]);
            $unit($project, 'R4', $hull, 'RING', ['name' => 'Cargo hold 1, forward part', 'frame_from' => '86', 'frame_to' => '110', 'net_weight_t' => 298, 'gross_weight_t' => 326]);
            $unit($project, 'BOW', $hull, 'RING', ['name' => 'Bow section', 'frame_from' => '110', 'frame_to' => 'FP', 'net_weight_t' => 155, 'gross_weight_t' => 171]);

            $unit($project, 'B110', $r1, 'BLOCK', ['name' => 'Engine room double bottom with main-engine seating', 'net_weight_t' => 88, 'gross_weight_t' => 101, 'side' => 'C', 'status' => $status('erected', 'in_fabrication')]);
            $b210 = $unit($project, 'B210', $r3, 'BLOCK', ['name' => 'Double bottom, cargo hold 2', 'frame_from' => '62', 'frame_to' => '74', 'net_weight_t' => 96.4, 'gross_weight_t' => 104, 'side' => 'C', 'status' => $status('assembled', 'in_fabrication')]);
            $unit($project, 'B320', $r3, 'BLOCK', ['name' => 'Side block, port', 'net_weight_t' => 64, 'gross_weight_t' => 69, 'side' => 'P', 'status' => $status('painted', 'planned')]);
            $unit($project, 'B321', $r3, 'BLOCK', ['name' => 'Side block, starboard', 'net_weight_t' => 64, 'gross_weight_t' => 69, 'side' => 'S', 'status' => $status('assembled', 'in_fabrication')]);
            $unit($project, 'B420', $r3, 'BLOCK', ['name' => 'Main deck block with hatch coaming', 'deck' => 'Main deck', 'net_weight_t' => 71, 'gross_weight_t' => 77, 'status' => $status('assembled', 'in_fabrication')]);
            $unit($project, 'B610', HullUnit::where('project_id', $project->id)->where('code', 'BOW')->first(), 'BLOCK', ['name' => 'Bow block', 'net_weight_t' => 58, 'gross_weight_t' => 63, 'status' => $status('in_fabrication', 'planned')]);

            // Panels of B210 and their parts: shell and inner-bottom plates, floors, longitudinals.
            foreach ([['01', 'Bottom shell panel'], ['02', 'Inner bottom panel'], ['03', 'Floors and girders']] as [$n, $name]) {
                $panel = $unit($project, "P210-{$n}", $b210, 'PANEL', ['name' => $name, 'status' => $status('assembled', 'in_fabrication')]);
                foreach (range(1, 6) as $i) {
                    $isProfile = $i > 4;
                    // The status is set only on a new part: nesting owns it afterwards (seedNests).
                    $part = Part::firstOrNew(['project_id' => $project->id, 'part_no' => sprintf('210-%s-%03d', $n, $i)]);
                    if (! $part->exists) {
                        $part->status = $first ? 'fitted' : ($i <= 2 ? 'cut' : 'planned');
                    }
                    $part->fill([
                        'hull_unit_id' => $panel->id,
                        'drawing_no' => "H-210-{$n}", 'drawing_revision' => 'C',
                        'part_type' => $isProfile ? 'profile' : 'plate',
                        'material_id' => $isProfile ? $profile : ($n === '01' ? $plate15 : $plate),
                        'thickness_mm' => $isProfile ? 10 : ($n === '01' ? 15 : 12),
                        'length_mm' => $isProfile ? 5400 : 6000, 'width_mm' => $isProfile ? null : 1800 + 100 * $i,
                        'net_weight_kg' => $isProfile ? 128.9 : round(6 * (1.8 + 0.1 * $i) * ($n === '01' ? 15 : 12) * 7.85, 1),
                        'quantity' => $isProfile ? 6 : 1,
                        'needs_forming' => $n === '01' && $i === 1, // the turn of the bilge
                    ])->save();
                }
            }
        }

        // The tug: one unit, panels straight under the hull.
        $tug = Project::where('code', 'NB-121')->first();
        $tugHull = $unit($tug, 'HULL', null, 'HULL', ['name' => 'Hull NB-121', 'net_weight_t' => 238, 'status' => 'in_fabrication']);
        foreach (['P-KEEL' => 'Keel and bottom', 'P-SKEG' => 'Skeg and nozzle foundations', 'P-SIDE-P' => 'Side shell, port', 'P-SIDE-S' => 'Side shell, starboard', 'P-DECK' => 'Main deck'] as $code => $name) {
            $unit($tug, $code, $tugHull, 'PANEL', ['name' => $name, 'status' => $code === 'P-KEEL' ? 'assembled' : 'in_fabrication']);
        }

        // Work packages name the unit they build: "… erection of ring section R3 …", "… block B210 …".
        foreach (WorkPackage::with('workOrder:id,description')->get() as $package) {
            $description = (string) $package->workOrder?->description;
            if (preg_match('/\b(B\d{3})\b/', $description, $m) || preg_match('/ring section (R\d)\b/i', $description, $m)) {
                $id = HullUnit::where('project_id', $package->project_id)->where('code', strtoupper($m[1]))->value('id');
                if ($id) {
                    $package->update(['hull_unit_id' => $id]);
                }
            }
        }
    }

    // ── Progress: trade hours, booked hours, weekly history (Phase 1d) ───────

    /**
     * Gives the work packages a split by trade, books the crew's hours on the
     * packages that have started (a little over earned — the yard runs
     * slightly over budget), and writes eight weeks of S-curve history.
     *
     * The history is demo data: earned value for a past week is the current
     * earned value scaled by how much of the plan was due then, since a real
     * yard would have recorded it week by week.
     */
    /** Trade shares of a package: by stage; outfitting by discipline (Phase 4b packages). */
    private static function tradeSplit(WorkPackage $package, array $splits): array
    {
        if ($package->stage === 'outfitting') {
            return ['piping' => ['PIPE_FITTER' => 0.85, 'WELDER' => 0.15], 'electrical' => ['ELECTRICIAN' => 1.0]][$package->discipline] ?? ['FITTER' => 1.0];
        }

        return $splits[$package->stage] ?? ['FITTER' => 1.0];
    }

    private function seedProgress(): void
    {
        $trade = Trade::pluck('id', 'code');
        $splits = [
            'fabrication' => ['FITTER' => 1.0],
            'sub_assembly' => ['WELDER' => 0.5, 'FITTER' => 0.5],
            'block_assembly' => ['WELDER' => 0.55, 'FITTER' => 0.35, 'RIGGER' => 0.10],
            'pre_outfitting' => ['PIPE_FITTER' => 0.8, 'WELDER' => 0.2],
            'painting' => ['PAINTER' => 1.0],
            'erection' => ['WELDER' => 0.4, 'FITTER' => 0.3, 'RIGGER' => 0.15, 'CRANE_OP' => 0.15],
        ];

        $packages = WorkPackage::with('workOrder:id,status,planned_start_at')->get();
        foreach ($packages as $package) {
            foreach (self::tradeSplit($package, $splits) as $code => $share) {
                WorkPackageTradeHours::updateOrCreate(
                    ['work_package_id' => $package->id, 'trade_id' => $trade[$code]],
                    ['budget_hours' => round((float) $package->budget_hours * $share, 1)],
                );
            }
        }

        // Booked hours: earned × 1.08, in 8-hour shifts on the days before today.
        $crew = Worker::where('code', 'like', 'SY-W-%')->orderBy('code')->pluck('id')->all();
        $today = now()->startOfDay();
        // Quantity-fed installation packages (Phase 4b, seeded later) book no demo hours.
        foreach ($packages->filter(fn ($p) => (float) $p->progress_pct > 0 && ! $p->quantity_source) as $n => $package) {
            $shifts = min(60, (int) ceil((float) $package->budget_hours * (float) $package->progress_pct / 100 * 1.08 / 8));
            for ($s = 0; $s < $shifts; $s++) {
                $start = $today->copy()->subDays(1 + intdiv($s, 2))->setTime($s % 2 ? 15 : 7, 0);
                EmployeeActivity::firstOrCreate(
                    ['worker_id' => $crew[($n + $s) % count($crew)], 'work_order_id' => $package->work_order_id, 'starts_at' => $start],
                    ['type' => 'work', 'ends_at' => $start->copy()->addHours(8), 'label' => 'Shipyard demo'],
                );
            }
        }

        // Eight weeks of history for the hulls in build.
        $progress = app(ProgressService::class);
        foreach (Project::whereIn('code', ['NB-118', 'NB-119', 'NB-121'])->get() as $project) {
            $now = $progress->figures($project);
            for ($w = 8; $w >= 1; $w--) {
                $monday = $today->copy()->startOfWeek()->subWeeks($w);
                $then = $progress->figures($project, $monday->copy()->addDays(6)->endOfDay());
                $share = $now['pv'] > 0 ? min(1, $then['pv'] / $now['pv']) : 0;
                ProgressSnapshot::updateOrCreate(
                    ['project_id' => $project->id, 'week_start' => $monday->toDateString()],
                    ['budget_hours' => $now['budget'], 'planned_hours' => $then['pv'], 'earned_hours' => round($now['ev'] * $share, 1), 'actual_hours' => $then['ac']],
                );
            }
        }
    }

    // ── Facilities and bookings (Shipbuilding Phase 1c) ──────────────────────

    /**
     * The yard's berths, floating dock, outfitting quay, assembly halls and
     * cranes, booked by the hulls in build. NB-119 is pencilled onto Berth 1
     * while NB-118 still holds it until launching — a tentative clash the
     * planner flags, which is exactly what a planner has to resolve.
     */
    private function seedFacilities(): void
    {
        $facilities = [];
        foreach ([
            'BERTH-1' => ['Building berth 1', 'building_berth', ['max_length_m' => 120, 'max_beam_m' => 22]],
            'BERTH-2' => ['Building berth 2 (small craft)', 'building_berth', ['max_length_m' => 60, 'max_beam_m' => 16]],
            'DOCK-1' => ['Floating dock 1', 'floating_dock', ['max_length_m' => 110, 'max_beam_m' => 20, 'max_draft_m' => 6.5, 'lift_capacity_t' => 4500]],
            'QUAY-1' => ['Outfitting quay', 'quay', ['max_length_m' => 180, 'max_beam_m' => 40, 'max_draft_m' => 8]],
            'HALL-A' => ['Block assembly hall A', 'assembly_area', ['floor_area_m2' => 2400]],
            'HALL-B' => ['Block assembly hall B', 'assembly_area', ['floor_area_m2' => 1500]],
            'GC-300' => ['Gantry crane 300 t', 'crane', ['lift_capacity_t' => 300]],
            'MC-60' => ['Mobile crane 60 t', 'crane', ['lift_capacity_t' => 60]],
        ] as $code => [$name, $kind, $limits]) {
            $facilities[$code] = Facility::updateOrCreate(['code' => $code], ['name' => $name, 'kind' => $kind, 'is_active' => true, ...$limits]);
        }

        $project = Project::pluck('id', 'code');
        $today = now()->startOfDay();
        $day = fn (int $offset) => $today->copy()->addDays($offset);

        // [facility, project, from, to, status, purpose, area m², load t]
        foreach ([
            ['BERTH-1', 'NB-118', -196, 40, 'confirmed', 'Hull erection until launching', null, null],
            ['BERTH-1', 'NB-119', 12, 160, 'tentative', 'Hull erection — keel laying forecast', null, null],
            ['QUAY-1', 'NB-118', 41, 150, 'confirmed', 'Outfitting afloat', null, null],
            ['BERTH-2', 'NB-121', -88, 60, 'confirmed', 'Tug hull, built as one unit', null, null],
            ['DOCK-1', 'RP-2026-031', 14, 32, 'confirmed', 'Five-year docking survey', null, null],
            ['HALL-A', 'NB-119', -150, 30, 'confirmed', 'Double-bottom and side blocks', 1400, null],
            ['HALL-A', 'NB-118', -60, 20, 'confirmed', 'Bow block B610 on the pin jig', 900, null],
            ['HALL-B', 'NB-122', 60, 200, 'tentative', 'First blocks after steel cutting', 1200, null],
            ['GC-300', 'NB-118', -20, 25, 'confirmed', 'Ring sections R3 and R4', null, 220],
        ] as [$code, $projectCode, $from, $to, $status, $purpose, $area, $load]) {
            FacilityReservation::updateOrCreate(
                ['facility_id' => $facilities[$code]->id, 'project_id' => $project[$projectCode], 'purpose' => $purpose],
                [
                    'starts_at' => $day($from)->startOfDay(), 'ends_at' => $day($to)->endOfDay(),
                    'status' => $status, 'area_m2' => $area, 'load_t' => $load,
                ],
            );
        }
    }

    // ── Work packages (Shipbuilding Phase 1b) ────────────────────────────────

    /**
     * The demo's hull work orders ("NB-118 — …") become work packages of their
     * projects, staged by the shop they run in, and every hull's fabrication,
     * assembly and painting feeds its erection — so the Gantt has a critical
     * path to show. NB-118's ring sections erect in order, R3 before R4.
     */
    private function seedWorkPackages(): void
    {
        $projects = Project::whereIn('code', ['NB-118', 'NB-119', 'NB-121', 'NB-122'])->pluck('id', 'code');

        // line code => [stage, discipline, budget hours]
        $byLine = [
            'PRETREAT' => ['fabrication', 'hull', 120],
            'NCCUT' => ['fabrication', 'hull', 260],
            'PANEL' => ['sub_assembly', 'hull', 640],
            'SUBASM' => ['sub_assembly', 'hull', 520],
            'BLOCK' => ['block_assembly', 'hull', 1450],
            'PIPE' => ['pre_outfitting', 'piping', 380],
            'COATING' => ['painting', 'painting', 420],
            'BERTH' => ['erection', 'hull', 900],
        ];

        $orders = WorkOrder::with('line:id,code')
            ->where('order_no', 'like', 'WO-SY-%')
            ->where(function ($q) use ($projects) {
                foreach ($projects->keys() as $code) {
                    $q->orWhere('description', 'like', "{$code} %");
                }
            })
            ->get();

        $packages = collect();
        foreach ($orders as $order) {
            $code = strtok((string) $order->description, ' ');
            [$stage, $discipline, $hours] = $byLine[$order->line?->code] ?? ['other', 'hull', 300];

            $packages->push(WorkPackage::updateOrCreate(['work_order_id' => $order->id], [
                'project_id' => $projects[$code],
                'stage' => $stage,
                'discipline' => $discipline,
                'budget_hours' => $hours,
                'progress_method' => 'manual',
                'progress_pct' => match ($order->status) {
                    WorkOrder::STATUS_DONE => 100,
                    WorkOrder::STATUS_IN_PROGRESS, WorkOrder::STATUS_BLOCKED => 45,
                    default => 0,
                },
            ]));
        }

        foreach ($packages->groupBy('project_id') as $projectPackages) {
            $erections = $projectPackages->where('stage', 'erection')->sortBy(fn ($p) => $p->workOrder?->planned_start_at)->values();
            if ($erections->isEmpty()) {
                continue;
            }

            // Everything else on the hull must be finished before the first erection.
            foreach ($projectPackages->where('stage', '!=', 'erection') as $package) {
                WpDependency::firstOrCreate(
                    ['predecessor_id' => $package->id, 'successor_id' => $erections->first()->id],
                    ['type' => 'FS', 'lag_days' => 0],
                );
            }
            // Ring sections erect one after another.
            foreach ($erections->sliding(2) as $pair) {
                [$before, $after] = $pair->values()->all();
                WpDependency::firstOrCreate(
                    ['predecessor_id' => $before->id, 'successor_id' => $after->id],
                    ['type' => 'FS', 'lag_days' => 2],
                );
            }
        }
    }

    // ── Vessels, projects and milestones (Shipbuilding Phase 1a) ─────────────

    /**
     * The hulls the yard already builds in this demo (NB-118/119 cargo pair,
     * NB-121 tug, NB-122 service vessel waiting on steel) as vessels and
     * projects, plus one visiting ship in for repair. Milestone dates are
     * relative to today, so slip against plan reads the same whenever the demo
     * is loaded.
     */
    private function seedProjects(): void
    {
        $types = [];
        foreach ([
            'GEN_CARGO' => 'General cargo ship', 'TUG' => 'Harbour tug', 'SOV' => 'Service operation vessel',
            'BULK' => 'Bulk carrier', 'FERRY' => 'Ferry',
        ] as $code => $name) {
            $types[$code] = VesselType::updateOrCreate(['code' => $code], ['name' => $name, 'is_active' => true]);
        }

        $customer = fn (string $code) => Customer::where('code', $code)->value('id');
        $today = now()->startOfDay();
        $day = fn (?int $offset) => $offset === null ? null : $today->copy()->addDays($offset)->toDateString();

        // hull => [vessel, project, milestones: type => [planned, forecast, actual, payment %, contractual]]
        $fleet = [
            'NB-118' => [
                ['name' => 'Nordic Trader', 'imo_no' => '9074729', 'type' => 'GEN_CARGO', 'class_society' => 'DNV', 'class_notation' => '1A General cargo carrier, ICE-1A', 'flag' => 'MT',
                    'loa_m' => 89.95, 'beam_m' => 15.40, 'depth_m' => 7.60, 'design_draft_m' => 6.10, 'lightship_t' => 1850, 'dwt_t' => 5200, 'gt' => 3990],
                ['name' => 'Coastal cargo ship 5,200 dwt — first of series', 'customer' => 'CUST-NORDCARGO', 'series_code' => 'CC-5200', 'status' => 'active',
                    'contract' => -420, 'start' => -330, 'end' => 150, 'budget_hours' => 185000, 'contract_value' => 24500000],
                ['contract' => [-420, null, -420, 10, true], 'steel_cutting' => [-330, null, -328, null, false], 'keel_laying' => [-200, null, -196, 20, false],
                    'launching' => [30, 40, null, 30, false], 'sea_trials' => [125, 135, null, null, false], 'delivery' => [150, 160, null, 40, true]],
            ],
            'NB-119' => [
                ['name' => null, 'imo_no' => null, 'type' => 'GEN_CARGO', 'class_society' => 'DNV', 'class_notation' => '1A General cargo carrier, ICE-1A', 'flag' => 'MT',
                    'loa_m' => 89.95, 'beam_m' => 15.40, 'depth_m' => 7.60, 'design_draft_m' => 6.10, 'dwt_t' => 5200],
                ['name' => 'Coastal cargo ship 5,200 dwt — second of series', 'customer' => 'CUST-NORDCARGO', 'series_code' => 'CC-5200', 'status' => 'active',
                    'contract' => -420, 'start' => -150, 'end' => 330, 'budget_hours' => 176000, 'contract_value' => 24500000],
                ['contract' => [-420, null, -420, 10, true], 'steel_cutting' => [-150, null, -150, null, false], 'keel_laying' => [-10, 12, null, 20, false],
                    'launching' => [150, null, null, 30, false], 'sea_trials' => [300, null, null, null, false], 'delivery' => [330, null, null, 40, true]],
            ],
            'NB-121' => [
                ['name' => 'Gdańsk Tug 7', 'imo_no' => null, 'type' => 'TUG', 'class_society' => 'PRS', 'class_notation' => 'KM Tug, Fire-fighting ship 1', 'flag' => 'PL',
                    'loa_m' => 32.00, 'beam_m' => 12.20, 'depth_m' => 5.10, 'design_draft_m' => 4.90, 'gt' => 420],
                ['name' => '32 m ASD harbour tug', 'customer' => 'CUST-HARBOURTOW', 'series_code' => null, 'status' => 'active',
                    'contract' => -200, 'start' => -90, 'end' => 100, 'budget_hours' => 42000, 'contract_value' => 7800000],
                ['contract' => [-200, null, -200, 20, true], 'steel_cutting' => [-90, null, -88, null, false], 'keel_laying' => [5, 5, null, 30, false],
                    'launching' => [60, null, null, null, false], 'sea_trials' => [90, null, null, null, false], 'delivery' => [100, null, null, 50, true]],
            ],
            'NB-122' => [
                ['name' => null, 'imo_no' => null, 'type' => 'SOV', 'class_society' => 'DNV', 'class_notation' => '1A Offshore service vessel, DYNPOS(AUTR)', 'flag' => 'NO',
                    'loa_m' => 70.00, 'beam_m' => 16.80],
                ['name' => 'Service operation vessel for offshore wind', 'customer' => 'CUST-WINDSERVICE', 'series_code' => null, 'status' => 'planning',
                    'contract' => -30, 'start' => 60, 'end' => 610, 'budget_hours' => 260000, 'contract_value' => 38000000],
                ['contract' => [-30, null, -30, 15, true], 'steel_cutting' => [60, 75, null, 15, false], 'keel_laying' => [200, null, null, 20, false],
                    'launching' => [400, null, null, 20, false], 'sea_trials' => [560, null, null, null, false], 'delivery' => [610, null, null, 30, true]],
            ],
        ];

        foreach ($fleet as $hull => [$v, $p, $milestones]) {
            $vessel = Vessel::updateOrCreate(['hull_no' => $hull], [
                ...collect($v)->except('type')->all(),
                'vessel_type_id' => $types[$v['type']]->id,
                'built_by_us' => true,
            ]);

            $project = Project::updateOrCreate(['code' => $hull], [
                'name' => $p['name'], 'type' => 'newbuild', 'vessel_id' => $vessel->id, 'customer_id' => $customer($p['customer']),
                'series_code' => $p['series_code'], 'status' => $p['status'], 'contract_signed_at' => $day($p['contract']),
                'planned_start_date' => $day($p['start']), 'planned_end_date' => $day($p['end']),
                'budget_hours' => $p['budget_hours'], 'contract_value' => $p['contract_value'], 'currency' => 'EUR',
            ]);

            $order = 10;
            foreach ($milestones as $type => [$planned, $forecast, $actual, $payment, $contractual]) {
                $project->milestones()->updateOrCreate(['type' => $type], [
                    'name' => \App\Shipbuilding\Models\Milestone::DEFAULT_NAMES[$type],
                    'planned_date' => $day($planned), 'forecast_date' => $day($forecast), 'actual_date' => $day($actual),
                    'payment_pct' => $payment, 'is_contractual' => $contractual,
                    'invoiced_at' => $actual !== null && $payment ? $day($actual + 7) : null,
                    'sort_order' => $order,
                ]);
                $order += 10;
            }
        }

        // A visiting ship in for docking: a repair project on someone else's vessel.
        $tern = Vessel::updateOrCreate(['imo_no' => '9321483'], [
            'name' => 'Baltic Tern', 'hull_no' => null, 'vessel_type_id' => $types['TUG']->id, 'class_society' => 'BV', 'flag' => 'PL',
            'loa_m' => 28.50, 'beam_m' => 10.40, 'design_draft_m' => 4.20, 'gt' => 310, 'built_by_us' => false,
        ]);
        $repair = Project::updateOrCreate(['code' => 'RP-2026-031'], [
            'name' => 'Baltic Tern — five-year docking survey and propeller repair', 'type' => 'repair', 'vessel_id' => $tern->id,
            'customer_id' => $customer('CUST-HARBOURTOW'), 'status' => 'planning', 'contract_signed_at' => $day(-5),
            'planned_start_date' => $day(14), 'planned_end_date' => $day(32), 'budget_hours' => 2400, 'contract_value' => 310000, 'currency' => 'EUR',
        ]);
        $repair->milestones()->updateOrCreate(['type' => 'custom', 'name' => 'Docking'], ['planned_date' => $day(14), 'sort_order' => 10]);
        $repair->milestones()->updateOrCreate(['type' => 'delivery'], ['name' => 'Redelivery', 'planned_date' => $day(32), 'is_contractual' => true, 'payment_pct' => 100, 'sort_order' => 20]);
    }

    // ── Workforce (Shipbuilding Phase 0c) ────────────────────────────────────

    /**
     * Trades, qualification types, a welding subcontractor and a crew of
     * workers whose qualifications cover every status — dated relative to
     * today, so "expiring" and "expired" stay true whenever the demo is loaded.
     */
    private function seedWorkforce(): void
    {
        $trades = [];
        foreach ([
            'WELDER' => 'Welder', 'FITTER' => 'Ship fitter', 'PIPE_FITTER' => 'Pipe fitter',
            'ELECTRICIAN' => 'Marine electrician', 'PAINTER' => 'Blaster / painter',
            'RIGGER' => 'Rigger', 'CRANE_OP' => 'Crane operator', 'NDT' => 'NDT technician',
        ] as $code => $name) {
            $trades[$code] = Trade::updateOrCreate(['code' => $code], ['name' => $name, 'is_active' => true]);
        }

        $types = [];
        foreach ([
            // code => [name, category, validity months, warning days, scan required]
            'WELD_9606_135' => ['Welder ISO 9606-1, MAG (135)', 'welding', 24, 45, true],
            'WELD_9606_136' => ['Welder ISO 9606-1, FCAW (136)', 'welding', 24, 45, true],
            'NDT_UT2' => ['NDT ISO 9712 UT level 2', 'ndt', 60, 90, true],
            'NDT_MT2' => ['NDT ISO 9712 MT level 2', 'ndt', 60, 90, true],
            'RIGGER' => ['Rigger / slinger', 'lifting', 36, 30, false],
            'CRANE_OP' => ['Overhead and gantry crane operator', 'lifting', 60, 60, true],
            'CONFINED_SPACE' => ['Confined-space entry', 'safety', 24, 30, false],
            'FIRE_WATCH' => ['Hot-work fire watch', 'safety', 12, 30, false],
        ] as $code => [$name, $category, $months, $warn, $scan]) {
            $types[$code] = QualificationType::updateOrCreate(['code' => $code], [
                'name' => $name, 'category' => $category, 'default_validity_months' => $months,
                'warning_days' => $warn, 'requires_document' => $scan, 'is_active' => true,
            ]);
        }

        $contractor = Company::updateOrCreate(['code' => 'SUP-BALTWELD'], [
            'name' => 'Baltic Weld Services Sp. z o.o.', 'type' => Company::TYPE_SUPPLIER, 'is_active' => true,
        ]);

        $today = now()->startOfDay();
        // worker code => [name, trade, own staff?, qualifications: [type, expires in days (null = none), scan on file]]
        $crew = [
            'SY-W-001' => ['Adam Zieliński', 'WELDER', true, [['WELD_9606_135', 400, true], ['FIRE_WATCH', 200, false]]],
            'SY-W-002' => ['Marek Pawlak', 'WELDER', true, [['WELD_9606_135', 20, true], ['WELD_9606_136', 500, true]]],
            'SY-W-003' => ['Tomasz Król', 'WELDER', true, [['WELD_9606_136', -12, true]]],
            'SY-W-004' => ['Paweł Duda', 'WELDER', false, [['WELD_9606_135', 300, false]]],
            'SY-W-005' => ['Jan Sikora', 'WELDER', false, [['WELD_9606_135', 600, true], ['CONFINED_SPACE', 15, false]]],
            'SY-W-006' => ['Anna Wiśniewska', 'NDT', true, [['NDT_UT2', 900, true], ['NDT_MT2', 60, true]]],
            'SY-W-007' => ['Piotr Mazur', 'FITTER', true, [['CONFINED_SPACE', 250, false]]],
            'SY-W-008' => ['Krzysztof Nowicki', 'FITTER', true, [['CONFINED_SPACE', -40, false]]],
            'SY-W-009' => ['Łukasz Baran', 'PIPE_FITTER', true, [['FIRE_WATCH', 120, false]]],
            'SY-W-010' => ['Robert Kaczmarek', 'ELECTRICIAN', true, [['CONFINED_SPACE', 400, false]]],
            'SY-W-011' => ['Dariusz Lis', 'RIGGER', true, [['RIGGER', 700, false]]],
            'SY-W-012' => ['Zbigniew Wójtowicz', 'CRANE_OP', true, [['CRANE_OP', 45, true], ['RIGGER', 500, false]]],
            'SY-W-013' => ['Grzegorz Pietrzak', 'PAINTER', false, [['CONFINED_SPACE', 300, false]]],
            'SY-W-014' => ['Ewa Michalska', 'PAINTER', true, []],
        ];

        $badge = 1000;
        foreach ($crew as $code => [$name, $trade, $ownStaff, $qualifications]) {
            $worker = Worker::updateOrCreate(['code' => $code], ['name' => $name, 'is_active' => true]);
            WorkerProfile::updateOrCreate(['worker_id' => $worker->id], [
                'trade_id' => $trades[$trade]->id,
                'contractor_company_id' => $ownStaff ? null : $contractor->id,
                'badge_no' => 'BY-'.(++$badge),
            ]);

            foreach ($qualifications as [$type, $expiresInDays, $scanOnFile]) {
                $months = $types[$type]->default_validity_months;
                $expires = $expiresInDays === null ? null : $today->copy()->addDays($expiresInDays);
                $qualification = WorkerQualification::updateOrCreate(
                    ['worker_id' => $worker->id, 'qualification_type_id' => $types[$type]->id],
                    [
                        'certificate_no' => sprintf('%s-%s', $type, substr($code, -3)),
                        'issued_by' => str_starts_with($type, 'NDT') ? 'UDT-CERT' : (str_starts_with($type, 'WELD') ? 'DNV' : 'Baltic Yard Training Centre'),
                        'issued_at' => ($expires ?? $today)->copy()->subMonthsNoOverflow($months ?? 12)->toDateString(),
                        'expires_at' => $expires?->toDateString(),
                    ],
                );

                // A demo scan record (no file on disk — the download answers 404),
                // so "missing document" only shows where it is meant to.
                if ($scanOnFile && $qualification->certificate_attachment_id === null) {
                    $attachment = Attachment::create([
                        'entity_type' => WorkerQualification::ATTACHMENT_ENTITY,
                        'entity_id' => $qualification->id,
                        'original_name' => "{$qualification->certificate_no}.pdf",
                        'storage_path' => "attachments/shipbuilding/certificates/demo/{$qualification->certificate_no}.pdf",
                        'mime_type' => 'application/pdf',
                        'file_size' => 0,
                    ]);
                    $qualification->forceFill(['certificate_attachment_id' => $attachment->id])->save();
                }
            }
        }
    }

    // ── Issue types ──────────────────────────────────────────────────────────

    private function seedIssueTypes(): void
    {
        $types = [
            ['code' => 'WELD_DEFECT',       'name' => 'Weld Defect (NDT Indication)',     'severity' => 'HIGH',     'is_blocking' => true],
            ['code' => 'DIM_DEVIATION',     'name' => 'Dimensional Deviation',            'severity' => 'HIGH',     'is_blocking' => true],
            // Same definition as the machine shop's, so loading either dataset
            // leaves the shared code unchanged.
            ['code' => 'MATERIAL_CERT',     'name' => 'Material Certificate Missing',     'severity' => 'HIGH',     'is_blocking' => true],
            ['code' => 'HEAT_MISMATCH',     'name' => 'Heat Number Mismatch',             'severity' => 'HIGH',     'is_blocking' => true],
            ['code' => 'CRANE_DOWN',        'name' => 'Crane Unavailable',                'severity' => 'CRITICAL', 'is_blocking' => true],
            ['code' => 'HOT_WORK_PERMIT',   'name' => 'Hot Work Permit / Gas-free Certificate', 'severity' => 'CRITICAL', 'is_blocking' => true],
            ['code' => 'DRAWING_REV',       'name' => 'Drawing Revision Conflict',        'severity' => 'HIGH',     'is_blocking' => true],
            ['code' => 'COATING_DFT',       'name' => 'Coating Out of Specification',     'severity' => 'MEDIUM',   'is_blocking' => false],
            ['code' => 'DISTORTION',        'name' => 'Welding Distortion',               'severity' => 'MEDIUM',   'is_blocking' => false],
            ['code' => 'PLASMA_CONSUMABLE', 'name' => 'Plasma Torch Consumables Worn',    'severity' => 'MEDIUM',   'is_blocking' => false],
        ];

        foreach ($types as $type) {
            DB::table('issue_types')->updateOrInsert(
                ['code' => $type['code']],
                array_merge($type, ['is_active' => true])
            );
        }
    }

    // ── Lines (shops) ────────────────────────────────────────────────────────

    /** @return array<string, Line> */
    private function seedLines(): array
    {
        $defs = [
            ['code' => 'PRETREAT', 'name' => 'Steel Stockyard & Pre-treatment', 'description' => 'Plates and profiles checked against mill certificates, straightened, shot-blasted and shop-primed'],
            ['code' => 'NCCUT',    'name' => 'Plate & Profile Cutting',         'description' => 'CNC plasma and oxy-fuel cutting of nested plates, robotic profile cutting, plate rolling and pressing'],
            ['code' => 'PANEL',    'name' => 'Panel Line',                      'description' => 'One-sided submerged-arc butt welding of flat panels, stiffener fitting and fillet welding'],
            ['code' => 'SUBASM',   'name' => 'Sub-assembly Shop',               'description' => 'Web frames, floors, girders and brackets fitted and welded on the shop floor'],
            ['code' => 'BLOCK',    'name' => 'Block Assembly Hall',             'description' => 'Flat and curved hull blocks assembled on jigs, NDT and dimensional control'],
            ['code' => 'PIPE',     'name' => 'Pipe Shop',                       'description' => 'Pipe cutting, bending, spool welding and hydrostatic testing for on-block outfitting'],
            ['code' => 'COATING',  'name' => 'Blasting & Painting Hall',        'description' => 'Block blasting to Sa 2½ and coating to the paint specification under controlled humidity'],
            ['code' => 'BERTH',    'name' => 'Building Berth & Erection',       'description' => 'Block erection with the gantry crane, fairing, erection-joint welding and class hold points'],
        ];

        $result = [];
        foreach ($defs as $def) {
            $result[$def['code']] = Line::updateOrCreate(['code' => $def['code']], array_merge($def, ['is_active' => true]));
        }

        return $result;
    }

    // ── Workstations ─────────────────────────────────────────────────────────

    /** @return array<string, Workstation> */
    private function seedWorkstations(array $lines): array
    {
        $defs = [
            ['line' => 'PRETREAT', 'code' => 'SY-STRAIGHT',     'name' => 'Plate Straightening Rolls',               'workstation_type' => 'straightener'],
            ['line' => 'PRETREAT', 'code' => 'SY-SHOTBLAST',    'name' => 'Shot-blasting & Priming Line',            'workstation_type' => 'shot_blast'],

            ['line' => 'NCCUT',    'code' => 'SY-PLASMA-1',     'name' => 'CNC Plasma Cutter #1 (bevel head)',       'workstation_type' => 'plasma_cutter'],
            ['line' => 'NCCUT',    'code' => 'SY-PLASMA-2',     'name' => 'CNC Plasma Cutter #2',                    'workstation_type' => 'plasma_cutter'],
            ['line' => 'NCCUT',    'code' => 'SY-OXYFUEL',      'name' => 'Oxy-fuel Cutter (thick plate)',           'workstation_type' => 'oxy_cutter'],
            ['line' => 'NCCUT',    'code' => 'SY-PROFILE',      'name' => 'Robotic Profile Cutting Line',            'workstation_type' => 'profile_cutter'],
            ['line' => 'NCCUT',    'code' => 'SY-ROLLS',        'name' => 'Plate Rolling Machine',                   'workstation_type' => 'plate_forming'],
            ['line' => 'NCCUT',    'code' => 'SY-PRESS',        'name' => 'Hydraulic Bending Press (800 t)',         'workstation_type' => 'plate_forming'],

            ['line' => 'PANEL',    'code' => 'SY-PANEL-SAW',    'name' => 'One-sided SAW Butt Welding Station',      'workstation_type' => 'panel_welding'],
            ['line' => 'PANEL',    'code' => 'SY-STIFF-GANTRY', 'name' => 'Stiffener Fitting & Fillet Welding Gantry', 'workstation_type' => 'panel_welding'],

            ['line' => 'SUBASM',   'code' => 'SY-SUB-BAY1',     'name' => 'Sub-assembly Bay 1 (webs & floors)',      'workstation_type' => 'subassembly_bay'],
            ['line' => 'SUBASM',   'code' => 'SY-SUB-BAY2',     'name' => 'Sub-assembly Bay 2 (girders & brackets)', 'workstation_type' => 'subassembly_bay'],

            ['line' => 'BLOCK',    'code' => 'SY-JIG-FLAT',     'name' => 'Flat Block Assembly Jig',                 'workstation_type' => 'block_jig'],
            ['line' => 'BLOCK',    'code' => 'SY-JIG-PIN',      'name' => 'Curved Block Pin Jig',                    'workstation_type' => 'block_jig'],
            ['line' => 'BLOCK',    'code' => 'SY-NDT',          'name' => 'NDT Station (UT / MT)',                   'workstation_type' => 'ndt'],
            ['line' => 'BLOCK',    'code' => 'SY-DIMCON',       'name' => 'Dimensional Control (total station)',     'workstation_type' => 'dimensional_control'],

            ['line' => 'PIPE',     'code' => 'SY-PIPE-CUT',     'name' => 'Pipe Cutting & Bevelling Machine',        'workstation_type' => 'pipe_cutter'],
            ['line' => 'PIPE',     'code' => 'SY-PIPE-BEND',    'name' => 'CNC Pipe Bender',                         'workstation_type' => 'pipe_bender'],
            ['line' => 'PIPE',     'code' => 'SY-SPOOL-WELD',   'name' => 'Spool Welding Bay',                       'workstation_type' => 'spool_welding'],
            ['line' => 'PIPE',     'code' => 'SY-HYDRO',        'name' => 'Hydrostatic Test Bench',                  'workstation_type' => 'pressure_test'],

            ['line' => 'COATING',  'code' => 'SY-BLAST-HALL',   'name' => 'Block Blasting Hall',                     'workstation_type' => 'blast_hall'],
            ['line' => 'COATING',  'code' => 'SY-PAINT-HALL',   'name' => 'Block Painting Hall',                     'workstation_type' => 'paint_hall'],

            ['line' => 'BERTH',    'code' => 'SY-GANTRY',       'name' => 'Goliath Gantry Crane (300 t)',            'workstation_type' => 'gantry_crane'],
            ['line' => 'BERTH',    'code' => 'SY-BERTH-1',      'name' => 'Building Berth No. 1',                    'workstation_type' => 'building_berth'],
            ['line' => 'BERTH',    'code' => 'SY-ERECT-WELD',   'name' => 'Erection Joint Welding Team',             'workstation_type' => 'erection_welding'],
        ];

        $result = [];
        foreach ($defs as $def) {
            $result[$def['code']] = Workstation::updateOrCreate(
                ['code' => $def['code']],
                [
                    'line_id' => $lines[$def['line']]->id,
                    'name' => $def['name'],
                    'workstation_type' => $def['workstation_type'],
                    'is_active' => true,
                ]
            );
        }

        return $result;
    }

    // ── Product types ────────────────────────────────────────────────────────

    /** @return array<string, ProductType> */
    private function seedProductTypes(): array
    {
        $defs = [
            // What the berth delivers.
            ['code' => 'RING-HOLD', 'name' => 'Cargo Hold Ring Section',   'description' => 'Erected hull ring section: double bottom, port and starboard side blocks and main deck block, welded and surveyed on the berth', 'unit_of_measure' => 'pcs'],
            ['code' => 'TUG-HULL',  'name' => 'Harbour Tug Hull (32 m)',   'description' => 'Complete hull of a 32 m ASD harbour tug, built as one unit on the berth — small enough to skip the block level', 'unit_of_measure' => 'pcs'],

            // Hull blocks.
            ['code' => 'BLK-DB',    'name' => 'Double-bottom Block',       'description' => 'Flat double-bottom block: bottom shell, inner bottom, floors and girders. About 65 t, built upside down on the flat jig', 'unit_of_measure' => 'pcs'],
            ['code' => 'BLK-SIDE',  'name' => 'Side Shell Block',          'description' => 'Side shell with longitudinals and web frames, single curvature at the bilge. About 48 t', 'unit_of_measure' => 'pcs'],
            ['code' => 'BLK-DECK',  'name' => 'Main Deck Block',           'description' => 'Main deck panel with deck transverses and hatch coaming. About 35 t', 'unit_of_measure' => 'pcs'],
            ['code' => 'BLK-BOW',   'name' => 'Bow Block',                 'description' => 'Double-curved bow block built on the pin jig from rolled and pressed shell plates. About 28 t', 'unit_of_measure' => 'pcs'],
            ['code' => 'BLK-ER',    'name' => 'Engine Room Block',         'description' => 'Engine room double bottom with main-engine seating, pre-outfitted with sea chest and pipe spools on block. About 72 t', 'unit_of_measure' => 'pcs'],

            // Outfitting.
            ['code' => 'SPOOL',     'name' => 'Pipe Spool',                'description' => 'Prefabricated pipe spool to isometric drawing, hydrostatically tested and tagged for on-block outfitting', 'unit_of_measure' => 'pcs'],

            // Interim products. Each needs a product type because that is what a
            // routing is written against, and the routing is what lets a BOM
            // line for it explode into the level below.
            ['code' => 'SY_PANEL',  'name' => 'Flat Stiffened Panel',      'description' => 'Butt-welded plate panel with bulb-flat stiffeners, made on the panel line', 'unit_of_measure' => 'pcs'],
            ['code' => 'SY_WEB',    'name' => 'Web Frame',                 'description' => 'Web frame or floor with face plate and brackets, fitted and welded in the sub-assembly bays', 'unit_of_measure' => 'pcs'],
            ['code' => 'SY_SHELL',  'name' => 'Formed Shell Plate',        'description' => 'Shell plate rolled and pressed to the frame-line templates for curved blocks', 'unit_of_measure' => 'pcs'],
            ['code' => 'SY_PART',   'name' => 'Cut Plate Part',            'description' => 'Primed plate part cut from a nest on the CNC plasma, marked with part number and heat number', 'unit_of_measure' => 'pcs'],
            ['code' => 'SY_STIFF',  'name' => 'Cut Stiffener',             'description' => 'Bulb-flat profile cut to length with end cuts and scallops on the profile robot', 'unit_of_measure' => 'pcs'],
        ];

        $result = [];
        foreach ($defs as $def) {
            $result[$def['code']] = ProductType::updateOrCreate(['code' => $def['code']], array_merge($def, ['is_active' => true]));
        }

        return $result;
    }

    // ── Process templates (routings) ─────────────────────────────────────────

    /** @return array<string, ProcessTemplate> */
    private function seedProcessTemplates(array $pt, array $ws): array
    {
        $t = [];

        $t['RING-HOLD'] = $this->createTemplate($pt['RING-HOLD'], 'Cargo Hold Ring Section — erection v1', [
            [1, 'Pre-erection check',         'Check block weights against the weighing report, lifting lugs against the lifting plan and each block\'s dimensional report. The lift does not start without the approved lifting plan.', 60, null],
            [2, 'Lift & land double bottom',  'Land the double bottom on the keel blocks to the berth sight line. Check centreline and height at both ends before releasing the crane.', 240, $ws['SY-GANTRY'] ?? null],
            [3, 'Erect side blocks',          'Erect port and starboard side blocks, shore them and pull the erection butts to the gap tolerance with strongbacks. Stop lifting above 12 m/s wind.', 480, $ws['SY-GANTRY'] ?? null],
            [4, 'Land deck block',            'Land the main deck block between the side blocks and check the hatch coaming diagonals.', 240, $ws['SY-GANTRY'] ?? null],
            [5, 'Fairing & alignment',        'Fair the erection joints to the alignment tolerance and record the survey before any welding starts.', 480, $ws['SY-BERTH-1'] ?? null],
            [6, 'Erection joint welding',     'Weld the erection joints to the welding sequence, from the centreline outwards. Every tank entry needs a valid hot-work permit and gas-free certificate.', 1920, $ws['SY-ERECT-WELD'] ?? null],
            [7, 'NDT of erection joints',     'UT the butts and MT the critical fillets to the NDT plan. Repairs are re-tested before the joint is released.', 360, $ws['SY-NDT'] ?? null],
            [8, 'Class survey hold point',    'Class surveyor reviews the erection joints and NDT reports. No tank testing until the hold point is signed off.', 120, null],
        ]);

        $t['TUG-HULL'] = $this->createTemplate($pt['TUG-HULL'], 'Harbour Tug Hull — unit build v1', [
            [1, 'Keel laying',                'Set the keel on the berth to the sight line. Keel laying is a contract milestone — record the date and the surveyor present.', 240, $ws['SY-BERTH-1'] ?? null],
            [2, 'Erect bottom & frames',      'Erect the bottom panels and transverse frames on the keel; check frame spacing and squareness at every station.', 2400, $ws['SY-BERTH-1'] ?? null],
            [3, 'Shell plating',              'Fit the formed shell plates frame by frame, working from midship towards the ends.', 2400, $ws['SY-BERTH-1'] ?? null],
            [4, 'Deck & superstructure seat', 'Fit the deck panels and the seat for the superstructure. Check the towing-winch seating against the vendor drawing.', 1440, $ws['SY-BERTH-1'] ?? null],
            [5, 'Welding & fairing',          'Weld out to the sequence and fair the shell — on a hull this size distortion shows from the quay.', 2880, $ws['SY-ERECT-WELD'] ?? null],
            [6, 'NDT & tank testing',         'NDT to the plan, then air- and hose-test the tanks with the surveyor.', 480, $ws['SY-NDT'] ?? null],
            [7, 'Blast & coat hull',          'Blast and coat the hull to the paint specification; log DFT, humidity and dew point for every coat.', 1440, $ws['SY-PAINT-HALL'] ?? null],
            [8, 'Class survey hold point',    'Hull construction survey before launch preparations begin.', 120, null],
        ]);

        // Blocks share one shape — kit, build on the jig, weld, prove, coat,
        // release — with the jig and the build sequence differing.
        $blockTail = fn (int $from) => [
            [$from,     'NDT — UT / MT',       'Test butts and critical fillets to the NDT plan. The class surveyor witnesses this hold point.', 240, $ws['SY-NDT'] ?? null],
            [$from + 1, 'Dimensional control', 'Survey the block with the total station: erection butts, main dimensions and diagonals, ±5 mm at the erection edges.', 120, $ws['SY-DIMCON'] ?? null],
            [$from + 2, 'Blasting to Sa 2½',   'Blast to Sa 2½ and check the surface profile before the hall humidity changes.', 480, $ws['SY-BLAST-HALL'] ?? null],
            [$from + 3, 'Coating',             'Apply the coating system to the paint specification (PSPC in ballast tanks). Log DFT, humidity and dew point for every coat.', 960, $ws['SY-PAINT-HALL'] ?? null],
            [$from + 4, 'Release to erection', 'Weigh the block, fit the lifting lugs and hand the block over to the berth with its dimensional and NDT reports.', 30, null],
        ];

        $kitCheck = [1, 'Block kit & drawing check', 'Confirm the block drawing revision against the work order and that every panel, web and part on the kit list is on the pallet.', 60, null];

        $t['BLK-DB'] = $this->createTemplate($pt['BLK-DB'], 'Double-bottom Block — assembly v1', [
            $kitCheck,
            [2, 'Lay inner bottom panel on jig', 'Lay the inner bottom panel face down on the flat jig — the block is built upside down.', 240, $ws['SY-JIG-FLAT'] ?? null],
            [3, 'Fit floors and girders',        'Fit floors and girders to the marking lines; check squareness at every third floor.', 960, $ws['SY-JIG-FLAT'] ?? null],
            [4, 'Land bottom shell panel',       'Land the bottom shell panel and pull it down to the floors with dogs and wedges.', 480, $ws['SY-JIG-FLAT'] ?? null],
            [5, 'Block welding',                 'Weld to the block welding sequence. Record WPS and welder ID for every joint on the weld map.', 1440, $ws['SY-JIG-FLAT'] ?? null],
            ...$blockTail(6),
        ]);

        $t['BLK-SIDE'] = $this->createTemplate($pt['BLK-SIDE'], 'Side Shell Block — assembly v1', [
            $kitCheck,
            [2, 'Lay side shell panel on jig',   'Lay the side shell panel on the jig and set the bilge curvature with the adjustable supports.', 240, $ws['SY-JIG-FLAT'] ?? null],
            [3, 'Fit web frames',                'Fit the web frames and stringers to the marking lines.', 720, $ws['SY-JIG-FLAT'] ?? null],
            [4, 'Block welding',                 'Weld to the block welding sequence. Record WPS and welder ID on the weld map.', 1200, $ws['SY-JIG-FLAT'] ?? null],
            ...$blockTail(5),
        ]);

        $t['BLK-DECK'] = $this->createTemplate($pt['BLK-DECK'], 'Main Deck Block — assembly v1', [
            $kitCheck,
            [2, 'Lay deck panel on jig',         'Lay the deck panel face down on the flat jig.', 180, $ws['SY-JIG-FLAT'] ?? null],
            [3, 'Fit transverses & hatch coaming', 'Fit the deck transverses and the hatch coaming; check the coaming diagonals before welding.', 720, $ws['SY-JIG-FLAT'] ?? null],
            [4, 'Block welding',                 'Weld to the block welding sequence. Record WPS and welder ID on the weld map.', 1080, $ws['SY-JIG-FLAT'] ?? null],
            ...$blockTail(5),
        ]);

        $t['BLK-BOW'] = $this->createTemplate($pt['BLK-BOW'], 'Bow Block — pin jig assembly v1', [
            $kitCheck,
            [2, 'Set up pin jig',                'Set the pin heights from the jig table for this block and check them with the total station.', 240, $ws['SY-JIG-PIN'] ?? null],
            [3, 'Land formed shell plates',      'Land the formed shell plates on the pins and tack the seams; gaps over 3 mm go back to forming.', 720, $ws['SY-JIG-PIN'] ?? null],
            [4, 'Fit frames & stringers',        'Fit the frames and stringers to the shell marking.', 960, $ws['SY-JIG-PIN'] ?? null],
            [5, 'Block welding',                 'Weld to the sequence, balanced port and starboard to hold the shape.', 1440, $ws['SY-JIG-PIN'] ?? null],
            ...$blockTail(6),
        ]);

        $t['BLK-ER'] = $this->createTemplate($pt['BLK-ER'], 'Engine Room Block — assembly & pre-outfitting v1', [
            $kitCheck,
            [2, 'Lay inner bottom panel on jig', 'Lay the inner bottom panel face down on the flat jig.', 240, $ws['SY-JIG-FLAT'] ?? null],
            [3, 'Fit floors, girders & engine seating', 'Fit floors and girders, then the main-engine seating. Seating height and level are checked against the engine maker\'s drawing.', 1200, $ws['SY-JIG-FLAT'] ?? null],
            [4, 'Land bottom shell panel',       'Land the bottom shell panel including the sea chest opening.', 480, $ws['SY-JIG-FLAT'] ?? null],
            [5, 'Block welding',                 'Weld to the block welding sequence. Record WPS and welder ID on the weld map.', 1680, $ws['SY-JIG-FLAT'] ?? null],
            [6, 'Pre-outfit sea chest & spools', 'Fit the sea chest gratings and the pipe spools tagged for this block while it is still open — on-block outfitting saves days on the berth.', 720, $ws['SY-JIG-FLAT'] ?? null],
            ...$blockTail(7),
        ]);

        $t['SPOOL'] = $this->createTemplate($pt['SPOOL'], 'Pipe Spool — fabrication v1', [
            [1, 'Isometric & material check', 'Check the isometric revision, pipe class and material certificates before cutting.', 10, null],
            [2, 'Cut & bevel',                'Cut to the isometric lengths and bevel the weld ends.', 15, $ws['SY-PIPE-CUT'] ?? null],
            [3, 'Bend',                       'Bend on the CNC bender from the bending table; check angle and plane on the first bend.', 20, $ws['SY-PIPE-BEND'] ?? null],
            [4, 'Fit & tack flanges',         'Fit flanges with the bolt holes straddling the centreline, then tack.', 25, $ws['SY-SPOOL-WELD'] ?? null],
            [5, 'Weld spool',                 'Weld to the piping WPS; record welder ID on the spool sheet.', 60, $ws['SY-SPOOL-WELD'] ?? null],
            [6, 'Hydrostatic test',           'Test to 1.5 × design pressure, hold 30 minutes and record the reading on the spool sheet.', 30, $ws['SY-HYDRO'] ?? null],
            [7, 'Tag & palletise',            'Tag with spool number and block, cap the ends and palletise by block for on-block outfitting.', 10, null],
        ]);

        // ── Interim products ─────────────────────────────────────────────────

        $t['SY_PANEL'] = $this->createTemplate($pt['SY_PANEL'], 'Flat Stiffened Panel — panel line v1', [
            [1, 'Plate lay-up & tack',        'Lay the plates on the line in sequence and tack the butts on ceramic backing.', 40, $ws['SY-PANEL-SAW'] ?? null],
            [2, 'One-sided SAW butt welding', 'Weld the butts in one pass from one side. Record WPS number and welder ID on the panel traveller.', 90, $ws['SY-PANEL-SAW'] ?? null],
            [3, 'Stiffener fitting',          'Fit the bulb-flat stiffeners to the marking lines with the gantry.', 60, $ws['SY-STIFF-GANTRY'] ?? null],
            [4, 'Fillet welding',             'Fillet-weld the stiffeners with the twin-torch gantry; check leg length on the first metre.', 120, $ws['SY-STIFF-GANTRY'] ?? null],
            [5, 'Panel inspection',           'Visual weld inspection and flatness check, then release the panel to the block hall.', 20, null],
        ]);

        $t['SY_WEB'] = $this->createTemplate($pt['SY_WEB'], 'Web Frame — sub-assembly v1', [
            [1, 'Part kitting',               'Collect the web, face plate and brackets for the frame by part number.', 20, $ws['SY-SUB-BAY1'] ?? null],
            [2, 'Fit web & face plate',       'Fit the face plate to the web and set the brackets to the marking.', 60, $ws['SY-SUB-BAY1'] ?? null],
            [3, 'Weld web frame',             'FCAW, balanced from the centre outwards to keep the face plate straight.', 120, $ws['SY-SUB-BAY1'] ?? null],
            [4, 'Distortion check & fairing', 'Check face-plate straightness against the tolerance and fair with heat where needed.', 40, $ws['SY-SUB-BAY2'] ?? null],
        ]);

        $t['SY_SHELL'] = $this->createTemplate($pt['SY_SHELL'], 'Formed Shell Plate — forming v1', [
            [1, 'Cut plate check',            'Confirm part number, heat number and grade on the cut plate before forming.', 5, null],
            [2, 'Roll to frame-line curvature', 'Roll in small increments and check against the frame-line templates after each pass.', 45, $ws['SY-ROLLS'] ?? null],
            [3, 'Press double curvature',     'Press or line-heat the twist; template gaps must stay under 2 mm.', 60, $ws['SY-PRESS'] ?? null],
            [4, 'Template check',             'Check every frame station with the templates and mark the plate as accepted.', 15, null],
        ]);

        $t['SY_PART'] = $this->createTemplate($pt['SY_PART'], 'Cut Plate Part — pre-treatment & CNC cutting v1', [
            [1, 'Mill certificate & heat check', 'Match the plate\'s heat number and class stamp to its 3.2 certificate before it enters the line. No certificate, no cutting.', 5, $ws['SY-STRAIGHT'] ?? null],
            [2, 'Straighten plate',           'Straighten the plate through the rolls; check flatness with the straight edge.', 6, $ws['SY-STRAIGHT'] ?? null],
            [3, 'Shot-blast & shop-prime',    'Blast to Sa 2½ and apply 15–20 µm zinc silicate shop primer. Check DFT on the first plate of every batch.', 8, $ws['SY-SHOTBLAST'] ?? null],
            [4, 'CNC plasma cutting',         'Cut the nest with part-number and heat-number marking; bevel the edges per the welding plan and check the first part against the nest drawing.', 12, $ws['SY-PLASMA-1'] ?? null],
            [5, 'Part sorting & labelling',   'Grind slag from the cut edges, sort parts by block and panel and stack them on the pallets for the panel line and sub-assembly bays.', 4, null],
        ]);

        $t['SY_STIFF'] = $this->createTemplate($pt['SY_STIFF'], 'Cut Stiffener — profile cutting v1', [
            [1, 'Heat number check',          'Match the profile\'s heat number to its certificate before loading.', 4, $ws['SY-PROFILE'] ?? null],
            [2, 'Robotic profile cutting',    'Cut to length with end cuts, scallops and snipes from the profile sketch.', 6, $ws['SY-PROFILE'] ?? null],
            [3, 'Marking & sorting',          'Mark part and heat number and sort by panel.', 3, null],
        ]);

        return $t;
    }

    /** @param array<int, array{0:int,1:string,2:string,3:int,4:Workstation|null}> $steps */
    private function createTemplate(ProductType $productType, string $name, array $steps): ProcessTemplate
    {
        $template = ProcessTemplate::updateOrCreate(
            ['product_type_id' => $productType->id, 'version' => 1],
            ['name' => $name, 'is_active' => true]
        );

        foreach ($steps as [$stepNo, $stepName, $instruction, $duration, $workstation]) {
            // Match live rows only: template_steps is soft-deletable and
            // updateOrInsert() runs without the model's scope.
            DB::table('template_steps')->updateOrInsert(
                ['process_template_id' => $template->id, 'step_number' => $stepNo, 'deleted_at' => null],
                [
                    'name' => $stepName,
                    'instruction' => $instruction,
                    'estimated_duration_minutes' => $duration,
                    'workstation_id' => $workstation?->id,
                    'created_at' => now(),
                ]
            );
        }

        return $template;
    }

    // ── Users ────────────────────────────────────────────────────────────────

    /** @return array<int, User> */
    private function seedUsers(array $lines): array
    {
        $supervisorRole = Role::where('name', 'Supervisor')->first();
        $operatorRole = Role::where('name', 'Operator')->first();

        $users = [];

        $supervisor = User::updateOrCreate(
            ['username' => 'krzysztof.wojcik'],
            [
                'name' => 'Krzysztof Wójcik',
                'email' => 'krzysztof.wojcik@balticyard.local',
                'password' => Hash::make('Supervisor1!'),
                'account_type' => 'user',
                'force_password_change' => false,
            ]
        );
        if ($supervisorRole && ! $supervisor->hasRole('Supervisor')) {
            $supervisor->assignRole($supervisorRole);
        }
        $supervisor->lines()->syncWithoutDetaching(array_map(fn ($l) => $l->id, $lines));
        $users[] = $supervisor;

        $operatorDefs = [
            ['username' => 'adam.zielinski',  'name' => 'Adam Zieliński',  'email' => 'adam.zielinski@balticyard.local',  'lines' => ['PRETREAT', 'NCCUT']],
            ['username' => 'marek.pawlak',    'name' => 'Marek Pawlak',    'email' => 'marek.pawlak@balticyard.local',    'lines' => ['PANEL', 'SUBASM']],
            ['username' => 'tomasz.krol',     'name' => 'Tomasz Król',     'email' => 'tomasz.krol@balticyard.local',     'lines' => ['BLOCK', 'BERTH']],
            ['username' => 'anna.wisniewska', 'name' => 'Anna Wiśniewska', 'email' => 'anna.wisniewska@balticyard.local', 'lines' => ['BLOCK', 'COATING']],
            ['username' => 'piotr.mazur',     'name' => 'Piotr Mazur',     'email' => 'piotr.mazur@balticyard.local',     'lines' => ['PIPE']],
        ];

        foreach ($operatorDefs as $def) {
            $user = User::updateOrCreate(
                ['username' => $def['username']],
                [
                    'name' => $def['name'],
                    'email' => $def['email'],
                    'password' => Hash::make('Operator1!'),
                    'account_type' => 'user',
                    'force_password_change' => false,
                ]
            );
            if ($operatorRole && ! $user->hasRole('Operator')) {
                $user->assignRole($operatorRole);
            }
            $user->lines()->syncWithoutDetaching(collect($def['lines'])->map(fn ($c) => $lines[$c]->id)->all());
            $users[] = $user;
        }

        return $users;
    }

    // ── Customers ────────────────────────────────────────────────────────────

    /** @return array<string, Customer> */
    private function seedCustomers(): array
    {
        $defs = [
            ['code' => 'CUST-NORDCARGO',   'name' => 'Nordic Coastal Cargo AS',      'tier' => Tier::Vip,    'payment_score' => 94, 'notes' => 'Owner of the NB-118 / NB-119 series, 5,200 DWT general cargo. Stage payments on keel laying, launching and delivery; owner\'s superintendent on site.'],
            ['code' => 'CUST-HARBOURTOW',  'name' => 'Gdańsk Harbour Towage',        'tier' => Tier::Gold,   'payment_score' => 86, 'notes' => 'NB-121, 32 m ASD harbour tug. Tight delivery window before the winter season.'],
            ['code' => 'CUST-WINDSERVICE', 'name' => 'Baltic Wind Service Vessels',  'tier' => Tier::Gold,   'payment_score' => 72, 'notes' => 'NB-122, service operation vessel. Contract signed, steel cutting not started.'],
            ['code' => 'CUST-FERRYLINK',   'name' => 'FerryLink Archipelago',        'tier' => Tier::Silver, 'payment_score' => 63, 'notes' => 'Steel renewal and pipe work for a ferry repair; scope grows after every survey.'],
            ['code' => 'CUST-RIVERBARGE',  'name' => 'Vistula River Barges',         'tier' => Tier::Silver, 'payment_score' => 55, 'notes' => 'Inland barge hull sections. Simple steel, price driven.'],
            ['code' => 'CUST-POLMARINE',   'name' => 'Polmarine Repair Yard',        'tier' => Tier::Bronze, 'payment_score' => 41, 'notes' => 'Subcontracted panels and web frames for their repair jobs. Pays late.'],
        ];

        $customers = [];
        foreach ($defs as $def) {
            $customers[$def['code']] = Customer::updateOrCreate(
                ['code' => $def['code']],
                [
                    'name' => $def['name'],
                    'tier' => $def['tier'],
                    'payment_score' => $def['payment_score'],
                    'notes' => $def['notes'],
                    'is_active' => true,
                ]
            );
        }

        return $customers;
    }

    // ── Work orders ──────────────────────────────────────────────────────────

    /**
     * @param  array<string, ProductType>  $pt
     * @param  array<string, Line>  $lines
     * @param  array<string, Customer>  $customers
     */
    private function seedWorkOrders(array $pt, array $lines, array $customers): void
    {
        // Fixed seed: the generated half picks lines, products, hulls and
        // statuses at random; pinning the sequence keeps re-runs identical.
        mt_srand(20261124);

        // Long jobs at the back of the yard. Every order names its hull and its
        // customer, because in a shipyard that is the first thing anyone asks.
        $orders = [
            [
                'order_no' => 'WO-SY-0001', 'customer' => 'CUST-NORDCARGO', 'line' => 'BERTH', 'product' => 'RING-HOLD',
                'planned_qty' => 1, 'status' => WorkOrder::STATUS_IN_PROGRESS, 'priority' => 5,
                'planned_start_at' => now()->subDays(9)->setTime(6, 0),
                'planned_end_at' => now()->addDays(5)->setTime(14, 0),
                'due_date' => now()->addDays(6)->setTime(14, 0),
                'description' => 'NB-118 — erection of cargo hold ring section R3 (frames 62–86) on Berth 1.',
            ],
            [
                'order_no' => 'WO-SY-0002', 'customer' => 'CUST-NORDCARGO', 'line' => 'BLOCK', 'product' => 'BLK-DB',
                'planned_qty' => 1, 'status' => WorkOrder::STATUS_IN_PROGRESS, 'priority' => 4,
                'planned_start_at' => now()->subDays(6)->setTime(6, 0),
                'planned_end_at' => now()->addDays(8)->setTime(14, 0),
                'due_date' => now()->addDays(9)->setTime(14, 0),
                'description' => 'NB-119 — double-bottom block B210, cargo hold 2. Floors fitted, bottom shell panel landing this week.',
            ],
            [
                'order_no' => 'WO-SY-0003', 'customer' => 'CUST-NORDCARGO', 'line' => 'BLOCK', 'product' => 'BLK-BOW',
                'planned_qty' => 1, 'status' => WorkOrder::STATUS_IN_PROGRESS, 'priority' => 5,
                'planned_start_at' => now()->subDays(12)->setTime(6, 0),
                'planned_end_at' => now()->addDays(3)->setTime(14, 0),
                'due_date' => now()->addDays(4)->setTime(14, 0),
                'description' => 'NB-118 — bow block B610 on the pin jig, shell plates formed to the frame-line templates.',
            ],
            [
                'order_no' => 'WO-SY-0004', 'customer' => 'CUST-NORDCARGO', 'line' => 'COATING', 'product' => 'BLK-SIDE',
                'planned_qty' => 1, 'status' => WorkOrder::STATUS_IN_PROGRESS, 'priority' => 4,
                'planned_start_at' => now()->subDays(2)->setTime(6, 0),
                'planned_end_at' => now()->addDays(2)->setTime(14, 0),
                'due_date' => now()->addDays(3)->setTime(14, 0),
                'description' => 'NB-118 — side block B320 (port) in the paint hall, second coat of ballast-tank epoxy.',
            ],
            [
                'order_no' => 'WO-SY-0005', 'customer' => 'CUST-NORDCARGO', 'line' => 'BLOCK', 'product' => 'BLK-ER',
                'planned_qty' => 1, 'status' => WorkOrder::STATUS_ACCEPTED, 'priority' => 4,
                'planned_start_at' => now()->addDays(4)->setTime(6, 0),
                'planned_end_at' => now()->addDays(20)->setTime(14, 0),
                'due_date' => now()->addDays(21)->setTime(14, 0),
                'description' => 'NB-119 — engine room block B110 with main-engine seating; sea chest and spools pre-outfitted on block.',
            ],
            [
                'order_no' => 'WO-SY-0006', 'customer' => 'CUST-NORDCARGO', 'line' => 'BLOCK', 'product' => 'BLK-SIDE',
                'planned_qty' => 1, 'status' => WorkOrder::STATUS_PENDING, 'priority' => 3,
                'planned_start_at' => now()->addDays(8)->setTime(6, 0),
                'planned_end_at' => now()->addDays(22)->setTime(14, 0),
                'due_date' => now()->addDays(24)->setTime(14, 0),
                'description' => 'NB-119 — side block B321 (starboard).',
            ],
            [
                'order_no' => 'WO-SY-0007', 'customer' => 'CUST-NORDCARGO', 'line' => 'BLOCK', 'product' => 'BLK-DECK',
                'planned_qty' => 1, 'status' => WorkOrder::STATUS_PENDING, 'priority' => 3,
                'planned_start_at' => now()->addDays(12)->setTime(6, 0),
                'planned_end_at' => now()->addDays(27)->setTime(14, 0),
                'due_date' => now()->addDays(29)->setTime(14, 0),
                'description' => 'NB-119 — main deck block B420 with hatch coaming, cargo hold 2.',
            ],
            [
                'order_no' => 'WO-SY-0008', 'customer' => 'CUST-NORDCARGO', 'line' => 'BERTH', 'product' => 'RING-HOLD',
                'planned_qty' => 1, 'status' => WorkOrder::STATUS_PENDING, 'priority' => 4,
                'planned_start_at' => now()->addDays(7)->setTime(6, 0),
                'planned_end_at' => now()->addDays(20)->setTime(14, 0),
                'due_date' => now()->addDays(21)->setTime(14, 0),
                'description' => 'NB-118 — erection of ring section R4 (frames 86–110) once R3 is surveyed.',
            ],
            [
                'order_no' => 'WO-SY-0009', 'customer' => 'CUST-HARBOURTOW', 'line' => 'BERTH', 'product' => 'TUG-HULL',
                'planned_qty' => 1, 'status' => WorkOrder::STATUS_ACCEPTED, 'priority' => 4,
                'planned_start_at' => now()->addDays(2)->setTime(6, 0),
                'planned_end_at' => now()->addDays(27)->setTime(14, 0),
                'due_date' => now()->addDays(30)->setTime(14, 0),
                'description' => 'NB-121 — 32 m ASD harbour tug, hull built as one unit; keel laying with the owner and the surveyor.',
            ],
            [
                'order_no' => 'WO-SY-0010', 'customer' => 'CUST-NORDCARGO', 'line' => 'BLOCK', 'product' => 'BLK-DB',
                'planned_qty' => 1, 'status' => WorkOrder::STATUS_DONE, 'priority' => 4,
                'planned_start_at' => now()->subDays(30)->setTime(6, 0),
                'planned_end_at' => now()->subDays(10)->setTime(14, 0),
                'due_date' => now()->subDays(9)->setTime(14, 0),
                'completed_at' => now()->subDays(10)->setTime(12, 30),
                'description' => 'NB-118 — double-bottom block B210, released to erection with NDT and dimensional reports.',
            ],
            [
                'order_no' => 'WO-SY-0011', 'customer' => 'CUST-NORDCARGO', 'line' => 'PIPE', 'product' => 'SPOOL',
                'planned_qty' => 36, 'status' => WorkOrder::STATUS_IN_PROGRESS, 'priority' => 4,
                'planned_start_at' => $this->shiftStartAlreadyPast(6),
                'planned_end_at' => now()->addDay()->setTime(14, 0),
                'due_date' => now()->addDays(2)->setTime(14, 0),
                'description' => 'NB-119 — ballast system spools for engine room block B110, isometrics BAL-201 to BAL-236.',
            ],
            [
                'order_no' => 'WO-SY-0012', 'customer' => 'CUST-NORDCARGO', 'line' => 'COATING', 'product' => 'BLK-DB',
                'planned_qty' => 1, 'status' => WorkOrder::STATUS_PENDING, 'priority' => 3,
                'planned_start_at' => now()->addDays(10)->setTime(6, 0),
                'planned_end_at' => now()->addDays(14)->setTime(14, 0),
                'due_date' => now()->addDays(15)->setTime(14, 0),
                'description' => 'NB-119 — blasting and coating of block B210 after NDT release.',
            ],

            // ── Not scheduled yet ────────────────────────────────────────────
            // The planner's backlog: accepted work that cannot be dated until
            // something outside the yard moves. Scheduling fields are nulled
            // explicitly so a re-run can put an order back into the backlog.
            [
                'order_no' => 'WO-SY-0050', 'customer' => 'CUST-NORDCARGO', 'line' => 'BLOCK', 'product' => 'BLK-BOW',
                'planned_qty' => 1, 'status' => WorkOrder::STATUS_PENDING, 'priority' => 4,
                'due_date' => null, 'week_number' => null, 'planned_start_at' => null, 'planned_end_at' => null,
                'description' => 'NB-119 — bow block B610: waiting for the revised shell expansion drawing from design.',
            ],
            [
                'order_no' => 'WO-SY-0051', 'customer' => 'CUST-HARBOURTOW', 'line' => 'PIPE', 'product' => 'SPOOL',
                'planned_qty' => 48, 'status' => WorkOrder::STATUS_PENDING, 'priority' => 3,
                'due_date' => null, 'week_number' => null, 'planned_start_at' => null, 'planned_end_at' => null,
                'description' => 'NB-121 — fuel oil system spools: isometrics not yet released by design.',
            ],
            [
                'order_no' => 'WO-SY-0052', 'customer' => 'CUST-WINDSERVICE', 'line' => 'NCCUT', 'product' => 'SY_PART',
                'planned_qty' => 320, 'status' => WorkOrder::STATUS_PENDING, 'priority' => 3,
                'due_date' => null, 'week_number' => null, 'planned_start_at' => null, 'planned_end_at' => null,
                'description' => 'NB-122 — first steel-cutting batch. Contract signed, mill delivery date for the plate not yet confirmed.',
            ],
            [
                'order_no' => 'WO-SY-0053', 'customer' => 'CUST-FERRYLINK', 'line' => 'SUBASM', 'product' => 'SY_WEB',
                'planned_qty' => 12, 'status' => WorkOrder::STATUS_PENDING, 'priority' => 2,
                'due_date' => null, 'week_number' => null, 'planned_start_at' => null, 'planned_end_at' => null,
                'description' => 'Ferry repair — replacement web frames, waiting for the owner to approve the steel renewal list.',
            ],
        ];

        foreach ($orders as $i => $def) {
            $customer = $customers[$def['customer']];
            $data = array_diff_key($def, array_flip(['customer', 'line', 'product']));

            WorkOrder::updateOrCreate(
                ['order_no' => $def['order_no']],
                array_merge($data, [
                    'line_id' => $lines[$def['line']]->id,
                    'product_type_id' => $pt[$def['product']]->id,
                    'customer_id' => $customer->id,
                    'customer_order_no' => sprintf('CT-%s-%03d', substr($def['customer'], 5, 6), $i + 1),
                    'produced_qty' => match ($def['status']) {
                        WorkOrder::STATUS_DONE => $def['planned_qty'],
                        WorkOrder::STATUS_IN_PROGRESS => intdiv((int) $def['planned_qty'], 3),
                        default => 0,
                    },
                ])
            );
        }

        // Fill the board for the short-cycle shops at the front of the yard:
        // plate and profile cutting, panels, web frames and pipe spools. Block
        // assembly, coating and erection run for weeks and only have the
        // orders above.
        //
        // [line => [[product, min qty, max qty, step, what], …]]
        $lineWork = [
            'PRETREAT' => [['SY_PART', 8, 24, 10, 'plate pre-treatment for nest batch']],
            'NCCUT' => [
                ['SY_PART', 6, 18, 10, 'plate parts cut from nest batch'],
                ['SY_STIFF', 4, 12, 10, 'bulb-flat stiffeners for panel batch'],
                ['SY_SHELL', 2, 8, 1, 'formed shell plates for curved block'],
            ],
            'PANEL' => [['SY_PANEL', 1, 2, 1, 'stiffened panel for block']],
            'SUBASM' => [['SY_WEB', 2, 8, 1, 'web frames and floors for block']],
            'PIPE' => [['SPOOL', 1, 3, 8, 'pipe spools for on-block outfitting, block']],
        ];

        // [hull, customer, blocks the work can feed]
        $hulls = [
            ['NB-118', 'CUST-NORDCARGO',   ['B320', 'B420', 'B520', 'B610']],
            ['NB-119', 'CUST-NORDCARGO',   ['B110', 'B210', 'B321', 'B420']],
            ['NB-121', 'CUST-HARBOURTOW',  ['T01', 'T02', 'T03']],
            ['SR-2207', 'CUST-FERRYLINK',  ['repair section 4']],
            ['RB-05',  'CUST-RIVERBARGE',  ['bottom section', 'side section']],
            ['PM-311', 'CUST-POLMARINE',   ['repair panels']],
        ];

        // Representative start hour per shift column; the planner derives a
        // block's column from planned_start_at's time.
        $shifts = [['h' => 8, 'night' => false], ['h' => 16, 'night' => false], ['h' => 23, 'night' => true]];
        // Cutting and pre-treatment run nights; welding shops are day work.
        $nightLines = ['PRETREAT', 'NCCUT'];

        $weekFill = [-1 => 0.35, 0 => 0.75, 1 => 0.55, 2 => 0.42, 3 => 0.32, 4 => 0.22];

        $weekStart = now()->startOfWeek();
        $n = 100;

        foreach ($weekFill as $weekOffset => $fill) {
            foreach ($lineWork as $lineCode => $products) {
                $line = $lines[$lineCode];

                for ($d = 0; $d < 7; $d++) {
                    foreach ($shifts as $shift) {
                        if ($shift['night'] && (! in_array($lineCode, $nightLines, true) || $d > 3)) {
                            continue;
                        }
                        if ($d >= 5 && $weekOffset > 0) {
                            continue; // weekend work only in the busy near term
                        }
                        if (mt_rand(1, 100) > (int) round($fill * 100)) {
                            continue;
                        }

                        $n++;
                        [$productCode, $min, $max, $step, $what] = $products[mt_rand(0, count($products) - 1)];
                        [$hull, $customerCode, $blocks] = $hulls[mt_rand(0, count($hulls) - 1)];
                        $block = $blocks[mt_rand(0, count($blocks) - 1)];

                        $start = $weekStart->copy()->addWeeks($weekOffset)->addDays($d)->setTime($shift['h'], 0);
                        $end = $start->copy()->addHours(8);
                        $qty = mt_rand($min, $max) * $step;

                        $status = match (true) {
                            $end->lt(now()) => WorkOrder::STATUS_DONE,
                            $start->lt(now()) && $end->gt(now()) => WorkOrder::STATUS_IN_PROGRESS,
                            default => [
                                WorkOrder::STATUS_PENDING,
                                WorkOrder::STATUS_ACCEPTED,
                                WorkOrder::STATUS_PENDING,
                            ][mt_rand(0, 2)],
                        };

                        WorkOrder::updateOrCreate(
                            ['order_no' => sprintf('%s%04d', self::ORDER_PREFIX, $n)],
                            [
                                'line_id' => $line->id,
                                'product_type_id' => $pt[$productCode]->id,
                                'customer_id' => $customers[$customerCode]->id,
                                'customer_order_no' => sprintf('CT-%s-%04d', $hull, $n),
                                'planned_qty' => $qty,
                                'produced_qty' => match ($status) {
                                    WorkOrder::STATUS_DONE => $qty,
                                    WorkOrder::STATUS_IN_PROGRESS => intdiv($qty, 2),
                                    default => 0,
                                },
                                'status' => $status,
                                'priority' => mt_rand(1, 5),
                                'due_date' => $end->copy()->addDays(mt_rand(0, 2)),
                                'planned_start_at' => $start,
                                'planned_end_at' => $end,
                                'description' => sprintf('%s — %s %s.', $hull, $what, $block),
                                'completed_at' => $status === WorkOrder::STATUS_DONE ? $end : null,
                            ]
                        );
                    }
                }
            }
        }
    }

    // ── Multi-line orders ────────────────────────────────────────────────────

    /**
     * Orders that occupy more than one shop.
     *
     * Steel genuinely moves down the yard — primed, cut, welded into panels,
     * assembled into blocks, coated — so an order sits on several lines. The
     * planner draws this as a badge on the primary block plus a connector to
     * the extra segment.
     *
     * @param  array<string, Line>  $lines
     */
    private function seedMultiLinePlacements(array $lines): void
    {
        // from line => [[to line, shifts later], …], following the route steel
        // takes through the yard.
        $handoffs = [
            'PRETREAT' => [['NCCUT', 1]],
            'NCCUT' => [['PANEL', 2]],
            'PANEL' => [['BLOCK', 3]],
            'SUBASM' => [['BLOCK', 3]],
            'PIPE' => [['BLOCK', 3]],
            'BLOCK' => [['COATING', 3]],
        ];

        $lineById = [];
        foreach ($lines as $code => $line) {
            $lineById[$line->id] = $code;
        }

        $orders = WorkOrder::where('order_no', 'like', self::ORDER_PREFIX.'%')
            ->whereNotNull('planned_start_at')
            ->orderBy('order_no')
            ->get();

        // Wipe every candidate's segments before laying any down: a re-run can
        // pick a different subset and would otherwise strand old segments.
        WorkOrderPlacement::whereIn('work_order_id', $orders->pluck('id'))->delete();

        $n = 0;

        foreach ($orders as $order) {
            $fromCode = $lineById[$order->line_id] ?? null;
            if (! $fromCode || ! isset($handoffs[$fromCode])) {
                continue;
            }

            if ($n++ % 4 !== 0) {
                continue;
            }

            $start = $order->planned_start_at->copy();

            foreach ($handoffs[$fromCode] as [$toCode, $shiftsLater]) {
                $target = $lines[$toCode] ?? null;
                if (! $target || $target->id === $order->line_id) {
                    continue;
                }

                // shift_number is 1..3 within a day; roll into the next day
                // rather than emitting a fourth shift no column matches.
                $shift = max(1, (int) ceil($start->hour / 8)) + $shiftsLater;
                $dayOffset = intdiv($shift - 1, 3);
                $shift = (($shift - 1) % 3) + 1;

                WorkOrderPlacement::updateOrCreate(
                    ['work_order_id' => $order->id, 'line_id' => $target->id],
                    [
                        'due_date' => $start->copy()->addDays($dayOffset)->startOfDay(),
                        'shift_number' => $shift,
                    ]
                );
            }
        }
    }

    // ── Shifts ───────────────────────────────────────────────────────────────

    private function seedShifts(array $lines): void
    {
        $weekdays = [1, 2, 3, 4, 5];
        $monToThu = [1, 2, 3, 4];
        $allLines = array_keys($lines);

        $defs = [
            ['name' => 'Day Shift',       'code' => 'YD', 'start_time' => '06:00', 'end_time' => '14:00', 'days_of_week' => $weekdays, 'line_codes' => $allLines, 'sort_order' => 1],
            ['name' => 'Afternoon Shift', 'code' => 'YA', 'start_time' => '14:00', 'end_time' => '22:00', 'days_of_week' => $weekdays, 'line_codes' => $allLines, 'sort_order' => 2],
            // Automated cutting and pre-treatment run through the night.
            ['name' => 'Night Shift',     'code' => 'YN', 'start_time' => '22:00', 'end_time' => '06:00', 'days_of_week' => $monToThu, 'line_codes' => ['PRETREAT', 'NCCUT'], 'sort_order' => 3],
        ];

        foreach ($defs as $def) {
            foreach ($def['line_codes'] as $lineCode) {
                Shift::updateOrCreate(
                    ['code' => $def['code'].'-'.substr($lineCode, 0, 4)],
                    [
                        'name' => $def['name'],
                        'start_time' => $def['start_time'],
                        'end_time' => $def['end_time'],
                        'days_of_week' => $def['days_of_week'],
                        'line_id' => $lines[$lineCode]->id,
                        'is_active' => true,
                        'sort_order' => $def['sort_order'],
                    ]
                );
            }
        }
    }

    // ── Materials ────────────────────────────────────────────────────────────

    /**
     * @param  array<string, ProcessTemplate>  $templates
     * @return array<string, Material>
     */
    private function seedMaterials(array $templates): array
    {
        $this->call(MaterialTypesSeeder::class);

        $typeIds = MaterialType::pluck('id', 'code');

        $defs = [
            // Hull steel, bought by the tonne against 3.2 certificates.
            ['code' => 'MAT-PL-AH36-12', 'name' => 'Hull plate AH36, 12 mm (2.5 × 10 m)',  'type' => 'raw_material', 'unit' => 't',     'stock' => 186,   'price' => 980.00,  'supplier' => 'Baltic Steel Mill'],
            ['code' => 'MAT-PL-AH36-15', 'name' => 'Hull plate AH36, 15 mm (2.5 × 10 m)',  'type' => 'raw_material', 'unit' => 't',     'stock' => 94,    'price' => 990.00,  'supplier' => 'Baltic Steel Mill'],
            ['code' => 'MAT-PL-DH36-20', 'name' => 'Hull plate DH36, 20 mm (2.5 × 12 m)',  'type' => 'raw_material', 'unit' => 't',     'stock' => 58,    'price' => 1040.00, 'supplier' => 'Nordic Plate AB'],
            ['code' => 'MAT-HP-200',     'name' => 'Bulb flat HP 200 × 10, grade A',       'type' => 'raw_material', 'unit' => 't',     'stock' => 41,    'price' => 1120.00, 'supplier' => 'Profile Rolling Mill'],
            ['code' => 'MAT-HP-160',     'name' => 'Bulb flat HP 160 × 8, grade A',        'type' => 'raw_material', 'unit' => 't',     'stock' => 27,    'price' => 1110.00, 'supplier' => 'Profile Rolling Mill'],
            ['code' => 'MAT-PIPE-DN100', 'name' => 'Seamless pipe DN100, P235GH',          'type' => 'raw_material', 'unit' => 'm',     'stock' => 640,   'price' => 38.00,   'supplier' => 'MarinePipe Supply'],
            ['code' => 'MAT-FLANGE-DN100', 'name' => 'Weld-neck flange DN100 PN16',        'type' => 'raw_material', 'unit' => 'pcs',   'stock' => 180,   'price' => 46.00,   'supplier' => 'MarinePipe Supply'],
            ['code' => 'MAT-ELBOW-DN100', 'name' => '90° elbow DN100, P235GH',             'type' => 'raw_material', 'unit' => 'pcs',   'stock' => 120,   'price' => 29.00,   'supplier' => 'MarinePipe Supply'],

            // Consumables — the things that actually run out mid-shift.
            ['code' => 'MAT-WIRE-FCAW',  'name' => 'Flux-cored wire E71T-1, 1.2 mm (class approved)', 'type' => 'auxiliary', 'unit' => 'kg', 'stock' => 4800,  'price' => 3.40,  'supplier' => 'WeldTech Consumables'],
            ['code' => 'MAT-WIRE-SAW',   'name' => 'SAW wire EM12K, 4.0 mm',               'type' => 'auxiliary',    'unit' => 'kg',    'stock' => 2200,  'price' => 2.10,    'supplier' => 'WeldTech Consumables'],
            ['code' => 'MAT-FLUX-SAW',   'name' => 'SAW flux, agglomerated',               'type' => 'auxiliary',    'unit' => 'kg',    'stock' => 2600,  'price' => 1.60,    'supplier' => 'WeldTech Consumables'],
            ['code' => 'MAT-PLASMA-CONS', 'name' => 'Plasma electrode & nozzle set, 260 A', 'type' => 'auxiliary',   'unit' => 'pcs',   'stock' => 90,    'price' => 54.00,   'supplier' => 'CutLine Systems'],
            ['code' => 'MAT-SHOP-PRIMER', 'name' => 'Zinc silicate shop primer',           'type' => 'auxiliary',    'unit' => 'litre', 'stock' => 1800,  'price' => 9.80,    'supplier' => 'Marine Coatings Ltd'],
            ['code' => 'MAT-EPOXY',      'name' => 'Epoxy ballast-tank coating (PSPC)',     'type' => 'auxiliary',    'unit' => 'litre', 'stock' => 5200,  'price' => 14.50,   'supplier' => 'Marine Coatings Ltd'],
            ['code' => 'MAT-GRIT',       'name' => 'Steel grit G40',                        'type' => 'auxiliary',    'unit' => 'kg',    'stock' => 32000, 'price' => 0.85,    'supplier' => 'Abrasive Supply'],
            ['code' => 'MAT-LIFT-LUG',   'name' => 'Lifting lug, 25 t SWL (certified)',     'type' => 'auxiliary',    'unit' => 'pcs',   'stock' => 64,    'price' => 120.00,  'supplier' => 'LiftCert'],
        ];

        $materials = [];
        foreach ($defs as $def) {
            $materials[$def['code']] = Material::updateOrCreate(
                ['code' => $def['code']],
                [
                    'name' => $def['name'],
                    'material_type_id' => $typeIds[$def['type']] ?? null,
                    'unit_of_measure' => $def['unit'],
                    'tracking_type' => 'batch',
                    'is_manufactured' => false,
                    'stock_quantity' => $def['stock'],
                    'unit_price' => $def['price'],
                    'supplier_name' => $def['supplier'],
                    'is_active' => true,
                ]
            );
        }

        // Manufactured levels. `is_manufactured` plus the routing that produces
        // them is what lets a BOM line for one explode into the level below.
        // Cut parts are held short on purpose, so a ring section has to be
        // netted four levels down before the shortage appears.
        $manufactured = [
            ['code' => 'SY-BLK-DB',   'template' => 'BLK-DB',   'name' => 'Double-bottom Block',  'stock' => 0],
            ['code' => 'SY-BLK-SIDE', 'template' => 'BLK-SIDE', 'name' => 'Side Shell Block',     'stock' => 1],
            ['code' => 'SY-BLK-DECK', 'template' => 'BLK-DECK', 'name' => 'Main Deck Block',      'stock' => 0],
            ['code' => 'SY-PANEL',    'template' => 'SY_PANEL', 'name' => 'Flat Stiffened Panel', 'stock' => 6],
            ['code' => 'SY-WEB',      'template' => 'SY_WEB',   'name' => 'Web Frame',            'stock' => 14],
            ['code' => 'SY-SHELL',    'template' => 'SY_SHELL', 'name' => 'Formed Shell Plate',   'stock' => 9],
            ['code' => 'SY-PART',     'template' => 'SY_PART',  'name' => 'Cut Plate Part',       'stock' => 140],
            ['code' => 'SY-STIFF',    'template' => 'SY_STIFF', 'name' => 'Cut Stiffener',        'stock' => 220],
        ];

        $semiFinished = $typeIds['semi_finished'] ?? null;

        foreach ($manufactured as $def) {
            $template = $templates[$def['template']] ?? null;
            if (! $template) {
                continue;
            }

            $materials[$def['code']] = Material::updateOrCreate(
                ['code' => $def['code']],
                [
                    'name' => $def['name'],
                    'material_type_id' => $semiFinished,
                    'unit_of_measure' => 'pcs',
                    'tracking_type' => 'batch',
                    'is_manufactured' => true,
                    'producing_process_template_id' => $template->id,
                    'stock_quantity' => $def['stock'],
                    'is_active' => true,
                ]
            );
        }

        return $materials;
    }

    // ── Bill of materials ────────────────────────────────────────────────────

    /**
     * What each product is built from, level by level.
     *
     * The ring section runs four manufactured levels deep — block, panel, cut
     * part, then plate — and cut parts feed panels, web frames and blocks
     * directly, so netting has to add several parents' demand before deciding
     * how much plate to cut. The tug skips the block level altogether.
     *
     * @param  array<string, ProcessTemplate>  $templates
     * @param  array<string, Material>  $materials
     */
    private function seedBom(array $templates, array $materials): void
    {
        // [product => [[step number, material code, qty per unit, scrap %, consumed at], …]]
        $defs = [
            'RING-HOLD' => [
                [2, 'SY-BLK-DB',      1,    0, 'start'],
                [3, 'SY-BLK-SIDE',    2,    0, 'start'],
                [4, 'SY-BLK-DECK',    1,    0, 'start'],
                [6, 'MAT-WIRE-FCAW',  650,  5, 'during'],
            ],
            'TUG-HULL' => [
                [2, 'SY-PANEL',       6,    0, 'start'],
                [2, 'SY-WEB',         12,   0, 'start'],
                [3, 'SY-SHELL',       10,   0, 'start'],
                [3, 'SY-PART',        140,  2, 'start'],
                [5, 'MAT-WIRE-FCAW',  900,  5, 'during'],
                [7, 'MAT-EPOXY',      620,  8, 'during'],
            ],
            'BLK-DB' => [
                [2, 'SY-PANEL',       4,    0, 'start'],
                [3, 'SY-WEB',         8,    0, 'start'],
                [3, 'SY-PART',        60,   2, 'start'],
                [5, 'MAT-WIRE-FCAW',  420,  5, 'during'],
                [8, 'MAT-GRIT',       2600, 10, 'during'],
                [9, 'MAT-EPOXY',      380,  8, 'during'],
                [10, 'MAT-LIFT-LUG',  4,    0, 'end'],
            ],
            'BLK-SIDE' => [
                [2, 'SY-PANEL',       2,    0, 'start'],
                [3, 'SY-WEB',         6,    0, 'start'],
                [3, 'SY-PART',        40,   2, 'start'],
                [4, 'MAT-WIRE-FCAW',  260,  5, 'during'],
                [7, 'MAT-GRIT',       1900, 10, 'during'],
                [8, 'MAT-EPOXY',      290,  8, 'during'],
                [9, 'MAT-LIFT-LUG',   4,    0, 'end'],
            ],
            'BLK-DECK' => [
                [2, 'SY-PANEL',       2,    0, 'start'],
                [3, 'SY-WEB',         4,    0, 'start'],
                [3, 'SY-PART',        30,   2, 'start'],
                [4, 'MAT-WIRE-FCAW',  180,  5, 'during'],
                [7, 'MAT-GRIT',       1500, 10, 'during'],
                [8, 'MAT-EPOXY',      210,  8, 'during'],
                [9, 'MAT-LIFT-LUG',   4,    0, 'end'],
            ],
            'BLK-BOW' => [
                [3, 'SY-SHELL',       14,   0, 'start'],
                [4, 'SY-WEB',         5,    0, 'start'],
                [4, 'SY-PART',        35,   2, 'start'],
                [5, 'MAT-WIRE-FCAW',  210,  5, 'during'],
                [8, 'MAT-GRIT',       1400, 10, 'during'],
                [9, 'MAT-EPOXY',      200,  8, 'during'],
                [10, 'MAT-LIFT-LUG',  4,    0, 'end'],
            ],
            'BLK-ER' => [
                [2, 'SY-PANEL',       4,    0, 'start'],
                [3, 'SY-WEB',         10,   0, 'start'],
                [3, 'SY-PART',        90,   2, 'start'],
                [3, 'MAT-PL-DH36-20', 2.5,  6, 'start'],
                [5, 'MAT-WIRE-FCAW',  520,  5, 'during'],
                [9, 'MAT-GRIT',       2800, 10, 'during'],
                [10, 'MAT-EPOXY',     410,  8, 'during'],
                [11, 'MAT-LIFT-LUG',  6,    0, 'end'],
            ],
            'SPOOL' => [
                [2, 'MAT-PIPE-DN100',   3.2, 4, 'start'],
                [4, 'MAT-FLANGE-DN100', 2,   0, 'start'],
                [4, 'MAT-ELBOW-DN100',  1,   0, 'start'],
                [5, 'MAT-WIRE-FCAW',    0.4, 5, 'during'],
            ],

            // ── Interim products, deepest last ──────────────────────────────
            'SY_PANEL' => [
                [1, 'SY-PART',        6,    0, 'start'],
                [3, 'SY-STIFF',       10,   1, 'start'],
                [2, 'MAT-WIRE-SAW',   45,   3, 'during'],
                [2, 'MAT-FLUX-SAW',   50,   5, 'during'],
            ],
            'SY_WEB' => [
                [1, 'SY-PART',        4,    1, 'start'],
                [3, 'MAT-WIRE-FCAW',  18,   5, 'during'],
            ],
            'SY_SHELL' => [
                [1, 'MAT-PL-AH36-15', 1.8,  8, 'start'],
            ],
            'SY_PART' => [
                // Nesting loss is the scrap on plate.
                [1, 'MAT-PL-AH36-12', 0.35, 12, 'start'],
                [3, 'MAT-SHOP-PRIMER', 0.6, 5, 'during'],
                [4, 'MAT-PLASMA-CONS', 0.01, 0, 'during'],
            ],
            'SY_STIFF' => [
                [2, 'MAT-HP-200',     0.37, 4, 'start'],
            ],
        ];

        foreach ($defs as $productCode => $lines) {
            $template = $templates[$productCode] ?? null;
            if (! $template) {
                continue;
            }

            $sortOrder = 0;

            foreach ($lines as [$stepNumber, $code, $qty, $scrap, $consumedAt]) {
                $material = $materials[$code] ?? null;
                if (! $material) {
                    continue;
                }

                // bom_items points at the step row, not its number.
                $stepId = DB::table('template_steps')
                    ->where('process_template_id', $template->id)
                    ->where('step_number', $stepNumber)
                    ->whereNull('deleted_at')
                    ->value('id');

                BomItem::updateOrCreate(
                    ['process_template_id' => $template->id, 'material_id' => $material->id],
                    [
                        'template_step_id' => $stepId,
                        'quantity_per_unit' => $qty,
                        'scrap_percentage' => $scrap,
                        'consumed_at' => $consumedAt,
                        'sort_order' => $sortOrder++,
                    ]
                );
            }
        }
    }

    // ── Product revisions ────────────────────────────────────────────────────

    /**
     * Drawing revisions, and which one each block is built to.
     *
     * In a yard the drawing revision is the first check on every kit: building
     * a block to a superseded drawing means cutting steel out of a finished
     * structure. The bow block's open draft matches the backlog order that is
     * waiting for it.
     *
     * @param  array<string, ProductType>  $pt
     * @param  array<string, ProcessTemplate>  $templates
     * @param  array<int, User>  $users
     */
    private function seedProductRevisions(array $pt, array $templates, array $users): void
    {
        $engineer = collect($users)->first();

        // [product, code, status, description, change reason, released days ago]
        $defs = [
            ['BLK-DB', 'C', RevisionLifecycle::Obsolete, 'Original block drawing, floors with round lightening holes',
                'Superseded by rev D after design moved the lightening holes clear of the girder connections.', 260],
            ['BLK-DB', 'D', RevisionLifecycle::Released, 'Floors with elongated lightening holes, girder brackets revised',
                'Approved by class with the revised scantlings. Current for NB-118 onwards.', 120],
            ['BLK-DB', 'E', RevisionLifecycle::Draft, 'Proposed: additional manhole in the inner bottom for tank access',
                'Owner request after the tank-entry review. Awaiting class approval.', null],

            ['BLK-BOW', 'A', RevisionLifecycle::Released, 'Bow block B610, shell expansion issue 2',
                'Initial release against the approved lines plan.', 180],
            ['BLK-BOW', 'B', RevisionLifecycle::Draft, 'Revised shell expansion after the hull form optimisation',
                'Design is reissuing the shell expansion for NB-119; plates cannot be nested until it is released.', null],

            ['BLK-SIDE', 'B', RevisionLifecycle::Released, 'Side block with web frames every fourth frame',
                'Approved structural drawing, class stamp on the issue sheet.', 150],
            ['BLK-DECK', 'A', RevisionLifecycle::Released, 'Main deck block with hatch coaming',
                'Initial release.', 140],
            ['BLK-ER', 'B', RevisionLifecycle::Released, 'Engine room block with main-engine seating to maker drawing rev 4',
                'Seating revised to the engine maker\'s final foundation drawing.', 90],
            ['RING-HOLD', 'A', RevisionLifecycle::Released, 'Erection sequence and joint plan, cargo hold ring sections',
                'Initial release with the approved lifting plans.', 110],
            ['TUG-HULL', 'A', RevisionLifecycle::Released, 'Tug hull construction drawings, unit build',
                'Initial release; class approval of the structural drawings attached.', 60],
            ['SPOOL', 'A', RevisionLifecycle::Released, 'Spool fabrication standard, pipe class P2',
                'Initial release.', 200],
        ];

        foreach ($defs as [$productCode, $code, $status, $description, $reason, $releasedAgo]) {
            $productType = $pt[$productCode] ?? null;
            if (! $productType) {
                continue;
            }

            $releasedAt = $releasedAgo === null ? null : now()->subDays($releasedAgo);

            ProductRevision::updateOrCreate(
                ['product_type_id' => $productType->id, 'revision_code' => $code],
                [
                    'description' => $description,
                    'change_reason' => $reason,
                    'lifecycle_status' => $status,
                    'process_template_id' => $status === RevisionLifecycle::Released
                        ? ($templates[$productCode]?->id)
                        : null,
                    'external_ref' => sprintf('DRW-%s-%s', $productCode, $code),
                    'effective_from' => $releasedAt,
                    'effective_to' => $status === RevisionLifecycle::Obsolete
                        ? now()->subDays(max(1, (int) $releasedAgo - 140))
                        : null,
                    'released_at' => $releasedAt,
                    'obsolete_at' => $status === RevisionLifecycle::Obsolete
                        ? now()->subDays(max(1, (int) $releasedAgo - 140))
                        : null,
                    'released_by_id' => $status === RevisionLifecycle::Draft ? null : $engineer?->id,
                ]
            );
        }
    }

    // ── Material lots ────────────────────────────────────────────────────────

    /**
     * Steel received by heat number, the way class wants it traced.
     *
     * One lot sits in quarantine: the plates came with 3.1 certificates where
     * hull steel needs 3.2, so they cannot be cut until the mill sends the
     * surveyor-endorsed paperwork.
     */
    private function seedMaterialLots(array $materials): void
    {
        $lots = [
            ['lot' => 'HEAT-AH36-7A2291', 'material' => 'MAT-PL-AH36-12', 'qty' => 62,   'unit' => 't',     'supplier_lot' => 'BSM-7A2291 / cert 3.2 no. 44817', 'days' => 18],
            ['lot' => 'HEAT-AH36-7A2307', 'material' => 'MAT-PL-AH36-12', 'qty' => 58,   'unit' => 't',     'supplier_lot' => 'BSM-7A2307 / cert 3.2 no. 44902', 'days' => 9],
            ['lot' => 'HEAT-AH36-8B0114', 'material' => 'MAT-PL-AH36-15', 'qty' => 47,   'unit' => 't',     'supplier_lot' => 'BSM-8B0114 / cert 3.2 no. 45020', 'days' => 12],
            ['lot' => 'HEAT-DH36-N5518',  'material' => 'MAT-PL-DH36-20', 'qty' => 29,   'unit' => 't',     'supplier_lot' => 'NPA-N5518 / cert 3.2 no. 7731',   'days' => 21],
            ['lot' => 'HEAT-HP200-R4420', 'material' => 'MAT-HP-200',     'qty' => 21,   'unit' => 't',     'supplier_lot' => 'PRM-R4420 / cert 3.2 no. 1183',   'days' => 15],
            ['lot' => 'HEAT-HP160-R4433', 'material' => 'MAT-HP-160',     'qty' => 14,   'unit' => 't',     'supplier_lot' => 'PRM-R4433 / cert 3.2 no. 1190',   'days' => 15],
            ['lot' => 'LOT-PIPE-DN100-0626', 'material' => 'MAT-PIPE-DN100', 'qty' => 320, 'unit' => 'm',    'supplier_lot' => 'MPS-DN100-0626 / cert 3.1',       'days' => 25],
            ['lot' => 'LOT-FCAW-2611',    'material' => 'MAT-WIRE-FCAW',  'qty' => 2400, 'unit' => 'kg',    'supplier_lot' => 'WTC-E71T1-2611',                  'days' => 7],
            ['lot' => 'LOT-EPOXY-B7710',  'material' => 'MAT-EPOXY',      'qty' => 2600, 'unit' => 'litre', 'supplier_lot' => 'MCL-B7710, shelf life 18 months', 'days' => 30],
        ];

        foreach ($lots as $def) {
            $material = $materials[$def['material']] ?? null;
            if (! $material) {
                continue;
            }

            MaterialLot::updateOrCreate(
                ['lot_number' => $def['lot']],
                [
                    'material_id' => $material->id,
                    'quantity_received' => $def['qty'],
                    'quantity_available' => $def['qty'],
                    'unit_of_measure' => $def['unit'],
                    'received_at' => now()->subDays($def['days']),
                    'status' => MaterialLot::STATUS_RELEASED,
                    'supplier_lot_no' => $def['supplier_lot'],
                ]
            );
        }

        if ($plate = $materials['MAT-PL-AH36-12'] ?? null) {
            MaterialLot::updateOrCreate(
                ['lot_number' => 'HEAT-AH36-7A2350'],
                [
                    'material_id' => $plate->id,
                    'quantity_received' => 26,
                    'quantity_available' => 26,
                    'unit_of_measure' => 't',
                    'received_at' => now()->subDays(2),
                    'status' => MaterialLot::STATUS_QUARANTINE,
                    'supplier_lot_no' => 'BSM-7A2350 / cert 3.1 only',
                    'hold_reason' => 'Delivered with EN 10204 3.1 certificates; hull steel needs 3.2 endorsed by the class surveyor. Do not nest or cut until the mill sends them.',
                    'held_at' => now()->subDays(2),
                ]
            );
        }
    }

    // ── Reported issues ──────────────────────────────────────────────────────

    /**
     * Problems the yard reported, each tied to the product and the routing step
     * it happened on — the step's name is part of the record, so an NDT finding
     * never lands on a fitting step.
     *
     * The two live blocking problems are on different products, so each can
     * stop its own running order.
     *
     * [line, type, product, step, title, description, status, hours ago | null = right now]
     *
     * @var array<int, array{0: string, 1: string, 2: string, 3: string, 4: string, 5: string, 6: string, 7: int|null}>
     */
    public const ISSUES = [
        ['BLOCK', 'WELD_DEFECT', 'BLK-DB', 'NDT — UT / MT', 'UT indication on inner-bottom butt at frame 74',
            'Linear indication about 40 mm long at 8 mm depth on the butt between panels P2 and P3. Marked out for gouging and repair; the surveyor will witness the re-test before the block moves.',
            Issue::STATUS_OPEN, null],
        ['BLOCK', 'DIM_DEVIATION', 'BLK-BOW', 'Dimensional control', 'Bow block 14 mm out at the erection butt',
            'Total-station survey puts the shell edge at frame 142 14 mm inboard of the design line against ±5 mm. Block held on the pin jig while design decides between fairing and an insert plate.',
            Issue::STATUS_ACKNOWLEDGED, 3],
        ['NCCUT', 'PLASMA_CONSUMABLE', 'SY_PART', 'CNC plasma cutting', 'Bevel quality dropping on plasma #1',
            'Dross on the underside and the bevel angle drifting on 15 mm plate. Electrode and nozzle at end of life — changing them at the end of this nest.',
            Issue::STATUS_OPEN, null],

        ['COATING', 'COATING_DFT', 'BLK-SIDE', 'Coating', 'Low DFT on the stripe coat, block B320',
            'Readings of 180–210 µm against a 250 µm minimum along the longitudinals. Extra stripe coat applied and re-measured before the second full coat.',
            Issue::STATUS_RESOLVED, 20],
        ['SUBASM', 'DISTORTION', 'SY_WEB', 'Weld web frame', 'Web frames bowing after welding',
            'Face plates pulled 6 mm out of line. Welding sequence changed to balanced from the centre, strongbacks added and the affected frames faired.',
            Issue::STATUS_RESOLVED, 30],
        ['PRETREAT', 'MATERIAL_CERT', 'SY_PART', 'Mill certificate & heat check', 'Plates delivered with 3.1 instead of 3.2 certificates',
            'Eleven AH36 plates arrived with mill certificates only; class requires 3.2 for hull steel. Plates quarantined until the endorsed certificates came through.',
            Issue::STATUS_CLOSED, 6 * 24 + 3],
        ['NCCUT', 'HEAT_MISMATCH', 'SY_PART', 'CNC plasma cutting', 'Heat number on the plate does not match the nest',
            'Nest N-4471 called for heat 7A2291, the plate on the table was 7A2307. Same grade and thickness, but traceability would have broken — swapped before cutting.',
            Issue::STATUS_CLOSED, 4 * 24 + 6],
        ['BERTH', 'CRANE_DOWN', 'RING-HOLD', 'Erect side blocks', 'Gantry crane hoist brake fault',
            'Brake fault alarm during the pre-lift check. Lift postponed; crane service replaced the brake lining and repeated the load test before lifting resumed.',
            Issue::STATUS_CLOSED, 9 * 24 + 2],
        ['BERTH', 'HOT_WORK_PERMIT', 'RING-HOLD', 'Erection joint welding', 'Hot work started in tank 3P without a gas-free certificate',
            'Stopped by the safety officer. Tank ventilated, gas-free certificate issued and the permit re-issued before welding resumed.',
            Issue::STATUS_CLOSED, 12 * 24 + 5],
        ['BLOCK', 'DRAWING_REV', 'BLK-DB', 'Block kit & drawing check', 'Floors cut to revision C, block released at revision D',
            'Revision D moved the lightening holes. Six floors were re-cut before fitting started; kit check now compares the nest revision with the work order.',
            Issue::STATUS_CLOSED, 15 * 24],
    ];

    /**
     * Where each seeded issue happened, keyed by its title.
     *
     * @return array<string, array{line: string, product: string, step: string}>
     */
    public static function issueContexts(): array
    {
        $contexts = [];
        foreach (self::ISSUES as [$line, , $product, $step, $title]) {
            $contexts[$title] = ['line' => $line, 'product' => $product, 'step' => $step];
        }

        return $contexts;
    }

    /**
     * Put each issue on an order of the product it names: a live problem on a
     * running order (which a blocking type then stops), history on a finished
     * one, preferring the issue's own line and an order no other live problem
     * has taken.
     *
     * @param  array<string, Line>  $lines
     * @param  array<int, User>  $users
     */
    private function seedIssues(array $lines, array $users): void
    {
        $types = IssueType::pluck('id', 'code');

        $reporters = collect($users)->filter(fn (User $u) => $u->hasRole('Operator'))->values();
        if ($reporters->isEmpty()) {
            $reporters = collect($users)->values();
        }

        if ($types->isEmpty() || $reporters->isEmpty()) {
            return;
        }

        $running = [WorkOrder::STATUS_IN_PROGRESS, WorkOrder::STATUS_BLOCKED];
        $products = ProductType::pluck('id', 'code');
        $taken = [];

        $orderFor = function (string $lineCode, string $productCode, bool $live) use ($lines, $products, $running, &$taken): ?WorkOrder {
            $productId = $products[$productCode] ?? null;
            if (! $productId) {
                return null;
            }
            $lineId = isset($lines[$lineCode]) ? $lines[$lineCode]->id : null;

            return WorkOrder::where('order_no', 'like', self::ORDER_PREFIX.'%')
                ->where('product_type_id', $productId)
                ->whereNotNull('planned_start_at')
                ->orderBy('order_no')
                ->get()
                ->sortBy(fn (WorkOrder $wo) => [
                    in_array($wo->status, $live ? $running : [WorkOrder::STATUS_DONE], true) ? 0 : 1,
                    $wo->line_id === $lineId ? 0 : 1,
                    $live && in_array($wo->id, $taken, true) ? 1 : 0,
                ])
                ->first();
        };

        foreach (self::ISSUES as $i => [$lineCode, $typeCode, $productCode, , $title, $description, $status, $hoursAgo]) {
            $live = in_array($status, [Issue::STATUS_OPEN, Issue::STATUS_ACKNOWLEDGED], true);
            $workOrder = $orderFor($lineCode, $productCode, $live);
            $typeId = $types[$typeCode] ?? null;

            if (! $workOrder || ! $typeId) {
                continue;
            }
            if ($live) {
                $taken[] = $workOrder->id;
            }

            $reportedAt = $hoursAgo === null ? now() : now()->subHours((int) round($hoursAgo));
            $reporter = $reporters[$i % $reporters->count()];

            Issue::updateOrCreate(
                ['work_order_id' => $workOrder->id, 'title' => $title],
                [
                    'issue_type_id' => $typeId,
                    'description' => $description,
                    'status' => $status,
                    'reported_by_id' => $reporter->id,
                    'reported_at' => $reportedAt,
                    'acknowledged_at' => in_array($status, [Issue::STATUS_ACKNOWLEDGED, Issue::STATUS_RESOLVED, Issue::STATUS_CLOSED], true)
                        ? $reportedAt->copy()->addMinutes(20) : null,
                    'resolved_at' => in_array($status, [Issue::STATUS_RESOLVED, Issue::STATUS_CLOSED], true)
                        ? $reportedAt->copy()->addHours(6) : null,
                    'closed_at' => $status === Issue::STATUS_CLOSED
                        ? $reportedAt->copy()->addHours(20) : null,
                ]
            );

            // A blocking type stops a running order; it cannot stop a finished
            // or unstarted one without contradicting its history.
            if ($live && IssueType::find($typeId)?->is_blocking
                && in_array($workOrder->status, $running, true)) {
                $workOrder->forceFill(['status' => WorkOrder::STATUS_BLOCKED])->saveQuietly();
            }
        }
    }

    // ── Process segments ─────────────────────────────────────────────────────

    private function seedProcessSegments(): void
    {
        $defs = [
            ['code' => 'SEG-SY-PRETREAT', 'name' => 'Steel Pre-treatment',      'description' => 'Straightening, shot-blasting and shop priming of plates and profiles', 'segment_type' => 'production', 'duration' => 8,    'operators' => 2, 'instruction' => 'Check heat number against the certificate, straighten, blast to Sa 2½ and prime. DFT check on the first plate of every batch.'],
            ['code' => 'SEG-SY-CUT',      'name' => 'CNC Cutting',              'description' => 'Plasma and oxy-fuel cutting of nested plates with part and heat marking', 'segment_type' => 'production', 'duration' => 12,   'operators' => 1, 'instruction' => 'Load the nest, confirm the plate heat number matches, cut and mark. Check the first part against the nest drawing.'],
            ['code' => 'SEG-SY-PANEL',    'name' => 'Panel Welding',            'description' => 'One-sided SAW butt welding and stiffener fillet welding',             'segment_type' => 'production', 'duration' => 240,  'operators' => 3, 'instruction' => 'Weld to the WPS on the traveller and record welder IDs. Flatness check before release.'],
            ['code' => 'SEG-SY-SUBASM',   'name' => 'Sub-assembly Fitting & Welding', 'description' => 'Web frames, floors, girders and brackets',                     'segment_type' => 'production', 'duration' => 240,  'operators' => 2, 'instruction' => 'Fit to the marking, weld balanced from the centre and check distortion before release.'],
            ['code' => 'SEG-SY-BLOCK',    'name' => 'Block Assembly',           'description' => 'Hull block assembly on flat or pin jigs',                           'segment_type' => 'production', 'duration' => 2880, 'operators' => 6, 'instruction' => 'Build to the block assembly sequence and record WPS and welder ID for every joint on the weld map.'],
            ['code' => 'SEG-SY-NDT',      'name' => 'Non-destructive Testing',  'description' => 'UT and MT of welds to the NDT plan, class witness points',           'segment_type' => 'inspection', 'duration' => 240,  'operators' => 1, 'instruction' => 'Test to the NDT plan, report indications with location and size, re-test repairs with the surveyor.'],
            ['code' => 'SEG-SY-COAT',     'name' => 'Blasting & Coating',       'description' => 'Block blasting and coating under controlled conditions',             'segment_type' => 'production', 'duration' => 1440, 'operators' => 3, 'instruction' => 'Blast to Sa 2½, coat to the paint specification and log DFT, humidity and dew point per coat.'],
            ['code' => 'SEG-SY-ERECT',    'name' => 'Erection',                 'description' => 'Block lifting, fairing and erection-joint welding on the berth',     'segment_type' => 'production', 'duration' => 2880, 'operators' => 8, 'instruction' => 'Lift only to the approved lifting plan, fair before welding, and hold a valid hot-work permit for every tank entry.'],
            ['code' => 'SEG-SY-PIPE',     'name' => 'Spool Fabrication',        'description' => 'Pipe cutting, bending, welding and hydrostatic testing',             'segment_type' => 'production', 'duration' => 120,  'operators' => 2, 'instruction' => 'Fabricate to the isometric revision, hydro-test at 1.5 × design pressure and tag by block.'],
        ];

        foreach ($defs as $def) {
            ProcessSegment::updateOrCreate(
                ['code' => $def['code']],
                [
                    'name' => $def['name'],
                    'description' => $def['description'],
                    'segment_type' => $def['segment_type'],
                    'estimated_duration_minutes' => $def['duration'],
                    'required_operators' => $def['operators'],
                    'standard_instruction' => $def['instruction'],
                    'is_active' => true,
                ]
            );
        }
    }

    // ── Tools & equipment ────────────────────────────────────────────────────

    /**
     * The kit that wears out, needs calibrating or must be certified before it
     * lifts. Statuses cover all four the model knows and service dates straddle
     * today, so the page shows kit that is overdue, due soon and fine.
     *
     * @return array<string, Tool>
     */
    private function seedTools(): array
    {
        $defs = [
            ['code' => 'TL-SY-GANTRY',     'name' => 'Goliath gantry crane — hoist, brakes & limit switches', 'status' => Tool::STATUS_IN_USE,      'dueInDays' => 5,    'description' => 'Weekly inspection, annual certified load test. No lift without a valid inspection record.'],
            ['code' => 'TL-SY-SPREADER',   'name' => 'Lifting beam & shackle set (SWL 150 t)',                'status' => Tool::STATUS_AVAILABLE,   'dueInDays' => 21,   'description' => 'Certified lifting gear. Check the certificate and the SWL marking before every block lift.'],
            ['code' => 'TL-SY-PLASMA-1',   'name' => 'Plasma torch & bevel head (plasma #1)',                 'status' => Tool::STATUS_MAINTENANCE, 'dueInDays' => -2,   'description' => 'Bevel angle drifting. Torch stripped for new consumables and a height-control check.'],
            ['code' => 'TL-SY-SAW-HEAD',   'name' => 'SAW welding head & flux recovery (panel line)',         'status' => Tool::STATUS_IN_USE,      'dueInDays' => 9,    'description' => 'Clean the contact tip and check flux recovery — wet flux gives porosity in the butt welds.'],
            ['code' => 'TL-SY-FCAW',       'name' => 'FCAW welding power sources (sub-assembly bays)',        'status' => Tool::STATUS_IN_USE,      'dueInDays' => 14,   'description' => 'Annual calibration of current and voltage meters so WPS parameters can be proven.'],
            ['code' => 'TL-SY-UT',         'name' => 'Ultrasonic flaw detector & calibration blocks',         'status' => Tool::STATUS_IN_USE,      'dueInDays' => 3,    'description' => 'Monthly calibration on the V1/V2 blocks; daily check before testing. Class will ask for the record.'],
            ['code' => 'TL-SY-MT',         'name' => 'Magnetic particle yoke',                                'status' => Tool::STATUS_AVAILABLE,   'dueInDays' => 40,   'description' => 'Lift test every six months.'],
            ['code' => 'TL-SY-TOTALSTN',   'name' => 'Total station & reflector targets',                     'status' => Tool::STATUS_IN_USE,      'dueInDays' => 18,   'description' => 'Annual calibration. A drifted instrument passes a block that will not fit on the berth.'],
            ['code' => 'TL-SY-DFT',        'name' => 'Coating thickness gauge & hygrometer',                  'status' => Tool::STATUS_IN_USE,      'dueInDays' => 7,    'description' => 'Verify the DFT gauge on the shims daily; PSPC records are worthless with an unverified gauge.'],
            ['code' => 'TL-SY-PINJIG',     'name' => 'Pin jig for curved blocks',                             'status' => Tool::STATUS_IN_USE,      'dueInDays' => 60,   'description' => 'Check pin heights against the jig table with the total station before every block.'],
            ['code' => 'TL-SY-BLAST',      'name' => 'Blast pots & grit recovery system',                     'status' => Tool::STATUS_IN_USE,      'dueInDays' => 11,   'description' => 'Check hoses, nozzles and the dust collector; contaminated grit spoils the surface profile.'],
            ['code' => 'TL-SY-HYDRO',      'name' => 'Hydrotest pump & calibrated gauges',                    'status' => Tool::STATUS_AVAILABLE,   'dueInDays' => 25,   'description' => 'Gauges calibrated every six months; the certificate goes with every spool test record.'],
            ['code' => 'TL-SY-BEND-DIES',  'name' => 'Pipe bender dies DN50–DN150',                           'status' => Tool::STATUS_AVAILABLE,   'dueInDays' => 35,   'description' => 'Inspect for wear and wrinkling marks on the inside of the bend.'],
            ['code' => 'TL-SY-OXY-MANUAL', 'name' => 'Manual oxy-fuel cutting rig (legacy)',                  'status' => Tool::STATUS_RETIRED,     'dueInDays' => null, 'description' => 'Replaced by the CNC oxy-fuel cutter. Kept for scrapping.'],
        ];

        $tools = [];

        foreach ($defs as $def) {
            $tools[$def['code']] = Tool::updateOrCreate(
                ['code' => $def['code']],
                [
                    'name' => $def['name'],
                    'description' => $def['description'],
                    'status' => $def['status'],
                    'next_service_at' => $def['dueInDays'] === null
                        ? null
                        : now()->addDays($def['dueInDays'])->toDateString(),
                ]
            );
        }

        return $tools;
    }

    // ── Maintenance schedules & events ───────────────────────────────────────

    /** @param array<string, Tool> $tools */
    private function seedMaintenanceSchedulesAndEvents(array $lines, array $workstations, array $tools = []): void
    {
        $schedules = [];

        $schedules['crane'] = MaintenanceSchedule::updateOrCreate(
            ['name' => 'Weekly Gantry Crane Inspection'],
            [
                'tool_id' => $tools['TL-SY-GANTRY']?->id,
                'description' => 'Hoist brakes, wire ropes, limit switches and rail clamps. Inspection record required before any block lift.',
                'line_id' => $lines['BERTH']->id,
                'workstation_id' => $workstations['SY-GANTRY']->id,
                'event_type' => 'planned',
                'frequency' => 'weekly',
                'interval_value' => 1,
                'preferred_time' => '06:00',
                'next_due_at' => now()->next('Monday')->setTime(6, 0),
                'is_active' => true,
            ]
        );

        $schedules['plasma'] = MaintenanceSchedule::updateOrCreate(
            ['name' => 'Daily Plasma Consumables Check'],
            [
                'tool_id' => $tools['TL-SY-PLASMA-1']?->id,
                'description' => 'Inspect electrode and nozzle wear, check the bevel angle on a test cut',
                'line_id' => $lines['NCCUT']->id,
                'workstation_id' => $workstations['SY-PLASMA-1']->id,
                'event_type' => 'planned',
                'frequency' => 'daily',
                'interval_value' => 1,
                'preferred_time' => '06:00',
                'next_due_at' => now()->addDay()->setTime(6, 0),
                'is_active' => true,
            ]
        );

        $schedules['ut'] = MaintenanceSchedule::updateOrCreate(
            ['name' => 'Monthly UT Equipment Calibration'],
            [
                'tool_id' => $tools['TL-SY-UT']?->id,
                'description' => 'Calibrate the flaw detector and probes on the V1/V2 blocks and file the record for class',
                'line_id' => $lines['BLOCK']->id,
                'workstation_id' => $workstations['SY-NDT']->id,
                'event_type' => 'inspection',
                'frequency' => 'monthly',
                'interval_value' => 1,
                'preferred_time' => '07:00',
                'next_due_at' => now()->addDays(3)->setTime(7, 0),
                'is_active' => true,
            ]
        );

        $schedules['dft'] = MaintenanceSchedule::updateOrCreate(
            ['name' => 'Daily Paint Hall Gauge Verification'],
            [
                'tool_id' => $tools['TL-SY-DFT']?->id,
                'description' => 'Verify the DFT gauge on the calibration shims and the hygrometer against the reference',
                'line_id' => $lines['COATING']->id,
                'workstation_id' => $workstations['SY-PAINT-HALL']->id,
                'event_type' => 'inspection',
                'frequency' => 'daily',
                'interval_value' => 1,
                'preferred_time' => '06:15',
                'next_due_at' => now()->addDay()->setTime(6, 15),
                'is_active' => true,
            ]
        );

        $events = [
            [
                'title' => 'Gantry Crane Inspection (completed)',
                'event_type' => 'planned',
                'status' => 'completed',
                'line_id' => $lines['BERTH']->id,
                'workstation_id' => $workstations['SY-GANTRY']->id,
                'schedule_id' => $schedules['crane']->id,
                'scheduled_at' => now()->subWeek()->setTime(6, 0),
                'scheduled_end_at' => now()->subWeek()->setTime(8, 0),
                'description' => 'Ropes, brakes and limit switches within limits. Crane released for lifting.',
            ],
            [
                'title' => 'Hoist Brake Repair — Gantry Crane (completed)',
                'event_type' => 'corrective',
                'status' => 'completed',
                'line_id' => $lines['BERTH']->id,
                'workstation_id' => $workstations['SY-GANTRY']->id,
                'schedule_id' => null,
                'scheduled_at' => now()->subDays(9)->setTime(8, 0),
                'scheduled_end_at' => now()->subDays(9)->setTime(16, 0),
                'description' => 'Brake lining replaced after the pre-lift fault alarm; load test repeated before lifting resumed.',
            ],
            [
                'title' => 'Plasma #1 Torch Rebuild (in progress)',
                'event_type' => 'corrective',
                'status' => 'in_progress',
                'line_id' => $lines['NCCUT']->id,
                'workstation_id' => $workstations['SY-PLASMA-1']->id,
                'schedule_id' => $schedules['plasma']->id,
                'scheduled_at' => now()->subHours(2),
                'scheduled_end_at' => now()->addHours(2),
                'description' => 'New electrode and nozzle, height control re-calibrated. Plasma #2 takes the nests meanwhile.',
            ],
            [
                'title' => 'UT Calibration (due this week)',
                'event_type' => 'inspection',
                'status' => 'pending',
                'line_id' => $lines['BLOCK']->id,
                'workstation_id' => $workstations['SY-NDT']->id,
                'schedule_id' => $schedules['ut']->id,
                'scheduled_at' => now()->addDays(3)->setTime(7, 0),
                'scheduled_end_at' => now()->addDays(3)->setTime(9, 0),
                'description' => 'Monthly calibration before the NDT of block B210.',
            ],
        ];

        foreach ($events as $event) {
            MaintenanceEvent::updateOrCreate(['title' => $event['title']], $event);
        }
    }

    // ── Inspection plans ─────────────────────────────────────────────────────

    private function seedInspectionPlans(array $materials): void
    {
        $plans = [
            [
                'name' => 'Hull Plate Incoming Inspection',
                'material' => 'MAT-PL-AH36-12',
                'description' => 'Goods-in check for hull plate: 3.2 certificate, heat number, class stamp, thickness and surface',
                'criteria' => ['certificate_3_2', 'heat_number_match', 'class_stamp', 'thickness', 'surface_condition'],
            ],
            [
                'name' => 'Bulb Flat Incoming Inspection',
                'material' => 'MAT-HP-200',
                'description' => 'Goods-in check for profiles: certificate, heat number, dimensions and straightness',
                'criteria' => ['certificate_3_2', 'heat_number_match', 'profile_dimensions', 'straightness'],
            ],
            [
                'name' => 'Welding Consumables Incoming Inspection',
                'material' => 'MAT-WIRE-FCAW',
                'description' => 'Goods-in check for welding wire: class approval, batch certificate and packaging',
                'criteria' => ['class_approval', 'batch_certificate', 'packaging_intact'],
            ],
            [
                'name' => 'Coating Incoming Inspection',
                'material' => 'MAT-EPOXY',
                'description' => 'Goods-in check for coatings: batch number, shelf life and PSPC type approval',
                'criteria' => ['batch_number', 'shelf_life', 'pspc_type_approval'],
            ],
        ];

        foreach ($plans as $def) {
            $material = $materials[$def['material']] ?? null;
            if (! $material) {
                continue;
            }

            // Published, so the plan is offered when an inspection starts.
            InspectionPlan::updateOrCreate(
                ['name' => $def['name']],
                [
                    'description' => $def['description'],
                    'material_id' => $material->id,
                    'criteria' => InspectionPlan::normalizeCriteria($def['criteria']),
                    'is_active' => true,
                    'published_at' => now(),
                ]
            );
        }
    }

    // ── OEE records ──────────────────────────────────────────────────────────

    /**
     * Two weeks of OEE for the shops that run on machine time. Block assembly,
     * coating and erection are measured in man-hours and progress, not OEE.
     */
    private function seedOeeRecords(array $lines): void
    {
        // [line => [min, max] units per day]
        $output = [
            'PRETREAT' => [60, 140],
            'NCCUT' => [180, 420],
            'PANEL' => [2, 5],
            'SUBASM' => [8, 24],
            'PIPE' => [20, 55],
        ];

        foreach ($output as $code => [$min, $max]) {
            $line = $lines[$code] ?? null;
            if (! $line) {
                continue;
            }

            for ($day = -14; $day <= 0; $day++) {
                $date = now()->addDays($day)->format('Y-m-d');

                $planned = mt_rand(420, 480);
                $downtime = mt_rand(25, 110); // crane waits, consumable changes, set-ups
                $operating = $planned - $downtime;
                $totalProduced = mt_rand($min, $max);
                $scrap = mt_rand(0, (int) max(1, $totalProduced * 0.04));
                $good = $totalProduced - $scrap;

                $availability = round($operating / max($planned, 1) * 100, 1);
                $performance = round(mt_rand(62, 92), 1);
                $quality = $totalProduced > 0 ? round($good / $totalProduced * 100, 1) : 100;
                $oee = round($availability * $performance * $quality / 10000, 1);

                OeeRecord::updateOrCreate(
                    ['line_id' => $line->id, 'record_date' => $date],
                    [
                        'planned_minutes' => $planned,
                        'operating_minutes' => $operating,
                        'downtime_minutes' => $downtime,
                        'total_produced' => $totalProduced,
                        'good_produced' => $good,
                        'scrap_qty' => $scrap,
                        'availability_pct' => $availability,
                        'performance_pct' => $performance,
                        'quality_pct' => $quality,
                        'oee_pct' => $oee,
                    ]
                );
            }
        }
    }
}
