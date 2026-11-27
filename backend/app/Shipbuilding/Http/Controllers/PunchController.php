<?php

namespace App\Shipbuilding\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\ServerTableRequest;
use App\Models\Attachment;
use App\Models\Company;
use App\Shipbuilding\Http\Requests\CertificateUploadRequest;
use App\Shipbuilding\Http\Requests\PunchItemRequest;
use App\Shipbuilding\Http\Requests\PunchStepRequest;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Models\PunchItem;
use App\Shipbuilding\Models\ShipSystem;
use App\Shipbuilding\Models\SystemTest;
use App\Shipbuilding\Models\Trade;
use App\Shipbuilding\Models\Zone;
use App\Shipbuilding\Services\PunchService;
use App\Support\ServerTable\ServerTableQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The punch list of a project: walk-down capture with photos, and clear → verify → close. */
class PunchController extends Controller
{
    public function __construct(private PunchService $punch) {}

    public function index(Project $project): Response
    {
        $open = PunchItem::where('project_id', $project->id)->whereIn('status', PunchItem::OPEN)->get(['category', 'status', 'due_date']);

        return Inertia::render('shipbuilding/projects/Punch', [
            'project' => ProjectController::header($project),
            'systems' => ShipSystem::where('project_id', $project->id)->orderBy('code')->get(['id', 'code', 'name']),
            'zones' => Zone::where('project_id', $project->id)->orderBy('code')->get(['id', 'code', 'name']),
            'tests' => SystemTest::where('project_id', $project->id)->orderBy('test_no')->get(['id', 'test_no', 'title']),
            'trades' => Trade::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'contractors' => Company::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'categories' => PunchItem::CATEGORIES,
            'parties' => PunchItem::PARTIES,
            'statuses' => PunchItem::STATUSES,
            'summary' => [
                'open_a' => $open->where('category', 'A')->count(),
                'open_b' => $open->where('category', 'B')->count(),
                'open_c' => $open->where('category', 'C')->count(),
                'awaiting_verification' => $open->where('status', 'cleared')->count(),
                'overdue' => $open->filter(fn ($p) => $p->due_date && $p->due_date->lt(today()))->count(),
            ],
        ]);
    }

    public function rows(ServerTableRequest $request, Project $project): JsonResponse
    {
        $query = PunchItem::query()
            ->where('sb_punch_items.project_id', $project->id)
            ->leftJoin('sb_systems', 'sb_systems.id', '=', 'sb_punch_items.system_id')
            ->leftJoin('sb_zones', 'sb_zones.id', '=', 'sb_punch_items.zone_id')
            ->leftJoin('sb_tests', 'sb_tests.id', '=', 'sb_punch_items.test_id')
            ->leftJoin('sb_trades', 'sb_trades.id', '=', 'sb_punch_items.responsible_trade_id')
            ->select(['sb_punch_items.*', 'sb_systems.code as system_code', 'sb_zones.code as zone_code', 'sb_tests.test_no', 'sb_trades.name as trade_name'])
            ->selectSub(Attachment::query()->where('entity_type', PunchItem::ATTACHMENT_ENTITY)->whereColumn('entity_id', 'sb_punch_items.id')->selectRaw('COUNT(*)'), 'photos');

        return ServerTableQuery::for($query)
            ->columns([
                'punch_no' => ['column' => 'sb_punch_items.punch_no'],
                'category' => ['type' => 'enum', 'column' => 'sb_punch_items.category'],
                'description' => ['column' => 'sb_punch_items.description'],
                'system_code' => ['column' => 'sb_systems.code'],
                'zone_code' => ['column' => 'sb_zones.code'],
                'raised_by_party' => ['type' => 'enum', 'column' => 'sb_punch_items.raised_by_party'],
                'trade_name' => ['column' => 'sb_trades.name'],
                'due_date' => ['type' => 'date', 'column' => 'sb_punch_items.due_date'],
                'status' => ['type' => 'enum', 'column' => 'sb_punch_items.status'],
                'open' => ['sort' => false, 'search' => false, 'apply' => fn ($q, $value) => filter_var(is_array($value) ? ($value['eq'] ?? '') : $value, FILTER_VALIDATE_BOOLEAN)
                    ? $q->whereIn('sb_punch_items.status', PunchItem::OPEN) : $q],
                'system' => ['sort' => false, 'search' => false, 'apply' => function ($q, $value) use ($project) {
                    $system = ShipSystem::where('project_id', $project->id)->find((int) (is_array($value) ? ($value['eq'] ?? 0) : $value));
                    $system ? $q->whereIn('sb_punch_items.system_id', $system->subtreeIds()) : $q->whereIn('sb_punch_items.id', []);
                }],
            ])
            ->defaultSort('punch_no', 'desc')
            ->respond($request, fn (PunchItem $p) => [
                ...$p->only(['id', 'punch_no', 'system_id', 'zone_id', 'test_id', 'category', 'description', 'location', 'raised_by_party', 'responsible_trade_id', 'contractor_company_id', 'status', 'clearance_note']),
                'system_code' => $p->system_code, 'zone_code' => $p->zone_code, 'test_no' => $p->test_no, 'trade_name' => $p->trade_name,
                'due_date' => $p->due_date?->toDateString(), 'overdue' => $p->overdue(), 'photos' => (int) $p->photos,
                'owner_agreed_at' => $p->owner_agreed_at?->toDateString(),
            ]);
    }

    public function store(PunchItemRequest $request, Project $project): RedirectResponse
    {
        $item = $this->punch->raise($project, $request->validated(), $request->user());

        return back()->with('success', __('Punch item :punch raised.', ['punch' => $item->punch_no]));
    }

    public function update(PunchItemRequest $request, PunchItem $punchItem): RedirectResponse
    {
        $data = $request->validated();
        if (blank($data['punch_no'] ?? null)) {
            unset($data['punch_no']);
        }
        $punchItem->update($data);

        return back()->with('success', __('Punch item :punch updated.', ['punch' => $punchItem->punch_no]));
    }

    public function destroy(PunchItem $punchItem): RedirectResponse
    {
        $punchItem->delete();

        return back()->with('success', __('Punch item :punch deleted.', ['punch' => $punchItem->punch_no]));
    }

    public function step(PunchStepRequest $request, PunchItem $punchItem): RedirectResponse
    {
        $note = $request->validated('note');
        try {
            match ($request->validated('step')) {
                'clear' => $this->punch->clear($punchItem, $note, $request->user()),
                'verify' => $this->punch->verify($punchItem, $request->user()),
                'reject' => $this->punch->reject($punchItem, $note),
                'close' => $this->punch->close($punchItem, $request->user()),
                'agree' => $this->punch->ownerAgree($punchItem, $request->user()),
            };
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        if ($request->validated('step') === 'agree') {
            return back()->with('success', __('Owner agreement recorded: :punch may stay open at delivery.', ['punch' => $punchItem->punch_no]));
        }

        return back()->with('success', __('Punch item :punch is now :status.', ['punch' => $punchItem->punch_no, 'status' => mb_strtolower(__(self::statusLabel($punchItem->status)))]));
    }

    public function photos(PunchItem $punchItem): JsonResponse
    {
        return response()->json(['data' => Attachment::where('entity_type', PunchItem::ATTACHMENT_ENTITY)->where('entity_id', $punchItem->id)->latest()->get(['id', 'original_name', 'created_at'])
            ->map(fn ($a) => ['id' => $a->id, 'name' => $a->original_name, 'uploaded_at' => $a->created_at?->toDateString()])]);
    }

    public function uploadPhoto(CertificateUploadRequest $request, PunchItem $punchItem): JsonResponse
    {
        $file = $request->file('file');
        Attachment::create([
            'entity_type' => PunchItem::ATTACHMENT_ENTITY, 'entity_id' => $punchItem->id, 'original_name' => $file->getClientOriginalName(),
            'storage_path' => $file->store('attachments/shipbuilding/punch'), 'mime_type' => $file->getClientMimeType(), 'file_size' => $file->getSize(),
            'uploaded_by_id' => $request->user()->id,
        ]);

        return response()->json(['message' => __('Photo added.')]);
    }

    public function downloadPhoto(PunchItem $punchItem, Attachment $attachment): StreamedResponse
    {
        abort_unless($attachment->entity_type === PunchItem::ATTACHMENT_ENTITY && $attachment->entity_id === $punchItem->id, 404);
        abort_unless(Storage::exists($attachment->storage_path), 404);

        return Storage::response($attachment->storage_path, $attachment->original_name, ['Content-Type' => $attachment->mime_type ?? 'application/octet-stream']);
    }

    public static function statusLabel(string $status): string
    {
        return ['open' => 'Open', 'cleared' => 'Cleared', 'verified' => 'Verified', 'closed' => 'Closed'][$status] ?? $status;
    }
}
