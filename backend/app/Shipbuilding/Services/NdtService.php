<?php

namespace App\Shipbuilding\Services;

use App\Models\User;
use App\Models\Worker;
use App\Shipbuilding\Models\NdtRequest;
use App\Shipbuilding\Models\NdtRequestJoint;
use App\Shipbuilding\Models\NdtResult;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\QualificationType;
use App\Shipbuilding\Models\WeldJoint;
use App\Shipbuilding\Models\WeldRecord;
use App\Shipbuilding\Models\WorkerQualification;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * NDT requests and results (docs/shipbuilding §5.2).
 *
 *  - A joint is due for a method when its NDT requirements name the method,
 *    it passed VT, it has no accepted result for that method since its last
 *    weld (a repair is examined again), and it is not on an open request.
 *  - Extent is the share of the joint's length: UT 10 % of a 6 m butt is a
 *    600 mm request; 100 % is the full length.
 *  - The inspector must hold a valid NDT qualification for the method — an
 *    NDT-category qualification whose type code or name names the method
 *    (`NDT_UT2`, "ISO 9712 MT level 2").
 *  - Accepted: the joint is accepted once every required method is.
 *    Rejected: repair, a blocking WELD_DEFECT issue — and, when the joint was
 *    only sampled, an extension request with the project's number of further
 *    joints by the same welder and WPS (§9 decision 11).
 */
class NdtService
{
    public function __construct(private WeldRecordService $welds) {}

    /** Joints due for `$method`, each with the length to examine (null: full). @return Collection<int, array{joint: WeldJoint, extent_mm: ?float, extent_pct: float}> */
    public function dueJoints(Project $project, string $method): Collection
    {
        $onOpenRequest = NdtRequestJoint::query()
            ->join('sb_ndt_requests', 'sb_ndt_requests.id', '=', 'sb_ndt_request_joints.ndt_request_id')
            ->whereNull('sb_ndt_requests.deleted_at')
            ->where('sb_ndt_requests.method', $method)
            ->whereIn('sb_ndt_requests.status', ['requested', 'in_progress'])
            ->pluck('sb_ndt_request_joints.weld_joint_id')->flip();

        return WeldJoint::with('hullUnit:id,code')->where('project_id', $project->id)->whereIn('status', ['vt_accepted', 'ndt_pending'])
            ->orderBy('joint_no')->get()
            ->filter(fn (WeldJoint $j) => ! isset($onOpenRequest[$j->id]) && $this->requiredExtent($j, $method) > 0 && ! $this->methodSatisfied($j, $method))
            ->map(fn (WeldJoint $j) => ['joint' => $j, 'extent_pct' => $this->requiredExtent($j, $method), 'extent_mm' => $this->extentMm($j, $method)])
            ->values();
    }

    public function createRequest(Project $project, string $method, array $joints, User $by, ?int $companyId = null, ?string $notes = null, ?NdtRequest $extensionOf = null): NdtRequest
    {
        $rows = collect($joints)->map(fn ($j) => ['joint' => WeldJoint::where('project_id', $project->id)->find((int) $j['weld_joint_id']), 'extent_mm' => $j['extent_mm'] ?? null]);
        foreach ($rows as $row) {
            if (! $row['joint']) {
                throw ValidationException::withMessages(['joints' => __('A joint is not on this project\'s weld map.')]);
            }
            if (! in_array($row['joint']->status, ['vt_accepted', 'ndt_pending', 'accepted'], true)) {
                throw ValidationException::withMessages(['joints' => __('Joint :joint has not passed VT yet.', ['joint' => $row['joint']->joint_no])]);
            }
        }

        return DB::transaction(function () use ($project, $method, $rows, $by, $companyId, $notes, $extensionOf) {
            $request = NdtRequest::create([
                'project_id' => $project->id, 'request_no' => $this->nextNumber($project, $method), 'method' => $method,
                'ndt_company_id' => $companyId, 'extension_of_id' => $extensionOf?->id, 'requested_by_id' => $by->id,
                'requested_at' => now(), 'notes' => $notes,
            ]);
            foreach ($rows as $row) {
                NdtRequestJoint::create(['ndt_request_id' => $request->id, 'weld_joint_id' => $row['joint']->id, 'extent_mm' => $row['extent_mm']]);
                if ($row['joint']->status !== 'ndt_pending') {
                    $row['joint']->forceFill(['status' => 'ndt_pending', 'accepted_at' => null])->save();
                }
            }

            return $request;
        });
    }

    /**
     * The inspector's NDT qualification for the method, valid on `$at`, or
     * null with the reason.
     *
     * @return array{0: ?WorkerQualification, 1: ?string}
     */
    public function inspectorQualification(Worker $inspector, string $method, ?CarbonInterface $at = null): array
    {
        $matching = WorkerQualification::with('type')->where('worker_id', $inspector->id)
            ->whereHas('type', fn ($q) => $q->where('category', QualificationType::CATEGORY_NDT))->get()
            ->filter(fn (WorkerQualification $q) => self::namesMethod($q->type?->code.' '.$q->type?->name, $method));

        foreach ($matching as $q) {
            if (in_array($q->status($at), [WorkerQualification::STATUS_VALID, WorkerQualification::STATUS_EXPIRING], true)) {
                return [$q, null];
            }
        }

        return [null, $matching->isEmpty()
            ? __(':worker holds no :method qualification.', ['worker' => $inspector->name, 'method' => $method])
            : __('The :method qualification of :worker is expired or its scan is missing.', ['worker' => $inspector->name, 'method' => $method])];
    }

    public function recordResult(NdtRequest $request, array $data, User $by): NdtResult
    {
        $joint = WeldJoint::findOrFail($data['weld_joint_id']);
        $line = NdtRequestJoint::where('ndt_request_id', $request->id)->where('weld_joint_id', $joint->id)->first();
        if (! $line) {
            throw ValidationException::withMessages(['weld_joint_id' => __('Joint :joint is not on request :request.', ['joint' => $joint->joint_no, 'request' => $request->request_no])]);
        }
        if ($joint->status !== 'ndt_pending') {
            throw ValidationException::withMessages(['weld_joint_id' => __('Joint :joint is not waiting for NDT.', ['joint' => $joint->joint_no])]);
        }
        $examinedAt = isset($data['examined_at']) ? \Illuminate\Support\Carbon::parse($data['examined_at']) : now();
        [$qualification, $why] = $this->inspectorQualification(Worker::findOrFail($data['inspector_worker_id']), $request->method, $examinedAt);
        if (! $qualification) {
            throw ValidationException::withMessages(['inspector_worker_id' => $why]);
        }

        return DB::transaction(function () use ($request, $joint, $line, $data, $by, $examinedAt, $qualification) {
            $result = NdtResult::create([
                'ndt_request_id' => $request->id, 'weld_joint_id' => $joint->id, 'method' => $request->method,
                'inspector_worker_id' => $data['inspector_worker_id'], 'inspector_qualification_id' => $qualification->id,
                'result' => $data['result'], 'defect_code' => $data['defect_code'] ?? null,
                'defect_position_mm' => $data['defect_position_mm'] ?? null, 'defect_length_mm' => $data['defect_length_mm'] ?? null,
                'report_no' => $data['report_no'] ?? null, 'examined_at' => $examinedAt, 'recorded_by_id' => $by->id,
            ]);

            if ($data['result'] === 'accepted') {
                if ($this->allRequiredMethodsSatisfied($joint)) {
                    $joint->forceFill(['status' => 'accepted', 'accepted_at' => $examinedAt])->save();
                }
            } else {
                $this->welds->reject($joint, $request->method, trim(__(':method :code at :pos mm, :len mm long', [
                    'method' => $request->method, 'code' => $data['defect_code'] ?? '—',
                    'pos' => $data['defect_position_mm'] ?? '—', 'len' => $data['defect_length_mm'] ?? '—',
                ])), $by);
                if ($line->isSample()) {
                    $this->proposeExtension($request, $joint, $by);
                }
            }

            $this->refreshStatus($request);

            return $result;
        });
    }

    /** Further joints by the same welder and WPS, on a new request of the same method. */
    public function proposeExtension(NdtRequest $request, WeldJoint $rejected, User $by): ?NdtRequest
    {
        $count = (int) Project::whereKey($request->project_id)->value('ndt_extension_joints');
        if ($count <= 0) {
            return null;
        }
        $welders = WeldRecord::where('weld_joint_id', $rejected->id)->where('is_repair', false)->pluck('worker_id')->unique();
        $examined = NdtRequestJoint::query()->join('sb_ndt_requests', 'sb_ndt_requests.id', '=', 'sb_ndt_request_joints.ndt_request_id')
            ->whereNull('sb_ndt_requests.deleted_at')->where('sb_ndt_requests.method', $request->method)
            ->pluck('sb_ndt_request_joints.weld_joint_id')->flip();

        $candidates = WeldJoint::where('project_id', $request->project_id)
            ->where('id', '!=', $rejected->id)
            ->where('wps_id', $rejected->wps_id)
            ->whereIn('status', ['vt_accepted', 'ndt_pending', 'accepted'])
            ->whereHas('records', fn ($q) => $q->whereIn('worker_id', $welders)->where('is_repair', false))
            ->orderBy('joint_no')->get()
            ->reject(fn (WeldJoint $j) => isset($examined[$j->id]))
            ->take($count);
        if ($candidates->isEmpty()) {
            return null;
        }

        $extension = $this->createRequest(
            Project::findOrFail($request->project_id), $request->method,
            $candidates->map(fn (WeldJoint $j) => ['weld_joint_id' => $j->id, 'extent_mm' => $this->extentMm($j, $request->method)])->all(),
            $by, $request->ndt_company_id,
            __('Sampling extension after the reject of :joint on :request.', ['joint' => $rejected->joint_no, 'request' => $request->request_no]),
            $request,
        );

        return $extension;
    }

    /** A request with no results yet can be withdrawn; its joints go back to waiting. */
    public function delete(NdtRequest $request): void
    {
        if ($request->results()->exists()) {
            throw ValidationException::withMessages(['request' => __('Request :request has results and is part of the record.', ['request' => $request->request_no])]);
        }
        DB::transaction(function () use ($request) {
            $joints = $request->requestJoints()->with('joint')->get()->pluck('joint')->filter();
            $request->delete();
            foreach ($joints as $joint) {
                $stillOpen = NdtRequestJoint::where('weld_joint_id', $joint->id)
                    ->whereHas('request', fn ($q) => $q->whereIn('status', ['requested', 'in_progress']))->exists();
                if ($joint->status === 'ndt_pending' && ! $stillOpen) {
                    $joint->forceFill($this->allRequiredMethodsSatisfied($joint) ? ['status' => 'accepted', 'accepted_at' => now()] : ['status' => 'vt_accepted'])->save();
                }
            }
        });
    }

    public function methodSatisfied(WeldJoint $joint, string $method): bool
    {
        $since = WeldRecord::where('weld_joint_id', $joint->id)->max('welded_at');

        return NdtResult::where('weld_joint_id', $joint->id)->where('method', $method)->where('result', 'accepted')
            ->when($since, fn ($q) => $q->where('examined_at', '>', $since))->exists();
    }

    public function allRequiredMethodsSatisfied(WeldJoint $joint): bool
    {
        foreach ($joint->ndt_requirements ?? [] as $req) {
            $method = $req['method'] ?? 'VT';
            if ($method !== 'VT' && (float) ($req['extent_pct'] ?? 0) > 0 && ! $this->methodSatisfied($joint, $method)) {
                return false;
            }
        }

        return true;
    }

    public function requiredExtent(WeldJoint $joint, string $method): float
    {
        return (float) (collect($joint->ndt_requirements ?? [])->firstWhere('method', $method)['extent_pct'] ?? 0);
    }

    /** The length to examine for the joint's extent; null for the full length (or unknown length). */
    public function extentMm(WeldJoint $joint, string $method): ?float
    {
        $pct = $this->requiredExtent($joint, $method);
        $length = (float) $joint->length_mm;

        return $pct >= 100 || $pct <= 0 || $length <= 0 ? null : round($length * $pct / 100, 1);
    }

    private function refreshStatus(NdtRequest $request): void
    {
        $joints = $request->requestJoints()->pluck('weld_joint_id');
        $withResult = NdtResult::where('ndt_request_id', $request->id)->distinct()->pluck('weld_joint_id');
        $status = $joints->diff($withResult)->isEmpty() ? 'reported' : 'in_progress';
        if ($request->status !== $status) {
            $request->forceFill(['status' => $status])->save();
        }
    }

    private function nextNumber(Project $project, string $method): string
    {
        $n = NdtRequest::withTrashed()->where('project_id', $project->id)->where('method', $method)->count() + 1;
        do {
            $no = sprintf('NDT-%s-%03d', $method, $n++);
        } while (NdtRequest::where('project_id', $project->id)->where('request_no', $no)->exists());

        return $no;
    }

    /** Whether a qualification text names the method: `NDT_UT2`, "ISO 9712 UT level 2" → UT (PAUT does not match UT). */
    public static function namesMethod(string $text, string $method): bool
    {
        return preg_match('/(?<![A-Z])'.preg_quote($method, '/').'(?![A-Z])/', strtoupper($text)) === 1;
    }
}
