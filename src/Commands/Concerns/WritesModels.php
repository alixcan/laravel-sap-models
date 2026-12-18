<?php

namespace Alixcan\SapModels\Commands\Concerns;

use Alixcan\SapModels\Database\SapSqlServerGrammar;
use Illuminate\Support\Arr;
use InvalidArgumentException;

use function Laravel\Prompts\select;
use function Laravel\Prompts\text;

/**
 * The connection and destination questions shared by the commands that write models.
 */
trait WritesModels
{
    /**
     * @param  bool  $writable  Whether the models are meant to write.
     */
    private function chooseConnection(bool $writable = false): string
    {
        $default = config('sap-models.connection');
        $options = collect(config('database.connections'))
            ->filter()
            ->sortBy(fn (array $connection) => ($connection['driver'] ?? '') === 'sqlsrv' ? 0 : 1)
            ->map(fn (array $connection, string $name) => $name.' ('.($connection['driver'] ?? 'unknown driver')
                .($this->refusesWrites($name) ? ', read-only' : '').')')
            ->all();

        $usable = isset($options[$default]) && ! ($writable && $this->refusesWrites($default));

        // Connection names cannot clash with these, because of the @.
        $choice = (string) select(
            label: 'Which database connection should the models use?',
            options: $options + [
                '@new' => $writable ? 'Add a new SAP connection that can write' : 'Add a new SAP connection',
                '@other' => 'Type another name',
            ],
            default: $usable ? $default : '@new',
            scroll: 10,
        );

        if (! in_array($choice, ['@new', '@other'], true)) {
            return $choice;
        }

        $suggestion = isset($options[$default]) ? '' : $default;

        if ($writable && $suggestion === '' && ! isset($options[$default.'_write'])) {
            $suggestion = $default.'_write';
        }

        $name = text('Name of the connection', default: $suggestion, required: true);

        if ($choice === '@new' && $this->call('sap:connection', ['name' => $name, '--writable' => $writable]) !== self::SUCCESS) {
            throw new InvalidArgumentException('No models were published.');
        }

        return $name;
    }

    /**
     * Whether the connection has a write configuration without a host, as sap:connection creates it.
     */
    private function refusesWrites(string $connection): bool
    {
        $write = config("database.connections.{$connection}.write");

        return is_array($write) && array_key_exists('host', $write) && array_filter(Arr::wrap($write['host'])) === [];
    }

    private function warnAboutConnection(string $connection, string $arguments = ''): void
    {
        $config = config("database.connections.{$connection}");

        if ($config === null) {
            $this->components->warn("The connection [{$connection}] is not defined in config/database.php. Add it with [php artisan sap:connection {$connection}{$arguments}].");
        } elseif (($config['driver'] ?? null) === 'sqlsrv' && ! isset($config['date_format'])) {
            $this->components->warn("Add 'date_format' => '".SapSqlServerGrammar::DATE_FORMAT."' to the connection [{$connection}]. Without it, some SQL Server login languages swap day and month in dates.");
        }
    }

    /**
     * @return array{string, string}
     */
    private function destination(): array
    {
        $path = config('sap-models.path');
        $namespace = $this->option('namespace') ?? config('sap-models.namespace');

        if (($option = $this->option('path')) !== null) {
            $path = preg_match('#^([/\\\\]|[A-Za-z]:)#', $option) ? $option : base_path($option);

            if ($this->option('namespace') === null) {
                $path = rtrim(str_replace('\\', '/', $path), '/');
                $app = str_replace('\\', '/', app_path());

                if (! str_starts_with($path.'/', $app.'/')) {
                    throw new InvalidArgumentException('Pass --namespace too when --path is outside the app directory.');
                }

                $namespace = $this->laravel->getNamespace().str_replace('/', '\\', trim(substr($path, strlen($app)), '/'));
            }
        }

        $namespace = trim($namespace, '\\');

        if (! preg_match('/^[A-Za-z_]\w*(\\\\[A-Za-z_]\w*)*$/', $namespace)) {
            throw new InvalidArgumentException("Invalid namespace [{$namespace}].");
        }

        return [rtrim($path, '/\\'), $namespace];
    }
}
