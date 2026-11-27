<?php

namespace App\Shipbuilding\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\ServerTableRequest;
use App\Models\Attachment;
use App\Models\Company;
use App\Models\Material;
use App\Shipbuilding\Http\Requests\CertificateUploadRequest;
use App\Shipbuilding\Http\Requests\EquipmentChecklistRequest;
use App\Shipbuilding\Http\Requests\EquipmentRequest;
use App\Shipbuilding\Http\Requests\PreservationRequest;
use App\Shipbuilding\Models\Equipment;
use App\Shipbuilding\Models\EquipmentPreservation;
use App\Shipbuilding\Models\HullUnit;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\ShipSystem;
use App\Shipbuilding\Models\Zone;
use App\Shipbuilding\Services\EquipmentInstallService;
use App\Support\ServerTable\ServerTableQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** A project's equipment list: tags, status, where they go, vendor documents and preservation. */
class EquipmentController extends Controller
{
    public function index(Project $project): Response
    {
        $open = Equipment::where('project_id', $project->id)->whereNotNull('preservation_interval_days')->whereNotIn('status', ['ordered', 'commissioned'])->get();

        return Inertia::render('shipbuilding/projects/Equipment', [
            'project' => ProjectController::header($project),
            'systems' => ShipSystem::where('project_id', $project->id)->orderBy('code')->get(['id', 'code', 'name']),
            'zones' => Zone::where('project_id', $project->id)->orderBy('code')->get(['id', 'code', 'name']),
            'units' => HullUnit::where('project_id', $project->id)->orderBy('code')->get(['id', 'code', 'name']),
            'suppliers' => Company::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'materials' => Material::where('is_active', true)->orderBy('code')->get(['id', 'code', 'name']),
            'statuses' => Equipment::STATUSES,
            'summary' => [
                'total' => Equipment::where('project_id', $project->id)->count(),
                'installed' => Equipment::where('project_id', $project->id)->whereIn('status', ['installed', 'aligned', 'connected', 'commissioned'])->count(),
                'preservation_overdue' => $open->filter(fn (Equipment $e) => $e->preservationOverdue())->count(),
            ],
        ]);
    }

    public function rows(ServerTableRequest $request, Project $project): JsonResponse
    {
        $query = Equipment::query()
            ->where('sb_equipment.project_id', $project->id)
            ->leftJoin('sb_systems', 'sb_systems.id', '=', 'sb_equipment.system_id')
            ->leftJoin('sb_zones', 'sb_zones.id', '=', 'sb_equipment.zone_id')
            ->leftJoin('sb_hull_units', 'sb_hull_units.id', '=', 'sb_equipment.hull_unit_id')
            ->leftJoin('companies', 'companies.id', '=', 'sb_equipment.supplier_company_id')
            ->select(['sb_equipment.*', 'sb_systems.code as system_code', 'sb_zones.code as zone_code', 'sb_hull_units.code as unit_code', 'companies.name as supplier_name'])
            ->selectSub(Attachment::query()->where('entity_type', Equipment::ATTACHMENT_ENTITY)->whereColumn('entity_id', 'sb_equipment.id')->selectRaw('COUNT(*)'), 'documents');

        return ServerTableQuery::for($query)
            ->columns([
                'tag_no' => ['column' => 'sb_equipment.tag_no'],
                'name' => ['column' => 'sb_equipment.name'],
                'system_code' => ['column' => 'sb_systems.code'],
                'zone_code' => ['column' => 'sb_zones.code'],
                'unit_code' => ['column' => 'sb_hull_units.code'],
                'supplier_name' => ['column' => 'companies.name'],
                'serial_no' => ['column' => 'sb_equipment.serial_no'],
                'status' => ['type' => 'enum', 'column' => 'sb_equipment.status'],
                'owner_supplied' => ['type' => 'bool', 'column' => 'sb_equipment.owner_supplied'],
                'last_preserved_at' => ['type' => 'date', 'column' => 'sb_equipment.last_preserved_at'],
                'system' => ['sort' => false, 'search' => false, 'apply' => function ($q, $value) use ($project) {
                    $system = ShipSystem::where('project_id', $project->id)->find((int) (is_array($value) ? ($value['eq'] ?? 0) : $value));
                    $system ? $q->whereIn('sb_equipment.system_id', $system->subtreeIds()) : $q->whereIn('sb_equipment.id', []);
                }],
            ])
            ->defaultSort('tag_no')
            ->respond($request, fn (Equipment $e) => [
                ...$e->only(['id', 'tag_no', 'name', 'system_id', 'zone_id', 'hull_unit_id', 'material_id', 'supplier_company_id', 'purchase_ref', 'serial_no',
                    'owner_supplied', 'weight_kg', 'status', 'preservation_interval_days', 'preservation_task']),
                'install_checklist' => (object) ($e->install_checklist ?? []),
                'system_code' => $e->system_code, 'zone_code' => $e->zone_code, 'unit_code' => $e->unit_code, 'supplier_name' => $e->supplier_name,
                'last_preserved_at' => $e->last_preserved_at?->toDateString(),
                'preservation_due_on' => $e->preservationDueOn()?->toDateString(),
                'preservation_overdue' => $e->preservationOverdue(),
                'installed_at' => $e->installed_at?->toDateString(),
                'documents' => (int) $e->documents,
            ]);
    }

    public function store(EquipmentRequest $request, Project $project): RedirectResponse
    {
        $equipment = Equipment::create([...$request->validated(), 'project_id' => $project->id]);

        return back()->with('success', __('Equipment :tag added.', ['tag' => $equipment->tag_no]));
    }

    public function update(EquipmentRequest $request, Equipment $equipment): RedirectResponse
    {
        $equipment->update($request->validated());

        return back()->with('success', __('Equipment :tag updated.', ['tag' => $equipment->tag_no]));
    }

    public function destroy(Equipment $equipment): RedirectResponse
    {
        $equipment->delete();

        return back()->with('success', __('Equipment :tag deleted.', ['tag' => $equipment->tag_no]));
    }

    /** One step along ordered → … → commissioned. */
    public function advance(Equipment $equipment): RedirectResponse
    {
        $i = array_search($equipment->status, Equipment::STATUSES, true);
        if ($i === false || $i >= count(Equipment::STATUSES) - 1) {
            return back()->with('error', __('Equipment :tag is already commissioned.', ['tag' => $equipment->tag_no]));
        }
        if ($problem = app(EquipmentInstallService::class)->problem($equipment, Equipment::STATUSES[$i + 1])) {
            return back()->with('error', $problem);
        }
        $equipment->update(['status' => Equipment::STATUSES[$i + 1]]);

        return back()->with('success', __('Equipment :tag is now :status.', ['tag' => $equipment->tag_no, 'status' => mb_strtolower(__(self::statusLabel($equipment->status)))]));
    }

    /** Tick (or clear) an item of the installation checklist. */
    public function checklist(EquipmentChecklistRequest $request, Equipment $equipment, EquipmentInstallService $install): RedirectResponse
    {
        $item = $request->validated('item');
        if ($request->boolean('clear')) {
            $install->clear($equipment, $item);

            return back()->with('success', __('Checklist item cleared.'));
        }
        $install->record($equipment, $item, $request->validated('value'), $request->user());

        return back()->with('success', __('Installation checklist of :tag updated.', ['tag' => $equipment->tag_no]));
    }

    public function preserve(PreservationRequest $request, Equipment $equipment): RedirectResponse
    {
        if (! $equipment->preservation_interval_days) {
            return back()->with('error', __('Equipment :tag has no preservation interval.', ['tag' => $equipment->tag_no]));
        }
        $on = $request->filled('preserved_on') ? Carbon::parse($request->validated('preserved_on')) : today();
        DB::transaction(function () use ($equipment, $on, $request) {
            EquipmentPreservation::create(['equipment_id' => $equipment->id, 'preserved_on' => $on->toDateString(), 'preserved_by_id' => $request->user()->id, 'note' => $request->validated('note')]);
            if (! $equipment->last_preserved_at || $on->gt($equipment->last_preserved_at)) {
                $equipment->forceFill(['last_preserved_at' => $on->toDateString()])->save();
            }
        });

        return back()->with('success', __('Preservation of :tag recorded; next due :date.', ['tag' => $equipment->tag_no, 'date' => $equipment->fresh()->preservationDueOn()?->toDateString()]));
    }

    /** Vendor documents and certificates, and the preservation log, for the equipment's panel. */
    public function details(Equipment $equipment): JsonResponse
    {
        return response()->json([
            'documents' => Attachment::where('entity_type', Equipment::ATTACHMENT_ENTITY)->where('entity_id', $equipment->id)->latest()->get(['id', 'original_name', 'created_at'])
                ->map(fn ($a) => ['id' => $a->id, 'name' => $a->original_name, 'uploaded_at' => $a->created_at?->toDateString()]),
            'preservations' => $equipment->preservations()->with('preservedBy:id,name')->limit(20)->get()
                ->map(fn ($p) => ['id' => $p->id, 'preserved_on' => $p->preserved_on?->toDateString(), 'by' => $p->preservedBy?->name, 'note' => $p->note]),
        ]);
    }

    public function uploadDocument(CertificateUploadRequest $request, Equipment $equipment): JsonResponse
    {
        $file = $request->file('file');
        Attachment::create([
            'entity_type' => Equipment::ATTACHMENT_ENTITY, 'entity_id' => $equipment->id, 'original_name' => $file->getClientOriginalName(),
            'storage_path' => $file->store('attachments/shipbuilding/equipment'), 'mime_type' => $file->getClientMimeType(), 'file_size' => $file->getSize(),
            'uploaded_by_id' => $request->user()->id,
        ]);

        return response()->json(['message' => __('Document uploaded.')]);
    }

    public function downloadDocument(Equipment $equipment, Attachment $attachment): StreamedResponse
    {
        abort_unless($attachment->entity_type === Equipment::ATTACHMENT_ENTITY && $attachment->entity_id === $equipment->id, 404);
        abort_unless(Storage::exists($attachment->storage_path), 404);

        return Storage::download($attachment->storage_path, $attachment->original_name, ['Content-Type' => $attachment->mime_type ?? 'application/octet-stream']);
    }

    public static function statusLabel(string $status): string
    {
        return [
            'ordered' => 'Ordered', 'received' => 'Received', 'in_store' => 'In store', 'issued' => 'Issued', 'installed' => 'Installed',
            'aligned' => 'Aligned', 'connected' => 'Connected', 'commissioned' => 'Commissioned',
        ][$status] ?? $status;
    }
}
