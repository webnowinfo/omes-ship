<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The query a server-side list sends (ResourceTable with `endpoint`):
 *
 *   page, per_page            1-based page and its size (max 200)
 *   sort                      comma list of column keys, `-` prefix = descending
 *   search                    the toolbar search box
 *   filters[<key>]            a column filter, in the shape the filter row
 *                             produces: a plain string (substring), or
 *                             [eq] (exact), [num] (number expression),
 *                             [from]/[to] (date range)
 *
 * Which keys may be sorted, searched or filtered is decided by the endpoint's
 * ServerTableQuery allowlist; unknown keys are ignored there, not rejected
 * here, so a column the page shows but the server does not index simply has
 * no effect.
 *
 * Access is decided by the route (tab.access and the controller), so this
 * request only validates shape.
 */
class ServerTableRequest extends FormRequest
{
    public const MAX_PER_PAGE = 200;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_PER_PAGE],
            'sort' => ['nullable', 'string', 'max:200', 'regex:/^-?[a-z0-9_.]+(,-?[a-z0-9_.]+)*$/i'],
            'search' => ['nullable', 'string', 'max:200'],
            'filters' => ['nullable', 'array'],
            // A plain string (substring filter) or one of the wrappers below.
            'filters.*' => ['nullable', function (string $attribute, mixed $value, \Closure $fail) {
                if (is_string($value) && mb_strlen($value) > 200) {
                    $fail(__('The :attribute filter may not be longer than 200 characters.', ['attribute' => $attribute]));
                } elseif (! is_string($value) && ! is_array($value)) {
                    $fail(__('The :attribute filter is not valid.', ['attribute' => $attribute]));
                }
            }],
            'filters.*.eq' => ['nullable', 'string', 'max:200'],
            'filters.*.num' => ['nullable', 'string', 'max:50'],
            'filters.*.from' => ['nullable', 'date_format:Y-m-d'],
            'filters.*.to' => ['nullable', 'date_format:Y-m-d'],
        ];
    }
}
