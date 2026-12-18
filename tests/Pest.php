<?php

use Alixcan\SapModels\Tests\TestCase;

uses(TestCase::class)->in(__DIR__);

/** Class name of a model published by the current test, e.g. model('MRP\MSN3'). */
function model(string $name): string
{
    return config('sap-models.namespace').'\\'.$name;
}

/** Source code of a model published by the current test, e.g. source('MRP/MSN3'). */
function source(string $name): string
{
    return file_get_contents(test()->output."/{$name}.php");
}
