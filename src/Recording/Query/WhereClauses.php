<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Recording\Query;

/**
 * Reads a query's where clauses to answer the two questions recording needs:
 * is the result set bounded to known items, and which values does a column
 * filter on.
 *
 * Works on both shapes in use: Statamic's Stache builders and Illuminate's query
 * builder (which Statamic's Eloquent builders wrap) store clauses as arrays with
 * the same `type`, `column`, `operator`, `value`/`values` and `boolean` keys.
 *
 * Only top-level clauses are trusted, and only when every one of them is ANDed.
 * A nested group can hold an OR; a top-level OR can admit rows from anywhere.
 * Either way the answer falls back to "not bounded" / "not filtered", which
 * over-invalidates — the only safe direction to be wrong in.
 */
final class WhereClauses
{
    private const BOUNDING_TYPES = ['Basic', 'In', 'InRaw'];

    /**
     * @param  array<int, array<string, mixed>>  $wheres
     * @param  array<string, string>  $aliases  storage column => logical column
     */
    private function __construct(
        private readonly array $wheres,
        private readonly array $aliases,
    ) {}

    /**
     * @param  array<int, array<string, mixed>>|null  $wheres
     * @param  array<string, string>  $aliases
     */
    public static function of(?array $wheres, array $aliases = []): self
    {
        return new self(array_values($wheres ?? []), $aliases);
    }

    public function isEmpty(): bool
    {
        return $this->wheres === [];
    }

    /**
     * Whether an ANDed equality or IN clause on one of the columns pins the
     * results to a known set. Every other ANDed clause can only narrow that set.
     *
     * @param  list<string>  $columns
     */
    public function boundedBy(array $columns): bool
    {
        if ($this->wheres === [] || $this->hasTopLevelOr()) {
            return false;
        }

        foreach ($this->wheres as $where) {
            if (in_array($this->column($where), $columns, true) && $this->isEquality($where)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The values a column is filtered to, or null when it is not reliably
     * filtered (no clause on it, a top-level OR, or a value that is not a plain
     * scalar).
     *
     * @return list<string>|null
     */
    public function valuesOf(string $column): ?array
    {
        if ($this->hasTopLevelOr()) {
            return null;
        }

        $values = null;

        foreach ($this->wheres as $where) {
            if ($this->column($where) !== $column || ! $this->isEquality($where)) {
                continue;
            }

            $clauseValues = ($where['type'] ?? null) === 'Basic' ? [$where['value'] ?? null] : ($where['values'] ?? []);

            foreach ($clauseValues as $value) {
                if (! is_string($value) && ! is_int($value)) {
                    return null;
                }

                $values[(string) $value] = true;
            }

            $values ??= [];
        }

        return $values === null ? null : array_keys($values);
    }

    private function hasTopLevelOr(): bool
    {
        foreach ($this->wheres as $where) {
            if (strtolower((string) ($where['boolean'] ?? 'and')) !== 'and') {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $where
     */
    private function isEquality(array $where): bool
    {
        $type = $where['type'] ?? null;

        if (! in_array($type, self::BOUNDING_TYPES, true)) {
            return false;
        }

        // whereNotIn is its own type ("NotIn"), so In here is always inclusive.
        return $type !== 'Basic' || ($where['operator'] ?? '=') === '=';
    }

    /**
     * @param  array<string, mixed>  $where
     */
    private function column(array $where): ?string
    {
        $column = $where['column'] ?? null;

        if (! is_string($column)) {
            return null;
        }

        // An Eloquent builder may qualify columns with their table.
        if (str_contains($column, '.') && ! str_contains($column, '->')) {
            $column = substr($column, strrpos($column, '.') + 1);
        }

        return $this->aliases[$column] ?? $column;
    }
}
