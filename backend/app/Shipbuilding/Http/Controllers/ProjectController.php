<?php

namespace App\Shipbuilding\Http\Controllers;

use App\Http\Controllers\Concerns\StaysOnList;
use App\Http\Controllers\Controller;
use App\Http\Requests\ServerTableRequest;
use App\Models\Customer;
use App\Models\User;
use App\Shipbuilding\Http\Requests\ProjectRequest;
use App\Shipbuilding\Models\Milestone;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\Vessel;
use App\Shipbuilding\Services\ProgressService;
use App\Support\CurrencyRegistry;
use App\Support\ServerTable\ServerTableQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Newbuild, repair and conversion projects, and each project's page. */
class ProjectController extends Controller
{
    use StaysOnList;

    public function __construct(private ?ProgressService $progress = null)
    {
        $this->progress ??= app(ProgressService::class);
    }

    public function index(Request $request): Response
    {
        return Inertia::render('shipbuilding/projects/Index', [
            ...$this->formOptions(),
            // Deep link from the vessel register: open filtered to one vessel.
            'vesselFilter' => $request->integer('vessel') ?: null,
        ]);
    }

    public function rows(ServerTableRequest $request): JsonResponse
    {
        $query = Project::query()
            ->join('sb_vessels', 'sb_vessels.id', '=', 'sb_projects.vessel_id')
            ->leftJoin('customers', 'customers.id', '=', 'sb_projects.customer_id')
            ->select(['sb_projects.*', 'sb_vessels.hull_no as vessel_hull_no', 'sb_vessels.name as vessel_name', 'customers.name as customer_name']);

        return ServerTableQuery::for($query)
            ->columns([
                'code' => ['column' => 'sb_projects.code'],
                'name' => ['column' => 'sb_projects.name'],
                'type' => ['type' => 'enum', 'column' => 'sb_projects.type'],
                'status' => ['type' => 'enum', 'column' => 'sb_projects.status'],
                'vessel' => ['column' => 'sb_vessels.hull_no'],
                'vessel_name' => ['column' => 'sb_vessels.name'],
                'customer_name' => ['column' => 'customers.name'],
                'series_code' => ['column' => 'sb_projects.series_code'],
                'planned_start_date' => ['type' => 'date', 'column' => 'sb_projects.planned_start_date'],
                'planned_end_date' => ['type' => 'date', 'column' => 'sb_projects.planned_end_date'],
                'contract_value' => ['type' => 'number', 'column' => 'sb_projects.contract_value'],
                'vessel_id' => ['type' => 'enum', 'column' => 'sb_projects.vessel_id', 'sort' => false],
            ])
            ->defaultSort('planned_end_date')
            ->respond($request, fn (Project $p) => [
                ...$this->present($p),
                'vessel' => trim(($p->vessel_hull_no ?? '').' '.($p->vessel_name ?? '')),
                'customer_name' => $p->customer_name,
            ]);
    }

    public function show(Project $project): Response
    {
        $project->load([
            'vessel.type', 'customer', 'projectManager',
            'milestones' => fn ($q) => $q->orderBy('sort_order')->orderBy('planned_date'),
        ]);

        return Inertia::render('shipbuilding/projects/Show', [
            'project' => self::header($project),
            'milestones' => $project->milestones->map(fn (Milestone $m) => [
                ...$m->only(['id', 'type', 'name', 'is_contractual', 'payment_pct', 'sort_order']),
                'planned_date' => $m->planned_date?->toDateString(),
                'forecast_date' => $m->forecast_date?->toDateString(),
                'actual_date' => $m->actual_date?->toDateString(),
                'invoiced_at' => $m->invoiced_at?->toDateString(),
                'slip_days' => $m->slipDays(),
            ])->values(),
            'milestoneTypes' => Milestone::TYPES,
            // Earned value (docs/shipbuilding §3.3): KPIs, the S-curve and hours by stage.
            'progress' => $this->progress->figures($project),
            'curve' => $this->progress->curve($project),
            'stages' => $this->progress->byStage($project),
            'lastSnapshot' => $project->snapshots()->max('week_start'),
            ...$this->formOptions(),
        ]);
    }

    /** Record this week's progress now instead of waiting for Monday's run. */
    public function snapshot(Project $project): RedirectResponse
    {
        $this->progress->snapshot($project);

        return back()->with('success', __('This week\'s progress is recorded.'));
    }

    /**
     * What the project header shows on every project tab (overview, work
     * packages, Gantt), so the three pages agree.
     *
     * @return array<string, mixed>
     */
    public static function header(Project $project): array
    {
        $project->loadMissing(['vessel.type', 'customer', 'projectManager']);

        return [
            ...(new self)->present($project),
            'vessel' => $project->vessel?->displayName(),
            'vessel_type' => $project->vessel?->type?->name,
            'customer_name' => $project->customer?->name,
            'project_manager_name' => $project->projectManager?->name,
        ];
    }

    public function store(ProjectRequest $request): RedirectResponse
    {
        $project = Project::create($request->validated());

        return $this->saved($request, to_route('admin.shipbuilding.projects.show', $project), __('Project created.'));
    }

    public function update(ProjectRequest $request, Project $project): RedirectResponse
    {
        $project->update($request->validated());

        return $this->saved($request, to_route('admin.shipbuilding.projects.show', $project), __('Project updated.'));
    }

    /** Soft delete; its milestones follow it into the trash. */
    public function destroy(Project $project): RedirectResponse
    {
        $project->delete();

        return to_route('admin.shipbuilding.projects.index')->with('success', __('Project deleted.'));
    }

    /** @return array<string, mixed> */
    private function present(Project $p): array
    {
        return [
            ...$p->only([
                'id', 'code', 'name', 'type', 'status', 'vessel_id', 'customer_id', 'series_code',
                'budget_hours', 'contract_value', 'currency', 'project_manager_id', 'notes',
            ]),
            'contract_signed_at' => $p->contract_signed_at?->toDateString(),
            'planned_start_date' => $p->planned_start_date?->toDateString(),
            'planned_end_date' => $p->planned_end_date?->toDateString(),
        ];
    }

    /** Option lists for the project form. @return array<string, mixed> */
    private function formOptions(): array
    {
        return [
            'vessels' => Vessel::orderBy('hull_no')->orderBy('name')->get()
                ->map(fn (Vessel $v) => ['id' => $v->id, 'name' => $v->displayName()]),
            'customers' => Customer::orderBy('name')->get(['id', 'name']),
            'managers' => User::orderBy('name')->get(['id', 'name']),
            'currencies' => CurrencyRegistry::codes(),
            'defaultCurrency' => CurrencyRegistry::current(),
            'types' => Project::TYPES,
            'statuses' => Project::STATUSES,
        ];
    }
}
