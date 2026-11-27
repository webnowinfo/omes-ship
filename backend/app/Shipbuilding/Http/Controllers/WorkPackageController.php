<?php

namespace App\Shipbuilding\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\ServerTableRequest;
use App\Models\Company;
use App\Models\EmployeeActivity;
use App\Models\Line;
use App\Models\ProductType;
use App\Shipbuilding\Http\Requests\WorkPackageRequest;
use App\Shipbuilding\Http\Requests\WpDependencyRequest;
use App\Shipbuilding\Models\HullUnit;
use App\Shipbuilding\Models\Milestone;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\ShipSystem;
use App\Shipbuilding\Models\Trade;
use App\Shipbuilding\Models\WorkPackage;
use App\Shipbuilding\Models\WpDependency;
use App\Shipbuilding\Models\Zone;
use App\Shipbuilding\Services\CriticalPathService;
use App\Shipbuilding\Services\ProgressService;
use App\Shipbuilding\Services\QuantityFeedService;
use App\Shipbuilding\Services\WorkPackageService;
use App\Support\ServerTable\ServerTableQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/** A project's work packages, their dependencies and the Gantt chart. */
class WorkPackageController extends Controller
{
    public function __construct(
        private WorkPackageService $packages,
        private CriticalPathService $criticalPath,
    ) {}

    public function index(Project $project): Response
    {
        $analysis = $this->criticalPath->analyse($project);

        return Inertia::render('shipbuilding/projects/WorkPackages', [
            'project' => ProjectController::header($project),
            'hullUnits' => HullUnit::where('project_id', $project->id)->orderBy('code')->get(['id', 'code', 'name']),
            'zones' => Zone::where('project_id', $project->id)->orderBy('code')->get(['id', 'code', 'name']),
            'systems' => ShipSystem::where('project_id', $project->id)->orderBy('code')->get(['id', 'code', 'name']),
            'summary' => [
                'count' => $project->workPackages()->count(),
                'critical' => collect($analysis['packages'])->where('critical', true)->count(),
                'conflicts' => collect($analysis['packages'])->where('conflict_days', '>', 0)->count(),
                'finish' => $analysis['finish'],
                'cyclic' => $analysis['cyclic'],
            ],
            ...$this->formOptions(),
        ]);
    }

    public function rows(ServerTableRequest $request, Project $project): JsonResponse
    {
        $analysis = $this->criticalPath->analyse($project)['packages'];
        $hours = [];

        $query = WorkPackage::query()
            ->where('sb_work_packages.project_id', $project->id)
            ->join('work_orders', 'work_orders.id', '=', 'sb_work_packages.work_order_id')
            ->join('lines', 'lines.id', '=', 'work_orders.line_id')
            ->select([
                'sb_work_packages.*', 'work_orders.order_no', 'work_orders.description', 'work_orders.status as order_status', 'work_orders.line_id',
                'work_orders.planned_start_at', 'work_orders.planned_end_at', 'lines.name as line_name',
            ]);

        return ServerTableQuery::for($query)
            ->columns([
                'order_no' => ['column' => 'work_orders.order_no'],
                'description' => ['column' => 'work_orders.description'],
                'stage' => ['type' => 'enum', 'column' => 'sb_work_packages.stage'],
                'discipline' => ['type' => 'enum', 'column' => 'sb_work_packages.discipline'],
                'line_name' => ['column' => 'lines.name'],
                'order_status' => ['type' => 'enum', 'column' => 'work_orders.status'],
                'planned_start_at' => ['type' => 'date', 'column' => 'work_orders.planned_start_at'],
                'planned_end_at' => ['type' => 'date', 'column' => 'work_orders.planned_end_at'],
                'budget_hours' => ['type' => 'number', 'column' => 'sb_work_packages.budget_hours'],
                'progress_pct' => ['type' => 'number', 'column' => 'sb_work_packages.progress_pct'],
                'critical' => ['sort' => false, 'search' => false, 'apply' => function ($q, $value) use ($analysis) {
                    $flag = filter_var(is_array($value) ? ($value['eq'] ?? null) : $value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                    if ($flag !== null) {
                        $ids = collect($analysis)->filter(fn ($a) => $a['critical'] === $flag)->keys()->all();
                        $q->whereIn('sb_work_packages.id', $ids);
                    }
                }],
            ])
            ->defaultSort('planned_start_at')
            ->beforeTransform(function (Collection $rows) use (&$hours) {
                $hours = self::bookedHours($rows->pluck('work_order_id')->all());
            })
            ->respond($request, function (WorkPackage $p) use ($analysis, &$hours) {
                return [
                    ...$this->present($p),
                    'booked_hours' => round($hours[$p->work_order_id] ?? 0, 1),
                    'cpm' => $analysis[$p->id] ?? null,
                ];
            });
    }

    public function store(WorkPackageRequest $request, Project $project): RedirectResponse
    {
        $this->packages->create($project, $request->validated());

        return back()->with('success', __('Work package created.'));
    }

    public function show(WorkPackage $workPackage): Response
    {
        $workPackage->load(['project', 'workOrder.line', 'workOrder.productType', 'contractor',
            'predecessorLinks.predecessor.workOrder', 'successorLinks.successor.workOrder']);
        $project = $workPackage->project;
        $analysis = $this->criticalPath->analyse($project)['packages'];

        $link = fn (WpDependency $l, WorkPackage $other) => [
            'id' => $l->id,
            'type' => $l->type,
            'lag_days' => (float) $l->lag_days,
            'package_id' => $other->id,
            'order_no' => $other->workOrder?->order_no,
            'description' => $other->workOrder?->description,
        ];

        return Inertia::render('shipbuilding/work-packages/Show', [
            'project' => ProjectController::header($project),
            'hullUnits' => HullUnit::where('project_id', $project->id)->orderBy('code')->get(['id', 'code', 'name']),
            'zones' => Zone::where('project_id', $project->id)->orderBy('code')->get(['id', 'code', 'name']),
            'systems' => ShipSystem::where('project_id', $project->id)->orderBy('code')->get(['id', 'code', 'name']),
            'workPackage' => [
                ...$this->present($workPackage, $workPackage->workOrder),
                'line_name' => $workPackage->workOrder?->line?->name,
                'product_type_name' => $workPackage->workOrder?->productType?->name,
                'contractor_name' => $workPackage->contractor?->name,
                'booked_hours' => round(self::bookedHours([$workPackage->work_order_id])[$workPackage->work_order_id] ?? 0, 1),
                'cpm' => $analysis[$workPackage->id] ?? null,
            ],
            'predecessors' => $workPackage->predecessorLinks->map(fn ($l) => $link($l, $l->predecessor))->values(),
            'successors' => $workPackage->successorLinks->map(fn ($l) => $link($l, $l->successor))->values(),
            'candidates' => WorkPackage::with('workOrder:id,order_no,description')
                ->where('project_id', $project->id)->whereKeyNot($workPackage->id)->get()
                ->map(fn (WorkPackage $p) => ['id' => $p->id, 'name' => trim($p->workOrder?->order_no.' — '.$p->workOrder?->description, ' —')])
                ->sortBy('name')->values(),
            'dependencyTypes' => WpDependency::TYPES,
            'tradeHours' => $workPackage->tradeHours()->with('trade:id,name')->get()
                ->map(fn ($t) => ['id' => $t->id, 'trade_id' => $t->trade_id, 'trade_name' => $t->trade?->name, 'budget_hours' => (float) $t->budget_hours])
                ->sortBy('trade_name')->values(),
            'trades' => Trade::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'liveProgress' => app(ProgressService::class)->progressOf($workPackage),
            ...$this->formOptions(),
        ]);
    }

    public function update(WorkPackageRequest $request, WorkPackage $workPackage): RedirectResponse
    {
        $this->packages->update($workPackage, $request->validated());

        return back()->with('success', __('Work package updated.'));
    }

    public function destroy(WorkPackage $workPackage): RedirectResponse
    {
        $project = $workPackage->project_id;
        $this->packages->delete($workPackage);

        return to_route('admin.shipbuilding.projects.work-packages.index', $project)->with('success', __('Work package deleted.'));
    }

    public function link(WpDependencyRequest $request, WorkPackage $workPackage): RedirectResponse
    {
        $data = $request->validated();
        $this->packages->link(
            $workPackage,
            WorkPackage::findOrFail($data['predecessor_id']),
            $data['type'],
            (float) ($data['lag_days'] ?? 0),
        );

        return back()->with('success', __('Dependency added.'));
    }

    public function unlink(WorkPackage $workPackage, WpDependency $dependency): RedirectResponse
    {
        abort_unless(in_array($workPackage->id, [$dependency->predecessor_id, $dependency->successor_id], true), 404);

        $dependency->delete();

        return back()->with('success', __('Dependency removed.'));
    }

    /** Everything the Gantt chart draws: packages, links, milestones and the critical path. */
    public function gantt(Project $project): Response
    {
        $analysis = $this->criticalPath->analyse($project);
        $packages = WorkPackage::with('workOrder:id,order_no,description,status,planned_start_at,planned_end_at')
            ->where('project_id', $project->id)->get();

        return Inertia::render('shipbuilding/projects/Gantt', [
            'project' => ProjectController::header($project),
            'packages' => $packages->map(fn (WorkPackage $p) => [
                ...$this->present($p, $p->workOrder),
                'cpm' => $analysis['packages'][$p->id] ?? null,
            ])->sortBy('planned_start_at')->values(),
            'links' => WpDependency::whereIn('successor_id', $packages->pluck('id'))
                ->get(['id', 'predecessor_id', 'successor_id', 'type', 'lag_days']),
            'milestones' => Milestone::where('project_id', $project->id)->orderBy('sort_order')->get()
                ->map(fn (Milestone $m) => [
                    'id' => $m->id, 'name' => $m->name, 'is_contractual' => $m->is_contractual,
                    'date' => ($m->actual_date ?? $m->forecast_date ?? $m->planned_date)?->toDateString(),
                    'reached' => $m->actual_date !== null,
                ])->filter(fn ($m) => $m['date'] !== null)->values(),
            'finish' => $analysis['finish'],
            'cyclic' => $analysis['cyclic'],
        ]);
    }

    /**
     * Hours booked on each work order, from the activity log (`employee_activities`).
     *
     * @param  list<int>  $workOrderIds
     * @return array<int, float>
     */
    public static function bookedHours(array $workOrderIds): array
    {
        return EmployeeActivity::whereIn('work_order_id', $workOrderIds)
            ->whereNotNull('ends_at')
            ->get(['work_order_id', 'starts_at', 'ends_at'])
            ->groupBy('work_order_id')
            ->map(fn ($acts) => $acts->sum(fn ($a) => max(0, $a->starts_at->diffInMinutes($a->ends_at)) / 60))
            ->all();
    }

    /** @return array<string, mixed> */
    private function present(WorkPackage $p, $order = null): array
    {
        $order ??= $p; // rows() joins the order's columns onto the package
        $date = fn ($value) => $value ? \Illuminate\Support\Carbon::parse($value)->toDateString() : null;

        return [
            ...$p->only([
                'id', 'project_id', 'hull_unit_id', 'work_order_id', 'stage', 'discipline', 'contractor_company_id', 'budget_hours',
                'steel_weight_t', 'progress_method', 'progress_pct', 'quantity_unit', 'planned_quantity', 'done_quantity',
                'quantity_source', 'zone_id', 'system_id',
            ]),
            'order_no' => $order->order_no,
            'description' => $order->description,
            'order_status' => $order->order_status ?? $order->status ?? null,
            'line_id' => $order->line_id ?? null,
            'line_name' => $p->line_name ?? null,
            'planned_start_at' => $date($order->planned_start_at),
            'planned_end_at' => $date($order->planned_end_at),
        ];
    }

    /** @return array<string, mixed> */
    private function formOptions(): array
    {
        return [
            'lines' => Line::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'productTypes' => ProductType::where('is_active', true)->orderBy('name')->get(['id', 'name', 'code']),
            'contractors' => Company::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'stages' => WorkPackage::STAGES,
            'disciplines' => WorkPackage::DISCIPLINES,
            'progressMethods' => WorkPackage::PROGRESS_METHODS,
            'quantityUnits' => WorkPackage::QUANTITY_UNITS,
            'quantitySources' => array_keys(QuantityFeedService::SOURCES),
        ];
    }
}
