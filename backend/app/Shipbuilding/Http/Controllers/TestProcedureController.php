<?php

namespace App\Shipbuilding\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Shipbuilding\Http\Requests\TestProcedureItemRequest;
use App\Shipbuilding\Http\Requests\TestProcedureRequest;
use App\Shipbuilding\Models\ItpItem;
use App\Shipbuilding\Models\SystemTest;
use App\Shipbuilding\Models\TestProcedure;
use App\Shipbuilding\Models\TestProcedureItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Commissioning test procedures and their items. A test copies the items
 * when it is created, so editing a procedure never changes a test already
 * planned; a new revision keeps the old one for the tests that used it.
 */
class TestProcedureController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('shipbuilding/test-procedures/Index', [
            'rows' => TestProcedure::withCount('items')->with('itpItem.template:id,code')->get()
                ->sortBy([fn ($a, $b) => strnatcmp($a->code, $b->code), fn ($a, $b) => strnatcmp($b->revision, $a->revision)])->values()
                ->map(fn (TestProcedure $p) => [
                    ...$p->only(['id', 'code', 'revision', 'title', 'stage', 'system_kind', 'itp_item_id', 'is_active', 'notes']),
                    'items_count' => $p->items_count,
                    'witnesses' => $p->itpItem ? self::itpLabel($p->itpItem) : null,
                    'tests' => SystemTest::where('test_procedure_id', $p->id)->count(),
                ]),
            'stages' => TestProcedure::STAGES,
            'itpItems' => self::itpOptions(),
        ]);
    }

    public function show(TestProcedure $testProcedure): Response
    {
        return Inertia::render('shipbuilding/test-procedures/Show', [
            'procedure' => [
                ...$testProcedure->only(['id', 'code', 'revision', 'title', 'stage', 'system_kind', 'itp_item_id', 'is_active', 'notes']),
                'witnesses' => $testProcedure->itpItem ? self::itpLabel($testProcedure->itpItem) : null,
                'tests' => SystemTest::where('test_procedure_id', $testProcedure->id)->count(),
            ],
            'items' => $testProcedure->items->map(fn (TestProcedureItem $i) => $i->only(['id', ...TestProcedureItem::FROZEN])),
            'revisions' => TestProcedure::where('code', $testProcedure->code)->get(['id', 'revision', 'is_active'])->sortBy('revision', SORT_NATURAL)->values(),
            'stages' => TestProcedure::STAGES,
            'valueTypes' => TestProcedureItem::VALUE_TYPES,
            'itpItems' => self::itpOptions(),
        ]);
    }

    public function store(TestProcedureRequest $request): RedirectResponse
    {
        $procedure = TestProcedure::create($request->validated());

        return to_route('admin.shipbuilding.test-procedures.show', $procedure)->with('success', __('Procedure :code created. Add its items.', ['code' => $procedure->label()]));
    }

    public function update(TestProcedureRequest $request, TestProcedure $testProcedure): RedirectResponse
    {
        $testProcedure->update($request->validated());

        return back()->with('success', __('Procedure :code updated.', ['code' => $testProcedure->label()]));
    }

    public function destroy(TestProcedure $testProcedure): RedirectResponse
    {
        $testProcedure->delete();

        return to_route('admin.shipbuilding.test-procedures.index')->with('success', __('Procedure :code deleted; tests already run keep their copy.', ['code' => $testProcedure->label()]));
    }

    /** Copy into the next revision (A → B, 1 → 2) and retire this one. */
    public function revise(TestProcedure $testProcedure): RedirectResponse
    {
        $next = self::nextRevision($testProcedure->revision);
        while (TestProcedure::where('code', $testProcedure->code)->where('revision', $next)->exists()) {
            $next = self::nextRevision($next);
        }
        $copy = DB::transaction(function () use ($testProcedure, $next) {
            $copy = TestProcedure::create([...$testProcedure->only(['code', 'title', 'stage', 'system_kind', 'itp_item_id', 'notes']), 'revision' => $next, 'is_active' => true]);
            foreach ($testProcedure->items as $item) {
                TestProcedureItem::create(['test_procedure_id' => $copy->id, ...$item->only(TestProcedureItem::FROZEN)]);
            }
            $testProcedure->update(['is_active' => false]);

            return $copy;
        });

        return to_route('admin.shipbuilding.test-procedures.show', $copy)->with('success', __('Revision :rev created; :old is retired.', ['rev' => $copy->label(), 'old' => $testProcedure->revision]));
    }

    public static function nextRevision(string $revision): string
    {
        if (ctype_digit($revision)) {
            return (string) ((int) $revision + 1);
        }
        if (! ctype_alnum($revision)) {
            return $revision.'1';
        }
        $next = $revision;
        $next++; // "A" → "B", "Z" → "AA" (alphanumeric string increment, PHP 8.2-safe)

        return (string) $next;
    }

    public function storeItem(TestProcedureItemRequest $request, TestProcedure $testProcedure): RedirectResponse
    {
        TestProcedureItem::create([
            ...$request->validated(), 'test_procedure_id' => $testProcedure->id,
            'sort_order' => $request->validated('sort_order') ?? ((int) $testProcedure->items()->max('sort_order') + 10),
        ]);

        return back()->with('success', __('Item added.'));
    }

    public function updateItem(TestProcedureItemRequest $request, TestProcedureItem $testProcedureItem): RedirectResponse
    {
        $testProcedureItem->update([...$request->validated(), 'sort_order' => $request->validated('sort_order') ?? $testProcedureItem->sort_order]);

        return back()->with('success', __('Item updated.'));
    }

    public function destroyItem(TestProcedureItem $testProcedureItem): RedirectResponse
    {
        $testProcedureItem->delete();

        return back()->with('success', __('Item removed.'));
    }

    private static function itpLabel(ItpItem $item): string
    {
        return trim(($item->template?->code ?? '').' · '.$item->activity, ' ·');
    }

    /** ITP items that call at least one party, for "witnessed through". */
    private static function itpOptions(): array
    {
        return ItpItem::with('template:id,code,is_active')->get()
            ->filter(fn (ItpItem $i) => $i->template && $i->calledParties() !== [])
            ->sortBy(fn (ItpItem $i) => [$i->template->code, $i->sort_order])
            ->map(fn (ItpItem $i) => ['id' => $i->id, 'label' => self::itpLabel($i)])
            ->values()->all();
    }
}
