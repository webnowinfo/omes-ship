<?php

namespace App\Shipbuilding\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Services\ProductionKpiService;
use Inertia\Inertia;
use Inertia\Response;

/** A project's hull-production figures: tonnes per week, man-hours per tonne, nesting, units behind plan. */
class ProductionController extends Controller
{
    public function index(Project $project, ProductionKpiService $kpis): Response
    {
        return Inertia::render('shipbuilding/projects/Production', [
            'project' => ProjectController::header($project),
            'kpis' => $kpis->forProject($project),
        ]);
    }
}
