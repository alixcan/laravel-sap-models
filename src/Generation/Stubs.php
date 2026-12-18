<?php

namespace Alixcan\SapModels\Generation;

/**
 * The templates of one run: the application's own stubs where published, else the package's.
 */
final class Stubs
{
    private function __construct(
        public readonly Stub $model,
        public readonly Stub $relation,
    ) {}

    /**
     * @param  string  $model  The class template: model.stub or udt.stub.
     */
    public static function load(string $customPath, string $model = 'model.stub'): self
    {
        $find = fn (string $file) => is_file("{$customPath}/{$file}") ? "{$customPath}/{$file}" : self::path()."/{$file}";

        return new self(
            new Stub(
                $find($model),
                inline: ['namespace', 'class', 'connection', 'table'],
                blocks: ['imports', 'docblock', 'traits', 'key', 'fillable', 'casts', 'relations'],
                optional: $model === 'udt.stub' ? ['docblock', 'relations'] : ['docblock'],
            ),
            new Stub($find('relation.stub'), inline: ['name', 'type', 'method', 'related', 'foreignKey', 'relatedKey'], optional: ['type']),
        );
    }

    public static function path(): string
    {
        return dirname(__DIR__, 2).'/stubs';
    }
}
