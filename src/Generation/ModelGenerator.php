<?php

namespace Alixcan\SapModels\Generation;

use Alixcan\SapModels\Concerns\DeletesByCompositeKey;
use Alixcan\SapModels\Concerns\HasCompositeKey;
use Alixcan\SapModels\Concerns\ReadOnlyModel;
use Closure;
use Illuminate\Database\Eloquent\Model;

class ModelGenerator
{
    public function __construct(private readonly SchemaRepository $schema) {}

    public function className(string $table): string
    {
        return ClassName::safe($table);
    }

    public function path(string $table, ModelOptions $options): string
    {
        return $options->path.'/'.$this->categoryNamespace($table).'/'.$this->className($table).'.php';
    }

    /**
     * Definitions come from the SchemaRepository. Tables outside of it also pass their own
     * title, category, class and fillable fields.
     *
     * @param  Closure(string): bool  $isAvailable  Whether a related table has a model to point at.
     */
    public function generate(array $definition, ModelOptions $options, Stubs $stubs, Closure $isAvailable): string
    {
        $table = $definition['table'];
        $key = $definition['key'];
        $types = array_column($definition['fields'], 2, 0);
        $single = count($key) === 1;

        $belongsTo = $options->relations
            ? array_filter($definition['belongsTo'], fn ($relation) => $isAvailable($relation[1])) : [];
        $children = $options->relations
            ? array_filter($definition['children'], fn ($relation) => $isAvailable($relation[2])) : [];

        $traits = array_filter([
            $single || ! $options->writable ? null : DeletesByCompositeKey::class,
            $single ? null : HasCompositeKey::class,
            $options->writable ? null : ReadOnlyModel::class,
        ]);

        $imports = $traits;

        if ($stubs->model->contains('/extends\s+Model\b/')) {
            $imports[] = Model::class;
        }

        foreach ($belongsTo as [, $target]) {
            $imports[] = 'Illuminate\Database\Eloquent\Relations\BelongsTo';
            $imports[] = $this->importFor($target, $table, $options);
        }

        foreach ($children as [, $kind, $child]) {
            $imports[] = 'Illuminate\Database\Eloquent\Relations\\'.ucfirst($kind);
            $imports[] = $this->importFor($child, $table, $options);
        }

        $imports = array_unique(array_filter($imports));
        sort($imports);

        $head = [];

        if ($traits) {
            $head[] = '    use '.implode(', ', array_map(class_basename(...), $traits)).';';
        }

        if (! $single) {
            $head[] = '    public const COMPOSITE_KEY = ['.implode(', ', array_map($this->quote(...), $key)).'];';
        }

        $relations = [];

        foreach ($belongsTo as [$name, $target, $foreign, $owner]) {
            $relations[] = $this->relation($stubs->relation, $name, 'belongsTo', $target, $foreign, $owner);
        }

        foreach ($children as [$name, $kind, $child, $foreign, $local]) {
            $relations[] = $this->relation($stubs->relation, $name, $kind, $child, $foreign, $local);
        }

        $fillable = $definition['fillable'] ?? array_column($definition['fields'], 0);
        $casts = array_map(
            fn (array $field) => $this->quote($field[0]).' => '.$this->quote($this->cast($field[2], $field[4])), $definition['fields']
        );

        return $stubs->model->render([
            'namespace' => $options->namespace.'\\'.($definition['category'] ?? $this->categoryNamespace($table)),
            'imports' => implode("\n", array_map(fn ($import) => "use {$import};", $imports)),
            'docblock' => $this->docblock($definition, $belongsTo, $children),
            'class' => $definition['class'] ?? $this->className($table),
            'traits' => implode("\n\n", $head),
            'connection' => $this->quote($options->connection),
            'table' => $this->quote($table),
            'key' => $this->key($key, $types),
            'fillable' => $options->fillable ? $this->arrayProperty('fillable', array_map($this->quote(...), $fillable)) : '',
            'casts' => $this->arrayProperty('casts', $casts),
            'relations' => implode("\n\n", $relations),
        ]);
    }

    /**
     * @param  list<string>  $key
     * @param  array<string, string>  $types
     */
    private function key(array $key, array $types): string
    {
        if (count($key) !== 1) {
            return "    protected \$primaryKey = null;\n\n    public \$incrementing = false;";
        }

        $lines = ['    protected $primaryKey = '.$this->quote($key[0]).';'];

        if ($this->cast($types[$key[0]], 0) !== 'integer') {
            $lines[] = "    protected \$keyType = 'string';";
        }

        if ($types[$key[0]] !== 'Identity') {
            $lines[] = '    public $incrementing = false;';
        }

        return implode("\n\n", $lines);
    }

    /**
     * @param  list<string>  $items
     */
    private function arrayProperty(string $name, array $items): string
    {
        return "    protected \${$name} = [\n".implode('', array_map(fn ($item) => "        {$item},\n", $items)).'    ];';
    }

    private function docblock(array $definition, array $belongsTo, array $children): string
    {
        $lines = [$definition['title'] ?? $definition['table'].': '.$definition['description'], ''];

        foreach ($definition['fields'] as [$name, $description, $type, , $decimals, $values]) {
            $php = match ($this->cast($type, $decimals)) {
                'integer' => 'int',
                'date' => '\Illuminate\Support\Carbon',
                default => 'string',
            };
            $lines[] = "@property {$php}|null \${$name} {$description}".($values === '' ? '' : " ({$values})");
        }

        foreach ($belongsTo as [$name, $target]) {
            $lines[] = "@property-read {$this->className($target)}|null \${$name}";
        }

        foreach ($children as [$name, $kind, $child]) {
            $class = $this->className($child);
            $lines[] = '@property-read '.($kind === 'hasOne'
                ? "{$class}|null" : "\\Illuminate\\Database\\Eloquent\\Collection<int, {$class}>")." \${$name}";
        }

        $lines = array_map(
            fn ($line) => rtrim(' * '.str_replace('*/', '* /', preg_replace('/\s+/u', ' ', $line))), $lines
        );

        return "/**\n".implode("\n", $lines)."\n */";
    }

    private function relation(Stub $stub, string $name, string $kind, string $related, string $foreign, string $key): string
    {
        return rtrim($stub->render([
            'name' => $name,
            'type' => ucfirst($kind),
            'method' => $kind,
            'related' => $this->className($related),
            'foreignKey' => $this->quote($foreign),
            'relatedKey' => $this->quote($key),
        ]));
    }

    private function cast(string $type, int $decimals): string
    {
        return match ($type) {
            'Int', 'Identity' => 'integer',
            'Num' => "decimal:{$decimals}",
            'Date' => 'date',
            default => 'string',
        };
    }

    private function importFor(string $related, string $table, ModelOptions $options): ?string
    {
        $namespace = $this->categoryNamespace($related);

        return $namespace === $this->categoryNamespace($table)
            ? null : "{$options->namespace}\\{$namespace}\\{$this->className($related)}";
    }

    private function categoryNamespace(string $table): string
    {
        return $this->schema->categories()[$this->schema->categoryOf($table)]['namespace'];
    }

    private function quote(string $value): string
    {
        return "'".addcslashes($value, "'\\")."'";
    }
}
