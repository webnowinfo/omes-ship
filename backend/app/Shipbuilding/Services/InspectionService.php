<?php

namespace App\Shipbuilding\Services;

use App\Models\BatchStep;
use App\Models\Issue;
use App\Models\User;
use App\Services\IssueService;
use App\Shipbuilding\Models\InspectionRequest;
use App\Shipbuilding\Models\InspectionRequestParty;
use App\Shipbuilding\Models\ItpItem;
use App\Shipbuilding\Models\ItpTemplate;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\ProjectMember;
use App\Shipbuilding\Models\WorkPackage;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Inspection requests, sign-off and hold points (docs/shipbuilding §5.2).
 *
 *  - A request is for an ITP item; the parties it calls (H, W or R) get a
 *    row each. It may not be for a time inside the item's notice period.
 *  - Each party signs its own result: yard QC from the yard, owner and class
 *    by their project members in the portal — or the yard on their behalf
 *    (flagged), for parties who sign on paper (decision 9's alternative).
 *  - When a work package starts a routing step that an ITP item of its
 *    stage and discipline names, and the item is a hold point for anyone,
 *    a request is raised and a blocking HOLD_POINT issue stops the package.
 *    The issue resolves itself when every hold party has accepted (with or
 *    without comments) or waived; a rejection keeps it, and the re-inspection
 *    request carries it on.
 */
class InspectionService
{
    public function __construct(private PackageIssues $issues, private IssueService $core) {}

    /** The earliest moment the item may be inspected when requested now. */
    public function earliest(ItpItem $item, ?CarbonInterface $from = null): CarbonInterface
    {
        return ($from ?? now())->copy()->addHours($item->notice_hours);
    }

    public function create(Project $project, array $data, ?User $by): InspectionRequest
    {
        $item = ItpItem::findOrFail($data['itp_item_id']);
        $for = \Illuminate\Support\Carbon::parse($data['requested_for']);
        $this->assertNotice($item, $for);

        return DB::transaction(function () use ($project, $data, $by, $item, $for) {
            $request = InspectionRequest::create([
                ...collect($data)->only(['work_package_id', 'hull_unit_id', 'system_id', 'weld_joint_id', 'location', 'notes'])->all(),
                'project_id' => $project->id, 'request_no' => $this->nextNumber($project), 'itp_item_id' => $item->id,
                'requested_for' => $for, 'requested_by_id' => $by?->id,
            ]);
            foreach ($item->calledParties() as $party => $involvement) {
                InspectionRequestParty::create(['inspection_request_id' => $request->id, 'party' => $party, 'involvement' => $involvement]);
            }
            // A re-inspection after a rejection carries the open hold point on.
            if ($request->work_package_id && $item->isHoldPoint()) {
                $open = InspectionRequest::where('itp_item_id', $item->id)->where('work_package_id', $request->work_package_id)
                    ->where('id', '!=', $request->id)->whereNotNull('hold_issue_id')
                    ->whereHas('holdIssue', fn ($q) => $q->whereNotIn('status', [Issue::STATUS_RESOLVED, Issue::STATUS_CLOSED]))
                    ->latest('id')->value('hold_issue_id');
                if ($open) {
                    $request->forceFill(['hold_issue_id' => $open])->save();
                }
            }

            return $request;
        });
    }

    public function postpone(InspectionRequest $request, CarbonInterface $to): void
    {
        $this->assertOpen($request);
        $this->assertNotice($request->item, $to);
        $request->forceFill(['status' => 'postponed', 'requested_for' => $to])->save();
    }

    public function confirm(InspectionRequest $request): void
    {
        $this->assertOpen($request);
        $request->forceFill(['status' => 'confirmed'])->save();
    }

    public function cancel(InspectionRequest $request): void
    {
        $this->assertOpen($request);
        if ($request->parties()->whereNotNull('result')->exists()) {
            throw ValidationException::withMessages(['status' => __('A party has signed; the request is part of the record.')]);
        }
        $request->forceFill(['status' => 'cancelled'])->save();
    }

    /** Whether the user may sign for the party: yard QC from the yard, owner and class as project members. */
    public function canSign(User $user, InspectionRequest $request, string $party): bool
    {
        if ($party === 'yard_qc') {
            return $user->can('tab:shipbuilding') || $user->hasRole('Admin');
        }

        return ProjectMember::where('project_id', $request->project_id)->where('user_id', $user->id)->where('party', $party)->exists();
    }

    public function sign(InspectionRequest $request, string $party, string $result, ?string $comments, User $by, bool $onBehalf = false): InspectionRequestParty
    {
        if (in_array($request->status, ['cancelled', 'inspected'], true) && ! $request->parties()->where('party', $party)->whereNull('result')->exists()) {
            throw ValidationException::withMessages(['party' => __('Request :request is :status.', ['request' => $request->request_no, 'status' => mb_strtolower(__(ucfirst($request->status)))])]);
        }
        $row = $request->parties()->where('party', $party)->first();
        if (! $row) {
            throw ValidationException::withMessages(['party' => __('The :party is not called to this inspection.', ['party' => __(self::partyLabel($party))])]);
        }
        if ($row->result !== null) {
            throw ValidationException::withMessages(['party' => __('The :party has already signed.', ['party' => __(self::partyLabel($party))])]);
        }
        if ($result === 'rejected' && blank($comments)) {
            throw ValidationException::withMessages(['comments' => __('Say why the inspection is rejected.')]);
        }

        return DB::transaction(function () use ($request, $row, $result, $comments, $by, $onBehalf) {
            $row->forceFill(['result' => $result, 'comments' => $comments, 'signed_by_id' => $by->id, 'signed_at' => now(), 'signed_on_behalf' => $onBehalf])->save();

            $parties = $request->parties()->get();
            if ($parties->every(fn ($p) => $p->result !== null)) {
                $request->forceFill(['status' => 'inspected'])->save();
            }
            $holds = $parties->where('involvement', 'H');
            $issue = $request->holdIssue;
            if ($issue && ! in_array($issue->status, [Issue::STATUS_RESOLVED, Issue::STATUS_CLOSED], true)
                && $holds->isNotEmpty() && $holds->every(fn ($p) => in_array($p->result, InspectionRequest::RELEASING, true))) {
                $this->core->resolveIssue($issue, __('Hold point released: inspection :request accepted by every hold party.', ['request' => $request->request_no]));
            }

            return $row;
        });
    }

    /**
     * A work package started a routing step: if an ITP item of its stage and
     * discipline names the step and holds it, call the inspection and stop
     * the package until it is accepted.
     */
    public function reachStep(BatchStep $step): ?InspectionRequest
    {
        $package = WorkPackage::with('hullUnit')->where('work_order_id', $step->batch?->work_order_id)->first();
        if (! $package) {
            return null;
        }
        $item = ItpItem::query()
            ->whereIn('itp_template_id', ItpTemplate::where('is_active', true)->where('stage', $package->stage)->where('discipline', $package->discipline)->select('id'))
            ->whereRaw('LOWER(step_name) = ?', [mb_strtolower(trim((string) $step->name))])
            ->orderBy('sort_order')->get()
            ->first(fn (ItpItem $i) => $i->isHoldPoint());
        if (! $item) {
            return null;
        }
        $existing = InspectionRequest::where('itp_item_id', $item->id)->where('work_package_id', $package->id)
            ->whereNotIn('status', ['cancelled'])->latest('id')->first();
        if ($existing && $this->released($existing)) {
            return $existing; // already inspected and released
        }

        return DB::transaction(function () use ($package, $item, $existing) {
            $request = $existing ?? $this->create(Project::findOrFail($package->project_id), [
                'itp_item_id' => $item->id, 'work_package_id' => $package->id, 'hull_unit_id' => $package->hull_unit_id,
                'requested_for' => $this->earliest($item)->toDateTimeString(),
                'notes' => __('Raised by the hold point at ":step".', ['step' => $item->step_name]),
            ], null);
            if (! $request->hold_issue_id) {
                $issue = $this->issues->raise('HOLD_POINT', $package,
                    __('Hold point: :activity (:request)', ['activity' => $item->activity, 'request' => $request->request_no]),
                    __('Work stops at ":step" until :parties accept inspection :request.', [
                        'step' => $item->step_name, 'request' => $request->request_no,
                        'parties' => collect($item->calledParties())->filter(fn ($i) => $i === 'H')->keys()->map(fn ($p) => __(self::partyLabel($p)))->implode(', '),
                    ]),
                    null,
                    ['hull_unit_id' => $package->hull_unit_id],
                );
                $request->forceFill(['hold_issue_id' => $issue->id])->save();
            }

            return $request;
        });
    }

    /**
     * First-time acceptance per party (§5.4): of the inspections asked for
     * (an ITP item on a package, unit, joint or system), the share the party
     * accepted on the first request.
     *
     * @return array<string, array{asked: int, first_time: int, pct: ?float}>
     */
    public function firstTimeAcceptance(Project $project): array
    {
        $rows = InspectionRequestParty::query()
            ->join('sb_inspection_requests', 'sb_inspection_requests.id', '=', 'sb_inspection_request_parties.inspection_request_id')
            ->whereNull('sb_inspection_requests.deleted_at')
            ->where('sb_inspection_requests.project_id', $project->id)
            ->whereNotNull('sb_inspection_request_parties.result')
            ->orderBy('sb_inspection_requests.id')
            ->get(['sb_inspection_request_parties.party', 'sb_inspection_request_parties.result', 'sb_inspection_requests.itp_item_id',
                'sb_inspection_requests.work_package_id', 'sb_inspection_requests.hull_unit_id', 'sb_inspection_requests.weld_joint_id', 'sb_inspection_requests.system_id']);

        $out = [];
        foreach (ItpItem::PARTIES as $party) {
            $first = $rows->where('party', $party)
                ->groupBy(fn ($r) => implode(':', [$r->itp_item_id, $r->work_package_id, $r->hull_unit_id, $r->weld_joint_id, $r->system_id]))
                ->map(fn ($g) => $g->first());
            $ok = $first->filter(fn ($r) => in_array($r->result, ['accepted', 'accepted_with_comments'], true))->count();
            $out[$party] = ['asked' => $first->count(), 'first_time' => $ok, 'pct' => $first->count() ? round(100 * $ok / $first->count(), 1) : null];
        }

        return $out;
    }

    public static function partyLabel(string $party): string
    {
        return ['yard_qc' => 'Yard QC', 'owner' => 'Owner', 'class' => 'Class'][$party] ?? $party;
    }

    private function released(InspectionRequest $request): bool
    {
        $holds = $request->parties()->where('involvement', 'H')->get();

        return $holds->isNotEmpty() && $holds->every(fn ($p) => in_array($p->result, InspectionRequest::RELEASING, true));
    }

    private function assertNotice(ItpItem $item, CarbonInterface $for): void
    {
        $earliest = $this->earliest($item);
        if ($for->lt($earliest->copy()->subMinute())) {
            throw ValidationException::withMessages(['requested_for' => __(':activity needs :hours h notice: the earliest is :date.', [
                'activity' => $item->activity, 'hours' => $item->notice_hours, 'date' => $earliest->format('Y-m-d H:i'),
            ])]);
        }
    }

    private function assertOpen(InspectionRequest $request): void
    {
        if (in_array($request->status, ['inspected', 'cancelled'], true)) {
            throw ValidationException::withMessages(['status' => __('Request :request is :status.', ['request' => $request->request_no, 'status' => mb_strtolower(__(ucfirst($request->status)))])]);
        }
    }

    private function nextNumber(Project $project): string
    {
        $n = InspectionRequest::withTrashed()->where('project_id', $project->id)->count() + 1;
        do {
            $no = sprintf('IR-%04d', $n++);
        } while (InspectionRequest::where('project_id', $project->id)->where('request_no', $no)->exists());

        return $no;
    }
}
