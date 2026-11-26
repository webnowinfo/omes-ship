<?php

namespace App\Shipbuilding\Http\Controllers;

use App\Http\Controllers\Concerns\StaysOnList;
use App\Http\Controllers\Controller;
use App\Shipbuilding\Http\Requests\UnitLevelRequest;
use App\Shipbuilding\Models\UnitLevel;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** Hull breakdown levels — a handful, shipped whole as a prop. */
class UnitLevelController extends Controller
{
    use StaysOnList;

    public function index(): Response
    {
        return Inertia::render('shipbuilding/unit-levels/Index', [
            'levels' => UnitLevel::withCount('units')->orderBy('depth')->orderBy('code')->get()
                ->map(fn (UnitLevel $l) => $l->only(['id', 'code', 'name', 'depth', 'is_erection_unit', 'units_count'])),
        ]);
    }

    public function store(UnitLevelRequest $request): RedirectResponse
    {
        UnitLevel::create($request->validated());

        return $this->saved($request, to_route('admin.shipbuilding.unit-levels.index'), __('Level created.'));
    }

    public function update(UnitLevelRequest $request, UnitLevel $unitLevel): RedirectResponse
    {
        $unitLevel->update($request->validated());

        return $this->saved($request, to_route('admin.shipbuilding.unit-levels.index'), __('Level updated.'));
    }

    /** Refused while hull units use the level. */
    public function destroy(UnitLevel $unitLevel): RedirectResponse
    {
        if ($unitLevel->units()->exists()) {
            return back()->with('error', __('Hull units use this level. Move them to another level first.'));
        }

        $unitLevel->delete();

        return back()->with('success', __('Level deleted.'));
    }
}
