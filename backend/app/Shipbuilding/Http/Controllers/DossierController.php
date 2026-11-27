<?php

namespace App\Shipbuilding\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Shipbuilding\Models\Milestone;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Services\DeliveryDossierService;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** The delivery dossier: how complete each section is, what blocks delivery, and the ZIP. */
class DossierController extends Controller
{
    public function __construct(private DeliveryDossierService $dossier) {}

    public function index(Project $project): Response
    {
        $delivery = Milestone::where('project_id', $project->id)->where('type', 'delivery')->first();

        return Inertia::render('shipbuilding/projects/Dossier', [
            'project' => ProjectController::header($project),
            'sections' => collect($this->dossier->sections($project))->map(fn ($s) => collect($s)->only(['key', 'title', 'count', 'gaps']))->values(),
            'problems' => $this->dossier->deliveryProblems($project),
            'delivery' => $delivery ? [
                'id' => $delivery->id, 'planned_date' => $delivery->planned_date?->toDateString(), 'forecast_date' => $delivery->forecast_date?->toDateString(),
                'actual_date' => $delivery->actual_date?->toDateString(),
            ] : null,
        ]);
    }

    public function download(Project $project): BinaryFileResponse
    {
        $path = $this->dossier->build($project);
        $name = preg_replace('/[^A-Za-z0-9._-]/', '_', 'delivery-dossier-'.$project->code.'-'.now()->format('Ymd')).'.zip';

        return response()->download($path, $name, ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
    }
}
