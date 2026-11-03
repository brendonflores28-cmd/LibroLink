<?php

namespace App\Http\Filters\V1;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Base class for every filter. It turns query-string parameters into query conditions.
 * Example: ?status=A calls the status('A') method of the child filter class.
 */
abstract class QueryFilter
{
    // The Eloquent query being built (set in apply())
    protected Builder $builder;

    // The incoming request, which holds the query-string parameters
    protected Request $request;

    // Columns the client may sort by. Child classes fill this in.
    // 'createdAt' => 'created_at' maps a public name to a real column.
    protected array $sortable = [];

    public function __construct(Request $request)
    {
        $this->request = $request;
    }

    /**
     * Loop over the query parameters and call the matching method (if it exists).
     * Parameters without a method are ignored.
     */
    public function apply(Builder $builder): Builder
    {
        $this->builder = $builder;

        foreach ($this->request->all() as $key => $value) {
            // Skip "apply" and names starting with __ so clients cannot call internal methods
            if ($key !== 'apply' && ! str_starts_with($key, '__') && method_exists($this, $key)) {
                $this->$key($value);
            }
        }

        return $builder;
    }

    /**
     * ?sort=title              ascending
     * ?sort=-createdAt         descending (leading minus)
     * ?sort=status,title       several columns, in order
     */
    protected function sort($value): void
    {
        $sortAttributes = explode(',', $value);

        foreach ($sortAttributes as $sortAttribute) {
            $direction = 'asc';

            // A leading minus means descending order
            if (str_starts_with($sortAttribute, '-')) {
                $direction = 'desc';
                $sortAttribute = substr($sortAttribute, 1);
            }

            // Ignore anything that is not on the whitelist
            if (! in_array($sortAttribute, $this->sortable, true)
                && ! array_key_exists($sortAttribute, $this->sortable)) {
                continue;
            }

            // Translate the public name (createdAt) to the real column (created_at)
            $columnName = $this->sortable[$sortAttribute] ?? $sortAttribute;

            $this->builder->orderBy($columnName, $direction);
        }
    }

    /** Split a comma separated value into a clean list. */
    protected function list(string $value): array
    {
        return array_values(array_filter(array_map('trim', explode(',', $value)), fn ($v) => $v !== ''));
    }

    /** column LIKE value, where * is a wildcard. */
    protected function like(string $column, string $value): void
    {
        $this->builder->where($column, 'like', str_replace('*', '%', $value));
    }

    /** One date, or "from,to". */
    protected function dateRange(string $column, string $value): void
    {
        $dates = $this->list($value);

        if (count($dates) > 1) {
            $this->builder->whereBetween($column, [$dates[0].' 00:00:00', $dates[1].' 23:59:59']);

            return;
        }

        $this->builder->whereDate($column, $value);
    }
}
