<?php

namespace Alixcan\SapModels\Concerns;

/**
 * For writable models with a composite key. Eloquent refuses to delete a model without a
 * $primaryKey, although the query itself uses every key column (see HasCompositeKey).
 */
trait DeletesByCompositeKey
{
    public function delete()
    {
        $primaryKey = $this->primaryKey;
        $this->primaryKey = static::COMPOSITE_KEY[0] ?? $primaryKey;

        try {
            return parent::delete();
        } finally {
            $this->primaryKey = $primaryKey;
        }
    }
}
