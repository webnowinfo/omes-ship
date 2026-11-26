<?php

namespace App\Shipbuilding\Http\Controllers;

use App\Http\Controllers\Concerns\StaysOnList;
use App\Http\Controllers\Controller;
use App\Http\Requests\ServerTableRequest;
use App\Models\Attachment;
use App\Models\Material;
use App\Models\MaterialLot;
use App\Shipbuilding\Http\Requests\CertificateUploadRequest;
use App\Shipbuilding\Http\Requests\SteelLotDetailRequest;
use App\Shipbuilding\Http\Requests\SteelSpecRequest;
use App\Shipbuilding\Models\SteelLotDetail;
use App\Shipbuilding\Models\SteelSpec;
use App\Support\ServerTable\ServerTableQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Steel grades (specs on stock materials) and steel lots (heat number and
 * mill certificate on each received plate or bundle).
 */
class SteelController extends Controller
{
    use StaysOnList;

    public function grades(): Response
    {
        return Inertia::render('shipbuilding/steel/Grades', [
            'specs' => SteelSpec::with('material:id,code,name')->orderBy('grade')->get()->map(fn (SteelSpec $s) => [
                ...$s->only(['id', 'material_id', 'form', 'grade', 'thickness_mm', 'std_width_mm', 'std_length_mm', 'profile_designation', 'required_certificate']),
                'material_code' => $s->material?->code,
                'material_name' => $s->material?->name,
                'lot_count' => MaterialLot::where('material_id', $s->material_id)->count(),
            ]),
            'materials' => Material::where('is_active', true)->orderBy('code')->get(['id', 'code', 'name']),
            'forms' => SteelSpec::FORMS,
            'certificates' => SteelSpec::CERTIFICATES,
        ]);
    }

    public function storeSpec(SteelSpecRequest $request): RedirectResponse
    {
        SteelSpec::create($request->validated());

        return $this->saved($request, to_route('admin.shipbuilding.steel-grades.index'), __('Steel specification saved.'));
    }

    public function updateSpec(SteelSpecRequest $request, SteelSpec $steelSpec): RedirectResponse
    {
        $steelSpec->update($request->validated());

        return $this->saved($request, to_route('admin.shipbuilding.steel-grades.index'), __('Steel specification updated.'));
    }

    public function destroySpec(SteelSpec $steelSpec): RedirectResponse
    {
        $steelSpec->delete();

        return back()->with('success', __('Steel specification removed. The material and its lots stay.'));
    }

    public function lots(): Response
    {
        return Inertia::render('shipbuilding/steel/Lots', [
            'certificates' => SteelSpec::CERTIFICATES,
            'statuses' => [MaterialLot::STATUS_RECEIVED, MaterialLot::STATUS_QUARANTINE, MaterialLot::STATUS_RELEASED, MaterialLot::STATUS_CONSUMED, MaterialLot::STATUS_REJECTED],
        ]);
    }

    /** Lots of every material with a steel spec, page by page; search finds a heat number. */
    public function lotRows(ServerTableRequest $request): JsonResponse
    {
        $query = MaterialLot::query()
            ->join('materials', 'materials.id', '=', 'material_lots.material_id')
            ->join('sb_steel_specs', function ($join) {
                $join->on('sb_steel_specs.material_id', '=', 'material_lots.material_id')->whereNull('sb_steel_specs.deleted_at');
            })
            ->leftJoin('sb_steel_lot_details', 'sb_steel_lot_details.material_lot_id', '=', 'material_lots.id')
            ->select([
                'material_lots.*', 'materials.code as material_code', 'sb_steel_specs.grade', 'sb_steel_specs.form',
                'sb_steel_specs.thickness_mm', 'sb_steel_specs.required_certificate',
                'sb_steel_lot_details.heat_no', 'sb_steel_lot_details.certificate_type', 'sb_steel_lot_details.certificate_no',
                'sb_steel_lot_details.class_stamp', 'sb_steel_lot_details.plate_no', 'sb_steel_lot_details.certificate_attachment_id',
                'sb_steel_lot_details.actual_thickness_mm', 'sb_steel_lot_details.actual_width_mm', 'sb_steel_lot_details.actual_length_mm',
            ]);

        return ServerTableQuery::for($query)
            ->columns([
                'lot_number' => ['column' => 'material_lots.lot_number'],
                'material_code' => ['column' => 'materials.code'],
                'grade' => ['column' => 'sb_steel_specs.grade'],
                'thickness_mm' => ['type' => 'number', 'column' => 'sb_steel_specs.thickness_mm'],
                'heat_no' => ['column' => 'sb_steel_lot_details.heat_no'],
                'certificate_type' => ['type' => 'enum', 'column' => 'sb_steel_lot_details.certificate_type'],
                'certificate_no' => ['column' => 'sb_steel_lot_details.certificate_no'],
                'class_stamp' => ['column' => 'sb_steel_lot_details.class_stamp'],
                'plate_no' => ['column' => 'sb_steel_lot_details.plate_no'],
                'status' => ['type' => 'enum', 'column' => 'material_lots.status'],
                'received_at' => ['type' => 'date', 'column' => 'material_lots.received_at'],
            ])
            ->defaultSort('lot_number')
            ->respond($request, fn (MaterialLot $lot) => [
                'id' => $lot->id,
                'lot_number' => $lot->lot_number,
                'material_code' => $lot->material_code,
                'grade' => $lot->grade,
                'form' => $lot->form,
                'thickness_mm' => $lot->thickness_mm,
                'status' => $lot->status,
                'hold_reason' => $lot->hold_reason,
                'received_at' => $lot->received_at ? \Illuminate\Support\Carbon::parse($lot->received_at)->toDateString() : null,
                'required_certificate' => $lot->required_certificate,
                'heat_no' => $lot->heat_no,
                'certificate_type' => $lot->certificate_type,
                'certificate_no' => $lot->certificate_no,
                'class_stamp' => $lot->class_stamp,
                'plate_no' => $lot->plate_no,
                'actual_thickness_mm' => $lot->actual_thickness_mm,
                'actual_width_mm' => $lot->actual_width_mm,
                'actual_length_mm' => $lot->actual_length_mm,
                'has_certificate' => $lot->certificate_attachment_id !== null,
                // What release would need, so the list shows it before anyone tries.
                'release_ready' => $lot->required_certificate === null
                    || (filled($lot->heat_no) && SteelSpec::certificateMeets($lot->certificate_type, $lot->required_certificate)),
            ]);
    }

    public function updateLot(SteelLotDetailRequest $request, MaterialLot $materialLot): RedirectResponse
    {
        abort_unless(SteelSpec::where('material_id', $materialLot->material_id)->exists(), 404);

        SteelLotDetail::updateOrCreate(['material_lot_id' => $materialLot->id], $request->validated());

        return back()->with('success', __('Steel details of :lot saved.', ['lot' => $materialLot->lot_number]));
    }

    /** Attach the mill certificate scan, replacing an earlier one. */
    public function uploadCertificate(CertificateUploadRequest $request, MaterialLot $materialLot): JsonResponse
    {
        abort_unless(SteelSpec::where('material_id', $materialLot->material_id)->exists(), 404);

        $file = $request->file('file');
        $path = $file->store('attachments/shipbuilding/mill-certificates');
        $detail = SteelLotDetail::firstOrCreate(['material_lot_id' => $materialLot->id]);
        $previous = $detail->certificate;

        DB::transaction(function () use ($detail, $file, $path, $request, $materialLot) {
            $attachment = Attachment::create([
                'entity_type' => SteelLotDetail::ATTACHMENT_ENTITY,
                'entity_id' => $materialLot->id,
                'original_name' => $file->getClientOriginalName(),
                'storage_path' => $path,
                'mime_type' => $file->getClientMimeType(),
                'file_size' => $file->getSize(),
                'uploaded_by_id' => $request->user()->id,
            ]);
            $detail->forceFill(['certificate_attachment_id' => $attachment->id])->save();
        });
        $previous?->delete();

        return response()->json(['message' => __('Certificate uploaded.')]);
    }

    public function downloadCertificate(MaterialLot $materialLot): StreamedResponse
    {
        $attachment = SteelLotDetail::where('material_lot_id', $materialLot->id)->first()?->certificate;
        abort_if($attachment === null || ! Storage::exists($attachment->storage_path), 404);

        return Storage::download($attachment->storage_path, $attachment->original_name, ['Content-Type' => $attachment->mime_type ?? 'application/octet-stream']);
    }
}
