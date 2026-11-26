<?php

namespace App\Shipbuilding\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\ServerTableRequest;
use App\Models\Attachment;
use App\Shipbuilding\Http\Requests\DrawingFileRequest;
use App\Shipbuilding\Http\Requests\DrawingRequest;
use App\Shipbuilding\Models\Drawing;
use App\Shipbuilding\Models\HullUnit;
use App\Shipbuilding\Models\Part;
use App\Shipbuilding\Models\Project;
use App\Shipbuilding\Services\DrawingChangeService;
use App\Support\ServerTable\ServerTableQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A project's drawing register: revisions, their release, and the parts a
 * release leaves on an older revision.
 */
class DrawingController extends Controller
{
    public function __construct(private DrawingChangeService $changes) {}

    public function index(Project $project): Response
    {
        return Inertia::render('shipbuilding/projects/Drawings', [
            'project' => ProjectController::header($project),
            'units' => HullUnit::where('project_id', $project->id)->orderBy('code')->get(['id', 'code', 'name']),
            'statuses' => Drawing::STATUSES,
            'flaggedParts' => Part::where('project_id', $project->id)->whereNotNull('revision_flag_at')->count(),
        ]);
    }

    public function rows(ServerTableRequest $request, Project $project): JsonResponse
    {
        $parts = Part::query()->whereColumn('sb_parts.drawing_no', 'sb_drawings.drawing_no')->whereColumn('sb_parts.project_id', 'sb_drawings.project_id');

        $query = Drawing::query()
            ->where('sb_drawings.project_id', $project->id)
            ->leftJoin('sb_hull_units', 'sb_hull_units.id', '=', 'sb_drawings.hull_unit_id')
            ->leftJoin('users', 'users.id', '=', 'sb_drawings.released_by_id')
            ->select(['sb_drawings.*', 'sb_hull_units.code as unit_code', 'users.name as released_by'])
            ->selectSub((clone $parts)->selectRaw('COUNT(*)'), 'part_count')
            ->selectSub((clone $parts)->whereNotNull('sb_parts.revision_flag_at')->whereColumn('sb_parts.revision_flag_rev', 'sb_drawings.revision')->selectRaw('COUNT(*)'), 'flagged_count');

        return ServerTableQuery::for($query)
            ->columns([
                'drawing_no' => ['column' => 'sb_drawings.drawing_no'],
                'revision' => ['column' => 'sb_drawings.revision'],
                'title' => ['column' => 'sb_drawings.title'],
                'unit_code' => ['column' => 'sb_hull_units.code'],
                'status' => ['type' => 'enum', 'column' => 'sb_drawings.status'],
                'released_at' => ['type' => 'date', 'column' => 'sb_drawings.released_at'],
            ])
            ->defaultSort('drawing_no')->defaultSort('revision', 'desc')
            ->respond($request, fn (Drawing $d) => [
                ...$d->only(['id', 'drawing_no', 'revision', 'title', 'hull_unit_id', 'status']),
                'unit_code' => $d->unit_code,
                'released_at' => $d->released_at?->toDateString(),
                'released_by' => $d->released_by,
                'has_file' => $d->attachment_id !== null,
                'part_count' => (int) $d->part_count,
                'flagged_count' => (int) $d->flagged_count,
            ]);
    }

    public function store(DrawingRequest $request, Project $project): RedirectResponse
    {
        $drawing = Drawing::create([...$request->validated(), 'project_id' => $project->id]);

        return back()->with('success', __('Drawing :drawing rev :rev added as a draft.', ['drawing' => $drawing->drawing_no, 'rev' => $drawing->revision]));
    }

    public function update(DrawingRequest $request, Drawing $drawing): RedirectResponse
    {
        if ($drawing->status !== 'draft') {
            return back()->with('error', __('A released revision cannot be changed. Add a new revision instead.'));
        }
        $drawing->update($request->validated());

        return back()->with('success', __('Drawing :drawing rev :rev updated.', ['drawing' => $drawing->drawing_no, 'rev' => $drawing->revision]));
    }

    public function destroy(Drawing $drawing): RedirectResponse
    {
        if ($drawing->status !== 'draft') {
            return back()->with('error', __('A released revision is part of the record and cannot be deleted.'));
        }
        $drawing->delete();

        return back()->with('success', __('Drawing :drawing rev :rev deleted.', ['drawing' => $drawing->drawing_no, 'rev' => $drawing->revision]));
    }

    public function release(Request $request, Drawing $drawing): RedirectResponse
    {
        $result = $this->changes->release($drawing, $request->user());

        return back()->with('success', __('Drawing :drawing rev :rev released. :flagged parts flagged, :issues blocking issues raised.', [
            'drawing' => $drawing->drawing_no, 'rev' => $drawing->revision, 'flagged' => $result['flagged'], 'issues' => $result['issues'],
        ]));
    }

    public function confirmPart(Part $part): RedirectResponse
    {
        $rev = $part->revision_flag_rev;
        $this->changes->confirmNoChange($part);

        return back()->with('success', __(':part confirmed unchanged by rev :rev.', ['part' => $part->part_no, 'rev' => $rev]));
    }

    /** Attach the drawing file, replacing an earlier one (a draft only). */
    public function uploadFile(DrawingFileRequest $request, Drawing $drawing): JsonResponse
    {
        abort_if($drawing->status !== 'draft', 422, __('A released revision cannot be changed. Add a new revision instead.'));

        $file = $request->file('file');
        $path = $file->store('attachments/shipbuilding/drawings');
        $previous = $drawing->file;

        DB::transaction(function () use ($drawing, $file, $path, $request) {
            $attachment = Attachment::create([
                'entity_type' => Drawing::ATTACHMENT_ENTITY,
                'entity_id' => $drawing->id,
                'original_name' => $file->getClientOriginalName(),
                'storage_path' => $path,
                'mime_type' => $file->getClientMimeType(),
                'file_size' => $file->getSize(),
                'uploaded_by_id' => $request->user()->id,
            ]);
            $drawing->forceFill(['attachment_id' => $attachment->id])->save();
        });
        $previous?->delete();

        return response()->json(['message' => __('Drawing file uploaded.')]);
    }

    public function downloadFile(Drawing $drawing): StreamedResponse
    {
        $attachment = $drawing->file;
        abort_if($attachment === null || ! Storage::exists($attachment->storage_path), 404);

        return Storage::download($attachment->storage_path, $attachment->original_name, ['Content-Type' => $attachment->mime_type ?? 'application/octet-stream']);
    }
}
