<?php

namespace App\Shipbuilding\Http\Controllers;

use App\Http\Controllers\Concerns\StaysOnList;
use App\Http\Controllers\Controller;
use App\Http\Requests\ServerTableRequest;
use App\Models\Company;
use App\Models\Worker;
use App\Shipbuilding\Http\Requests\WorkerProfileRequest;
use App\Shipbuilding\Models\Trade;
use App\Shipbuilding\Models\WorkerProfile;
use App\Shipbuilding\Models\WorkerQualification;
use App\Support\ServerTable\ServerTableQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The shipyard view of the workforce: every worker with their trade,
 * subcontractor, badge and a summary of their qualifications. A yard has
 * hundreds to thousands of people, so the list is served page by page.
 */
class WorkforceController extends Controller
{
    use StaysOnList;

    public function index(): Response
    {
        return Inertia::render('shipbuilding/workforce/Index', [
            'trades' => Trade::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'contractors' => Company::where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function rows(ServerTableRequest $request): JsonResponse
    {
        $query = Worker::query()
            ->leftJoin('sb_worker_profiles', 'sb_worker_profiles.worker_id', '=', 'workers.id')
            ->leftJoin('sb_trades', 'sb_trades.id', '=', 'sb_worker_profiles.trade_id')
            ->leftJoin('companies', 'companies.id', '=', 'sb_worker_profiles.contractor_company_id')
            ->select([
                'workers.id', 'workers.code', 'workers.name', 'workers.is_active',
                'sb_worker_profiles.trade_id', 'sb_trades.name as trade_name',
                'sb_worker_profiles.contractor_company_id', 'companies.name as contractor_name',
                'sb_worker_profiles.badge_no',
            ]);

        // Qualification counts per status, for this page's workers only —
        // derived with status(), so they always agree with the qualifications list.
        $counts = [];

        return ServerTableQuery::for($query)
            ->columns([
                'code' => ['column' => 'workers.code'],
                'name' => ['column' => 'workers.name'],
                'badge_no' => ['column' => 'sb_worker_profiles.badge_no'],
                'trade_name' => ['column' => 'sb_trades.name'],
                'contractor_name' => ['column' => 'companies.name'],
                'is_active' => ['type' => 'bool', 'column' => 'workers.is_active'],
                'trade_id' => ['type' => 'enum', 'column' => 'sb_worker_profiles.trade_id', 'sort' => false],
            ])
            ->defaultSort('name')
            ->beforeTransform(function (Collection $workers) use (&$counts) {
                $counts = WorkerQualification::with('type')
                    ->whereIn('worker_id', $workers->pluck('id'))
                    ->get()
                    ->groupBy('worker_id')
                    ->map(fn (Collection $qs) => array_merge(
                        array_fill_keys(WorkerQualification::STATUSES, 0),
                        $qs->countBy(fn (WorkerQualification $q) => $q->status())->all(),
                    ))
                    ->all();
            })
            // A closure, not an arrow fn: an arrow fn would copy $counts now,
            // before beforeTransform() has filled it.
            ->respond($request, function (Worker $worker) use (&$counts) {
                return [
                    'id' => $worker->id,
                    'code' => $worker->code,
                    'name' => $worker->name,
                    'is_active' => (bool) $worker->is_active,
                    'trade_id' => $worker->trade_id,
                    'trade_name' => $worker->trade_name,
                    'contractor_company_id' => $worker->contractor_company_id,
                    'contractor_name' => $worker->contractor_name,
                    'badge_no' => $worker->badge_no,
                    'qualifications' => $counts[$worker->id] ?? array_fill_keys(WorkerQualification::STATUSES, 0),
                ];
            });
    }

    /** Create or update the worker's shipyard profile. */
    public function update(WorkerProfileRequest $request, Worker $worker): RedirectResponse
    {
        WorkerProfile::updateOrCreate(['worker_id' => $worker->id], $request->validated());

        return $this->saved($request, to_route('admin.shipbuilding.workforce.index'), __('Worker profile saved.'));
    }
}
