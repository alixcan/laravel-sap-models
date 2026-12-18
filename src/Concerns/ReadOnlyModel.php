<?php

namespace Alixcan\SapModels\Concerns;

use Alixcan\SapModels\Database\ReadOnlyQueryBuilder;
use Alixcan\SapModels\Exceptions\ReadOnlyModelException;

/**
 * Blocks every Eloquent write. Model methods fail before any event fires; mass writes
 * (Model::query()->update(), upsert(), truncate()...) are stopped by the query builder.
 */
trait ReadOnlyModel
{
    public function save(array $options = [])
    {
        throw ReadOnlyModelException::for(static::class, 'save');
    }

    public function delete()
    {
        throw ReadOnlyModelException::for(static::class, 'delete');
    }

    protected function newBaseQueryBuilder()
    {
        $connection = $this->getConnection();

        return new ReadOnlyQueryBuilder(
            $connection, $connection->getQueryGrammar(), $connection->getPostProcessor()
        );
    }
}
