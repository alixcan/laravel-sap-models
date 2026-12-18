<?php

namespace Alixcan\SapModels\Udt;

use Illuminate\Database\Connectors\ConnectionFactory;
use Illuminate\Support\Arr;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

class UdtSchemaReader
{
    public function __construct(private readonly ConnectionFactory $factory) {}

    /**
     * @return list<array{string, string, string, int, int, string}>
     */
    public function fields(string $connection, UdtTable $table): array
    {
        $config = config("database.connections.{$connection}");

        if ($config === null) {
            throw new InvalidArgumentException("The connection [{$connection}] is not defined in config/database.php.");
        }

        try {
            $columns = $this->factory->make($this->readConfig($config), $connection)
                ->getSchemaBuilder()->getColumns($table->physicalName());
        } catch (Throwable $e) {
            throw new RuntimeException("Could not read {$table->physicalName()} from [{$connection}]: {$e->getMessage()}", previous: $e);
        }

        if ($columns === []) {
            throw new RuntimeException("The table {$table->physicalName()} does not exist on [{$connection}], or the user cannot see it.");
        }

        return array_map(function (array $column) {
            $type = match (strtolower($column['type_name'])) {
                'int', 'integer', 'smallint', 'tinyint', 'bigint' => $column['auto_increment'] ? 'Identity' : 'Int',
                'numeric', 'decimal', 'money', 'float', 'real' => 'Num',
                'date', 'datetime', 'datetime2', 'smalldatetime' => 'Date',
                default => 'nVarChar',
            };
            $decimals = preg_match('/\(\d+,\s*(\d+)\)/', $column['type'], $match) ? (int) $match[1] : 6;

            return [$column['name'], (string) ($column['comment'] ?? ''), $type, 0, $decimals, ''];
        }, $columns);
    }

    /**
     * Laravel reads schemas over the write connection, which read-only connections do not have.
     *
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    private function readConfig(array $config): array
    {
        $read = $config['read'] ?? [];

        return array_merge(Arr::except($config, ['read', 'write']), $read[0] ?? $read);
    }
}
