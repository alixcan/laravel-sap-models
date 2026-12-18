<?php

namespace Alixcan\SapModels\Concerns;

use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;
use LogicException;

/**
 * For tables without a single-column primary key, which Eloquent does not support.
 *
 * Models declare the key columns in a COMPOSITE_KEY constant. find() and friends throw
 * instead of silently matching on part of the key.
 */
trait HasCompositeKey
{
    /**
     * A joined key, so is(), contains() and unique() can tell rows apart.
     */
    public function getKey()
    {
        $values = [];

        foreach (static::COMPOSITE_KEY as $column) {
            if (! isset($this->attributes[$column])) {
                return null;
            }

            $values[] = (string) $this->attributes[$column];
        }

        return $values === [] ? null : json_encode($values, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function getQualifiedKeyName()
    {
        throw new LogicException(sprintf(
            '[%s] has no single-column primary key (key: %s). Use whereCompositeKey() to find a row, and an explicit orderBy() with chunk() or lazy().',
            static::class, implode(', ', static::COMPOSITE_KEY) ?: 'none'
        ));
    }

    protected function setKeysForSaveQuery($query)
    {
        foreach (static::COMPOSITE_KEY as $column) {
            $value = $this->original[$column] ?? null;

            if ($value === null) {
                throw new LogicException(sprintf('[%s] cannot be saved without its key column %s.', static::class, $column));
            }

            $query->where($column, '=', $value);
        }

        return static::COMPOSITE_KEY === []
            ? throw new LogicException(sprintf('[%s] has no key to save by.', static::class)) : $query;
    }

    protected function setKeysForSelectQuery($query)
    {
        return $this->setKeysForSaveQuery($query);
    }

    /**
     * @param  array<string, mixed>  $key  A value for each key column.
     */
    public function scopeWhereCompositeKey(Builder $query, array $key): void
    {
        $columns = static::COMPOSITE_KEY;

        if ($columns === [] || array_diff($columns, array_keys($key)) || array_diff(array_keys($key), $columns)) {
            throw new InvalidArgumentException(sprintf(
                '[%s] expects exactly these key columns: %s.', static::class, implode(', ', $columns) ?: 'none'
            ));
        }

        foreach ($columns as $column) {
            $query->where($this->qualifyColumn($column), $key[$column]);
        }
    }
}
