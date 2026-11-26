<?php

namespace App\Shipbuilding\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Shipbuilding\Http\Requests\ContinuityRequest;
use App\Shipbuilding\Http\Requests\WelderScopeRequest;
use App\Shipbuilding\Models\QualificationType;
use App\Shipbuilding\Models\WelderScope;
use App\Shipbuilding\Models\WorkerProfile;
use App\Shipbuilding\Models\WorkerQualification;
use App\Shipbuilding\Models\Wps;
use App\Shipbuilding\Services\WeldingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The welders: every welding qualification with its scope, expiry and
 * continuity, which approved WPS each covers, and the six-monthly
 * continuity confirmation.
 */
class WelderController extends Controller
{
    public function __construct(private WeldingService $welding) {}

    public function index(): Response
    {
        $today = today();
        $approved = Wps::where('status', 'approved')->orderBy('code')->get();

        $rows = WorkerQualification::with(['worker:id,code,name', 'type', 'welderScope.confirmedBy:id,name'])
            ->whereHas('type', fn ($q) => $q->where('category', QualificationType::CATEGORY_WELDING))
            ->get()
            ->sortBy(fn ($q) => $q->worker?->name)
            ->values();
        $profiles = WorkerProfile::with(['trade:id,name', 'contractor:id,name'])->whereIn('worker_id', $rows->pluck('worker_id'))->get()->keyBy('worker_id');
        // Repair rate per qualification (§5.4): of the joints first welded under it, how many were rejected — by count and by length.
        $repairs = \Illuminate\Support\Facades\DB::table('sb_weld_records')
            ->join('sb_weld_joints', 'sb_weld_joints.id', '=', 'sb_weld_records.weld_joint_id')
            ->whereNull('sb_weld_records.deleted_at')->whereNull('sb_weld_joints.deleted_at')
            ->where('sb_weld_records.is_repair', false)
            ->whereIn('sb_weld_records.worker_qualification_id', $rows->pluck('id'))
            ->groupBy('sb_weld_records.worker_qualification_id')
            ->selectRaw('sb_weld_records.worker_qualification_id AS id, COUNT(DISTINCT sb_weld_joints.id) AS joints')
            ->selectRaw('COUNT(DISTINCT CASE WHEN sb_weld_joints.repair_count > 0 THEN sb_weld_joints.id END) AS rejected')
            ->selectRaw('COALESCE(SUM(COALESCE(sb_weld_records.length_mm, sb_weld_joints.length_mm)), 0) AS length')
            ->selectRaw('COALESCE(SUM(CASE WHEN sb_weld_joints.repair_count > 0 THEN COALESCE(sb_weld_records.length_mm, sb_weld_joints.length_mm) END), 0) AS rejected_length')
            ->get()->keyBy('id');
        $rows = $rows
            ->map(function (WorkerQualification $q) use ($today, $approved, $profiles, $repairs) {
                $profile = $profiles[$q->worker_id] ?? null;
                $stats = $repairs[$q->id] ?? null;
                $scope = $q->welderScope;
                $problems = $this->welding->welderProblems($q, $today);

                return [
                    'id' => $q->id,
                    'worker_code' => $q->worker?->code,
                    'worker_name' => $q->worker?->name,
                    'trade' => $profile?->trade?->name,
                    'contractor' => $profile?->contractor?->name,
                    'type_name' => $q->type?->name,
                    'certificate_no' => $q->certificate_no,
                    'expires_at' => $q->expires_at?->toDateString(),
                    'qualification_status' => $q->status($today),
                    'scope' => $scope?->only(['standard', 'process', 'joint_type', 'material_group', 'thickness_min_mm', 'thickness_max_mm', 'outside_diameter_min_mm', 'positions']),
                    'last_continuity_at' => $scope?->last_continuity_at?->toDateString(),
                    'continuity_by' => $scope?->confirmedBy?->name,
                    'continuity_due_on' => $scope ? $this->welding->continuityDueOn($scope)?->toDateString() : null,
                    'continuity_status' => $scope ? $this->welding->continuityStatus($scope, $today) : 'none',
                    'can_weld' => $problems === [],
                    'problems' => $problems,
                    'wps' => $scope && $problems === []
                        ? $approved->filter(fn (Wps $w) => $this->welding->scopeVsWps($scope, $w) === [])->map(fn (Wps $w) => $w->label())->values()
                        : [],
                    'joints_welded' => (int) ($stats->joints ?? 0),
                    'joints_rejected' => (int) ($stats->rejected ?? 0),
                    'repair_rate_pct' => $stats && $stats->joints > 0 ? round(100 * $stats->rejected / $stats->joints, 1) : null,
                    'repair_rate_length_pct' => $stats && (float) $stats->length > 0 ? round(100 * (float) $stats->rejected_length / (float) $stats->length, 1) : null,
                ];
            });

        return Inertia::render('shipbuilding/welding/Welders', [
            'rows' => $rows,
            'summary' => [
                'can_weld' => $rows->where('can_weld', true)->count(),
                'expiring_30' => $rows->filter(fn ($r) => $r['expires_at'] && $r['qualification_status'] !== WorkerQualification::STATUS_EXPIRED
                    && Carbon::parse($r['expires_at'])->lte($today->copy()->addDays(30)))->count(),
                'continuity_due' => $rows->where('continuity_status', 'due')->count(),
                'continuity_overdue' => $rows->where('continuity_status', 'overdue')->count(),
            ],
            'processes' => Wps::PROCESSES,
            'jointTypes' => Wps::JOINT_TYPES,
            'positions' => Wps::POSITIONS,
        ]);
    }

    public function updateScope(WelderScopeRequest $request, WorkerQualification $qualification): RedirectResponse
    {
        abort_unless($qualification->type?->category === QualificationType::CATEGORY_WELDING, 404);

        WelderScope::updateOrCreate(['worker_qualification_id' => $qualification->id], $request->validated());

        return back()->with('success', __('Welding scope of :worker saved.', ['worker' => $qualification->worker?->name]));
    }

    public function confirmContinuity(ContinuityRequest $request, WorkerQualification $qualification): RedirectResponse
    {
        $scope = $qualification->welderScope;
        if (! $scope) {
            return back()->with('error', __('Record the welding scope before confirming continuity.'));
        }

        $on = $request->filled('confirmed_on') ? Carbon::parse($request->validated('confirmed_on')) : today();
        $this->welding->confirmContinuity($scope, $request->user(), $on, $request->validated('note'));

        return back()->with('success', __('Continuity of :worker confirmed until :date.', [
            'worker' => $qualification->worker?->name, 'date' => $this->welding->continuityDueOn($scope->refresh())->toDateString(),
        ]));
    }
}
