<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Validation\Rule;

/**
 * A page of a list, asked by resources/js/Components/DataTable.vue: every list
 * of the suite-manager is sorted, searched and paged on the server.
 *
 * Parameters: draw (DataTables' call number, sent back), start, length (at most
 * 100 rows), search (free text), order[i][column] (a public column name, among
 * sortableColumns()) and order[i][dir]; a list adds its own filters with
 * filterRules().
 */
abstract class DataTableRequest extends FormRequest
{
    public const int MAX_LENGTH = 100;

    /**
     * The columns that can be sorted: public name => database columns.
     *
     * @return array<string, list<string>>
     */
    abstract protected function sortableColumns(): array;

    /**
     * The list's own filters.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    protected function filterRules(): array
    {
        return [];
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'draw' => ['required', 'integer', 'min:0'],
            'start' => ['required', 'integer', 'min:0'],
            'length' => ['required', 'integer', 'min:1', 'max:'.self::MAX_LENGTH],
            'search' => ['nullable', 'string', 'max:255'],
            'order' => ['array', 'max:5'],
            'order.*.column' => ['required', 'string', Rule::in(array_keys($this->sortableColumns()))],
            'order.*.dir' => ['required', Rule::in(['asc', 'desc'])],
            ...$this->filterRules(),
        ];
    }

    /**
     * The words typed in the search box (none when it is empty).
     *
     * @return list<string>
     */
    public function searchWords(): array
    {
        $words = preg_split('/\s+/', trim($this->string('search')->toString()), -1, PREG_SPLIT_NO_EMPTY);

        return $words === false ? [] : $words;
    }

    /**
     * The sorting, as database columns; the first sortable column when none is asked.
     *
     * @return list<array{column: string, direction: 'asc'|'desc'}>
     */
    public function orderings(): array
    {
        $sortable = $this->sortableColumns();

        /** @var list<array{column: string, dir: 'asc'|'desc'}> $asked */
        $asked = $this->validated('order', []);

        if ($asked === []) {
            $asked = [['column' => (string) array_key_first($sortable), 'dir' => 'asc']];
        }

        $orderings = [];
        foreach ($asked as $order) {
            foreach ($sortable[$order['column']] ?? [] as $column) {
                $orderings[] = ['column' => $column, 'direction' => $order['dir']];
            }
        }

        return $orderings;
    }

    /**
     * Index of the first row of the page.
     */
    public function offset(): int
    {
        return $this->integer('start');
    }

    /**
     * Number of rows of the page.
     */
    public function limit(): int
    {
        return $this->integer('length');
    }

    /**
     * The answer DataTables expects.
     *
     * @param  int  $total  rows of the list before the search
     * @param  int  $filtered  rows found by the search
     */
    public function respond(int $total, int $filtered, ResourceCollection $rows): JsonResponse
    {
        return response()->json([
            'draw' => $this->integer('draw'),
            'recordsTotal' => $total,
            'recordsFiltered' => $filtered,
            'data' => $rows->resolve($this),
        ]);
    }
}
