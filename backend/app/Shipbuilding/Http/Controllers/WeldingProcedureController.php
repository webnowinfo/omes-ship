<?php

namespace App\Shipbuilding\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\Material;
use App\Shipbuilding\Http\Requests\CertificateUploadRequest;
use App\Shipbuilding\Http\Requests\PqrRequest;
use App\Shipbuilding\Http\Requests\WpsRequest;
use App\Shipbuilding\Http\Requests\WpsRevisionRequest;
use App\Shipbuilding\Models\Pqr;
use App\Shipbuilding\Models\QualificationType;
use App\Shipbuilding\Models\WelderScope;
use App\Shipbuilding\Models\Wps;
use App\Shipbuilding\Services\WeldingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The WPS and PQR registers. */
class WeldingProcedureController extends Controller
{
    public function __construct(private WeldingService $welding) {}

    public function wps(): Response
    {
        // Welders who can weld today, with their scopes, to count who each WPS can be given to.
        $scopes = WelderScope::with('qualification.type', 'qualification.welderScope')
            ->whereHas('qualification', fn ($q) => $q->whereHas('type', fn ($t) => $t->where('category', QualificationType::CATEGORY_WELDING)))
            ->get()
            ->filter(fn (WelderScope $s) => $s->qualification && $this->welding->welderProblems($s->qualification) === []);

        return Inertia::render('shipbuilding/welding/Wps', [
            'rows' => Wps::with(['pqr:id,code', 'consumable:id,code', 'approvedBy:id,name'])->orderBy('code')->orderByDesc('revision')->get()
                ->map(fn (Wps $w) => [
                    ...$w->only(['id', 'code', 'revision', 'pqr_id', 'standard', 'process', 'joint_type', 'material_group', 'thickness_min_mm', 'thickness_max_mm',
                        'positions', 'consumable_classification', 'consumable_material_id', 'preheat_min_c', 'interpass_max_c', 'heat_input_min', 'heat_input_max',
                        'shielding_gas', 'class_approval', 'status']),
                    'pqr_code' => $w->pqr?->code,
                    'consumable_code' => $w->consumable?->code,
                    'approved_at' => $w->approved_at?->toDateString(),
                    'approved_by' => $w->approvedBy?->name,
                    'qualified_welders' => $w->status === 'approved'
                        ? $scopes->filter(fn (WelderScope $s) => $this->welding->scopeVsWps($s, $w) === [])->map(fn ($s) => $s->qualification->worker_id)->unique()->count()
                        : null,
                ]),
            'pqrs' => Pqr::orderBy('code')->get(['id', 'code', 'standard']),
            'consumables' => Material::where('is_active', true)->orderBy('code')->get(['id', 'code', 'name']),
            'processes' => Wps::PROCESSES,
            'jointTypes' => Wps::JOINT_TYPES,
            'positions' => Wps::POSITIONS,
            'statuses' => Wps::STATUSES,
        ]);
    }

    public function storeWps(WpsRequest $request): RedirectResponse
    {
        $wps = Wps::create($request->validated());

        return back()->with('success', __(':wps added as a draft.', ['wps' => $wps->label()]));
    }

    public function updateWps(WpsRequest $request, Wps $wps): RedirectResponse
    {
        if ($wps->status !== 'draft') {
            return back()->with('error', __('An approved or withdrawn revision cannot be changed. Make a new revision instead.'));
        }
        $wps->update($request->validated());

        return back()->with('success', __(':wps updated.', ['wps' => $wps->label()]));
    }

    public function destroyWps(Wps $wps): RedirectResponse
    {
        if ($wps->status !== 'draft') {
            return back()->with('error', __('Only a draft revision can be deleted; withdraw an approved one.'));
        }
        $wps->delete();

        return back()->with('success', __(':wps deleted.', ['wps' => $wps->label()]));
    }

    public function approveWps(Request $request, Wps $wps): RedirectResponse
    {
        $this->welding->approve($wps, $request->user());

        return back()->with('success', __(':wps approved. Earlier revisions are withdrawn.', ['wps' => $wps->label()]));
    }

    public function withdrawWps(Wps $wps): RedirectResponse
    {
        $this->welding->withdraw($wps);

        return back()->with('success', __(':wps withdrawn.', ['wps' => $wps->label()]));
    }

    public function reviseWps(WpsRevisionRequest $request, Wps $wps): RedirectResponse
    {
        $copy = $this->welding->newRevision($wps, $request->validated('revision'));

        return back()->with('success', __(':wps added as a draft copy of rev :from.', ['wps' => $copy->label(), 'from' => $wps->revision]));
    }

    public function pqrs(): Response
    {
        return Inertia::render('shipbuilding/welding/Pqrs', [
            'rows' => Pqr::withCount('wps')->orderBy('code')->get()->map(fn (Pqr $p) => [
                ...$p->only(['id', 'code', 'standard', 'process', 'joint_type', 'material_group', 'thickness_mm', 'witnessed_by', 'notes']),
                'tested_at' => $p->tested_at?->toDateString(),
                'has_report' => $p->report_attachment_id !== null,
                'wps_count' => $p->wps_count,
            ]),
            'processes' => Wps::PROCESSES,
            'jointTypes' => Wps::JOINT_TYPES,
        ]);
    }

    public function storePqr(PqrRequest $request): RedirectResponse
    {
        $pqr = Pqr::create($request->validated());

        return back()->with('success', __('PQR :code saved.', ['code' => $pqr->code]));
    }

    public function updatePqr(PqrRequest $request, Pqr $pqr): RedirectResponse
    {
        $pqr->update($request->validated());

        return back()->with('success', __('PQR :code updated.', ['code' => $pqr->code]));
    }

    public function destroyPqr(Pqr $pqr): RedirectResponse
    {
        if (Wps::where('pqr_id', $pqr->id)->whereIn('status', ['draft', 'approved'])->exists()) {
            return back()->with('error', __('PQR :code still qualifies a WPS in use. Withdraw that WPS first.', ['code' => $pqr->code]));
        }
        $pqr->delete();

        return back()->with('success', __('PQR :code deleted.', ['code' => $pqr->code]));
    }

    public function uploadReport(CertificateUploadRequest $request, Pqr $pqr): JsonResponse
    {
        $file = $request->file('file');
        $path = $file->store('attachments/shipbuilding/pqr-reports');
        $previous = $pqr->report;

        DB::transaction(function () use ($pqr, $file, $path, $request) {
            $attachment = Attachment::create([
                'entity_type' => Pqr::ATTACHMENT_ENTITY, 'entity_id' => $pqr->id, 'original_name' => $file->getClientOriginalName(),
                'storage_path' => $path, 'mime_type' => $file->getClientMimeType(), 'file_size' => $file->getSize(), 'uploaded_by_id' => $request->user()->id,
            ]);
            $pqr->forceFill(['report_attachment_id' => $attachment->id])->save();
        });
        $previous?->delete();

        return response()->json(['message' => __('PQR report uploaded.')]);
    }

    public function downloadReport(Pqr $pqr): StreamedResponse
    {
        $attachment = $pqr->report;
        abort_if($attachment === null || ! Storage::exists($attachment->storage_path), 404);

        return Storage::download($attachment->storage_path, $attachment->original_name, ['Content-Type' => $attachment->mime_type ?? 'application/octet-stream']);
    }
}
