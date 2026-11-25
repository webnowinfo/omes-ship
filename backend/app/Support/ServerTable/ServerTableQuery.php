<?php

namespace App\Support\ServerTable;

use App\Http\Requests\ServerTableRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

/**
 * One page of a large list, for ResourceTable's server-side mode (`endpoint`).
 *
 * Synced collections ship the whole table to the browser, which is right for
 * a dictionary and wrong for tens of thousands of parts or weld joints. An
 * endpoint built on this applies the same search, sort and column filters the
 * table offers client-side, in SQL, and returns only the page asked for:
 *
 *   return ServerTableQuery::for(Trade::query())
 *       ->columns([
 *           'code' => ['type' => 'text'],
 *           'name' => ['type' => 'text'],
 *           'workers_count' => ['type' => 'number', 'search' => false],
 *           'is_active' => ['type' => 'bool'],
 *       ])
 *       ->defaultSort('name')
 *       ->respond($request, fn (Trade $t) => [...]);
 *
 * Column keys are what the page's columns are called; `column` maps a key to
 * the real (qualified) column when they differ. Only keys listed here can be
 * sorted, searched or filtered — the allowlist is what keeps request input
 * out of the SQL, so a key the page sends but this does not list is ignored.
 *
 * Types and the filters they accept (the shapes DataTable's filter row sends):
 *   text    plain string → case-insensitive substring; {eq} → exact
 *   enum    plain string or {eq} → exact
 *   number  {num} or plain string → `12`, `>10`, `<=5`, `3-8`, `3..8`; {eq} → exact
 *   date    {from,to} → inclusive day range; plain `Y-m-d` → that day
 *   bool    {eq} or plain string: true/1/yes or false/0/no
 *
 * Options per column: `column` (default: the key), `search` (default: true for
 * text, false otherwise), `sort` and `filter` (default: true), and `apply` — a
 * `fn (Builder $query, mixed $value)` that replaces the type's filter, for a
 * value derived in SQL (a status computed from dates, a relation's field).
 * Its value is the raw filter input, so it must only ever pass it to the
 * query builder as a bound value.
 */
final class ServerTableQuery
{
    private const TYPES = ['text', 'enum', 'number', 'date', 'bool'];

    public const DEFAULT_PER_PAGE = 50;

    /** @var array<string, array{type: string, column: string, search: bool, sort: bool, filter: bool, apply: ?callable}> */
    private array $columns = [];

    /** @var array<int, array{0: string, 1: string}> */
    private array $defaultSort = [];

    private function __construct(private Builder $query) {}

    public static function for(Builder $query): self
    {
        return new self($query);
    }

    /** @param array<string, array<string, mixed>> $columns */
    public function columns(array $columns): self
    {
        foreach ($columns as $key => $spec) {
            $type = $spec['type'] ?? 'text';
            if (! in_array($type, self::TYPES, true)) {
                throw new \InvalidArgumentException("Unknown server table column type [{$type}] for [{$key}].");
            }

            $this->columns[$key] = [
                'type' => $type,
                'column' => $spec['column'] ?? $key,
                'search' => $spec['search'] ?? ($type === 'text'),
                'sort' => $spec['sort'] ?? true,
                'filter' => $spec['filter'] ?? true,
                'apply' => $spec['apply'] ?? null,
            ];
        }

        return $this;
    }

    /** @var (callable(\Illuminate\Support\Collection): void)|null */
    private $beforeTransform = null;

    /**
     * Called once with the page's rows before they are transformed — for
     * loading what the rows need in one query instead of one per row.
     */
    public function beforeTransform(callable $callback): self
    {
        $this->beforeTransform = $callback;

        return $this;
    }

    /** The order when the reader has not sorted: a column key, then the direction. */
    public function defaultSort(string $key, string $direction = 'asc'): self
    {
        $this->defaultSort[] = [$key, $direction === 'desc' ? 'desc' : 'asc'];

        return $this;
    }

    /**
     * Apply the request and return `{ data, total, page, per_page }`.
     *
     * @param  (callable(mixed): array<string, mixed>)|null  $transform  row → the array sent to the browser
     */
    public function respond(ServerTableRequest $request, ?callable $transform = null): JsonResponse
    {
        $input = $request->validated();

        $this->applySearch(trim((string) ($input['search'] ?? '')));
        foreach ((array) ($input['filters'] ?? []) as $key => $value) {
            $this->applyFilter((string) $key, $value);
        }
        $this->applySort((string) ($input['sort'] ?? ''));

        $perPage = (int) ($input['per_page'] ?? self::DEFAULT_PER_PAGE);
        $page = (int) ($input['page'] ?? 1);
        $paginator = $this->query->paginate($perPage, ['*'], 'page', $page);

        $rows = collect($paginator->items());
        if ($this->beforeTransform) {
            ($this->beforeTransform)($rows);
        }

        return response()->json([
            'data' => $transform ? $rows->map($transform)->values() : $rows->values(),
            'total' => $paginator->total(),
            'page' => $paginator->currentPage(),
            'per_page' => $paginator->perPage(),
        ]);
    }

    private function applySearch(string $term): void
    {
        $searchable = array_filter($this->columns, fn ($c) => $c['search']);
        if ($term === '' || $searchable === []) {
            return;
        }

        $this->query->where(function ($q) use ($searchable, $term) {
            foreach ($searchable as $column) {
                $this->whereContains($q, $column['column'], $term, 'or');
            }
        });
    }

    private function applyFilter(string $key, mixed $value): void
    {
        $column = $this->columns[$key] ?? null;
        if (! $column || ! $column['filter'] || $value === null || $value === '' || $value === []) {
            return;
        }

        if ($column['apply']) {
            ($column['apply'])($this->query, $value);

            return;
        }

        $col = $column['column'];
        $plain = is_string($value) ? $value : null;
        $exact = is_array($value) ? ($value['eq'] ?? null) : null;
        $num = is_array($value) ? ($value['num'] ?? null) : null;

        match ($column['type']) {
            'text' => match (true) {
                $exact !== null => $this->query->where($col, $exact),
                $plain !== null => $this->whereContains($this->query, $col, $plain),
                default => null,
            },
            'enum' => ($exact ?? $plain) !== null ? $this->query->where($col, $exact ?? $plain) : null,
            'number' => $this->applyNumber($col, $exact ?? $num ?? $plain),
            'date' => $this->applyDate($col, $value),
            'bool' => $this->applyBool($col, $exact ?? $plain),
        };
    }

    /**
     * The same number syntax as the table's client-side filter: `12`, `=12`,
     * `>10`, `>=10`, `<5`, `<=5`, and ranges `3-8` or `3..8`. Anything else is
     * half-typed and filters nothing, exactly as it does in the browser.
     */
    private function applyNumber(string $col, ?string $expression): void
    {
        $text = preg_replace('/\s+/', '', (string) $expression);
        if ($text === '') {
            return;
        }

        $number = '(-?\d+(?:[.,]\d+)?)';
        $toFloat = fn (string $n) => (float) str_replace(',', '.', $n);

        if (preg_match("/^{$number}(?:\\.\\.|-){$number}$/", $text, $m)) {
            [$lo, $hi] = [$toFloat($m[1]), $toFloat($m[2])];
            $this->query->whereBetween($col, [min($lo, $hi), max($lo, $hi)]);

            return;
        }

        if (preg_match("/^(>=|<=|>|<|=)?{$number}$/", $text, $m)) {
            $this->query->where($col, $m[1] === '' ? '=' : $m[1], $toFloat($m[2]));
        }
    }

    private function applyDate(string $col, mixed $value): void
    {
        if (is_string($value)) {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
                $this->query->whereDate($col, $value);
            }

            return;
        }

        if (! empty($value['from'])) {
            $this->query->whereDate($col, '>=', $value['from']);
        }
        if (! empty($value['to'])) {
            $this->query->whereDate($col, '<=', $value['to']);
        }
    }

    private function applyBool(string $col, ?string $value): void
    {
        $flag = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if ($flag !== null) {
            $this->query->where($col, $flag);
        }
    }

    private function applySort(string $sort): void
    {
        $requested = [];
        foreach (array_filter(explode(',', $sort)) as $part) {
            $direction = str_starts_with($part, '-') ? 'desc' : 'asc';
            $key = ltrim($part, '-');
            if (($this->columns[$key]['sort'] ?? false) === true) {
                $requested[] = [$key, $direction];
            }
        }

        foreach ($requested ?: $this->defaultSort as [$key, $direction]) {
            $this->query->orderBy($this->columns[$key]['column'] ?? $key, $direction);
        }

        // A tie-breaker, so rows with equal sort values cannot swap between
        // pages and show up twice (or never) while paging.
        $this->query->orderBy($this->query->getModel()->getQualifiedKeyName());
    }

    /**
     * Case-insensitive "contains", with `%` and `_` in the term matching
     * literally. PostgreSQL and MySQL treat backslash as LIKE's escape by
     * default; SQLite has no default, so it is named there. The column comes
     * from the allowlist and is wrapped by the grammar; the term is bound.
     */
    private function whereContains($query, string $column, string $term, string $boolean = 'and'): void
    {
        $pattern = '%'.addcslashes($term, '\\%_').'%';

        if ($query->getConnection()->getDriverName() === 'sqlite') {
            $wrapped = $query->getQuery()->getGrammar()->wrap($column);
            $query->whereRaw("{$wrapped} LIKE ? ESCAPE '\\'", [$pattern], $boolean);

            return;
        }

        $query->whereLike($column, $pattern, false, $boolean);
    }
}
