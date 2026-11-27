<?php

namespace App\Shipbuilding\Services;

use App\Models\Attachment;
use App\Models\Worker;
use App\Shipbuilding\Http\Controllers\InspectionController;
use App\Shipbuilding\Models\DimensionalCheck;
use App\Shipbuilding\Models\Equipment;
use App\Shipbuilding\Models\HullUnit;
use App\Shipbuilding\Models\InspectionRequest;
use App\Shipbuilding\Models\NdtResult;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\PunchItem;
use App\Shipbuilding\Models\ShipSystem;
use App\Shipbuilding\Models\SteelLotDetail;
use App\Shipbuilding\Models\SystemCompletion;
use App\Shipbuilding\Models\SystemTest;
use App\Shipbuilding\Models\WeldJoint;
use App\Shipbuilding\Models\WeldRecord;
use App\Shipbuilding\Models\WorkerQualification;
use App\Shipbuilding\Models\Wps;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;

/**
 * The delivery dossier (docs/shipbuilding §7.2): one ZIP with an index PDF and
 * the files behind it, in seven sections —
 *
 *   1 steel certificates per hull unit    5 equipment with serial numbers and vendor documents
 *   2 WPS, welders and scopes, NDT        6 tests and system completion certificates
 *   3 dimensional control                 7 punch list at delivery
 *   4 inspections with every sign-off
 *
 * Each section reports its gaps, so the page shows what is still missing
 * before the owner gets the dossier. The delivery rule — every system handed
 * over, no open A or B punch items, open C items only with the owner's
 * agreement — guards the `delivery` milestone's actual date.
 */
class DeliveryDossierService
{
    public function __construct(private SteelTraceabilityService $trace, private CompletionService $completion) {}

    /** What stands between the project and delivery. @return list<string> */
    public function deliveryProblems(Project $project): array
    {
        $problems = [];
        $systems = ShipSystem::where('project_id', $project->id)->get();
        $notHanded = $systems->reject(fn (ShipSystem $s) => $this->completion->covered($s, 'handed_over'))->sortBy('code', SORT_NATURAL)->pluck('code');
        if ($notHanded->isNotEmpty()) {
            $problems[] = __(':n system(s) not handed over: :systems.', ['n' => $notHanded->count(), 'systems' => $notHanded->take(6)->implode(', ')]);
        }
        $open = PunchItem::where('project_id', $project->id)->whereIn('status', PunchItem::OPEN)->get(['category', 'owner_agreed_at']);
        if (($ab = $open->whereIn('category', ['A', 'B'])->count()) > 0) {
            $problems[] = __(':n open category A or B punch item(s).', ['n' => $ab]);
        }
        if (($c = $open->where('category', 'C')->whereNull('owner_agreed_at')->count()) > 0) {
            $problems[] = __(':n open category-C punch item(s) without the owner\'s agreement.', ['n' => $c]);
        }

        return $problems;
    }

    /**
     * The seven sections with their content and gaps.
     *
     * @return list<array{key: string, title: string, count: int, gaps: list<string>, rows: array}>
     */
    public function sections(Project $project): array
    {
        return [
            $this->steel($project), $this->welding($project), $this->dimensional($project), $this->inspections($project),
            $this->equipment($project), $this->tests($project), $this->punch($project),
        ];
    }

    /** Build the ZIP; returns its temporary path. */
    public function build(Project $project): string
    {
        $sections = $this->sections($project);
        $path = tempnam(sys_get_temp_dir(), 'sbdossier');
        $zip = new \ZipArchive;
        $zip->open($path, \ZipArchive::OVERWRITE);

        $files = [];
        $add = function (string $folder, ?Attachment $a) use ($zip, &$files): ?string {
            if (! $a || ! Storage::exists($a->storage_path)) {
                return null;
            }
            $name = $folder.'/'.preg_replace('/[^A-Za-z0-9._-]/', '_', $a->id.'_'.$a->original_name);
            if (! isset($files[$name])) {
                $zip->addFromString($name, Storage::get($a->storage_path));
                $files[$name] = true;
            }

            return $name;
        };
        foreach ($sections[0]['rows'] as $unit) {
            foreach ($unit['heats'] as $heat) {
                $add('01-steel-certificates/'.self::safe($unit['unit']), $heat['attachment']);
            }
        }
        foreach ($sections[1]['rows']['reports'] as $report) {
            $add('02-welding/ndt-reports', $report);
        }
        foreach ($sections[4]['rows'] as $equipment) {
            foreach ($equipment['attachments'] as $doc) {
                $add('05-equipment/'.self::safe($equipment['tag_no']), $doc);
            }
        }

        $pdf = Pdf::loadView('shipbuilding.pdf.delivery-dossier', [
            'project' => $project->loadMissing('vessel'), 'sections' => $sections, 'problems' => $this->deliveryProblems($project), 'generatedAt' => now(),
        ])->setPaper('a4');
        $zip->addFromString('00-index.pdf', $pdf->output());
        $zip->close();

        return $path;
    }

    private static function safe(string $value): string
    {
        return preg_replace('/[^A-Za-z0-9._-]/', '_', $value);
    }

    private function steel(Project $project): array
    {
        $units = HullUnit::where('project_id', $project->id)->whereHas('parts')->orderBy('code')->get();
        $rows = [];
        $gaps = 0;
        foreach ($units as $unit) {
            $lots = $this->trace->lotsInUnit($unit);
            $details = SteelLotDetail::with('certificate')->whereIn('material_lot_id', $lots->pluck('id'))->get()->keyBy('material_lot_id');
            $heats = $lots->map(fn ($lot) => [
                'lot' => $lot->lot_number, 'heat' => $details[$lot->id]->heat_no ?? null, 'certificate' => trim(($details[$lot->id]->certificate_type ?? '').' '.($details[$lot->id]->certificate_no ?? '')) ?: null,
                'attachment' => $details[$lot->id]?->certificate,
            ])->values()->all();
            $gaps += collect($heats)->whereNull('attachment')->count();
            $rows[] = ['unit' => $unit->code, 'name' => $unit->name, 'heats' => $heats];
        }

        return [
            'key' => 'steel', 'title' => '1. Steel certificates per hull unit', 'count' => count($rows), 'rows' => $rows,
            'gaps' => array_values(array_filter([
                $units->isEmpty() ? __('No hull unit with parts yet.') : null,
                $gaps ? __(':n steel lot(s) without a certificate scan.', ['n' => $gaps]) : null,
            ])),
        ];
    }

    private function welding(Project $project): array
    {
        $jointIds = WeldJoint::where('project_id', $project->id)->pluck('id');
        $wpsIds = WeldJoint::where('project_id', $project->id)->whereNotNull('wps_id')->pluck('wps_id')
            ->merge(WeldRecord::whereIn('weld_joint_id', $jointIds)->whereNotNull('wps_id')->pluck('wps_id'))->unique();
        $wps = Wps::whereIn('id', $wpsIds)->orderBy('code')->get();
        $welderIds = WeldRecord::whereIn('weld_joint_id', $jointIds)->distinct()->pluck('worker_id');
        $welders = Worker::whereIn('id', $welderIds)->orderBy('name')->get()->map(fn (Worker $w) => [
            'code' => $w->code, 'name' => $w->name,
            'scopes' => WorkerQualification::with('welderScope')->where('worker_id', $w->id)->whereHas('welderScope')->get()
                ->map(fn ($q) => trim(implode(' ', array_filter([$q->certificate_no, $q->welderScope->standard, $q->welderScope->process, $q->welderScope->joint_type,
                    $q->welderScope->material_group ? 'gr. '.$q->welderScope->material_group : null, is_array($q->welderScope->positions) ? implode('/', $q->welderScope->positions) : $q->welderScope->positions,
                    $q->expires_at ? 'exp. '.$q->expires_at->toDateString() : null]))))->all(),
        ])->all();
        $joints = WeldJoint::where('project_id', $project->id)->get(['id', 'status', 'ndt_requirements', 'repair_count']);
        $results = NdtResult::with('report')->whereIn('weld_joint_id', $jointIds)->get();
        $ndt = collect(WeldJoint::NDT_METHODS)->reject(fn ($m) => $m === 'VT')->map(fn ($m) => [
            'method' => $m,
            'required' => $joints->filter(fn ($j) => collect($j->ndt_requirements ?? [])->contains(fn ($r) => ($r['method'] ?? null) === $m && (float) ($r['extent_pct'] ?? 0) > 0))->count(),
            'examined' => $results->where('method', $m)->pluck('weld_joint_id')->unique()->count(),
            'rejected' => $results->where('method', $m)->where('result', 'rejected')->count(),
        ])->filter(fn ($row) => $row['required'] || $row['examined'])->values()->all();
        $notAccepted = $joints->filter(fn ($j) => $j->needsNdt() && $j->status !== 'accepted')->count();

        return [
            'key' => 'welding', 'title' => '2. Welding procedures, welders and NDT', 'count' => $wps->count() + count($welders),
            'rows' => [
                'wps' => $wps->map(fn (Wps $w) => ['label' => $w->label(), 'process' => $w->process, 'joint_type' => $w->joint_type, 'status' => $w->status, 'class_approval' => $w->class_approval])->all(),
                'welders' => $welders, 'ndt' => $ndt, 'reports' => $results->pluck('report')->filter()->unique('id')->values()->all(),
                'joints' => $joints->count(), 'repairs' => $joints->sum('repair_count'),
            ],
            'gaps' => array_values(array_filter([
                $wps->where('status', '!=', 'approved')->isNotEmpty() ? __(':n WPS used are no longer approved.', ['n' => $wps->where('status', '!=', 'approved')->count()]) : null,
                $notAccepted ? __(':n weld joint(s) needing NDT not accepted yet.', ['n' => $notAccepted]) : null,
            ])),
        ];
    }

    private function dimensional(Project $project): array
    {
        $checks = DimensionalCheck::with(['hullUnit:id,code', 'points'])->where('project_id', $project->id)->orderBy('measured_at')->get();
        $rows = $checks->map(fn (DimensionalCheck $c) => [
            'unit' => $c->hullUnit?->code, 'stage' => $c->stage, 'measured_at' => $c->measured_at?->toDateString(), 'report_ref' => $c->report_ref,
            'points' => $c->points->count(), 'out' => $c->points->filter(fn ($p) => ! $p->is_within)->count(),
            'completed' => $c->completed_at?->toDateString(),
        ])->all();

        return [
            'key' => 'dimensional', 'title' => '3. Dimensional control', 'count' => count($rows), 'rows' => $rows,
            'gaps' => array_values(array_filter([
                ($open = $checks->filter->isOpen()->count()) ? __(':n dimensional check(s) not completed.', ['n' => $open]) : null,
            ])),
        ];
    }

    private function inspections(Project $project): array
    {
        $rows = InspectionController::requestRows(InspectionRequest::where('project_id', $project->id)->whereNot('status', 'cancelled'));
        $open = collect($rows)->where('status', '!=', 'inspected')->count();

        return [
            'key' => 'inspections', 'title' => '4. Inspections and sign-offs', 'count' => count($rows), 'rows' => $rows,
            'gaps' => $open ? [__(':n inspection(s) not signed by every party.', ['n' => $open])] : [],
        ];
    }

    private function equipment(Project $project): array
    {
        $items = Equipment::with(['system:id,code', 'supplier:id,name'])->where('project_id', $project->id)->orderBy('tag_no')->get();
        $docs = Attachment::where('entity_type', Equipment::ATTACHMENT_ENTITY)->whereIn('entity_id', $items->pluck('id'))->get()->groupBy('entity_id');
        $rows = $items->map(fn (Equipment $e) => [
            'tag_no' => $e->tag_no, 'name' => $e->name, 'system' => $e->system?->code, 'serial_no' => $e->serial_no, 'supplier' => $e->supplier?->name,
            'owner_supplied' => $e->owner_supplied, 'status' => $e->status, 'attachments' => ($docs[$e->id] ?? collect())->all(),
        ])->all();

        return [
            'key' => 'equipment', 'title' => '5. Equipment, serial numbers and vendor documents', 'count' => count($rows), 'rows' => $rows,
            'gaps' => array_values(array_filter([
                ($noSerial = $items->whereNull('serial_no')->count()) ? __(':n item(s) without a serial number.', ['n' => $noSerial]) : null,
                ($noDocs = collect($rows)->filter(fn ($r) => $r['attachments'] === [])->count()) ? __(':n item(s) without vendor documents.', ['n' => $noDocs]) : null,
            ])),
        ];
    }

    private function tests(Project $project): array
    {
        $systems = ShipSystem::where('project_id', $project->id)->get();
        $tests = SystemTest::with(['system:id,code', 'campaign:id,name'])->where('project_id', $project->id)->orderBy('test_no')->get();
        $completions = SystemCompletion::with(['system:id,code', 'yardSigner:id,name', 'ownerSigner:id,name'])->whereIn('system_id', $systems->pluck('id'))->get()
            ->sortBy(fn ($c) => [$c->system?->code, array_search($c->stage, SystemCompletion::STAGES, true)])->values();
        $effective = $this->completion->effectiveTests($systems->pluck('id')->all())->pluck('id')->flip();
        $notPassed = $tests->filter(fn (SystemTest $t) => isset($effective[$t->id]) && ! $t->isPassed())->count();
        $notHanded = $systems->reject(fn ($s) => $this->completion->covered($s, 'handed_over'))->count();

        return [
            'key' => 'tests', 'title' => '6. Tests and system completion certificates', 'count' => $tests->count(),
            'rows' => [
                'tests' => $tests->map(fn (SystemTest $t) => [
                    'test_no' => $t->test_no, 'system' => $t->system?->code, 'procedure' => "{$t->procedure_code} rev {$t->procedure_revision}", 'title' => $t->title,
                    'campaign' => $t->campaign?->name, 'status' => $t->status, 'finished_at' => $t->finished_at?->toDateString(), 'superseded' => ! isset($effective[$t->id]),
                ])->all(),
                'completions' => $completions->map(fn (SystemCompletion $c) => [
                    'system' => $c->system?->code, 'stage' => $c->stage, 'yard' => $c->yardSigner?->name, 'yard_at' => $c->signed_at?->toDateString(),
                    'owner' => $c->ownerSigner?->name, 'owner_at' => $c->owner_signed_at?->toDateString(), 'on_behalf' => $c->owner_on_behalf,
                ])->all(),
            ],
            'gaps' => array_values(array_filter([
                $notPassed ? __(':n test(s) not passed yet.', ['n' => $notPassed]) : null,
                $notHanded ? __(':n system(s) not handed over.', ['n' => $notHanded]) : null,
            ])),
        ];
    }

    private function punch(Project $project): array
    {
        $open = PunchItem::with('system:id,code')->where('project_id', $project->id)->whereIn('status', PunchItem::OPEN)->orderBy('category')->orderBy('punch_no')->get();

        return [
            'key' => 'punch', 'title' => '7. Punch list at delivery', 'count' => $open->count(),
            'rows' => $open->map(fn (PunchItem $p) => [
                'punch_no' => $p->punch_no, 'category' => $p->category, 'description' => $p->description, 'system' => $p->system?->code, 'status' => $p->status,
                'raised_by_party' => $p->raised_by_party, 'owner_agreed_at' => $p->owner_agreed_at?->toDateString(),
            ])->all(),
            'gaps' => array_values(array_filter([
                ($ab = $open->whereIn('category', ['A', 'B'])->count()) ? __(':n open category A or B punch item(s).', ['n' => $ab]) : null,
                ($c = $open->where('category', 'C')->whereNull('owner_agreed_at')->count()) ? __(':n open category-C punch item(s) without the owner\'s agreement.', ['n' => $c]) : null,
            ])),
        ];
    }
}
