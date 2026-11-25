<?php

namespace Tests\Feature\Support;

use App\Http\Requests\ServerTableRequest;
use App\Models\Material;
use App\Models\User;
use App\Support\ServerTable\ServerTableQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * The server-side list protocol (ResourceTable `endpoint`): paging, search,
 * sort and the filter-row shapes, applied in SQL through an allowlist.
 *
 * Exercised through a throwaway route over `materials`, which has every column
 * type the helper supports.
 */
class ServerTableQueryTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/__test/server-table';

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware(['web', 'auth'])->get(self::URL, fn (ServerTableRequest $request) => ServerTableQuery::for(Material::query())
            ->columns([
                'code' => ['type' => 'text'],
                'name' => ['type' => 'text'],
                'unit' => ['type' => 'enum', 'column' => 'unit_of_measure'],
                'stock' => ['type' => 'number', 'column' => 'stock_quantity'],
                'is_active' => ['type' => 'bool'],
                'created_at' => ['type' => 'date'],
                'description' => ['type' => 'text', 'search' => false, 'sort' => false, 'filter' => false],
            ])
            ->defaultSort('code')
            ->respond($request, fn (Material $m) => ['code' => $m->code]));

        $rows = [
            ['MAT-001', 'Hull plate AH36 12mm', 'pcs', 40, true, '2026-11-01'],
            ['MAT-002', 'Hull plate AH36 15mm', 'pcs', 12, true, '2026-11-05'],
            ['MAT-003', 'Bulb flat HP 200x10', 'm', 300, true, '2026-11-10'],
            ['MAT-004', 'Welding wire 1.2mm', 'kg', 5, false, '2026-11-15'],
            ['MAT-005', 'Primer 50% zinc', 'l', 0, true, '2026-11-20'],
        ];
        foreach ($rows as [$code, $name, $unit, $stock, $active, $created]) {
            Material::factory()->create([
                'code' => $code, 'name' => $name, 'unit_of_measure' => $unit,
                'stock_quantity' => $stock, 'is_active' => $active, 'description' => 'secret note '.$code,
            ])->forceFill(['created_at' => $created.' 10:00:00'])->save();
        }

        $this->actingAs(User::factory()->create());
    }

    /** Codes returned for a query string. */
    private function codes(string $query = ''): array
    {
        return collect($this->getJson(self::URL.'?'.$query)->assertOk()->json('data'))->pluck('code')->all();
    }

    public function test_it_returns_one_page_with_the_total(): void
    {
        $response = $this->getJson(self::URL.'?per_page=2&page=2')->assertOk();

        $this->assertSame(['MAT-003', 'MAT-004'], collect($response->json('data'))->pluck('code')->all());
        $response->assertJson(['total' => 5, 'page' => 2, 'per_page' => 2]);
    }

    public function test_search_is_case_insensitive_across_searchable_columns_only(): void
    {
        $this->assertSame(['MAT-001', 'MAT-002'], $this->codes('search=hull PLATE'));
        $this->assertSame(['MAT-003'], $this->codes('search=mat-003'));
        // `description` is not searchable, so its text matches nothing.
        $this->assertSame([], $this->codes('search=secret'));
    }

    public function test_like_wildcards_in_the_search_are_literal(): void
    {
        $this->assertSame(['MAT-005'], $this->codes('search='.urlencode('50%')));
        // A bare `%` is the literal character (only "Primer 50% zinc" has it),
        // not a wildcard matching every row.
        $this->assertSame(['MAT-005'], $this->codes('search='.urlencode('%')));
        $this->assertSame([], $this->codes('search='.urlencode('_')));
    }

    public function test_sort_by_allowed_keys_and_ignore_the_rest(): void
    {
        $this->assertSame(['MAT-003', 'MAT-001', 'MAT-002', 'MAT-004', 'MAT-005'], $this->codes('sort=-stock'));
        $this->assertSame(['MAT-005', 'MAT-004', 'MAT-003', 'MAT-002', 'MAT-001'], $this->codes('sort=-code'));
        // Unknown and non-sortable keys fall back to the default order.
        $this->assertSame(['MAT-001', 'MAT-002', 'MAT-003', 'MAT-004', 'MAT-005'], $this->codes('sort=description,password'));
    }

    public function test_text_and_enum_filters(): void
    {
        $this->assertSame(['MAT-001', 'MAT-002'], $this->codes('filters[name]=ah36'));
        $this->assertSame(['MAT-002'], $this->codes('filters[name][eq]='.urlencode('Hull plate AH36 15mm')));
        $this->assertSame(['MAT-001', 'MAT-002'], $this->codes('filters[unit][eq]=pcs'));
        // A filter on a column that is not filterable has no effect.
        $this->assertCount(5, $this->codes('filters[description]=MAT-001'));
    }

    public function test_number_filter_expressions(): void
    {
        $this->assertSame(['MAT-001', 'MAT-003'], $this->codes('filters[stock][num]='.urlencode('>12')));
        $this->assertSame(['MAT-002', 'MAT-004', 'MAT-005'], $this->codes('filters[stock][num]='.urlencode('<=12')));
        $this->assertSame(['MAT-001', 'MAT-002'], $this->codes('filters[stock][num]=10-50'));
        $this->assertSame(['MAT-002'], $this->codes('filters[stock][num]=12'));
        // Half-typed input filters nothing, as it does in the browser.
        $this->assertCount(5, $this->codes('filters[stock][num]='.urlencode('>')));
    }

    public function test_date_and_bool_filters(): void
    {
        $this->assertSame(['MAT-002', 'MAT-003'], $this->codes('filters[created_at][from]=2026-11-05&filters[created_at][to]=2026-11-10'));
        $this->assertSame(['MAT-004'], $this->codes('filters[is_active][eq]=false'));
        $this->assertCount(4, $this->codes('filters[is_active][eq]=true'));
    }

    public function test_invalid_parameters_are_rejected(): void
    {
        $this->getJson(self::URL.'?per_page=500')->assertStatus(422)->assertJsonValidationErrors('per_page');
        $this->getJson(self::URL.'?page=0')->assertStatus(422)->assertJsonValidationErrors('page');
        $this->getJson(self::URL.'?sort='.urlencode('name; drop table users'))->assertStatus(422)->assertJsonValidationErrors('sort');
        $this->getJson(self::URL.'?filters[created_at][from]=yesterday')->assertStatus(422);
        $this->getJson(self::URL.'?filters[name]='.str_repeat('x', 201))->assertStatus(422);
    }

    public function test_guests_are_turned_away_by_the_route(): void
    {
        auth()->logout();

        $this->getJson(self::URL)->assertUnauthorized();
    }
}
