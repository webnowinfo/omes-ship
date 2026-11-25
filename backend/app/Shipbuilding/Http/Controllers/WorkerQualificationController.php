<?php

namespace App\Shipbuilding\Http\Controllers;

use App\Http\Controllers\Concerns\StaysOnList;
use App\Http\Controllers\Controller;
use App\Http\Requests\ServerTableRequest;
use App\Models\Attachment;
use App\Models\Worker;
use App\Shipbuilding\Http\Requests\CertificateUploadRequest;
use App\Shipbuilding\Http\Requests\WorkerQualificationRequest;
use App\Shipbuilding\Models\QualificationType;
use App\Shipbuilding\Models\Trade;
use App\Shipbuilding\Models\WorkerQualification;
use App\Support\ServerTable\ServerTableQuery;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Worker qualifications: who holds which certificate, until when, and whether
 * the scan is on file. Served page by page, filterable by derived status.
 */
class WorkerQualificationController extends Controller
{
    use StaysOnList;

    public function index(Request $request): Response
    {
        return Inertia::render('shipbuilding/qualifications/Index', [
            'workers' => Worker::where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']),
            'types' => QualificationType::where('is_active', true)->orderBy('name')
                ->get(['id', 'code', 'name', 'default_validity_months']),
            'trades' => Trade::orderBy('name')->get(['id', 'name']),
            'statuses' => WorkerQualification::STATUSES,
            // Deep link from the workforce list: open filtered to one worker.
            'workerFilter' => $request->integer('worker') ?: null,
        ]);
    }

    public function rows(ServerTableRequest $request): JsonResponse
    {
        $query = WorkerQualification::query()
            ->with(['type', 'certificate'])
            ->join('workers', 'workers.id', '=', 'sb_worker_qualifications.worker_id')
            ->join('sb_qualification_types', 'sb_qualification_types.id', '=', 'sb_worker_qualifications.qualification_type_id')
            ->leftJoin('sb_worker_profiles', 'sb_worker_profiles.worker_id', '=', 'workers.id')
            ->leftJoin('sb_trades', 'sb_trades.id', '=', 'sb_worker_profiles.trade_id')
            ->select([
                'sb_worker_qualifications.*',
                'workers.code as worker_code', 'workers.name as worker_name',
                'sb_qualification_types.name as type_name',
                'sb_trades.name as trade_name',
            ]);

        return ServerTableQuery::for($query)
            ->columns([
                'worker_name' => ['column' => 'workers.name'],
                'worker_code' => ['column' => 'workers.code'],
                'trade_name' => ['column' => 'sb_trades.name'],
                'type_name' => ['column' => 'sb_qualification_types.name'],
                'certificate_no' => ['column' => 'sb_worker_qualifications.certificate_no'],
                'issued_by' => ['column' => 'sb_worker_qualifications.issued_by'],
                'issued_at' => ['type' => 'date', 'column' => 'sb_worker_qualifications.issued_at'],
                'expires_at' => ['type' => 'date', 'column' => 'sb_worker_qualifications.expires_at'],
                'status' => ['sort' => false, 'search' => false, 'apply' => function (Builder $q, mixed $value) {
                    $status = is_array($value) ? ($value['eq'] ?? null) : $value;
                    if (is_string($status) && in_array($status, WorkerQualification::STATUSES, true)) {
                        $q->whereStatus($status);
                    }
                }],
                'has_certificate' => ['type' => 'bool', 'sort' => false, 'apply' => function (Builder $q, mixed $value) {
                    $flag = filter_var(is_array($value) ? ($value['eq'] ?? null) : $value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                    if ($flag !== null) {
                        $flag ? $q->whereNotNull('certificate_attachment_id') : $q->whereNull('certificate_attachment_id');
                    }
                }],
                'worker_id' => ['type' => 'enum', 'column' => 'sb_worker_qualifications.worker_id', 'sort' => false],
                'qualification_type_id' => ['type' => 'enum', 'column' => 'sb_worker_qualifications.qualification_type_id', 'sort' => false],
                'trade_id' => ['type' => 'enum', 'column' => 'sb_worker_profiles.trade_id', 'sort' => false],
            ])
            ->defaultSort('expires_at')
            ->respond($request, fn (WorkerQualification $q) => [
                'id' => $q->id,
                'worker_id' => $q->worker_id,
                'worker_code' => $q->worker_code,
                'worker_name' => $q->worker_name,
                'trade_name' => $q->trade_name,
                'qualification_type_id' => $q->qualification_type_id,
                'type_name' => $q->type_name,
                'certificate_no' => $q->certificate_no,
                'issued_by' => $q->issued_by,
                'issued_at' => $q->issued_at?->toDateString(),
                'expires_at' => $q->expires_at?->toDateString(),
                'notes' => $q->notes,
                'status' => $q->status(),
                'has_certificate' => $q->certificate_attachment_id !== null,
                'certificate_name' => $q->certificate?->original_name,
            ]);
    }

    public function store(WorkerQualificationRequest $request): RedirectResponse
    {
        WorkerQualification::create($this->withDefaultExpiry($request->validated()));

        return $this->saved($request, to_route('admin.shipbuilding.qualifications.index'), __('Qualification recorded.'));
    }

    public function update(WorkerQualificationRequest $request, WorkerQualification $qualification): RedirectResponse
    {
        $qualification->update($this->withDefaultExpiry($request->validated()));

        return $this->saved($request, to_route('admin.shipbuilding.qualifications.index'), __('Qualification updated.'));
    }

    public function destroy(WorkerQualification $qualification): RedirectResponse
    {
        $qualification->delete();

        return back()->with('success', __('Qualification deleted.'));
    }

    /**
     * Attach the certificate scan, replacing any earlier one. JSON, because the
     * list uploads in place and refreshes its page without navigating.
     */
    public function uploadCertificate(CertificateUploadRequest $request, WorkerQualification $qualification): JsonResponse
    {
        $file = $request->file('file');
        $path = $file->store('attachments/shipbuilding/certificates');

        $previous = $qualification->certificate;

        DB::transaction(function () use ($qualification, $file, $path, $request) {
            $attachment = Attachment::create([
                'entity_type' => WorkerQualification::ATTACHMENT_ENTITY,
                'entity_id' => $qualification->id,
                'original_name' => $file->getClientOriginalName(),
                'storage_path' => $path,
                'mime_type' => $file->getClientMimeType(),
                'file_size' => $file->getSize(),
                'uploaded_by_id' => $request->user()->id,
            ]);

            $qualification->forceFill(['certificate_attachment_id' => $attachment->id])->save();
        });

        // The replaced scan is soft-deleted (Trash can restore the row), and its
        // file stays on disk so a restore still has something to serve.
        $previous?->delete();

        return response()->json(['message' => __('Certificate uploaded.')]);
    }

    public function downloadCertificate(WorkerQualification $qualification): StreamedResponse
    {
        $attachment = $qualification->certificate;
        abort_if($attachment === null || ! Storage::exists($attachment->storage_path), 404);

        return Storage::download(
            $attachment->storage_path,
            $attachment->original_name,
            ['Content-Type' => $attachment->mime_type ?? 'application/octet-stream'],
        );
    }

    /**
     * A blank expiry on a type with a default validity is filled from the issue
     * date; an explicit expiry always wins.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function withDefaultExpiry(array $data): array
    {
        if (empty($data['expires_at'])) {
            $months = QualificationType::withTrashed()->whereKey($data['qualification_type_id'])->value('default_validity_months');
            $data['expires_at'] = $months
                ? Carbon::parse($data['issued_at'])->addMonthsNoOverflow($months)->toDateString()
                : null;
        }

        return $data;
    }
}
