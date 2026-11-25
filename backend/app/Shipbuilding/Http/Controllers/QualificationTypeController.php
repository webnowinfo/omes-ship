<?php

namespace App\Shipbuilding\Http\Controllers;

use App\Http\Controllers\Concerns\StaysOnList;
use App\Http\Controllers\Controller;
use App\Shipbuilding\Http\Requests\QualificationTypeRequest;
use App\Shipbuilding\Models\QualificationType;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** Qualification types — a small dictionary, shipped whole as a prop. */
class QualificationTypeController extends Controller
{
    use StaysOnList;

    public function index(): Response
    {
        return Inertia::render('shipbuilding/qualification-types/Index', [
            'types' => QualificationType::withCount('qualifications')->orderBy('name')->get()
                ->map(fn (QualificationType $t) => $t->only(
                    'id', 'code', 'name', 'category', 'default_validity_months', 'warning_days',
                    'requires_document', 'is_active', 'qualifications_count',
                )),
            'categories' => QualificationType::CATEGORIES,
        ]);
    }

    public function store(QualificationTypeRequest $request): RedirectResponse
    {
        QualificationType::create($request->validated());

        return $this->saved($request, to_route('admin.shipbuilding.qualification-types.index'), __('Qualification type created.'));
    }

    public function update(QualificationTypeRequest $request, QualificationType $qualificationType): RedirectResponse
    {
        $qualificationType->update($request->validated());

        return $this->saved($request, to_route('admin.shipbuilding.qualification-types.index'), __('Qualification type updated.'));
    }

    public function toggleActive(QualificationType $qualificationType): RedirectResponse
    {
        $qualificationType->update(['is_active' => ! $qualificationType->is_active]);

        return back()->with('success', $qualificationType->is_active
            ? __('Qualification type activated.')
            : __('Qualification type deactivated.'));
    }

    /** Refused while qualifications of this type are on record: deactivate it instead. */
    public function destroy(QualificationType $qualificationType): RedirectResponse
    {
        if ($qualificationType->qualifications()->exists()) {
            return back()->with('error', __('Qualifications of this type are on record. Deactivate the type instead.'));
        }

        $qualificationType->delete();

        return back()->with('success', __('Qualification type deleted.'));
    }
}
