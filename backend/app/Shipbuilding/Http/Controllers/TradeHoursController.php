<?php

namespace App\Shipbuilding\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Shipbuilding\Http\Requests\PlannerWindowRequest;
use App\Shipbuilding\Http\Requests\TradeHoursRequest;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\WorkPackage;
use App\Shipbuilding\Models\WorkPackageTradeHours;
use App\Shipbuilding\Services\TradeLoadingService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** A package's budget split by trade, and the yard-wide trade loading built from it. */
class TradeHoursController extends Controller
{
    public const DEFAULT_HOURS_PER_WORKER = 40;

    public function store(TradeHoursRequest $request, WorkPackage $workPackage): RedirectResponse
    {
        $workPackage->tradeHours()->create($request->validated());

        return back()->with('success', __('Trade hours added.'));
    }

    public function update(TradeHoursRequest $request, WorkPackage $workPackage, WorkPackageTradeHours $tradeHours): RedirectResponse
    {
        abort_unless($tradeHours->work_package_id === $workPackage->id, 404);
        $tradeHours->update($request->validated());

        return back()->with('success', __('Trade hours updated.'));
    }

    public function destroy(WorkPackage $workPackage, WorkPackageTradeHours $tradeHours): RedirectResponse
    {
        abort_unless($tradeHours->work_package_id === $workPackage->id, 404);
        $tradeHours->delete();

        return back()->with('success', __('Trade hours removed.'));
    }

    /** Weekly demand against capacity per trade, for one project or the whole yard. */
    public function loading(PlannerWindowRequest $request, TradeLoadingService $loading): Response
    {
        $weeks = (int) ($request->input('weeks') ?? 16);
        $from = $request->filled('from') ? CarbonImmutable::parse($request->input('from')) : CarbonImmutable::today();
        $hours = (float) ($request->input('hours_per_worker') ?? self::DEFAULT_HOURS_PER_WORKER);
        $projectId = $request->integer('project') ?: null;

        return Inertia::render('shipbuilding/resource-loading/Index', [
            ...$loading->weekly($from, $weeks, $hours, $projectId),
            'from' => $from->startOfWeek()->toDateString(),
            'weekCount' => $weeks,
            'hoursPerWorker' => $hours,
            'project' => $projectId,
            'projects' => Project::whereNotIn('status', ['completed', 'cancelled'])->orderBy('code')->get(['id', 'code', 'name']),
        ]);
    }
}
