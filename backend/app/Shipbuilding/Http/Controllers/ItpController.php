<?php

namespace App\Shipbuilding\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Shipbuilding\Http\Requests\ItpItemRequest;
use App\Shipbuilding\Http\Requests\ItpTemplateRequest;
use App\Shipbuilding\Models\InspectionRequest;
use App\Shipbuilding\Models\ItpItem;
use App\Shipbuilding\Models\ItpTemplate;
use App\Shipbuilding\Models\WorkPackage;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** Inspection and test plans: templates per stage and discipline, and their items. */
class ItpController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('shipbuilding/itp/Index', [
            'rows' => ItpTemplate::withCount('items')->orderBy('code')->get()->map(fn (ItpTemplate $t) => [
                ...$t->only(['id', 'code', 'name', 'stage', 'discipline', 'is_active']),
                'items_count' => $t->items_count,
                'holds' => ItpItem::where('itp_template_id', $t->id)->where(fn ($q) => $q->where('yard_qc', 'H')->orWhere('owner', 'H')->orWhere('class', 'H'))->count(),
            ]),
            'stages' => WorkPackage::STAGES,
            'disciplines' => WorkPackage::DISCIPLINES,
        ]);
    }

    public function show(ItpTemplate $itpTemplate): Response
    {
        return Inertia::render('shipbuilding/itp/Show', [
            'template' => $itpTemplate->only(['id', 'code', 'name', 'stage', 'discipline', 'is_active']),
            'items' => $itpTemplate->items()->get()->map(fn (ItpItem $i) => [
                ...$i->only(['id', 'sort_order', 'activity', 'reference', 'acceptance_criteria', 'yard_qc', 'owner', 'class', 'notice_hours', 'step_name']),
                'hold' => $i->isHoldPoint(),
                'used' => InspectionRequest::where('itp_item_id', $i->id)->exists(),
            ]),
            'involvements' => ItpItem::INVOLVEMENTS,
        ]);
    }

    public function store(ItpTemplateRequest $request): RedirectResponse
    {
        $template = ItpTemplate::create($request->validated());

        return to_route('admin.shipbuilding.itp-templates.show', $template)->with('success', __('ITP :code created. Add its items.', ['code' => $template->code]));
    }

    public function update(ItpTemplateRequest $request, ItpTemplate $itpTemplate): RedirectResponse
    {
        $itpTemplate->update($request->validated());

        return back()->with('success', __('ITP :code updated.', ['code' => $itpTemplate->code]));
    }

    public function destroy(ItpTemplate $itpTemplate): RedirectResponse
    {
        if (InspectionRequest::whereIn('itp_item_id', $itpTemplate->items()->select('id'))->exists()) {
            return back()->with('error', __('ITP :code has inspections against it. Deactivate it instead.', ['code' => $itpTemplate->code]));
        }
        $itpTemplate->delete();

        return to_route('admin.shipbuilding.itp-templates.index')->with('success', __('ITP :code deleted.', ['code' => $itpTemplate->code]));
    }

    public function storeItem(ItpItemRequest $request, ItpTemplate $itpTemplate): RedirectResponse
    {
        ItpItem::create([...$request->validated(), 'itp_template_id' => $itpTemplate->id, 'sort_order' => $request->validated('sort_order') ?? ($itpTemplate->items()->max('sort_order') + 10)]);

        return back()->with('success', __('Item added.'));
    }

    public function updateItem(ItpItemRequest $request, ItpItem $itpItem): RedirectResponse
    {
        $itpItem->update([...$request->validated(), 'sort_order' => $request->validated('sort_order') ?? $itpItem->sort_order]);

        return back()->with('success', __('Item updated.'));
    }

    public function destroyItem(ItpItem $itpItem): RedirectResponse
    {
        if (InspectionRequest::where('itp_item_id', $itpItem->id)->exists()) {
            return back()->with('error', __('The item has inspections against it and stays in the plan.'));
        }
        $itpItem->delete();

        return back()->with('success', __('Item removed.'));
    }
}
