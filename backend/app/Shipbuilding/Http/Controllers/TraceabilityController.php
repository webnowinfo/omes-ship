<?php

namespace App\Shipbuilding\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\MaterialLot;
use App\Shipbuilding\Http\Requests\TraceabilityRequest;
use App\Shipbuilding\Models\HullUnit;
use App\Shipbuilding\Models\Part;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\SteelLotDetail;
use App\Shipbuilding\Services\SteelTraceabilityService;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Steel traceability: forward from a heat or a plate to the blocks it went
 * into, backward from a unit or a part to every heat and certificate in it,
 * and the certificate package of a unit for the class surveyor.
 */
class TraceabilityController extends Controller
{
    public function __construct(private SteelTraceabilityService $trace) {}

    public function index(TraceabilityRequest $request): Response
    {
        $type = $request->validated('type') ?? 'heat';
        $q = trim((string) $request->validated('q'));
        $projectId = $request->validated('project');
        $result = null;
        $notFound = false;

        if ($q !== '') {
            $result = match ($type) {
                'heat' => SteelLotDetail::where('heat_no', $q)->exists() ? $this->trace->forHeat($q) : null,
                'lot' => ($lot = MaterialLot::where('lot_number', $q)->first()) ? $this->trace->forLot($lot) : null,
                'part' => ($part = Part::where('project_id', $projectId)->where('part_no', $q)->first()) ? $this->trace->forPart($part) : null,
                'unit' => ($unit = HullUnit::where('project_id', $projectId)->where('code', $q)->first()) ? $this->trace->forUnit($unit) : null,
            };
            $notFound = $result === null;
        }

        return Inertia::render('shipbuilding/traceability/Index', [
            'search' => ['type' => $type, 'q' => $q, 'project' => $projectId],
            'direction' => in_array($type, ['heat', 'lot'], true) ? 'forward' : 'backward',
            'result' => $result,
            'notFound' => $notFound,
            'projects' => Project::orderBy('code')->get(['id', 'code', 'name']),
        ]);
    }

    /**
     * The certificate package of a unit: one ZIP with an index of every heat
     * in it (CSV) and the mill certificate scans that are on file.
     */
    public function certificates(HullUnit $hullUnit): BinaryFileResponse
    {
        $lots = $this->trace->lotsInUnit($hullUnit);
        abort_if($lots->isEmpty(), 404, __('No traced steel in :unit yet.', ['unit' => $hullUnit->code]));
        $details = SteelLotDetail::with('certificate')->whereIn('material_lot_id', $lots->pluck('id'))->get()->keyBy('material_lot_id');
        $project = Project::find($hullUnit->project_id);

        $zipPath = tempnam(sys_get_temp_dir(), 'sbcert');
        $zip = new \ZipArchive;
        $zip->open($zipPath, \ZipArchive::OVERWRITE);

        $csv = fopen('php://temp', 'r+');
        fputcsv($csv, ['heat_no', 'lot_number', 'material', 'certificate_type', 'certificate_no', 'class_stamp', 'plate_no', 'file']);
        foreach ($lots as $lot) {
            $detail = $details[$lot->id] ?? null;
            $file = null;
            if ($detail?->certificate && Storage::exists($detail->certificate->storage_path)) {
                $file = 'certificates/'.preg_replace('/[^A-Za-z0-9._-]/', '_', $lot->lot_number.'_'.$detail->certificate->original_name);
                $zip->addFromString($file, Storage::get($detail->certificate->storage_path));
            }
            fputcsv($csv, [$detail?->heat_no, $lot->lot_number, $lot->material?->code, $detail?->certificate_type, $detail?->certificate_no, $detail?->class_stamp, $detail?->plate_no, $file]);
        }
        rewind($csv);
        $zip->addFromString('index.csv', stream_get_contents($csv));
        fclose($csv);
        $zip->close();

        $name = preg_replace('/[^A-Za-z0-9._-]/', '_', 'certificates-'.($project?->code ?? 'project').'-'.$hullUnit->code).'.zip';

        return response()->download($zipPath, $name, ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
    }
}
