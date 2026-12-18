<?php

namespace Alixcan\SapModels\Tests\Fixtures;

use Alixcan\SapModels\Concerns\HasCompositeKey;
use Alixcan\SapModels\Concerns\ReadOnlyModel;
use Illuminate\Database\Eloquent\Model;

/**
 * Same shape as a generated model. PHPStan only analyses traits through a class that uses them.
 */
class CompositeModel extends Model
{
    use HasCompositeKey, ReadOnlyModel;

    public const COMPOSITE_KEY = ['DocEntry', 'LineNum'];

    protected $table = 'RDR1';

    protected $primaryKey = null;

    public $incrementing = false;
}
