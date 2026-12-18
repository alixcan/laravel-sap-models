<?php

namespace Alixcan\SapModels\Generation;

final class ModelOptions
{
    public function __construct(
        public readonly string $connection,
        public readonly string $path,
        public readonly string $namespace,
        public readonly bool $fillable = false,
        public readonly bool $relations = true,
        public readonly bool $writable = false,
    ) {}
}
