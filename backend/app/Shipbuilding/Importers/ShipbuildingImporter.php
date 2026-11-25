<?php

namespace App\Shipbuilding\Importers;

use App\Import\AbstractEntityImporter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * The shared run loop of the shipbuilding importers (Admin → Import).
 *
 * Each row is validated with the same rules the forms use, resolved to the
 * record it identifies, and then inserted, updated or skipped according to the
 * chosen strategy. A bad row is reported and the rest carry on; every row is
 * its own transaction, so a failure never leaves half a row behind.
 */
abstract class ShipbuildingImporter extends AbstractEntityImporter
{
    /** Validation rules for one canonical row. @return array<string, mixed> */
    abstract protected function rowRules(): array;

    /** The existing record the row identifies, or null for a new one. */
    abstract protected function find(array $row): ?Model;

    /**
     * Write the row: create when `$existing` is null, else update it. Throws
     * \InvalidArgumentException(field|message) for a row-level problem, e.g. a
     * vessel type that does not exist.
     */
    abstract protected function write(array $row, ?Model $existing): void;

    public function options(): array
    {
        return [$this->strategyOption($this->erpStrategyChoices())];
    }

    public function optionRules(): array
    {
        return ['options.strategy' => ['nullable', 'in:update_or_create,skip_existing,error_on_duplicate']];
    }

    public function import(array $rows, array $options): array
    {
        $strategy = $options['strategy'] ?? 'update_or_create';
        $result = ['imported' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => []];

        foreach ($rows as $index => $row) {
            $line = $index + 1;
            $row = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $row);
            $row = array_map(fn ($v) => $v === '' ? null : $v, $row);

            $validator = Validator::make($row, $this->rowRules());
            if ($validator->fails()) {
                foreach ($validator->errors()->messages() as $field => $messages) {
                    $result['errors'][] = ['row' => $line, 'field' => $field, 'message' => $messages[0]];
                }

                continue;
            }

            $existing = $this->find($row);

            if ($existing && $strategy === 'skip_existing') {
                $result['skipped']++;

                continue;
            }
            if ($existing && $strategy === 'error_on_duplicate') {
                $result['errors'][] = ['row' => $line, 'field' => null, 'message' => __('This record already exists.')];

                continue;
            }

            try {
                DB::transaction(fn () => $this->write($row, $existing));
                $existing ? $result['updated']++ : $result['imported']++;
            } catch (\InvalidArgumentException $e) {
                [$field, $message] = str_contains($e->getMessage(), '|') ? explode('|', $e->getMessage(), 2) : [null, $e->getMessage()];
                $result['errors'][] = ['row' => $line, 'field' => $field, 'message' => $message];
            }
        }

        return $result;
    }

    /** Only the keys present in the row, so an unmapped column never blanks a stored value. */
    protected function present(array $row, array $keys): array
    {
        return array_intersect_key($row, array_flip(array_filter($keys, fn ($k) => array_key_exists($k, $row) && $row[$k] !== null)));
    }

    protected function fail(string $field, string $message): never
    {
        throw new \InvalidArgumentException("{$field}|{$message}");
    }
}
