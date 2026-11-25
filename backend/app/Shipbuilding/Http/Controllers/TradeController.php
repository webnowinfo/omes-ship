<?php

namespace App\Shipbuilding\Http\Controllers;

use App\Http\Controllers\Concerns\StaysOnList;
use App\Http\Controllers\Controller;
use App\Shipbuilding\Http\Requests\TradeRequest;
use App\Shipbuilding\Models\Trade;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** Shipyard trades — a small dictionary, so the list ships whole as a prop. */
class TradeController extends Controller
{
    use StaysOnList;

    public function index(): Response
    {
        return Inertia::render('shipbuilding/trades/Index', [
            'trades' => Trade::withCount('profiles')->orderBy('name')->get()
                ->map(fn (Trade $t) => $t->only('id', 'code', 'name', 'is_active', 'profiles_count')),
        ]);
    }

    public function store(TradeRequest $request): RedirectResponse
    {
        Trade::create($request->validated());

        return $this->saved($request, to_route('admin.shipbuilding.trades.index'), __('Trade created.'));
    }

    public function update(TradeRequest $request, Trade $trade): RedirectResponse
    {
        $trade->update($request->validated());

        return $this->saved($request, to_route('admin.shipbuilding.trades.index'), __('Trade updated.'));
    }

    public function toggleActive(Trade $trade): RedirectResponse
    {
        $trade->update(['is_active' => ! $trade->is_active]);

        return back()->with('success', $trade->is_active ? __('Trade activated.') : __('Trade deactivated.'));
    }

    /** Refused while workers hold the trade: deactivate it instead. */
    public function destroy(Trade $trade): RedirectResponse
    {
        if ($trade->profiles()->exists()) {
            return back()->with('error', __('Workers are assigned to this trade. Reassign them or deactivate the trade instead.'));
        }

        $trade->delete();

        return back()->with('success', __('Trade deleted.'));
    }
}
