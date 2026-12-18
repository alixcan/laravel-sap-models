<?php

namespace Alixcan\SapModels\Database;

use Alixcan\SapModels\Exceptions\ReadOnlyModelException;
use Illuminate\Database\Query\Builder;

/**
 * Every Eloquent write ends up in one of these methods.
 */
class ReadOnlyQueryBuilder extends Builder
{
    public function insert(array $values)
    {
        $this->deny(__FUNCTION__);
    }

    public function insertOrIgnore(array $values)
    {
        $this->deny(__FUNCTION__);
    }

    public function insertOrIgnoreReturning(array $values, array $returning = ['*'], array|string|null $uniqueBy = null)
    {
        $this->deny(__FUNCTION__);
    }

    public function insertGetId(array $values, $sequence = null)
    {
        $this->deny(__FUNCTION__);
    }

    public function insertUsing(array $columns, $query)
    {
        $this->deny(__FUNCTION__);
    }

    public function insertOrIgnoreUsing(array $columns, $query)
    {
        $this->deny(__FUNCTION__);
    }

    public function update(array $values)
    {
        $this->deny(__FUNCTION__);
    }

    public function updateFrom(array $values)
    {
        $this->deny(__FUNCTION__);
    }

    public function updateOrInsert(array $attributes, array|callable $values = [])
    {
        $this->deny(__FUNCTION__);
    }

    public function upsert(array $values, array|string $uniqueBy, ?array $update = null)
    {
        $this->deny(__FUNCTION__);
    }

    public function increment($column, $amount = 1, array $extra = [])
    {
        $this->deny(__FUNCTION__);
    }

    public function incrementEach(array $columns, array $extra = [])
    {
        $this->deny(__FUNCTION__);
    }

    public function decrement($column, $amount = 1, array $extra = [])
    {
        $this->deny(__FUNCTION__);
    }

    public function decrementEach(array $columns, array $extra = [])
    {
        $this->deny(__FUNCTION__);
    }

    public function delete($id = null)
    {
        $this->deny(__FUNCTION__);
    }

    public function truncate()
    {
        $this->deny(__FUNCTION__);
    }

    private function deny(string $operation): never
    {
        throw ReadOnlyModelException::for(is_string($this->from) ? $this->from : 'query', $operation);
    }
}
