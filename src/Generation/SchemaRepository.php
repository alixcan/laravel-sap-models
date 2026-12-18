<?php

namespace Alixcan\SapModels\Generation;

use Generator;

class SchemaRepository
{
    /** @var array<string, array{label: string, namespace: string, tables: list<string>}>|null */
    private ?array $categories = null;

    /** @var array<string, string>|null */
    private ?array $categoryByTable = null;

    public function __construct(private readonly string $path) {}

    /**
     * @return array<string, array{label: string, namespace: string, tables: list<string>}>
     */
    public function categories(): array
    {
        return $this->categories ??= json_decode(
            file_get_contents($this->path.'/index.json'), true, flags: JSON_THROW_ON_ERROR
        );
    }

    public function categoryOf(string $table): ?string
    {
        if ($this->categoryByTable === null) {
            $this->categoryByTable = [];

            foreach ($this->categories() as $slug => $category) {
                $this->categoryByTable += array_fill_keys($category['tables'], $slug);
            }
        }

        return $this->categoryByTable[$table] ?? null;
    }

    /**
     * Streams the definitions of the given tables, category by category.
     *
     * @param  list<string>  $tables
     */
    public function definitions(array $tables): Generator
    {
        $byCategory = [];

        foreach ($tables as $table) {
            $byCategory[$this->categoryOf($table)][$table] = true;
        }

        foreach ($byCategory as $slug => $wanted) {
            $handle = fopen("{$this->path}/{$slug}.jsonl", 'r');

            try {
                while (($line = fgets($handle)) !== false) {
                    $definition = json_decode($line, true, flags: JSON_THROW_ON_ERROR);

                    if (isset($wanted[$definition['table']])) {
                        yield $definition;
                    }
                }
            } finally {
                fclose($handle);
            }
        }
    }
}
