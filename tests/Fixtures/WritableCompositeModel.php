<?php

namespace Alixcan\SapModels\Tests\Fixtures;

use Alixcan\SapModels\Concerns\DeletesByCompositeKey;
use Alixcan\SapModels\Concerns\HasCompositeKey;
use Illuminate\Database\Eloquent\Model;

/**
 * Same shape as a generated writable model, for PHPStan.
 */
class WritableCompositeModel extends Model
{
    use DeletesByCompositeKey, HasCompositeKey;

    public const COMPOSITE_KEY = ['DocEntry', 'LineId'];

    protected $table = '@ROWS';

    protected $primaryKey = null;

    public $incrementing = false;
}
